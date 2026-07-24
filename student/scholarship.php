<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/navbar_side.php';
require_once __DIR__ . '/../includes/db.php';

// ===== SCHOLARSHIP DEFINITIONS =====
$scholarships = [
  [
    'id' => 'trustees',
    'title' => 'Board of Trustees (Discount)',
    'tags' => ['Merit-based', '₱11,000 grant'],
    'requirements' => ['Letter of Intent', 'Certificate of Good Moral Character'],
    'deadline' => null,
  ],
  [
    'id' => 'alumni',
    'title' => 'HRSK Alumni (Discount)',
    'tags' => ['Alumni Parents', '25% off'],
    'requirements' => ['Letter of Intent', 'ID of Alumni Parents'],
    'deadline' => 'May 15, 2027',
  ],
  [
    'id' => 'academic',
    'title' => 'Academic Awardee',
    'tags' => ['Grades Focused', '25% off'],
    'requirements' => ['Letter of Intent', 'Report Card of previous year'],
    'deadline' => 'May 15, 2027',
  ],
  [
    'id' => 'sibling',
    'title' => 'Sibling Discount',
    'tags' => ['HRSK Siblings', '10% off per Sibling'],
    'requirements' => ['Letter of Intent', 'Birth Certificates of you and your siblings'],
    'deadline' => 'May 15, 2027',
  ],
  [
    'id' => 'esc',
    'title' => 'Education Service Contracting (ESC) Voucher',
    'tags' => ['Government Funded', '₱11,000 grant'],
    'requirements' => ['ESC Application Form', 'Certificate of Eligibility'],
    'deadline' => 'May 15, 2027',
  ],
];

$scholarshipsById = [];
foreach ($scholarships as $s) {
    $scholarshipsById[$s['id']] = $s;
}

// ===== UPLOAD STORAGE =====
// Same pattern as requirements.php: files are saved to disk and tracked in a
// DB table, one row per (user, scholarship, requirement). This replaces the
// old session + $_FILES['tmp_name'] approach, which never actually persisted
// anything past the request (PHP deletes tmp_name once the script ends).
//
// Expected table (create if it doesn't exist yet):
//
// CREATE TABLE scholarship_documents (
//   sdoc_id INT AUTO_INCREMENT PRIMARY KEY,
//   sdoc_user_id INT NOT NULL,
//   sdoc_scholarship_id VARCHAR(50) NOT NULL,
//   sdoc_requirement_index INT NOT NULL,
//   sdoc_requirement_label VARCHAR(255) NOT NULL,
//   sdoc_status VARCHAR(20) NOT NULL DEFAULT 'uploaded',
//   sdoc_file_path VARCHAR(255) NOT NULL,
//   sdoc_uploaded_at DATETIME NOT NULL,
//   UNIQUE KEY uniq_user_schol_req (sdoc_user_id, sdoc_scholarship_id, sdoc_requirement_index)
// );

