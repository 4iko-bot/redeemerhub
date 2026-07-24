<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/stud_sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$uploadDir = __DIR__ . '/../uploads/scholarships/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// ===== INLINE UPLOAD / REMOVE HANDLING (per requirement slot) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $scholId = (int)($_POST['schol_id'] ?? 0);
    $reqId = (int)($_POST['requirement_id'] ?? 0);

    if (in_array($action, ['upload_requirement', 'remove_requirement'], true)) {
        // Confirm the scholarship exists and is active
        $scholStmt = $pdo->prepare('SELECT schol_id FROM scholarships WHERE schol_id = ? AND schol_status = ? LIMIT 1');
        $scholStmt->execute([$scholId, 'active']);
        if (!$scholStmt->fetch()) {
            header('Location: scholarship.php?error=invalid_scholarship');
            exit;
        }

        // Confirm the requirement actually belongs to this scholarship.
        // This is the real cap: a requirement_id for a different scholarship,
        // or one that doesn't exist, is rejected outright.
        $reqStmt = $pdo->prepare('SELECT screq_id FROM scholar_requirements WHERE screq_id = ? AND screq_schol_id = ? LIMIT 1');
        $reqStmt->execute([$reqId, $scholId]);
        if (!$reqStmt->fetch()) {
            header("Location: scholarship.php?error=invalid_requirement&modal=$scholId");
            exit;
        }

        if ($action === 'upload_requirement') {
            if (!isset($_FILES['req_file']) || $_FILES['req_file']['error'] !== UPLOAD_ERR_OK) {
                header("Location: scholarship.php?error=upload_failed&modal=$scholId");
                exit;
            }

            $file = $_FILES['req_file'];

            // 5MB max
            if ($file['size'] > 5 * 1024 * 1024) {
                header("Location: scholarship.php?error=too_large&modal=$scholId");
                exit;
            }

            // Only allow pdf/jpg/jpeg/png
            $allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                header("Location: scholarship.php?error=bad_type&modal=$scholId");
                exit;
            }

            // Get or create the application row for (user, scholarship)
            $appStmt = $pdo->prepare('SELECT scholapp_id FROM scholarship_applications WHERE scholapp_user_id = ? AND scholapp_schol_id = ? LIMIT 1');
            $appStmt->execute([$loggedInUserId, $scholId]);
            $appRow = $appStmt->fetch();

            if ($appRow) {
                $applicationId = $appRow['scholapp_id'];
            } else {
                $insertApp = $pdo->prepare('INSERT INTO scholarship_applications (scholapp_user_id, scholapp_schol_id, scholapp_status, scholapp_applied_at) VALUES (?, ?, ?, NOW())');
                $insertApp->execute([$loggedInUserId, $scholId, 'pending']);
                $applicationId = $pdo->lastInsertId();
            }

            // Build a safe, unique filename: userId-scholId-reqId-timestamp.ext
            $safeName = $loggedInUserId . '-' . $scholId . '-' . $reqId . '-' . time() . '.' . $ext;
            $destPath = $uploadDir . $safeName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                header("Location: scholarship.php?error=upload_failed&modal=$scholId");
                exit;
            }

            $relativePath = '../uploads/scholarships/' . $safeName;

            // Upsert: one row per (application, requirement). Replacing a
            // file deletes the old one from disk first.
            $existingFile = $pdo->prepare('SELECT scholappfile_id, scholappfile_path FROM scholarship_app_files WHERE scholappfile_app_id = ? AND scholappfile_req_id = ? LIMIT 1');
            $existingFile->execute([$applicationId, $reqId]);
            $existingFileRow = $existingFile->fetch();

            if ($existingFileRow) {
                if (!empty($existingFileRow['scholappfile_path'])) {
                    $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingFileRow['scholappfile_path']), '/');
                    if (is_file($oldFilePath)) {
                        @unlink($oldFilePath);
                    }
                }
                $updateFile = $pdo->prepare('UPDATE scholarship_app_files SET scholappfile_path = ?, scholappfile_uploaded_at = NOW() WHERE scholappfile_id = ?');
                $updateFile->execute([$relativePath, $existingFileRow['scholappfile_id']]);
            } else {
                $insertFile = $pdo->prepare('INSERT INTO scholarship_app_files (scholappfile_app_id, scholappfile_req_id, scholappfile_path, scholappfile_uploaded_at) VALUES (?, ?, ?, NOW())');
                $insertFile->execute([$applicationId, $reqId, $relativePath]);
            }

            header("Location: scholarship.php?uploaded=1&modal=$scholId");
            exit;
        }

        if ($action === 'remove_requirement') {
            $appStmt = $pdo->prepare('SELECT scholapp_id FROM scholarship_applications WHERE scholapp_user_id = ? AND scholapp_schol_id = ? LIMIT 1');
            $appStmt->execute([$loggedInUserId, $scholId]);
            $appRow = $appStmt->fetch();

            if ($appRow) {
                $applicationId = $appRow['scholapp_id'];

                $existingFile = $pdo->prepare('SELECT scholappfile_id, scholappfile_path FROM scholarship_app_files WHERE scholappfile_app_id = ? AND scholappfile_req_id = ? LIMIT 1');
                $existingFile->execute([$applicationId, $reqId]);
                $existingFileRow = $existingFile->fetch();

                if ($existingFileRow) {
                    if (!empty($existingFileRow['scholappfile_path'])) {
                        $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingFileRow['scholappfile_path']), '/');
                        if (is_file($oldFilePath)) {
                            @unlink($oldFilePath);
                        }
                    }
                    $deleteFile = $pdo->prepare('DELETE FROM scholarship_app_files WHERE scholappfile_id = ?');
                    $deleteFile->execute([$existingFileRow['scholappfile_id']]);
                }

                // If no files remain on this application, drop the
                // application row too so the scholarship reverts to
                // "not applied" rather than lingering as an empty shell.
                $remaining = $pdo->prepare('SELECT COUNT(*) AS cnt FROM scholarship_app_files WHERE scholappfile_app_id = ?');
                $remaining->execute([$applicationId]);
                if ((int)$remaining->fetch()['cnt'] === 0) {
                    $deleteApp = $pdo->prepare('DELETE FROM scholarship_applications WHERE scholapp_id = ?');
                    $deleteApp->execute([$applicationId]);
                }
            }

            header("Location: scholarship.php?removed=1&modal=$scholId");
            exit;
        }
    }

    header('Location: scholarship.php');
    exit;
}

