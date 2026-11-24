<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/enroll_tracker.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';

$currentSy = get_current_school_year($pdo);

// Resolve without forcing a redirect — we want to show the checklist even
// before the Registration Form is done, so people can see what to prepare.
// A genuine "which child" ambiguity (a parent with 2+ linked children and no
// active choice) still needs the picker; "haven't registered yet" doesn't.
$studentId = resolve_active_student($pdo, $loggedInUserId);
$student = null;
$enrollment = null;

if ($studentId === null && !empty(get_linked_students($pdo, $loggedInUserId))) {
    header('Location: ' . no_active_student_url($pdo, $loggedInUserId));
    exit;
}

if ($studentId !== null) {
    $studentStmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
    $studentStmt->execute([$studentId]);
    $student = $studentStmt->fetch();

    if (!$student) {
        // Data integrity edge case (active_student_id pointed at a row that
        // no longer exists) — fall back to the locked preview below rather
        // than bouncing away.
        clear_active_student();
        $studentId = null;
    } else {
        $enrollStmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
        $enrollStmt->execute([$studentId, $currentSy['sy_id']]);
        $enrollment = $enrollStmt->fetch();
    }
}

//DOCUMENT DEFINITIONS =====
$docConfig = [
    'birth-cert' => ['title' => 'Birth Certificate (PSA)', 'description' => 'Original PSA-issued birth certificate', 'status' => 'required'],
    'report-card' => ['title' => 'Report Card (Form 138)', 'description' => 'Latest report card from previous school', 'status' => 'required'],
    'good-moral' => ['title' => 'Certificate of Good Moral', 'description' => 'Issued by previous school', 'status' => 'required'],
    'esc-form' => ['title' => 'ESC Form', 'description' => 'Educational Service Contracting application', 'status' => 'required'],
    'form-137' => ['title' => 'Form 137/SF 10', 'description' => 'Academic Record from previous school', 'status' => 'required'],
    'waiver' => ['title' => 'Waiver Request of Document', 'description' => 'Request Letter to waiver required documents', 'status' => 'optional'],
];

// If a document changes after the application was already approved,
// Admissions needs to see it again.
function revertApprovalIfNeeded(PDO $pdo, int $enrollmentId): void {
    $stmt = $pdo->prepare('SELECT enrollment_status FROM enrollments WHERE enrollment_id = ?');
    $stmt->execute([$enrollmentId]);
    $row = $stmt->fetch();
    if ($row && $row['enrollment_status'] === 'approved') {
        $revert = $pdo->prepare(
            'UPDATE enrollments SET enrollment_status = "submitted", enrollment_reviewed_by = NULL, enrollment_reviewed_at = NULL WHERE enrollment_id = ?'
        );
        $revert->execute([$enrollmentId]);
    }
}

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];

