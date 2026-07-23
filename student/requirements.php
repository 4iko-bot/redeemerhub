<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/navbar_side.php';

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];

$docs = [
  [
    'id' => 'birth-cert',
    'title' => 'Birth Certificate (PSA)',
    'description' => 'Original PSA-issued birth certificate',
    'status' => 'required',
  ],
  [
    'id' => 'report-card',
    'title' => 'Report Card (Form 138)',
    'description' => 'Latest report card from previous school',
    'status' => 'required',
  ],
  [
    'id' => 'good-moral',
    'title' => 'Certificate of Good Moral',
    'description' => 'Issued by previous school',
    'status' => 'required',
  ],
  [
    'id' => 'esc-form',
    'title' => 'ESC Form',
    'description' => 'Educational Service Contracting application',
    'status' => 'required',
  ],
  [
    'id' => 'form-137',
    'title' => 'Form 137/SF 10',
    'description' => 'Academic Record from previous school',
    'status' => 'uploaded',
    'fileName' => 'form-137.pdf',
  ],
  [
    'id' => 'waiver',
    'title' => 'Waiver Request of Document',
    'description' => 'Request letter to waive required documents',
    'status' => 'optional',
  ],
];

$currentStep = 0;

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
  <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 flex items-start gap-3">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5">
      <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke-linecap="round" stroke-linejoin="round" />
    </svg>
    <p class="text-sm text-amber-800">
      <span class="font-semibold">Please finish your Registration Form first.</span>
      Document uploads will be reviewed once your registration information is complete and saved.
    </p>
  </div>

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
              <button type="button" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">View</button>
              <button type="button" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Replace</button>
              <button type="button" class="text-status-red-text hover:bg-status-red-bg font-medium text-sm px-3 py-2 rounded-lg transition-colors">Remove</button>
            <?php else: ?>
              <button type="button" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Upload</button>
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
