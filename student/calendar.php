<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/navbar_side.php';

// Calendar events data
$events = [
  [
    'date' => '2027-05-01',
    'label' => 'Enrollment Start',
    'category' => 'Enrollment',
    'description' => 'Opening of general portal for new and returning students.',
  ],
  [
    'date' => '2027-05-15',
    'label' => 'Scholarship Deadline',
    'category' => 'Scholarships',
    'description' => 'Last day to submit all required documents for academic scholarships.',
  ],
  [
    'date' => '2027-05-20',
    'label' => 'Early Enrollment Ends',
    'category' => 'Enrollment',
    'description' => 'Final day for early-bird tuition discounts.',
  ],
];

// Category styling
$categoryStyles = [
  'Enrollment' => ['dot' => 'bg-primary', 'badgeBg' => 'bg-blue-50', 'badgeText' => 'text-primary'],
  'Finance' => ['dot' => 'bg-forest', 'badgeBg' => 'bg-status-green-bg', 'badgeText' => 'text-status-green-text'],
  'Scholarships' => ['dot' => 'bg-status-red-text', 'badgeBg' => 'bg-status-red-bg', 'badgeText' => 'text-status-red-text'],
  'Academics' => ['dot' => 'bg-gray-500', 'badgeBg' => 'bg-gray-100', 'badgeText' => 'text-gray-600'],
];

$monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

// Handle month navigation via POST
session_start();
$viewYear = $_POST['viewYear'] ?? $_SESSION['calendarYear'] ?? 2027;
$viewMonth = $_POST['viewMonth'] ?? $_SESSION['calendarMonth'] ?? 4; // 0-indexed, 4 = May

$_SESSION['calendarYear'] = $viewYear;
$_SESSION['calendarMonth'] = $viewMonth;

// Build calendar grid
$firstDayOfMonth = (int)date('w', mktime(0, 0, 0, $viewMonth + 1, 1, $viewYear));
$daysInMonth = (int)date('t', mktime(0, 0, 0, $viewMonth + 1, 1, $viewYear));
$daysInPrevMonth = (int)date('t', mktime(0, 0, 0, $viewMonth, 1, $viewYear));

$cells = [];

// Previous month days
for ($i = $firstDayOfMonth - 1; $i >= 0; $i--) {
  $cells[] = ['day' => $daysInPrevMonth - $i, 'inCurrentMonth' => false, 'dateKey' => ''];
}

// Current month days
for ($day = 1; $day <= $daysInMonth; $day++) {
  $mm = str_pad($viewMonth + 1, 2, '0', STR_PAD_LEFT);
  $dd = str_pad($day, 2, '0', STR_PAD_LEFT);
  $cells[] = ['day' => $day, 'inCurrentMonth' => true, 'dateKey' => "$viewYear-$mm-$dd"];
}

// Next month days to fill grid
$nextMonthDays = (7 - (count($cells) % 7)) % 7;
for ($day = 1; $day <= $nextMonthDays; $day++) {
  $cells[] = ['day' => $day, 'inCurrentMonth' => false, 'dateKey' => ''];
}

