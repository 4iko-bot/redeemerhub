<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/stud_sidebar.php';

// Document resources data
$resources = [
  [
    'id' => 'handbook',
    'title' => 'Student Handbook',
    'description' => 'Official guidelines covering academic rules and regulation for the current academic year.',
    'uploadedDate' => 'March 20, 2027',
    'uploadedBy' => 'Principal',
  ],
  [
    'id' => 'lab-guidelines',
    'title' => 'Computer Laboratory Guidelines',
    'description' => 'Official guidelines covering policies in using the computer laboratory.',
    'uploadedDate' => 'March 20, 2027',
    'uploadedBy' => 'ICT Head',
  ],
];

// Handle search
$query = $_GET['search'] ?? '';
$filtered = array_filter($resources, function($r) use ($query) {
  if (!$query) return true;
  $q = strtolower($query);
  return strpos(strtolower($r['title']), $q) !== false || 
         strpos(strtolower($r['description']), $q) !== false;
});

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
    <div class="flex items-start justify-between gap-4 flex-wrap mb-6">
      <div>
        <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">Student Resources</h1>
        <p class="text-gray-500 text-sm md:text-base">Access the handbook and guides for the current academic year.</p>
      </div>

      <!-- Search -->
      <div class="relative w-full sm:w-64">
        <form method="GET" class="relative">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2">
            <circle cx="11" cy="11" r="7" stroke-linecap="round" stroke-linejoin="round"></circle>
            <path d="m21 21-4.3-4.3" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          <input type="text" name="search" value="<?= htmlspecialchars($query) ?>" placeholder="Search resources..." class="w-full border border-gray-300 rounded-lg pl-9 pr-4 py-2.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        </form>
      </div>
    </div>

    <!-- Resources List -->
    <?php if (count($filtered) === 0): ?>
      <div class="border border-gray-200 rounded-xl p-8 text-center">
        <p class="text-sm text-gray-500">
          No resources match "<?= htmlspecialchars($query) ?>".
        </p>
      </div>
    <?php else: ?>
      <div class="space-y-4">
        <?php foreach ($filtered as $resource): ?>
          <div class="border border-gray-200 rounded-xl p-6 flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-4 min-w-0">
              <!-- Document Icon -->
              <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary">
                  <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" stroke-linecap="round" stroke-linejoin="round"></path>
                  <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
              </div>
              <div class="min-w-0">
                <p class="font-semibold text-gray-900"><?= htmlspecialchars($resource['title']) ?></p>
                <p class="text-xs text-gray-400 mt-0.5">
                  Uploaded on <?= htmlspecialchars($resource['uploadedDate']) ?> · By <?= htmlspecialchars($resource['uploadedBy']) ?>
                </p>
                <p class="text-sm text-gray-600 mt-1">
                  <?= htmlspecialchars($resource['description']) ?>
                </p>
              </div>
            </div>
            <button type="button" onclick="alert('Document: <?= addslashes(htmlspecialchars($resource['title'])) ?> will open once documents are connected to storage.')" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
              View
            </button>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Student Resources — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);