<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/navbar_side.php';
require_once __DIR__ . '/../includes/db.php';

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];

$docConfig = require __DIR__ . '/../includes/document_types.php';

// ===== SAME STEP LOGIC AS enrollment.php =====
$existingStmt = $pdo->prepare('SELECT enrec_status FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
$existingStmt->execute([$loggedInUserId]);
$statusRow = $existingStmt->fetch();
$registrationComplete = $statusRow && $statusRow['enrec_status'] === 'submitted';
$currentStep = $registrationComplete ? 1 : 0;

// ===== PULL THIS USER'S UPLOADED DOCS AND MERGE INTO CONFIG =====
$docStmt = $pdo->prepare('SELECT doc_type, doc_status, doc_file_path FROM documents WHERE doc_user_id = ?');
$docStmt->execute([$loggedInUserId]);
$uploadedByType = [];
foreach ($docStmt->fetchAll() as $row) {
    $uploadedByType[$row['doc_type']] = $row;
}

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
        <div class="bg-gray-50 border border-gray-200 rounded-xl p-5 flex items-center justify-between gap-4 flex-wrap">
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
              <form method="post" action="upload_document.php" enctype="multipart/form-data" class="inline-flex">
                <input type="hidden" name="doc_type" value="<?= htmlspecialchars($doc['id']) ?>">
                <input type="file" name="doc_file" id="file-<?= htmlspecialchars($doc['id']) ?>" class="hidden" onchange="this.form.submit()">
                <label for="file-<?= htmlspecialchars($doc['id']) ?>" class="cursor-pointer border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Replace</label>
              </form>
              <form method="post" action="remove_document.php" class="inline-flex">
                <input type="hidden" name="doc_type" value="<?= htmlspecialchars($doc['id']) ?>">
                <button type="submit" class="text-status-red-text hover:bg-status-red-bg font-medium text-sm px-3 py-2 rounded-lg transition-colors">Remove</button>
              </form>
            <?php else: ?>
              <form method="post" action="upload_document.php" enctype="multipart/form-data" class="inline-flex">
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

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Requirements — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>