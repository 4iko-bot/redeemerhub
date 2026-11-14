<?php
$allowedRoles = ['principal', 'ict_head'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';

$message = '';
$errors = [];

// ===== HANDLE ACTIONS =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create_year') {
        $startDate = trim($_POST['start_date'] ?? '');
        $endDate   = trim($_POST['end_date'] ?? '');
        $makeCurrent = !empty($_POST['make_current']);

        $startOk = DateTime::createFromFormat('Y-m-d', $startDate);
        $endOk   = DateTime::createFromFormat('Y-m-d', $endDate);

        if (!$startOk || !$endOk) {
            $errors[] = 'Please enter both a start and an end date.';
        } elseif ($endDate <= $startDate) {
            $errors[] = 'The end date must be after the start date.';
        } else {
            // Label is derived from the dates so it can't drift out of sync, e.g. 2027-2028.
            $label = $startOk->format('Y') . '-' . $endOk->format('Y');
            if ($startOk->format('Y') === $endOk->format('Y')) {
                $errors[] = 'A school year should span two calendar years (e.g. June 2027 to May 2028).';
            } else {
                $dupe = $pdo->prepare('SELECT sy_id FROM school_years WHERE sy_label = ? LIMIT 1');
                $dupe->execute([$label]);
                if ($dupe->fetch()) {
                    $errors[] = 'School year ' . $label . ' already exists.';
                }
            }
        }

        if (empty($errors)) {
            $pdo->beginTransaction();
            try {
                if ($makeCurrent) {
                    $pdo->exec('UPDATE school_years SET sy_is_current = 0');
                }
                // New years start with enrollment CLOSED until staff opens it.
                $ins = $pdo->prepare('INSERT INTO school_years (sy_label, sy_start_date, sy_end_date, sy_is_current) VALUES (?, ?, ?, ?)');
                $ins->execute([$label, $startDate, $endDate, $makeCurrent ? 1 : 0]);
                $pdo->commit();
                $message = 'School year ' . $label . ' created.';
            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Could not create the school year. Please try again.';
            }
        }
    }

    if ($action === 'set_current') {
        $syId = (int) ($_POST['sy_id'] ?? 0);
        $check = $pdo->prepare('SELECT sy_label FROM school_years WHERE sy_id = ?');
        $check->execute([$syId]);
        $row = $check->fetch();
        if ($row) {
            $pdo->beginTransaction();
            try {
                $pdo->exec('UPDATE school_years SET sy_is_current = 0');
                $pdo->prepare('UPDATE school_years SET sy_is_current = 1 WHERE sy_id = ?')->execute([$syId]);
                $pdo->commit();
                $message = 'S.Y. ' . $row['sy_label'] . ' is now the current school year.';
            } catch (Exception $e) {
                $pdo->rollBack();
                $errors[] = 'Could not change the current school year.';
            }
        }
    }

    if ($action === 'save_period') {
        $syId  = (int) ($_POST['sy_id'] ?? 0);
        $start = trim($_POST['enroll_start'] ?? '');
        $end   = trim($_POST['enroll_end'] ?? '');

        if ($start !== '' && !DateTime::createFromFormat('Y-m-d', $start)) $errors[] = 'Invalid enrollment start date.';
        if ($end !== '' && !DateTime::createFromFormat('Y-m-d', $end))     $errors[] = 'Invalid enrollment end date.';
        if ($start !== '' && $end !== '' && $end < $start) $errors[] = 'The enrollment end date can\'t be before the start date.';

        if (empty($errors) && $syId) {
            $pdo->prepare('UPDATE school_years SET sy_enrollment_start = ?, sy_enrollment_end = ? WHERE sy_id = ?')
                ->execute([$start !== '' ? $start : null, $end !== '' ? $end : null, $syId]);
            $message = 'Enrollment dates saved.';
        }
    }

    if ($action === 'toggle_enrollment') {
        $syId = (int) ($_POST['sy_id'] ?? 0);
        $newStatus = ($_POST['new_status'] ?? '') === 'open' ? 'open' : 'closed';
        if ($syId) {
            $pdo->prepare('UPDATE school_years SET sy_enrollment_status = ? WHERE sy_id = ?')->execute([$newStatus, $syId]);
            $message = $newStatus === 'open' ? 'Enrollment is now OPEN.' : 'Enrollment is now CLOSED.';
        }
    }
}

