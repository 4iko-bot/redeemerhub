<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/enroll_tracker.php';

// ===== DOCUMENT DEFINITIONS =====
// Previously lived in a separate documents_config.php file that was removed.
// Each entry's key is the doc_type used in the `documents` table.
$docConfig = [
    'birth-cert' => [
        'title' => 'Birth Certificate (PSA)',
        'description' => 'Original PSA-issued birth certificate',
        'status' => 'required',
    ],
    'report-card' => [
        'title' => 'Report Card (Form 138)',
        'description' => 'Latest report card from previous school',
        'status' => 'required',
    ],
    'good-moral' => [
        'title' => 'Certificate of Good Moral',
        'description' => 'Issued by previous school',
        'status' => 'required',
    ],
    'esc-form' => [
        'title' => 'ESC Form',
        'description' => 'Educational Service Contracting application',
        'status' => 'required',
    ],
    'form-137' => [
        'title' => 'Form 137/SF 10',
        'description' => 'Academic Record from previous school',
        'status' => 'required',
    ],
    'waiver' => [
        'title' => 'Waiver Request of Document',
        'description' => 'Request Letter to waiver required documents',
        'status' => 'optional',
    ],
];

// If a document changes after the application was already approved,
// Admissions needs to see it again — pull the record back into their
// review queue instead of silently leaving it "approved" with unreviewed
// files behind it.
function revertApprovalIfNeeded(PDO $pdo, int $userId): void {
    $stmt = $pdo->prepare('SELECT enrec_id, enrec_status FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $enrec = $stmt->fetch();

    if ($enrec && $enrec['enrec_status'] === 'approved') {
        $revert = $pdo->prepare(
            'UPDATE enrollment_records
             SET enrec_status = "submitted", enrec_reviewed_by = NULL, enrec_reviewed_at = NULL
             WHERE enrec_id = ?'
        );
        $revert->execute([$enrec['enrec_id']]);
    }
}

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];
;
// ===== INLINE UPLOAD / REMOVE HANDLING =====
// Previously lived in upload_document.php and remove_document.php, which
// were removed. Both actions now post back to this same page and redirect
// with a query flag (?uploaded=1, ?removed=1, ?error=...) so the page can
// show the right banner after reloading.

$uploadDir = __DIR__ . '/../uploads/documents/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $docType = $_POST['doc_type'] ?? '';

    // Reject anything that isn't a known document type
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

        // 5MB max
        if ($file['size'] > 5 * 1024 * 1024) {
            header('Location: requirements.php?error=too_large');
            exit;
        }

        // Only allow pdf/jpg/jpeg/png
        $allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExt, true)) {
            header('Location: requirements.php?error=bad_type');
            exit;
        }

        // Build a safe, unique filename: userId-docType-timestamp.ext
        $safeName = $loggedInUserId . '-' . $docType . '-' . time() . '.' . $ext;
        $destPath = $uploadDir . $safeName;

        if (!move_uploaded_file($file['tmp_name'], $destPath)) {
            header('Location: requirements.php?error=upload_failed');
            exit;
        }

        $relativePath = '../uploads/documents/' . $safeName;

        // Upsert: if this user already has a row for this doc_type, update it;
        // otherwise insert a new one. Also delete the old file if replacing.
        $existing = $pdo->prepare('SELECT doc_id, doc_file_path FROM documents WHERE doc_user_id = ? AND doc_type = ? LIMIT 1');
        $existing->execute([$loggedInUserId, $docType]);
        $existingRow = $existing->fetch();

        if ($existingRow) {
            if (!empty($existingRow['doc_file_path'])) {
                $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingRow['doc_file_path']), '/');
                if (is_file($oldFilePath)) {
                    @unlink($oldFilePath);
                }
            }
            $update = $pdo->prepare('UPDATE documents SET doc_status = ?, doc_file_path = ? WHERE doc_id = ?');
            $update->execute(['uploaded', $relativePath, $existingRow['doc_id']]);
        } else {
            $insert = $pdo->prepare('INSERT INTO documents (doc_user_id, doc_type, doc_status, doc_file_path) VALUES (?, ?, ?, ?)');
            $insert->execute([$loggedInUserId, $docType, 'uploaded', $relativePath]);
        }

        revertApprovalIfNeeded($pdo, $loggedInUserId);

        header('Location: requirements.php?uploaded=1');
        exit;
    }

    if ($action === 'remove') {
        $existing = $pdo->prepare('SELECT doc_id, doc_file_path FROM documents WHERE doc_user_id = ? AND doc_type = ? LIMIT 1');
        $existing->execute([$loggedInUserId, $docType]);
        $existingRow = $existing->fetch();

        if ($existingRow) {
            if (!empty($existingRow['doc_file_path'])) {
                $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingRow['doc_file_path']), '/');
                if (is_file($oldFilePath)) {
                    @unlink($oldFilePath);
                }
            }
            $delete = $pdo->prepare('DELETE FROM documents WHERE doc_id = ?');
            $delete->execute([$existingRow['doc_id']]);
        }

        header('Location: requirements.php?removed=1');
        exit;
    }

    header('Location: requirements.php');
    exit;
}

