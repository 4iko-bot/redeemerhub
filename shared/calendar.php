<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/school.php';

// ROLE ACCESS
$staffRoles = ['admissions', 'treasury', 'registrar', 'faculty', 'principal', 'ict_head', 'guidance'];
$isStaff = in_array($loggedInUserRole, $staffRoles, true);
$canManage = in_array($loggedInUserRole, ['principal', 'ict_head'], true);

// CATEGORY STYLES
$categories = ['Enrollment', 'Finance', 'Scholarships', 'Academics', 'General'];
$categoryStyles = [
  'Enrollment' => ['dot' => 'bg-primary', 'badgeBg' => 'bg-blue-50', 'badgeText' => 'text-primary'],
  'Finance' => ['dot' => 'bg-forest', 'badgeBg' => 'bg-status-green-bg', 'badgeText' => 'text-status-green-text'],
  'Scholarships' => ['dot' => 'bg-status-red-text', 'badgeBg' => 'bg-status-red-bg', 'badgeText' => 'text-status-red-text'],
  'Academics' => ['dot' => 'bg-gray-500', 'badgeBg' => 'bg-gray-100', 'badgeText' => 'text-gray-600'],
  'General' => ['dot' => 'bg-gray-400', 'badgeBg' => 'bg-gray-100', 'badgeText' => 'text-gray-600'],
];

$monthNames = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

$message = '';
$errors = [];

// MONTH NAVIGATION
$viewYear = (int) ($_SESSION['calendarYear'] ?? date('Y'));
$viewMonth = (int) ($_SESSION['calendarMonth'] ?? ((int) date('n') - 1));
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['viewYear'], $_POST['viewMonth'])) {
  $viewYear = (int) $_POST['viewYear'];
  $viewMonth = (int) $_POST['viewMonth'];
}
if ($viewMonth < 0 || $viewMonth > 11 || $viewYear < 2000 || $viewYear > 2100) {
  $viewYear = (int) date('Y');
  $viewMonth = (int) date('n') - 1;
}