// ===== LOAD ACTIVE SCHOLARSHIPS + THEIR REQUIREMENTS =====
$scholStmt = $pdo->query("SELECT schol_id, schol_slug, schol_title, schol_tags, schol_deadline FROM scholarships WHERE schol_status = 'active' ORDER BY schol_id");
$scholarships = $scholStmt->fetchAll();

$reqStmt = $pdo->query('SELECT screq_id, screq_schol_id, screq_label, screq_order FROM scholar_requirements ORDER BY screq_schol_id, screq_order');
$requirementsBySchol = [];
foreach ($reqStmt->fetchAll() as $row) {
    $requirementsBySchol[(int)$row['screq_schol_id']][] = $row;
}

foreach ($scholarships as &$s) {
    $s['schol_id'] = (int)$s['schol_id'];
    $s['tags'] = $s['schol_tags'] ? explode(',', $s['schol_tags']) : [];
    $s['requirements'] = $requirementsBySchol[$s['schol_id']] ?? [];
}
unset($s);

$scholarshipsById = [];
foreach ($scholarships as $s) {
    $scholarshipsById[$s['schol_id']] = $s;
}

// ===== THIS USER'S APPLICATIONS + UPLOADED FILES =====
$appStmt = $pdo->prepare('SELECT scholapp_id, scholapp_schol_id, scholapp_status, scholapp_applied_at FROM scholarship_applications WHERE scholapp_user_id = ?');
$appStmt->execute([$loggedInUserId]);
$applicationsBySchol = [];
foreach ($appStmt->fetchAll() as $row) {
    $applicationsBySchol[(int)$row['scholapp_schol_id']] = $row;
}