//INLINE UPLOAD / REMOVE HANDLING =====
$uploadDir = __DIR__ . '/../uploads/documents/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$enrollment) {
        header('Location: requirements.php?error=no_registration');
        exit;
    }

    $action = $_POST['action'] ?? '';
    $docType = $_POST['doc_type'] ?? '';

    // Final step: the family submits the application (form + all required documents) to Admissions.
    if ($action === 'submit_application') {
        if (!in_array($enrollment['enrollment_status'], ['draft', 'rejected'], true)) {
            header('Location: requirements.php');
            exit;
        }
        require_once __DIR__ . '/../includes/school_year.php';
        if ($enrollment['enrollment_status'] === 'draft' && !is_enrollment_open($currentSy)) {
            header('Location: requirements.php?error=closed');
            exit;
        }
        $have = $pdo->prepare("SELECT doc_type FROM required_documents WHERE doc_enrollment_id = ? AND doc_status = 'uploaded'");
        $have->execute([$enrollment['enrollment_id']]);
        $missing = array_diff(ENROLLMENT_REQUIRED_DOC_TYPES, $have->fetchAll(PDO::FETCH_COLUMN));
        if ($missing) {
            header('Location: requirements.php?error=incomplete');
            exit;
        }
        $pdo->prepare('UPDATE enrollments SET enrollment_status = "submitted", enrollment_reviewed_by = NULL, enrollment_reviewed_at = NULL, enrollment_review_reason = NULL, enrollment_review_note = NULL WHERE enrollment_id = ?')
            ->execute([$enrollment['enrollment_id']]);
        header('Location: requirements.php?submitted=1');
        exit;
    }

    if (!array_key_exists($docType, $docConfig)) {
        header('Location: requirements.php?error=invalid_type');
        exit;
    }

    if ($action === 'upload') {
        if (!isset($_FILES['doc_file']) || $_FILES['doc_file']['error'] !== UPLOAD_ERR_OK) {
            header('Location: requirements.php?error=upload_failed');
            exit;
        }

        $file = $_FILES['doc_file'];
        if ($file['size'] > 5 * 1024 * 1024) {
            header('Location: requirements.php?error=too_large');
            exit;
        }

        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            header('Location: requirements.php?error=bad_type');
            exit;
        }

        $safeName = $studentId . '-' . $docType . '-' . time() . '.' . $ext;
        $destPath = $uploadDir . $safeName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            header('Location: requirements.php?error=upload_failed');
            exit;
        }

        $relativePath = '../uploads/documents/' . $safeName;

        $existing = $pdo->prepare('SELECT doc_id, doc_file_path FROM required_documents WHERE doc_enrollment_id = ? AND doc_type = ? LIMIT 1');
        $existing->execute([$enrollment['enrollment_id'], $docType]);
        $existingRow = $existing->fetch();

        if ($existingRow) {
            if (!empty($existingRow['doc_file_path'])) {
                $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingRow['doc_file_path']), '/');
                if (is_file($oldFilePath)) {
                    @unlink($oldFilePath);
                }
            }
            $update = $pdo->prepare('UPDATE required_documents SET doc_status = ?, doc_file_path = ?, doc_uploaded_at = NOW() WHERE doc_id = ?');
            $update->execute(['uploaded', $relativePath, $existingRow['doc_id']]);
        } else {
            $insert = $pdo->prepare('INSERT INTO required_documents (doc_user_id, doc_enrollment_id, doc_type, doc_status, doc_file_path, doc_uploaded_at) VALUES (?, ?, ?, ?, ?, NOW())');
            $insert->execute([$loggedInUserId, $enrollment['enrollment_id'], $docType, 'uploaded', $relativePath]);
        }

        revertApprovalIfNeeded($pdo, $enrollment['enrollment_id']);

        header('Location: requirements.php?uploaded=1');
        exit;
    }

    if ($action === 'remove') {
        $existing = $pdo->prepare('SELECT doc_id, doc_file_path FROM required_documents WHERE doc_enrollment_id = ? AND doc_type = ? LIMIT 1');
        $existing->execute([$enrollment['enrollment_id'], $docType]);
        $existingRow = $existing->fetch();

        if ($existingRow) {
            if (!empty($existingRow['doc_file_path'])) {
                $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingRow['doc_file_path']), '/');
                if (is_file($oldFilePath)) {
                    @unlink($oldFilePath);
                }
            }
            $delete = $pdo->prepare('DELETE FROM required_documents WHERE doc_id = ?');
            $delete->execute([$existingRow['doc_id']]);
        }

        // Taking a required document away after submitting/approval means the application is incomplete again.
        if (in_array($docType, ENROLLMENT_REQUIRED_DOC_TYPES, true)) {
            $pdo->prepare('UPDATE enrollments SET enrollment_status = "draft", enrollment_reviewed_by = NULL, enrollment_reviewed_at = NULL WHERE enrollment_id = ? AND enrollment_status IN ("submitted","approved")')
                ->execute([$enrollment['enrollment_id']]);
        } else {
            revertApprovalIfNeeded($pdo, $enrollment['enrollment_id']);
        }

        header('Location: requirements.php?removed=1');
        exit;
    }

    header('Location: requirements.php');
    exit;
}

$registrationComplete = (bool) $enrollment; // form saved (as draft or later) unlocks uploads
$appStatus = $enrollment['enrollment_status'] ?? null;

//THIS CHILD'S UPLOADED DOCS FOR THIS ENROLLMENT =====
$uploadedByType = [];
if ($enrollment) {
    $docStmt = $pdo->prepare('SELECT doc_type, doc_status, doc_file_path FROM required_documents WHERE doc_enrollment_id = ?');
    $docStmt->execute([$enrollment['enrollment_id']]);
    foreach ($docStmt->fetchAll() as $row) {
        $uploadedByType[$row['doc_type']] = $row;
    }
}

$currentStep = $studentId !== null ? get_enrollment_current_step($pdo, $studentId, $currentSy['sy_id']) : 0;