$existingStmt = $pdo->prepare('SELECT enrec_status FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
$existingStmt->execute([$loggedInUserId]);
$statusRow = $existingStmt->fetch();
$registrationComplete = $statusRow && in_array($statusRow['enrec_status'], ['submitted', 'approved'], true);

// ===== PULL THIS USER'S UPLOADED DOCS AND MERGE INTO CONFIG =====
$docStmt = $pdo->prepare('SELECT doc_type, doc_status, doc_file_path FROM documents WHERE doc_user_id = ?');
$docStmt->execute([$loggedInUserId]);
$uploadedByType = [];
foreach ($docStmt->fetchAll() as $row) {
    $uploadedByType[$row['doc_type']] = $row;
}

// Are all *required* (non-optional) documents uploaded?
$allRequiredUploaded = true;
foreach ($docConfig as $id => $config) {
    if ($config['status'] === 'required') {
        $isUploaded = isset($uploadedByType[$id]) && $uploadedByType[$id]['doc_status'] === 'uploaded';
        if (!$isUploaded) {
            $allRequiredUploaded = false;
            break;
        }
    }
}

$currentStep = get_enrollment_current_step($pdo, $loggedInUserId);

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
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?php if (isset($_GET['uploaded'])): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      Document uploaded successfully.
    </div>
  <?php elseif (isset($_GET['removed'])): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      Document removed.
    </div>
  <?php elseif (isset($_GET['error'])): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      <?php
        $errorMessages = [
          'invalid_type' => 'That document type is not recognized.',
          'upload_failed' => 'Upload failed. Please try again.',
          'too_large' => 'File is too large. Maximum size is 5MB.',
          'bad_type' => 'Invalid file type. Only PDF, JPG, and PNG are accepted.',
        ];
        echo htmlspecialchars($errorMessages[$_GET['error']] ?? 'Something went wrong. Please try again.');
      ?>
    </div>
  <?php endif; ?>

  <?php if (!$registrationComplete): ?>
  <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 flex items-start gap-3">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5">
      <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
    <p class="text-sm text-amber-800">
      <span class="font-semibold">Please finish your Registration Form first.</span>
      Document uploads will be reviewed once your registration information is complete and saved.
    </p>
  </div>
  <?php endif; ?>

  <div class="bg-white border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-4">Enrollment Steps</h2>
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

  <div class="bg-white border border-gray-200 rounded-xl p-6 md:p-8">
    <h1 class="text-2xl font-bold text-gray-900 mb-2">Upload the Required Documents</h1>
    <p class="text-gray-500 text-sm md:text-base mb-6">
      Make sure to upload clear scans or photos of the documents. Accepted formats: PDF, JPG, PNG.
    </p>

    <div class="space-y-4">
      <?php foreach ($docs as $doc): ?>
        <div class="bg-white border border-gray-200 rounded-xl p-5 flex items-center justify-between gap-4 flex-wrap">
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
                <button type="submit" class="text-status-red-text hover:bg-status-red-bg font-medium text-sm px-3 py-2 rounded-lg transition-colors">Remove</button>
              </form>
            <?php else: ?>
              <form method="post" action="requirements.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="action" value="upload">
                <input type="hidden" name="doc_type" value="<?= htmlspecialchars($doc['id']) ?>">
                <input type="file" name="doc_file" id="file-<?= htmlspecialchars($doc['id']) ?>" class="hidden" onchange="this.form.submit()">
                <label for="file-<?= htmlspecialchars($doc['id']) ?>" class="cursor-pointer bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Upload</label>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Requirements — enrollero',
    'sectionLabel' => 'student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>