// Map events by date
$eventsByDate = [];
foreach ($events as $e) {
  if (!isset($eventsByDate[$e['date']])) {
    $eventsByDate[$e['date']] = [];
  }
  $eventsByDate[$e['date']][] = $e;
}

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="grid lg:grid-cols-[1fr_320px] gap-6">
    <!-- Calendar Card -->
    <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">Academic Calendar S.Y. <?= $viewYear ?>-<?= $viewYear + 1 ?></h1>
      <p class="text-gray-500 text-sm md:text-base mb-6">Stay updated with school events and important dates!</p>

      <div class="flex items-center justify-between mb-5">
        <h2 class="text-lg font-bold text-gray-900"><?= htmlspecialchars($monthNames[$viewMonth]) ?> <?= $viewYear ?></h2>
        <div class="flex items-center gap-1">
          <form method="POST" style="display: inline;">
            <input type="hidden" name="viewYear" value="<?= ($viewMonth == 0 ? $viewYear - 1 : $viewYear) ?>">
            <input type="hidden" name="viewMonth" value="<?= ($viewMonth == 0 ? 11 : $viewMonth - 1) ?>">
            <button type="submit" class="w-8 h-8 rounded-lg border border-gray-300 hover:bg-gray-50 flex items-center justify-center transition-colors" aria-label="Previous month">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
                <path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"></path>
              </svg>
            </button>
          </form>
          <form method="POST" style="display: inline;">
            <input type="hidden" name="viewYear" value="<?= ($viewMonth == 11 ? $viewYear + 1 : $viewYear) ?>">
            <input type="hidden" name="viewMonth" value="<?= ($viewMonth == 11 ? 0 : $viewMonth + 1) ?>">
            <button type="submit" class="w-8 h-8 rounded-lg border border-gray-300 hover:bg-gray-50 flex items-center justify-center transition-colors" aria-label="Next month">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
                <path d="m9 18 6-6-6-6" stroke-linecap="round" stroke-linejoin="round"></path>
              </svg>
            </button>
          </form>
        </div>
      </div>

      <!-- Day headers -->
      <div class="grid grid-cols-7 gap-1 mb-2">
        <?php foreach (['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'] as $d): ?>
          <div class="text-xs font-semibold text-gray-400 text-center py-2"><?= $d ?></div>
        <?php endforeach; ?>
      </div>

      <!-- Calendar grid -->
      <div class="grid grid-cols-7 gap-1">
        <?php foreach ($cells as $cell): ?>
          <?php
          $dayEvents = $cell['inCurrentMonth'] ? ($eventsByDate[$cell['dateKey']] ?? []) : [];
          $hasBg = count($dayEvents) > 0;
          ?>
          <div class="min-h-[80px] rounded-lg border p-2 <?= $cell['inCurrentMonth'] ? 'border-gray-100' : 'border-transparent' ?> <?= $hasBg ? 'bg-blue-50/40 border-blue-100' : '' ?>">
            <span class="text-sm <?= $cell['inCurrentMonth'] ? ($hasBg ? 'font-bold text-gray-900' : 'text-gray-700') : 'text-gray-300' ?>">
              <?= $cell['day'] ?>
            </span>
            <div class="mt-1 space-y-1">
              <?php foreach ($dayEvents as $event): ?>
                <?php $styles = $categoryStyles[$event['category']] ?? $categoryStyles['Academics']; ?>
                <form method="POST" style="display: inline;">
              <input type="hidden" name="selectedEvent" value="<?= htmlspecialchars($event['label']) ?>">
              <input type="hidden" name="selectedCategory" value="<?= htmlspecialchars($event['category']) ?>">
              <input type="hidden" name="selectedDescription" value="<?= htmlspecialchars($event['description']) ?>">
              <input type="hidden" name="selectedDate" value="<?= htmlspecialchars($event['date']) ?>">
              <button type="submit" class="w-full text-left text-[10px] font-medium px-1.5 py-1 rounded text-white truncate transition-opacity hover:opacity-80 <?= $styles['dot'] ?>" title="<?= htmlspecialchars($event['label']) ?>">
                <?= htmlspecialchars($event['label']) ?>
              </button>
            </form>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Sidebar -->
    <div class="space-y-6">
      <!-- Categories -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <h3 class="text-lg font-bold text-gray-900 mb-3">Categories</h3>
        <div class="space-y-2">
          <?php foreach (['Enrollment', 'Finance', 'Scholarships', 'Academics'] as $cat): ?>
            <?php $styles = $categoryStyles[$cat]; ?>
            <label class="flex items-center gap-2.5 cursor-pointer text-sm">
              <input type="checkbox" checked class="w-4 h-4 rounded accent-primary">
              <span class="w-2.5 h-2.5 rounded-full <?= $styles['dot'] ?>"></span>
              <span class="text-gray-700"><?= htmlspecialchars($cat) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Priority Events -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <h3 class="text-lg font-bold text-gray-900 mb-3 flex items-center gap-2">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-primary">
            <rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round"></rect>
            <path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          Priority Events
        </h3>
        <div class="space-y-3">
          <?php foreach ($events as $event): ?>
            <?php
            $styles = $categoryStyles[$event['category']] ?? $categoryStyles['Academics'];
            $date = new DateTime($event['date']);
            $displayDate = $date->format('M j, Y');
            ?>
            <form method="POST" style="display: inline; width: 100%;">
              <input type="hidden" name="selectedEvent" value="<?= htmlspecialchars($event['label']) ?>">
              <input type="hidden" name="selectedCategory" value="<?= htmlspecialchars($event['category']) ?>">
              <input type="hidden" name="selectedDescription" value="<?= htmlspecialchars($event['description']) ?>">
              <input type="hidden" name="selectedDate" value="<?= htmlspecialchars($event['date']) ?>">
              <button type="submit" class="w-full text-left border border-gray-200 hover:border-primary hover:bg-blue-50/40 rounded-lg p-3 transition-colors">
                <div class="flex items-center gap-2 mb-1">
                  <span class="w-2 h-2 rounded-full shrink-0 <?= $styles['dot'] ?>"></span>
                  <span class="text-xs font-semibold <?= $styles['badgeText'] ?>"><?= strtoupper($displayDate) ?></span>
                </div>
                <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($event['label']) ?></p>
                <p class="text-xs text-gray-500 line-clamp-1 mt-0.5"><?= htmlspecialchars($event['description']) ?></p>
              </button>
            </form>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php
// Handle event modal selection
$selectedEvent = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['selectedEvent'])) {
  $selectedEvent = [
    'label' => $_POST['selectedEvent'] ?? '',
    'category' => $_POST['selectedCategory'] ?? '',
    'description' => $_POST['selectedDescription'] ?? '',
    'date' => $_POST['selectedDate'] ?? '',
  ];
}

$pageContent = ob_get_clean();

// Add event modal to page content if selected
if ($selectedEvent) {
  $styles = $categoryStyles[$selectedEvent['category']] ?? $categoryStyles['Academics'];
  $displayDate = date('l, F j, Y', strtotime($selectedEvent['date']));
  $pageContent .= '<div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
    <div class="bg-white rounded-xl w-full max-w-sm p-6">
      <div class="flex items-start justify-between mb-3">
        <span class="text-xs font-semibold px-2.5 py-1 rounded-md ' . $styles['badgeBg'] . ' ' . $styles['badgeText'] . '">' . htmlspecialchars($selectedEvent['category']) . '</span>
        <a href="?" class="text-gray-400 hover:text-gray-600 text-xl leading-none" aria-label="Close">×</a>
      </div>
      <h3 class="text-lg font-bold text-gray-900 mb-1">' . htmlspecialchars($selectedEvent['label']) . '</h3>
      <p class="text-sm text-gray-500 mb-4">' . htmlspecialchars($displayDate) . '</p>
      <p class="text-sm text-gray-600">' . htmlspecialchars($selectedEvent['description']) . '</p>
    </div>
  </div>';
}


render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Academic Calendar — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>