$uploadDir = __DIR__ . '/../uploads/scholarships/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// ===== INLINE UPLOAD / REMOVE HANDLING (per requirement slot) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $scholarshipId = $_POST['scholarship_id'] ?? '';

    if (in_array($action, ['upload_requirement', 'remove_requirement'], true)) {
        if (!isset($scholarshipsById[$scholarshipId])) {
            header('Location: scholarships.php?error=invalid_scholarship');
            exit;
        }

        $requirements = $scholarshipsById[$scholarshipId]['requirements'];
        $reqIndex = (int)($_POST['requirement_index'] ?? -1);

        // Hard cap: a requirement index outside the scholarship's own
        // requirement list is rejected outright. This is what keeps the
        // number of uploads per scholarship pinned to its requirement count
        // — there is simply no valid slot beyond count($requirements) - 1.
        if ($reqIndex < 0 || $reqIndex >= count($requirements)) {
            header("Location: scholarships.php?error=invalid_requirement&modal=$scholarshipId");
            exit;
        }

        $requirementLabel = $requirements[$reqIndex];

        if ($action === 'upload_requirement') {
            if (!isset($_FILES['req_file']) || $_FILES['req_file']['error'] !== UPLOAD_ERR_OK) {
                header("Location: scholarships.php?error=upload_failed&modal=$scholarshipId");
                exit;
            }

            $file = $_FILES['req_file'];

            // 5MB max
            if ($file['size'] > 5 * 1024 * 1024) {
                header("Location: scholarships.php?error=too_large&modal=$scholarshipId");
                exit;
            }

            // Only allow pdf/jpg/jpeg/png
            $allowedExt = ['pdf', 'jpg', 'jpeg', 'png'];
            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedExt, true)) {
                header("Location: scholarships.php?error=bad_type&modal=$scholarshipId");
                exit;
            }

            // Build a safe, unique filename: userId-scholarshipId-reqIndex-timestamp.ext
            $safeName = $loggedInUserId . '-' . $scholarshipId . '-' . $reqIndex . '-' . time() . '.' . $ext;
            $destPath = $uploadDir . $safeName;

            if (!move_uploaded_file($file['tmp_name'], $destPath)) {
                header("Location: scholarships.php?error=upload_failed&modal=$scholarshipId");
                exit;
            }

            $relativePath = '../uploads/scholarships/' . $safeName;

            // Upsert: one row per (user, scholarship, requirement). Replacing
            // a file deletes the old one from disk first.
            $existing = $pdo->prepare('SELECT sdoc_id, sdoc_file_path FROM scholarship_documents WHERE sdoc_user_id = ? AND sdoc_scholarship_id = ? AND sdoc_requirement_index = ? LIMIT 1');
            $existing->execute([$loggedInUserId, $scholarshipId, $reqIndex]);
            $existingRow = $existing->fetch();

            if ($existingRow) {
                if (!empty($existingRow['sdoc_file_path'])) {
                    $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingRow['sdoc_file_path']), '/');
                    if (is_file($oldFilePath)) {
                        @unlink($oldFilePath);
                    }
                }
                $update = $pdo->prepare('UPDATE scholarship_documents SET sdoc_status = ?, sdoc_file_path = ?, sdoc_requirement_label = ?, sdoc_uploaded_at = NOW() WHERE sdoc_id = ?');
                $update->execute(['uploaded', $relativePath, $requirementLabel, $existingRow['sdoc_id']]);
            } else {
                $insert = $pdo->prepare('INSERT INTO scholarship_documents (sdoc_user_id, sdoc_scholarship_id, sdoc_requirement_index, sdoc_requirement_label, sdoc_status, sdoc_file_path, sdoc_uploaded_at) VALUES (?, ?, ?, ?, ?, ?, NOW())');
                $insert->execute([$loggedInUserId, $scholarshipId, $reqIndex, $requirementLabel, 'uploaded', $relativePath]);
            }

            header("Location: scholarships.php?uploaded=1&modal=$scholarshipId");
            exit;
        }

        if ($action === 'remove_requirement') {
            $existing = $pdo->prepare('SELECT sdoc_id, sdoc_file_path FROM scholarship_documents WHERE sdoc_user_id = ? AND sdoc_scholarship_id = ? AND sdoc_requirement_index = ? LIMIT 1');
            $existing->execute([$loggedInUserId, $scholarshipId, $reqIndex]);
            $existingRow = $existing->fetch();

            if ($existingRow) {
                if (!empty($existingRow['sdoc_file_path'])) {
                    $oldFilePath = __DIR__ . '/../' . ltrim(str_replace('../', '', $existingRow['sdoc_file_path']), '/');
                    if (is_file($oldFilePath)) {
                        @unlink($oldFilePath);
                    }
                }
                $delete = $pdo->prepare('DELETE FROM scholarship_documents WHERE sdoc_id = ?');
                $delete->execute([$existingRow['sdoc_id']]);
            }

            header("Location: scholarships.php?removed=1&modal=$scholarshipId");
            exit;
        }
    }

    header('Location: scholarships.php');
    exit;
}

// ===== PULL THIS USER'S UPLOADED REQUIREMENT DOCS =====
$docsStmt = $pdo->prepare('SELECT sdoc_scholarship_id, sdoc_requirement_index, sdoc_status, sdoc_file_path, sdoc_uploaded_at FROM scholarship_documents WHERE sdoc_user_id = ?');
$docsStmt->execute([$loggedInUserId]);

