<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/stud_sidebar.php';

// Student profile data
$studentProfileData = [
  'name' => 'Juan Dela Cruz',
  'accountType' => 'Student',
  'accountId' => 'HRSK-02094',
  'sections' => [
    [
      'title' => 'Personal Information',
      'icon' => 'personal',
      'fields' => [
        ['label' => 'Id Number', 'value' => 'HRSK-02094'],
        ['label' => 'Last Name', 'value' => 'Dela Cruz'],
        ['label' => 'First Name', 'value' => 'Juan'],
        ['label' => 'Middle Name', 'value' => ''],
        ['label' => 'Birth Date', 'value' => 'September 19, 2010'],
        ['label' => 'Sex', 'value' => 'Male'],
        ['label' => 'Address', 'value' => 'Franville V Subd., Camarin, Caloocan'],
        ['label' => 'Incoming Grade Level', 'value' => 'Grade 11'],
        ['label' => 'LRN', 'value' => '136638150498'],
        ['label' => 'Extension Name', 'value' => ''],
        ['label' => 'Age', 'value' => '16'],
        ['label' => 'Religion', 'value' => 'Roman Catholic'],
        ['label' => 'Strand', 'value' => 'Technical Professional Track'],
      ],
    ],
    [
      'title' => 'Educational Background',
      'icon' => 'education',
      'fields' => [
        ['label' => 'Last School Attended', 'value' => 'High School'],
        ['label' => 'Address of School', 'value' => 'High School Caloocan City'],
        ['label' => 'General Average', 'value' => '89'],
        ['label' => 'Reasons for Leaving', 'value' => 'N/A'],
      ],
    ],
    [
      'title' => 'Family Background',
      'icon' => 'family',
      'fields' => [
        ['label' => 'Father\'s Name', 'value' => 'Warren Dela Cruz'],
        ['label' => 'Father\'s Occupation', 'value' => 'Cook'],
        ['label' => 'Mother\'s Name', 'value' => 'Wendy Dela Cruz'],
        ['label' => 'Mother\'s Occupation', 'value' => 'Office Staff'],
        ['label' => 'Guardian\'s Name', 'value' => 'Wally Dela Cruz'],
        ['label' => 'Relationship to Student', 'value' => 'Brother'],
      ],
    ],
  ],
];

// SVG paths for section icons
$iconPaths = [
  'personal' => '<circle cx="12" cy="8" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M4 21v-1a7 7 0 0 1 14 0v1" stroke-linecap="round" stroke-linejoin="round" />',
  'education' => '<path d="M12 3 1 8l11 5 9-4.09V17h2V8L12 3Z" stroke-linecap="round" stroke-linejoin="round" /><path d="M5 10.18v4.63c0 1.5 3.13 3.19 7 3.19s7-1.69 7-3.19v-4.63" stroke-linecap="round" stroke-linejoin="round" />',
  'family' => '<path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" stroke-linecap="round" stroke-linejoin="round" /><circle cx="12" cy="7" r="4" stroke-linecap="round" stroke-linejoin="round" />',
  'work' => '<rect x="2" y="7" width="20" height="14" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16" stroke-linecap="round" stroke-linejoin="round" />',
  'account' => '<rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round" /><path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round" />',
];

ob_start();
?>

<div class="p-6 md:p-8 max-w-5xl w-full mx-auto">
  <!-- Header Card -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6 flex items-center justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-2xl font-bold text-gray-900"><?= htmlspecialchars($studentProfileData['name']) ?></h1>
      <p class="text-sm text-gray-500 mt-1">
        Account Type: <span class="font-medium text-gray-700"><?= htmlspecialchars($studentProfileData['accountType']) ?></span>
        {" · "}
        Account ID: <span class="font-medium text-gray-700"><?= htmlspecialchars($studentProfileData['accountId']) ?></span>
      </p>
    </div>
    <button class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
      Edit Profile
    </button>
  </div>

  <!-- Section Cards Grid -->
  <div class="grid md:grid-cols-2 gap-6">
    <?php foreach ($studentProfileData['sections'] as $section): ?>
      <div class="bg-card border border-gray-200 rounded-xl p-8">
        <h2 class="text-xl font-bold text-gray-900 mb-5 flex items-center gap-2">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-primary">
            <?= $iconPaths[$section['icon']] ?? '' ?>
          </svg>
          <?= htmlspecialchars($section['title']) ?>
        </h2>
        <div class="space-y-4">
          <?php foreach ($section['fields'] as $field): ?>
            <div class="flex items-start justify-between gap-4 text-sm border-b border-gray-100 pb-3 last:border-0 last:pb-0">
              <span class="text-gray-500 shrink-0"><?= htmlspecialchars($field['label']) ?>:</span>
              <span class="text-gray-900 font-medium text-right">
                <?= !empty($field['value']) ? htmlspecialchars($field['value']) : '—' ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'My Profile — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>