$fileStmt = $pdo->prepare('
    SELECT f.scholappfile_app_id, f.scholappfile_req_id, f.scholappfile_path, f.scholappfile_uploaded_at
    FROM scholarship_app_files f
    INNER JOIN scholarship_applications a ON a.scholapp_id = f.scholappfile_app_id
    WHERE a.scholapp_user_id = ?
');
$fileStmt->execute([$loggedInUserId]);
$filesByApp = [];
foreach ($fileStmt->fetchAll() as $row) {
    $filesByApp[(int)$row['scholappfile_app_id']][(int)$row['scholappfile_req_id']] = $row;
}

// Build an "applied" summary per scholarship
$appliedMap = [];
foreach ($scholarships as $s) {
    $appRow = $applicationsBySchol[$s['schol_id']] ?? null;
    if (!$appRow) {
        continue;
    }

    $uploadedReqs = $filesByApp[(int)$appRow['scholapp_id']] ?? [];
    $uploadedCount = count($uploadedReqs);
    $totalCount = count($s['requirements']);
    $isComplete = $uploadedCount >= $totalCount && $totalCount > 0;

    $appliedMap[$s['schol_id']] = [
        'applicationId' => (int)$appRow['scholapp_id'],
        'dbStatus' => $appRow['scholapp_status'],
        'isComplete' => $isComplete,
        'applied' => $appRow['scholapp_applied_at'] ? date('F j, Y', strtotime($appRow['scholapp_applied_at'])) : '',
        'uploadedCount' => $uploadedCount,
        'totalCount' => $totalCount,
    ];
}

// Which scholarship's modal should be open
$modalScholId = isset($_GET['modal']) ? (int)$_GET['modal'] : null;
$modalScholarship = ($modalScholId && isset($scholarshipsById[$modalScholId])) ? $scholarshipsById[$modalScholId] : null;
$modalApplicationId = $modalScholarship ? ($appliedMap[$modalScholarship['schol_id']]['applicationId'] ?? null) : null;
$modalUploadedReqs = $modalApplicationId ? ($filesByApp[$modalApplicationId] ?? []) : [];

// Sort scholarships: applied (or in-progress) ones first
usort($scholarships, function ($a, $b) use ($appliedMap) {
    $aApplied = isset($appliedMap[$a['schol_id']]) ? 0 : 1;
    $bApplied = isset($appliedMap[$b['schol_id']]) ? 0 : 1;
    return $aApplied - $bApplied;
});

function getScholarshipStatusBadgeClasses(array $applied): string {
    if (!$applied['isComplete']) {
        return 'bg-blue-50 text-primary';
    }
    return match ($applied['dbStatus']) {
        'approved' => 'bg-status-green-bg text-status-green-text',
        'rejected' => 'bg-status-red-bg text-status-red-text',
        default => 'bg-status-amber-bg text-status-amber-text',
    };
}

function getScholarshipStatusLabel(array $applied): string {
    if (!$applied['isComplete']) {
        return 'IN PROGRESS';
    }
    return strtoupper($applied['dbStatus']);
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
          'invalid_scholarship' => 'That scholarship is not recognized.',
          'invalid_requirement' => 'That requirement is not valid for this scholarship.',
          'upload_failed' => 'Upload failed. Please try again.',
          'too_large' => 'File is too large. Maximum size is 5MB.',
          'bad_type' => 'Invalid file type. Only PDF, JPG, and PNG are accepted.',
        ];
        echo htmlspecialchars($errorMessages[$_GET['error']] ?? 'Something went wrong. Please try again.');
      ?>
    </div>
  <?php endif; ?>

  <!-- ===== SCHOLARSHIPS CARD ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">Scholarship Programs</h1>
    <p class="text-gray-500 text-sm md:text-base mb-6">Apply for scholarships and view your application status.</p>

    <h2 class="text-lg font-bold text-gray-900 mb-5">Available Scholarships</h2>

    <div class="space-y-4">
      <?php foreach ($scholarships as $s): ?>
        <?php
        $applied = $appliedMap[$s['schol_id']] ?? null;
        $borderClass = $applied ? 'border-primary/30' : 'border-gray-200';
        ?>
        <div class="rounded-xl p-5 flex items-start justify-between gap-4 flex-wrap border bg-white <?= $borderClass ?>">
          <div class="flex items-start gap-4 min-w-0">
            <!-- Scholarship Icon -->
            <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center shrink-0">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary">
                <circle cx="12" cy="8" r="6" stroke-linecap="round" stroke-linejoin="round"></circle>
                <path d="m9 13.5-1.5 7L12 18l4.5 2.5-1.5-7" stroke-linecap="round" stroke-linejoin="round"></path>
                <path d="M9.5 8.5 11 10l3.5-3.5" stroke-linecap="round" stroke-linejoin="round"></path>
              </svg>
            </div>

            <div class="min-w-0">
              <p class="font-semibold text-gray-900"><?= htmlspecialchars($s['schol_title']) ?></p>

              <div class="flex flex-wrap gap-2 mt-1.5 mb-2">
                <?php foreach ($s['tags'] as $tag): ?>
                  <span class="text-xs font-medium px-2 py-0.5 rounded-md bg-gray-100 text-gray-600">
                    <?= htmlspecialchars(trim($tag)) ?>
                  </span>
                <?php endforeach; ?>
              </div>

              <?php if ($applied): ?>
                <p class="text-xs text-gray-500">
                  <span class="font-medium">Documents:</span>
                  <?= (int)$applied['uploadedCount'] ?> of <?= (int)$applied['totalCount'] ?> uploaded
                  <?php if ($applied['applied']): ?>
                    · <span class="font-medium">Started:</span> <?= htmlspecialchars($applied['applied']) ?>
                  <?php endif; ?>
                </p>
              <?php else: ?>
                <p class="text-xs text-gray-500">
                  <span class="font-medium text-gray-700">Requirements:</span>
                  <?= htmlspecialchars(implode(' · ', array_column($s['requirements'], 'screq_label'))) ?>
                </p>
                <?php if ($s['schol_deadline']): ?>
                  <p class="text-xs font-medium text-status-amber-text mt-0.5">
                    Application deadline: <?= htmlspecialchars($s['schol_deadline']) ?>
                  </p>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($applied): ?>
            <div class="flex items-center gap-2 shrink-0">
              <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= getScholarshipStatusBadgeClasses($applied) ?>">
                <?= htmlspecialchars(getScholarshipStatusLabel($applied)) ?>
              </span>
              <a href="?modal=<?= $s['schol_id'] ?>" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">
                <?= !$applied['isComplete'] ? 'Continue' : 'View / Manage' ?>
              </a>
            </div>
          <?php else: ?>
            <a href="?modal=<?= $s['schol_id'] ?>" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
              Apply now
            </a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- ===== APPLY / MANAGE MODAL ===== -->
<?php if ($modalScholarship): ?>
<div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
  <div class="bg-white rounded-xl w-full max-w-md p-6">
    <div class="flex items-start justify-between mb-1">
      <h3 class="text-lg font-bold text-gray-900">Apply for <?= htmlspecialchars($modalScholarship['schol_title']) ?></h3>
      <a href="scholarship.php" class="text-gray-400 hover:text-gray-600 text-xl leading-none" aria-label="Close">×</a>
    </div>
    <p class="text-sm text-gray-500 mb-4">
      Upload one file for each requirement below. Accepted formats: PDF, JPG, PNG (max 5MB each).
    </p>

    <?php if ($modalScholarship['schol_deadline']): ?>
      <p class="text-xs font-medium text-status-amber-text mb-4">
        Application deadline: <?= htmlspecialchars($modalScholarship['schol_deadline']) ?>
      </p>
    <?php endif; ?>

    <div class="space-y-3 mb-5">
      <?php foreach ($modalScholarship['requirements'] as $req): ?>
        <?php
          $reqId = (int)$req['screq_id'];
          $reqRow = $modalUploadedReqs[$reqId] ?? null;
          $isUploaded = $reqRow !== null;
          $slotInputId = 'req-file-' . $modalScholarship['schol_id'] . '-' . $reqId;
        ?>
        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
          <div class="flex items-center justify-between gap-3 flex-wrap">
            <div class="min-w-0">
              <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($req['screq_label']) ?></p>
              <?php if ($isUploaded): ?>
                <p class="text-xs text-gray-500 truncate"><?= htmlspecialchars(basename($reqRow['scholappfile_path'])) ?></p>
              <?php endif; ?>
            </div>

            <span class="text-xs font-semibold px-2 py-1 rounded-md shrink-0 <?= $isUploaded ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?>">
              <?= $isUploaded ? 'UPLOADED' : 'REQUIRED' ?>
            </span>
          </div>

          <div class="flex items-center gap-3 mt-3">
            <?php if ($isUploaded): ?>
              <a href="<?= htmlspecialchars($reqRow['scholappfile_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">View</a>
              <form method="post" action="scholarship.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="action" value="upload_requirement">
                <input type="hidden" name="schol_id" value="<?= $modalScholarship['schol_id'] ?>">
                <input type="hidden" name="requirement_id" value="<?= $reqId ?>">
                <input type="file" name="req_file" id="<?= $slotInputId ?>" accept=".pdf,.jpg,.jpeg,.png" class="hidden" onchange="this.form.submit()">
                <label for="<?= $slotInputId ?>" class="cursor-pointer border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Replace</label>
              </form>
              <form method="post" action="scholarship.php" class="inline-flex">
                <input type="hidden" name="action" value="remove_requirement">
                <input type="hidden" name="schol_id" value="<?= $modalScholarship['schol_id'] ?>">
                <input type="hidden" name="requirement_id" value="<?= $reqId ?>">
                <button type="submit" class="text-status-red-text hover:bg-status-red-bg font-medium text-xs px-2.5 py-1.5 rounded-lg transition-colors">Remove</button>
              </form>
            <?php else: ?>
              <form method="post" action="scholarship.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="action" value="upload_requirement">
                <input type="hidden" name="schol_id" value="<?= $modalScholarship['schol_id'] ?>">
                <input type="hidden" name="requirement_id" value="<?= $reqId ?>">
                <input type="file" name="req_file" id="<?= $slotInputId ?>" accept=".pdf,.jpg,.jpeg,.png" class="hidden" onchange="this.form.submit()">
                <label for="<?= $slotInputId ?>" class="cursor-pointer bg-forest hover:bg-forest-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Upload</label>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <a href="scholarship.php" class="block w-full text-center border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-2.5 rounded-lg transition-colors">
      Done
    </a>
  </div>
</div>
<?php endif; ?>

<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Scholarships — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>