// [scholarshipId][requirementIndex] => row
$uploadedByScholarship = [];
foreach ($docsStmt->fetchAll() as $row) {
    $uploadedByScholarship[$row['sdoc_scholarship_id']][(int)$row['sdoc_requirement_index']] = $row;
}

// Build an "applied" summary per scholarship: how many of its requirement
// slots are filled (never more than count($requirements), since that's the
// only range of indexes the upload handler above will accept).
$appliedMap = [];
foreach ($scholarships as $s) {
    $uploadedReqs = $uploadedByScholarship[$s['id']] ?? [];
    $uploadedCount = count($uploadedReqs);

    if ($uploadedCount > 0) {
        $totalCount = count($s['requirements']);
        $isComplete = $uploadedCount >= $totalCount;

        $earliestTs = null;
        foreach ($uploadedReqs as $r) {
            $ts = strtotime($r['sdoc_uploaded_at']);
            if ($earliestTs === null || $ts < $earliestTs) {
                $earliestTs = $ts;
            }
        }

        $appliedMap[$s['id']] = [
            'status' => $isComplete ? 'pending' : 'incomplete',
            'applied' => $earliestTs ? date('F j, Y', $earliestTs) : '',
            'uploadedCount' => $uploadedCount,
            'totalCount' => $totalCount,
        ];
    }
}

// Which scholarship's modal should be open (set after redirects, or when the
// user clicks "Apply now" / "View / Manage")
$modalScholarshipId = $_GET['modal'] ?? null;
$modalScholarship = ($modalScholarshipId && isset($scholarshipsById[$modalScholarshipId]))
    ? $scholarshipsById[$modalScholarshipId]
    : null;
$modalUploadedReqs = $modalScholarship ? ($uploadedByScholarship[$modalScholarship['id']] ?? []) : [];

// Sort scholarships: applied (or in-progress) ones first
usort($scholarships, function ($a, $b) use ($appliedMap) {
    $aApplied = isset($appliedMap[$a['id']]) ? 0 : 1;
    $bApplied = isset($appliedMap[$b['id']]) ? 0 : 1;
    return $aApplied - $bApplied;
});

function getScholarshipStatusBadgeClasses(string $status): string {
    return match ($status) {
        'pending' => 'bg-status-amber-bg text-status-amber-text',
        'incomplete' => 'bg-blue-50 text-primary',
        default => 'bg-status-red-bg text-status-red-text',
    };
}