$docs = [];
foreach ($docConfig as $id => $config) {
    $doc = array_merge(['id' => $id], $config);
    if (isset($uploadedByType[$id])) {
        $doc['status'] = $uploadedByType[$id]['doc_status'];
        if (!empty($uploadedByType[$id]['doc_file_path'])) {
            $doc['fileName'] = basename($uploadedByType[$id]['doc_file_path']);
            $doc['filePath'] = $uploadedByType[$id]['doc_file_path'];
        }
    }
    $docs[] = $doc;
}

function getStatusBadgeClasses(string $status): string {
  return match ($status) {
    'uploaded' => 'bg-status-green-bg text-status-green-text',
    'optional' => 'bg-blue-50 text-primary',
    default => 'bg-status-red-bg text-status-red-text',
  };
}

function getStatusLabel(string $status): string {
  return match ($status) {
    'uploaded' => 'UPLOADED',
    'optional' => 'OPTIONAL',
    default => 'REQUIRED',
  };
}

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Requirements', 'Upload clear scans or photos of the required documents. Accepted formats: PDF, JPG, PNG.') ?>

  <?php if (isset($_GET['uploaded'])): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm">
      Document uploaded successfully.
    </div>
  <?php elseif (isset($_GET['removed'])): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm">
      Document removed.
    </div>
  <?php elseif (isset($_GET['submitted'])): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm">
      Application submitted. The Admissions office will review it.
    </div>
  <?php elseif (isset($_GET['error'])): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm">
      <?php
        $errorMessages = [
          'invalid_type' => 'That document type is not recognized.',
          'upload_failed' => 'Upload failed. Please try again.',
          'too_large' => 'File is too large. Maximum size is 5MB.',
          'bad_type' => 'Invalid file type. Only PDF, JPG, and PNG are accepted.',
          'closed' => 'Enrollment is currently closed, so new applications can\'t be submitted right now.',
          'incomplete' => 'Please upload all required documents before submitting.',
          'no_registration' => 'Please save the Registration Form first — uploads unlock once that\'s done.',
        ];
        echo htmlspecialchars($errorMessages[$_GET['error']] ?? 'Something went wrong. Please try again.');
      ?>
    </div>
  <?php endif; ?>

  <?php if (!$registrationComplete): ?>
  <div class="bg-status-amber-bg text-status-amber-text rounded-xl px-4 py-3 mb-6 text-sm flex items-center justify-between gap-3 flex-wrap">
    <div class="flex-1 min-w-[200px]">
      <p>
        <span class="font-semibold">Here's what you'll need — uploads unlock once the Registration Form is saved.</span>
        You can look through the list below and start gathering everything ahead of time.
      </p>
    </div>
    <a href="enrollment.php<?= $studentId === null ? '?new=1' : '' ?>" class="shrink-0 bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
      <?= $studentId === null ? 'Start Registration Form' : 'Finish Registration Form' ?>
    </a>
  </div>
  <?php endif; ?>

  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Enrollment Steps</h2>
    <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
      <?php foreach ($steps as $index => $step): ?>
        <?php $isComplete = $index < $currentStep; $isCurrent = $index === $currentStep; ?>
        <div class="flex items-center gap-2">
          <div class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0 <?= $isComplete ? 'bg-forest text-white' : ($isCurrent ? 'bg-primary text-white' : 'bg-gray-200 text-gray-500') ?>">
            <?= $isComplete ? '✓' : ($index + 1) ?>
          </div>
          <div>
            <p class="text-sm font-medium <?= $isComplete || $isCurrent ? 'text-gray-900' : 'text-gray-400' ?>"><?= htmlspecialchars($step['label']) ?></p>
            <?php if ($isComplete): ?><p class="text-xs text-forest">Complete</p><?php endif; ?>
            <?php if ($isCurrent): ?><p class="text-xs text-primary">In progress</p><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="bg-card border border-gray-200 rounded-xl p-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Required Documents</h2>

    <div class="space-y-4">
      <?php foreach ($docs as $doc): ?>
        <div class="bg-card border border-gray-200 rounded-xl p-6 flex items-center justify-between gap-4 flex-wrap">
          <div class="flex items-center gap-4 min-w-0">
            <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center shrink-0">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M14 2v6h6" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </div>
            <div class="min-w-0">
              <p class="font-semibold text-gray-900"><?= htmlspecialchars($doc['title']) ?></p>
              <p class="text-sm text-gray-500 truncate">
                <?= htmlspecialchars($doc['status'] === 'uploaded' && isset($doc['fileName']) ? $doc['fileName'] : $doc['description']) ?>
              </p>
            </div>
          </div>

          <div class="flex items-center gap-3 shrink-0">
            <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= getStatusBadgeClasses($doc['status']) ?>">
              <?= htmlspecialchars(getStatusLabel($doc['status'])) ?>
            </span>

            <?php if ($doc['status'] === 'uploaded'): ?>
              <a href="<?= htmlspecialchars($doc['filePath'] ?? '#') ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">View</a>
              <form method="post" action="requirements.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="doc_type" value="<?= htmlspecialchars($doc['id']) ?>">
                <input type="file" name="doc_file" id="file-<?= htmlspecialchars($doc['id']) ?>" class="hidden" onchange="this.form.submit()">
                <label for="file-<?= htmlspecialchars($doc['id']) ?>" class="cursor-pointer border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Replace</label>
              </form>
              <form method="post" action="requirements.php" class="inline-flex">
                <input type="hidden" name="action" value="remove">
                <input type="hidden" name="doc_type" value="<?= htmlspecialchars($doc['id']) ?>">
                <button type="submit" class="text-status-red-text hover:bg-status-red-bg font-medium text-sm px-4 py-2 rounded-lg transition-colors">Remove</button>
              </form>
            <?php elseif ($registrationComplete): ?>
              <form method="post" action="requirements.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="doc_type" value="<?= htmlspecialchars($doc['id']) ?>">
                <input type="file" name="doc_file" id="file-<?= htmlspecialchars($doc['id']) ?>" class="hidden" onchange="this.form.submit()">
                <label for="file-<?= htmlspecialchars($doc['id']) ?>" class="cursor-pointer bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Upload</label>
              </form>
            <?php else: ?>
              <button type="button" disabled title="Save the Registration Form first to unlock uploads" class="border border-gray-300 text-gray-400 bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg cursor-not-allowed flex items-center gap-1.5">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5">
                  <rect x="4" y="10" width="16" height="10" rx="2" stroke-linecap="round" stroke-linejoin="round"></rect>
                  <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
                Locked
              </button>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php
    $requiredDone = 0;
    foreach (ENROLLMENT_REQUIRED_DOC_TYPES as $t) { if (($uploadedByType[$t]['doc_status'] ?? '') === 'uploaded') $requiredDone++; }
    $requiredTotal = count(ENROLLMENT_REQUIRED_DOC_TYPES);
    $canSubmit = $enrollment && in_array($appStatus, ['draft', 'rejected'], true) && $requiredDone === $requiredTotal;
  ?>
  <?php if ($enrollment): ?>
  <div class="<?= UI_CARD_BODY ?> mt-6">
    <h2 class="<?= UI_H2 ?>">Submit Application</h2>
    <?php if ($appStatus === 'submitted'): ?>
      <?= ui_alert('info', '<span class="font-semibold">Submitted.</span> The Admissions office is reviewing your form and documents. Replacing or removing a required document will send the application back to draft.') ?>
    <?php elseif ($appStatus === 'approved'): ?>
      <?= ui_alert('success', '<span class="font-semibold">Approved by Admissions.</span> Continue on the Assessment page.', '<a href="assessment.php" class="' . UI_BTN_PRIMARY . '">Go to Assessment</a>') ?>
    <?php else: ?>
      <p class="text-sm text-gray-600 mb-4">
        <?= $appStatus === 'rejected' ? 'Admissions returned your application. Fix the form or documents, then submit again.' : 'Admissions only sees your application after you submit it. It must have the saved registration form and every required document.' ?>
      </p>
      <div class="flex items-center gap-4 flex-wrap">
        <form method="post" action="requirements.php" onsubmit="return confirm('Submit this application to Admissions?');">
          <input type="hidden" name="action" value="submit_application">
          <button type="submit" <?= $canSubmit ? '' : 'disabled' ?> class="<?= $canSubmit ? UI_BTN_FOREST : 'bg-gray-100 text-gray-400 font-medium text-sm px-4 py-2 rounded-lg cursor-not-allowed' ?>"><?= $appStatus === 'rejected' ? 'Resubmit Application' : 'Submit Application' ?></button>
        </form>
        <p class="text-sm text-gray-500"><?= $requiredDone ?> of <?= $requiredTotal ?> required documents uploaded<?= $canSubmit ? ' — ready to submit' : '' ?></p>
      </div>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Requirements — RedeemerHub',
    'sectionLabel' => 'student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'activeChildName' => $student ? ($student['student_first_name'] . ' ' . $student['student_last_name']) : null,
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'RedeemerHub',
    'signOutHref' => '../logout.php',
]);
?>