//HANDLE SAVE / DELETE EVENT =====
if ($canManage && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'save_event') {
    $eventId = (int) ($_POST['cal_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $date = trim($_POST['date'] ?? '');
    $category = $_POST['category'] ?? 'General';
    $description = trim($_POST['description'] ?? '');

    $parsed = DateTime::createFromFormat('Y-m-d', $date);
    if ($title === '') $errors[] = 'Event title is required.';
    if (!$parsed || $parsed->format('Y-m-d') !== $date) $errors[] = 'Enter a valid date.';
    if (!in_array($category, $categories, true)) $errors[] = 'Choose a valid category.';

    if (!$errors) {
      if ($eventId > 0) {
        $stmt = $pdo->prepare('UPDATE calendar_events SET cal_title = ?, cal_description = ?, cal_date = ?, cal_category = ? WHERE cal_id = ?');
        $stmt->execute([$title, $description !== '' ? $description : null, $date, $category, $eventId]);
        $message = 'Event updated.';
      } else {
        $stmt = $pdo->prepare('INSERT INTO calendar_events (cal_title, cal_description, cal_date, cal_category, cal_created_by) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$title, $description !== '' ? $description : null, $date, $category, $loggedInUserId]);
        $message = 'Event added.';
      }
      $viewYear = (int) $parsed->format('Y');
      $viewMonth = (int) $parsed->format('n') - 1;
    }
  }

  if ($action === 'delete_event') {
    $stmt = $pdo->prepare('DELETE FROM calendar_events WHERE cal_id = ?');
    $stmt->execute([(int) ($_POST['cal_id'] ?? 0)]);
    $message = 'Event deleted.';
  }
}

$_SESSION['calendarYear'] = $viewYear;
$_SESSION['calendarMonth'] = $viewMonth;

// CALENDAR GRID
$firstDayOfMonth = (int) date('w', mktime(0, 0, 0, $viewMonth + 1, 1, $viewYear));
$daysInMonth = (int) date('t', mktime(0, 0, 0, $viewMonth + 1, 1, $viewYear));
$daysInPrevMonth = (int) date('t', mktime(0, 0, 0, $viewMonth, 1, $viewYear));

$cells = [];

// PREVIOUS MONTH DAYS
for ($i = $firstDayOfMonth - 1; $i >= 0; $i--) {
  $cells[] = ['day' => $daysInPrevMonth - $i, 'inCurrentMonth' => false, 'dateKey' => ''];
}

// CURRENT MONTH DAYS
for ($day = 1; $day <= $daysInMonth; $day++) {
  $mm = str_pad((string) ($viewMonth + 1), 2, '0', STR_PAD_LEFT);
  $dd = str_pad((string) $day, 2, '0', STR_PAD_LEFT);
  $cells[] = ['day' => $day, 'inCurrentMonth' => true, 'dateKey' => "$viewYear-$mm-$dd"];
}

// NEXT MONTH DAYS
$nextMonthDays = (7 - (count($cells) % 7)) % 7;
for ($day = 1; $day <= $nextMonthDays; $day++) {
  $cells[] = ['day' => $day, 'inCurrentMonth' => false, 'dateKey' => ''];
}

// LOAD EVENTS (VIEWED MONTH + UPCOMING)
$monthStart = sprintf('%04d-%02d-01', $viewYear, $viewMonth + 1);
$monthEnd = sprintf('%04d-%02d-%02d', $viewYear, $viewMonth + 1, $daysInMonth);

$stmt = $pdo->prepare('SELECT * FROM calendar_events WHERE cal_date BETWEEN ? AND ? ORDER BY cal_date, cal_id');
$stmt->execute([$monthStart, $monthEnd]);
$monthEvents = $stmt->fetchAll();

$upcoming = $pdo->query('SELECT * FROM calendar_events WHERE cal_date >= CURDATE() ORDER BY cal_date, cal_id LIMIT 5')->fetchAll();

// EVENTS BY DATE
$eventsByDate = [];
foreach ($monthEvents as $e) {
  $eventsByDate[$e['cal_date']][] = $e;
}

// EVENT -> JSON FOR THE MODALS
$eventJson = function (array $e) use ($categoryStyles) {
  $styles = $categoryStyles[$e['cal_category']] ?? $categoryStyles['General'];
  return htmlspecialchars(json_encode([
    'id' => (int) $e['cal_id'],
    'title' => $e['cal_title'],
    'category' => $e['cal_category'],
    'description' => (string) $e['cal_description'],
    'date' => $e['cal_date'],
    'displayDate' => date('l, F j, Y', strtotime($e['cal_date'])),
    'badge' => $styles['badgeBg'] . ' ' . $styles['badgeText'],
  ], JSON_UNESCAPED_UNICODE), ENT_QUOTES);
};

$syLabel = get_current_school_year($pdo)['sy_label'] ?? '';

ob_start();
?>

<div class="<?= UI_PAGE ?>">
  <?= ui_header('Academic Calendar', ($syLabel ? 'S.Y. ' . $syLabel . ' · ' : '') . 'Stay updated with school events and important dates.',
      $canManage ? '<button type="button" onclick="openEventForm()" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">+ Add Event</button>' : '') ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if ($errors): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>

  <div class="grid lg:grid-cols-[minmax(0,1fr)_320px] gap-6">
    <!-- Calendar Card -->
    <div class="bg-card border border-gray-200 rounded-xl p-6 min-w-0">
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
            <input type="hidden" name="viewYear" value="<?= (int) date('Y') ?>">
            <input type="hidden" name="viewMonth" value="<?= (int) date('n') - 1 ?>">
            <button type="submit" class="h-8 px-3 rounded-lg border border-gray-300 hover:bg-gray-50 text-xs font-medium text-gray-600 transition-colors">Today</button>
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
      <div class="grid grid-cols-[repeat(7,minmax(0,1fr))] gap-1 mb-2">
        <?php foreach (['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'] as $d): ?>
          <div class="text-xs font-semibold text-gray-400 text-center py-2"><?= $d ?></div>
        <?php endforeach; ?>
      </div>

      <!-- Calendar grid -->
      <div class="grid grid-cols-[repeat(7,minmax(0,1fr))] gap-1">
        <?php foreach ($cells as $cell): ?>
          <?php
          $dayEvents = $cell['inCurrentMonth'] ? ($eventsByDate[$cell['dateKey']] ?? []) : [];
          $hasBg = count($dayEvents) > 0;
          $isToday = $cell['inCurrentMonth'] && $cell['dateKey'] === date('Y-m-d');
          ?>
          <div class="min-h-[80px] min-w-0 overflow-hidden rounded-lg border p-1.5 sm:p-2 <?= $cell['inCurrentMonth'] ? ($isToday ? 'border-primary' : 'border-gray-100') : 'border-transparent' ?> <?= $hasBg ? 'bg-blue-50/40' : '' ?>">
            <span class="text-sm <?= $cell['inCurrentMonth'] ? ($hasBg || $isToday ? 'font-bold text-gray-900' : 'text-gray-700') : 'text-gray-300' ?>">
              <?= $cell['day'] ?>
            </span>
            <div class="mt-1 space-y-1 min-w-0">
              <?php foreach ($dayEvents as $event): ?>
                <?php $styles = $categoryStyles[$event['cal_category']] ?? $categoryStyles['General']; ?>
                <button type="button" data-cat="<?= htmlspecialchars($event['cal_category']) ?>" onclick="showEvent(<?= $eventJson($event) ?>)"
                  class="cal-item block w-full text-left text-[10px] font-medium px-1.5 py-1 rounded text-white truncate transition-opacity hover:opacity-80 <?= $styles['dot'] ?>" title="<?= htmlspecialchars($event['cal_title']) ?>">
                  <?= htmlspecialchars($event['cal_title']) ?>
                </button>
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
        <h3 class="<?= UI_H2 ?>">Categories</h3>
        <div class="space-y-2">
          <?php foreach ($categories as $cat): ?>
            <?php $styles = $categoryStyles[$cat]; ?>
            <label class="flex items-center gap-2.5 cursor-pointer text-sm">
              <input type="checkbox" checked data-filter="<?= htmlspecialchars($cat) ?>" class="cal-filter w-4 h-4 rounded accent-primary">
              <span class="w-2.5 h-2.5 rounded-full <?= $styles['dot'] ?>"></span>
              <span class="text-gray-700"><?= htmlspecialchars($cat) ?></span>
            </label>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Upcoming Events -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <h3 class="<?= UI_H2 ?> flex items-center gap-2">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-primary">
            <rect x="3" y="4" width="18" height="18" rx="2" stroke-linecap="round" stroke-linejoin="round"></rect>
            <path d="M16 2v4M8 2v4M3 10h18" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          Upcoming Events
        </h3>
        <?php if (!$upcoming): ?>
          <p class="text-sm text-gray-500">No upcoming events.</p>
        <?php else: ?>
          <div class="space-y-3">
            <?php foreach ($upcoming as $event): ?>
              <?php
              $styles = $categoryStyles[$event['cal_category']] ?? $categoryStyles['General'];
              $displayDate = date('M j, Y', strtotime($event['cal_date']));
              ?>
              <button type="button" data-cat="<?= htmlspecialchars($event['cal_category']) ?>" onclick="showEvent(<?= $eventJson($event) ?>)"
                class="cal-item block w-full text-left border border-gray-200 hover:border-primary hover:bg-blue-50/40 rounded-lg p-3 transition-colors">
                <div class="flex items-center gap-2 mb-1">
                  <span class="w-2 h-2 rounded-full shrink-0 <?= $styles['dot'] ?>"></span>
                  <span class="text-xs font-semibold <?= $styles['badgeText'] ?>"><?= strtoupper($displayDate) ?></span>
                </div>
                <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($event['cal_title']) ?></p>
                <?php if ($event['cal_description']): ?>
                  <p class="text-xs text-gray-500 line-clamp-1 mt-0.5"><?= htmlspecialchars($event['cal_description']) ?></p>
                <?php endif; ?>
              </button>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<!--EVENT DETAILS MODAL-->
<div id="eventModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-sm p-6 my-8">
    <div class="flex items-start justify-between mb-3">
      <span id="ev_badge" class="text-xs font-semibold px-2.5 py-1 rounded-md"></span>
      <button type="button" onclick="closeEvent()" class="text-gray-400 hover:text-gray-600 text-xl leading-none" aria-label="Close">×</button>
    </div>
    <h3 id="ev_title" class="text-lg font-bold text-gray-900 mb-1"></h3>
    <p id="ev_date" class="text-sm text-gray-500 mb-4"></p>
    <p id="ev_desc" class="text-sm text-gray-600 whitespace-pre-line"></p>
    <?php if ($canManage): ?>
      <div class="flex items-center gap-3 pt-4 mt-4 border-t border-gray-100">
        <button type="button" id="ev_edit" class="text-sm font-medium text-primary hover:underline">Edit</button>
        <form method="POST" class="inline" onsubmit="return confirm('Delete this event? This cannot be undone.')">
          <input type="hidden" name="action" value="delete_event">
          <input type="hidden" name="cal_id" id="ev_delete_id" value="">
          <button type="submit" class="text-sm font-medium text-status-red-text hover:underline">Delete</button>
        </form>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canManage): ?>
<!--CREATE/EDIT MODAL-->
<div id="eventFormModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-md p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900" id="eventFormTitle">Add Event</h3>
      <button type="button" onclick="closeEventForm()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" class="space-y-4">
      <input type="hidden" name="action" value="save_event">
      <input type="hidden" name="cal_id" id="f_id" value="">
      <div>
        <label class="<?= UI_LABEL ?>">Title <span class="text-red-500">*</span></label>
        <input type="text" name="title" id="f_title" required maxlength="200" class="w-full <?= UI_INPUT ?>">
      </div>
      <div class="grid grid-cols-2 gap-4">
        <div>
          <label class="<?= UI_LABEL ?>">Date <span class="text-red-500">*</span></label>
          <input type="date" name="date" id="f_date" required class="w-full <?= UI_INPUT ?>">
        </div>
        <div>
          <label class="<?= UI_LABEL ?>">Category</label>
          <select name="category" id="f_category" class="w-full bg-white <?= UI_INPUT ?>">
            <?php foreach ($categories as $cat): ?>
              <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div>
        <label class="<?= UI_LABEL ?>">Description</label>
        <textarea name="description" id="f_desc" rows="3" class="w-full <?= UI_INPUT ?>"></textarea>
      </div>
      <div class="flex gap-3 pt-2">
        <button type="submit" class="flex-1 <?= UI_BTN_PRIMARY ?>">Save</button>
        <button type="button" onclick="closeEventForm()" class="flex-1 border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-2.5 rounded-lg transition-colors">Cancel</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>

<script>
  //EVENT DETAILS MODAL
  var currentEvent = null;
  function showEvent(ev) {
    currentEvent = ev;
    var badge = document.getElementById('ev_badge');
    badge.className = 'text-xs font-semibold px-2.5 py-1 rounded-md ' + ev.badge;
    badge.textContent = ev.category;
    document.getElementById('ev_title').textContent = ev.title;
    document.getElementById('ev_date').textContent = ev.displayDate;
    document.getElementById('ev_desc').textContent = ev.description || 'No description.';
    var del = document.getElementById('ev_delete_id');
    if (del) del.value = ev.id;
    var edit = document.getElementById('ev_edit');
    if (edit) edit.onclick = function () { closeEvent(); openEventForm(ev); };
    document.getElementById('eventModal').classList.remove('hidden');
    document.getElementById('eventModal').classList.add('flex');
  }
  function closeEvent() {
    document.getElementById('eventModal').classList.add('hidden');
    document.getElementById('eventModal').classList.remove('flex');
  }

  //CREATE/EDIT MODAL
  function openEventForm(ev) {
    var modal = document.getElementById('eventFormModal');
    if (!modal) return;
    document.getElementById('eventFormTitle').textContent = ev ? 'Edit Event' : 'Add Event';
    document.getElementById('f_id').value = ev ? ev.id : '';
    document.getElementById('f_title').value = ev ? ev.title : '';
    document.getElementById('f_date').value = ev ? ev.date : '';
    document.getElementById('f_category').value = ev ? ev.category : 'General';
    document.getElementById('f_desc').value = ev ? ev.description : '';
    modal.classList.remove('hidden');
    modal.classList.add('flex');
  }
  function closeEventForm() {
    var modal = document.getElementById('eventFormModal');
    if (!modal) return;
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }

  //CATEGORY FILTER
  document.querySelectorAll('.cal-filter').forEach(function (box) {
    box.addEventListener('change', function () {
      var cat = box.getAttribute('data-filter');
      document.querySelectorAll('.cal-item[data-cat="' + cat + '"]').forEach(function (el) {
        el.classList.toggle('hidden', !box.checked);
      });
    });
  });
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Academic Calendar — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