function getScholarshipStatusLabel(string $status): string {
    return match ($status) {
        'pending' => 'PENDING',
        'incomplete' => 'IN PROGRESS',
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
          'invalid_scholarship' => 'That scholarship is not recognized.',
          'invalid_requirement' => 'That requirement slot is not valid for this scholarship.',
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
        $applied = $appliedMap[$s['id']] ?? null;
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
              <p class="font-semibold text-gray-900"><?= htmlspecialchars($s['title']) ?></p>

              <div class="flex flex-wrap gap-2 mt-1.5 mb-2">
                <?php foreach ($s['tags'] as $tag): ?>
                  <span class="text-xs font-medium px-2 py-0.5 rounded-md bg-gray-100 text-gray-600">
                    <?= htmlspecialchars($tag) ?>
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
                  <?= htmlspecialchars(implode(' · ', $s['requirements'])) ?>
                </p>
                <?php if ($s['deadline']): ?>
                  <p class="text-xs font-medium text-status-amber-text mt-0.5">
                    Application deadline: <?= htmlspecialchars($s['deadline']) ?>
                  </p>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($applied): ?>
            <div class="flex items-center gap-2 shrink-0">
              <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= getScholarshipStatusBadgeClasses($applied['status']) ?>">
                <?= htmlspecialchars(getScholarshipStatusLabel($applied['status'])) ?>
              </span>
              <a href="?modal=<?= urlencode($s['id']) ?>" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">
                <?= $applied['status'] === 'incomplete' ? 'Continue' : 'View / Manage' ?>
              </a>
            </div>
          <?php else: ?>
            <a href="?modal=<?= urlencode($s['id']) ?>" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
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
      <h3 class="text-lg font-bold text-gray-900">Apply for <?= htmlspecialchars($modalScholarship['title']) ?></h3>
      <a href="scholarships.php" class="text-gray-400 hover:text-gray-600 text-xl leading-none" aria-label="Close">×</a>
    </div>
    <p class="text-sm text-gray-500 mb-4">
      Upload one file for each requirement below. Accepted formats: PDF, JPG, PNG (max 5MB each).
    </p>

    <?php if ($modalScholarship['deadline']): ?>
      <p class="text-xs font-medium text-status-amber-text mb-4">
        Application deadline: <?= htmlspecialchars($modalScholarship['deadline']) ?>
      </p>
    <?php endif; ?>

    <!-- One upload slot per requirement — this caps uploads for this
         scholarship at exactly count($modalScholarship['requirements']),
         since there is no slot beyond that index for the server to accept. -->
    <div class="space-y-3 mb-5">
      <?php foreach ($modalScholarship['requirements'] as $reqIndex => $reqLabel): ?>
        <?php
          $reqRow = $modalUploadedReqs[$reqIndex] ?? null;
          $isUploaded = $reqRow && $reqRow['sdoc_status'] === 'uploaded';
          $slotInputId = 'req-file-' . htmlspecialchars($modalScholarship['id']) . '-' . $reqIndex;
        ?>
        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
          <div class="flex items-center justify-between gap-3 flex-wrap">
            <div class="min-w-0">
              <p class="text-sm font-medium text-gray-800"><?= htmlspecialchars($reqLabel) ?></p>
              <?php if ($isUploaded): ?>
                <p class="text-xs text-gray-500 truncate"><?= htmlspecialchars(basename($reqRow['sdoc_file_path'])) ?></p>
              <?php endif; ?>
            </div>

            <span class="text-xs font-semibold px-2 py-1 rounded-md shrink-0 <?= $isUploaded ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?>">
              <?= $isUploaded ? 'UPLOADED' : 'REQUIRED' ?>
            </span>
          </div>

          <div class="flex items-center gap-3 mt-3">
            <?php if ($isUploaded): ?>
              <a href="<?= htmlspecialchars($reqRow['sdoc_file_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">View</a>
              <form method="post" action="scholarships.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="action" value="upload_requirement">
                <input type="hidden" name="scholarship_id" value="<?= htmlspecialchars($modalScholarship['id']) ?>">
                <input type="hidden" name="requirement_index" value="<?= $reqIndex ?>">
                <input type="file" name="req_file" id="<?= $slotInputId ?>" accept=".pdf,.jpg,.jpeg,.png" class="hidden" onchange="this.form.submit()">
                <label for="<?= $slotInputId ?>" class="cursor-pointer border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Replace</label>
              </form>
              <form method="post" action="scholarships.php" class="inline-flex">
                <input type="hidden" name="action" value="remove_requirement">
                <input type="hidden" name="scholarship_id" value="<?= htmlspecialchars($modalScholarship['id']) ?>">
                <input type="hidden" name="requirement_index" value="<?= $reqIndex ?>">
                <button type="submit" class="text-status-red-text hover:bg-status-red-bg font-medium text-xs px-2.5 py-1.5 rounded-lg transition-colors">Remove</button>
              </form>
            <?php else: ?>
              <form method="post" action="scholarships.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="action" value="upload_requirement">
                <input type="hidden" name="scholarship_id" value="<?= htmlspecialchars($modalScholarship['id']) ?>">
                <input type="hidden" name="requirement_index" value="<?= $reqIndex ?>">
                <input type="file" name="req_file" id="<?= $slotInputId ?>" accept=".pdf,.jpg,.jpeg,.png" class="hidden" onchange="this.form.submit()">
                <label for="<?= $slotInputId ?>" class="cursor-pointer bg-forest hover:bg-forest-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Upload</label>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <a href="scholarships.php" class="block w-full text-center border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-2.5 rounded-lg transition-colors">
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