// ===== LOAD DATA =====
$years = $pdo->query(
    'SELECT sy.*,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_sy_id = sy.sy_id) AS enrollment_count,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_sy_id = sy.sy_id AND e.enrollment_status = "submitted") AS pending_count
     FROM school_years sy
     ORDER BY sy.sy_start_date DESC'
)->fetchAll();

$current = null;
foreach ($years as $y) {
    if ((int) $y['sy_is_current'] === 1) { $current = $y; break; }
}
$currentOpen = $current ? is_enrollment_open($current) : false;

$inputClass = 'w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6 flex items-start justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">School Years</h1>
      <p class="text-gray-500 text-sm md:text-base">Create school years, choose the current one, and open or close its enrollment period.</p>
    </div>
    <button type="button" onclick="openModal('addModal')" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
      + New School Year
    </button>
  </div>

  <?php if ($message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>
  <?php if (!empty($errors)): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm font-medium space-y-1">
      <?php foreach ($errors as $err): ?><p><?= htmlspecialchars($err) ?></p><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!-- ENROLLMENT PERIOD (current school year) -->
  <?php if ($current): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
      <div class="flex items-start justify-between gap-4 flex-wrap mb-5">
        <div>
          <p class="text-xs font-semibold text-gray-500 tracking-widest mb-1">ENROLLMENT PERIOD · CURRENT SCHOOL YEAR</p>
          <h2 class="text-xl font-bold text-gray-900">S.Y. <?= htmlspecialchars($current['sy_label']) ?></h2>
          <p class="text-xs text-gray-500 mt-0.5">
            <?= date('M j, Y', strtotime($current['sy_start_date'])) ?> – <?= date('M j, Y', strtotime($current['sy_end_date'])) ?>
            · <?= (int) $current['enrollment_count'] ?> application(s), <?= (int) $current['pending_count'] ?> awaiting review
          </p>
        </div>
        <span class="text-xs font-semibold px-3 py-1.5 rounded-full <?= $currentOpen ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?>">
          <?= $currentOpen ? 'ENROLLMENT OPEN' : 'ENROLLMENT CLOSED' ?>
        </span>
      </div>

      <?php if (($current['sy_enrollment_status'] ?? 'closed') === 'open' && !$currentOpen): ?>
        <div class="bg-status-amber-bg text-status-amber-text rounded-lg px-4 py-2.5 mb-4 text-sm">
          The switch is ON, but today is outside the date window below, so parents currently can't submit.
        </div>
      <?php endif; ?>

      <div class="grid md:grid-cols-2 gap-6">
        <form method="POST" class="space-y-3">
          <input type="hidden" name="action" value="save_period">
          <input type="hidden" name="sy_id" value="<?= (int) $current['sy_id'] ?>">
          <p class="text-sm font-medium text-gray-700">Enrollment window <span class="text-gray-400 font-normal">(optional)</span></p>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Opens</label>
              <input type="date" name="enroll_start" value="<?= htmlspecialchars($current['sy_enrollment_start'] ?? '') ?>" class="<?= $inputClass ?>">
            </div>
            <div>
              <label class="block text-xs font-medium text-gray-600 mb-1">Closes</label>
              <input type="date" name="enroll_end" value="<?= htmlspecialchars($current['sy_enrollment_end'] ?? '') ?>" class="<?= $inputClass ?>">
            </div>
          </div>
          <p class="text-xs text-gray-500">Leave blank for no date limit. The window only applies while the switch is ON.</p>
          <button type="submit" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Save dates</button>
        </form>

        <div class="space-y-3">
          <p class="text-sm font-medium text-gray-700">Manual switch</p>
          <p class="text-xs text-gray-500">
            Closing stops <span class="font-medium">new</span> applications. Applications already submitted can still upload documents, pay, and be reviewed.
          </p>
          <form method="POST" onsubmit="return confirm('<?= $current['sy_enrollment_status'] === 'open' ? 'Close enrollment? Parents will no longer be able to submit new applications.' : 'Open enrollment for this school year?' ?>');">
            <input type="hidden" name="action" value="toggle_enrollment">
            <input type="hidden" name="sy_id" value="<?= (int) $current['sy_id'] ?>">
            <?php if (($current['sy_enrollment_status'] ?? 'closed') === 'open'): ?>
              <input type="hidden" name="new_status" value="closed">
              <button type="submit" class="bg-danger hover:bg-red-900 text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Close Enrollment</button>
            <?php else: ?>
              <input type="hidden" name="new_status" value="open">
              <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Open Enrollment</button>
            <?php endif; ?>
          </form>
        </div>
      </div>
    </div>
  <?php else: ?>
    <div class="bg-status-amber-bg text-status-amber-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      No school year is set as current. Create one or set an existing year as current below.
    </div>
  <?php endif; ?>

  <!-- ALL SCHOOL YEARS -->
  <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">School Year</th>
            <th class="px-5 py-3">Dates</th>
            <th class="px-5 py-3">Enrollment</th>
            <th class="px-5 py-3">Applications</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (empty($years)): ?>
            <tr><td colspan="6" class="px-5 py-8 text-center text-gray-500">No school years yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($years as $y): ?>
            <?php $isCur = (int) $y['sy_is_current'] === 1; $open = is_enrollment_open($y); ?>
            <tr>
              <td class="px-5 py-3 font-medium text-gray-900"><?= htmlspecialchars($y['sy_label']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= date('M j, Y', strtotime($y['sy_start_date'])) ?> – <?= date('M j, Y', strtotime($y['sy_end_date'])) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-full <?= $open ? 'bg-status-green-bg text-status-green-text' : 'bg-gray-100 text-gray-600' ?>">
                  <?= $open ? 'Open' : 'Closed' ?>
                </span>
              </td>
              <td class="px-5 py-3 text-gray-600"><?= (int) $y['enrollment_count'] ?></td>
              <td class="px-5 py-3">
                <?php if ($isCur): ?>
                  <span class="text-xs font-semibold px-2.5 py-1 rounded-full bg-blue-50 text-primary">Current</span>
                <?php else: ?>
                  <span class="text-xs text-gray-400">—</span>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3 text-right">
                <?php if (!$isCur): ?>
                  <form method="POST" class="inline" onsubmit="return confirm('Make S.Y. <?= htmlspecialchars($y['sy_label']) ?> the current school year? Parents will see this year\'s enrollment.');">
                    <input type="hidden" name="action" value="set_current">
                    <input type="hidden" name="sy_id" value="<?= (int) $y['sy_id'] ?>">
                    <button type="submit" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Set as current</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- NEW SCHOOL YEAR MODAL -->
<div id="addModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-lg p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900">New School Year</h3>
      <button type="button" onclick="closeModal('addModal')" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="action" value="create_year">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Start date</label>
          <input type="date" name="start_date" required class="<?= $inputClass ?>">
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">End date</label>
          <input type="date" name="end_date" required class="<?= $inputClass ?>">
        </div>
      </div>
      <p class="text-xs text-gray-500">The label (e.g. 2027-2028) is generated from these dates. New years start with enrollment closed.</p>
      <label class="flex items-center gap-2 text-sm text-gray-700">
        <input type="checkbox" name="make_current" value="1" class="rounded border-gray-300">
        Make this the current school year
      </label>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('addModal')" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Cancel</button>
        <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Create</button>
      </div>
    </form>
  </div>
</div>

<script>
  function openModal(id) {
    document.getElementById(id).classList.remove('hidden');
    document.getElementById(id).classList.add('flex');
  }
  function closeModal(id) {
    document.getElementById(id).classList.add('hidden');
    document.getElementById(id).classList.remove('flex');
  }
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'School Years — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
