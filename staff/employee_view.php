<?php
// Employee profile — the detail page behind User Management → Employees.
$allowedRoles = ['ict_head'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';

$staffId = (int) ($_REQUEST['id'] ?? 0);
$stmt = $pdo->prepare('SELECT * FROM staff WHERE staff_id = ?');
$stmt->execute([$staffId]);
$emp = $stmt->fetch();
if (!$emp) { header('Location: user_management.php?tab=staff'); exit; }

$roleLabels = [
    'faculty' => 'Faculty', 'registrar' => 'Registrar', 'admissions' => 'Admissions', 'treasury' => 'Treasury',
    'principal' => 'Principal', 'ict_head' => 'ICT Head', 'guidance' => 'Guidance',
];
$message = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_profile') {
    $f = [];
    foreach (['first_name', 'last_name', 'email', 'emp_no', 'phone', 'position', 'department', 'hire_date', 'birthdate', 'address', 'emergency_name', 'emergency_phone'] as $k) {
        $f[$k] = trim($_POST[$k] ?? '');
    }
    if ($f['first_name'] === '') $errors[] = 'First name is required.';
    if ($f['last_name'] === '') $errors[] = 'Last name is required.';
    if (!filter_var($f['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
    if ($f['phone'] !== '' && !preg_match('/^[0-9]{11}$/', $f['phone'])) $errors[] = 'Phone number must be 11 digits.';
    if ($f['emergency_phone'] !== '' && !preg_match('/^[0-9]{11}$/', $f['emergency_phone'])) $errors[] = 'Emergency contact number must be 11 digits.';
    foreach (['hire_date' => 'Date hired', 'birthdate' => 'Birthdate'] as $k => $lbl) {
        if ($f[$k] !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $f[$k])) $errors[] = "$lbl is not a valid date.";
    }
    if (!$errors) {
        $d = $pdo->prepare('SELECT staff_id FROM staff WHERE staff_email = ? AND staff_id <> ? LIMIT 1');
        $d->execute([$f['email'], $staffId]);
        if ($d->fetch()) $errors[] = 'That email is already registered to another employee.';
        $d = $pdo->prepare('SELECT user_id FROM users WHERE user_email = ? LIMIT 1');
        $d->execute([$f['email']]);
        if ($d->fetch()) $errors[] = 'That email is already registered to a parent/student account.';
        if ($f['emp_no'] !== '') {
            $d = $pdo->prepare('SELECT staff_id FROM staff WHERE staff_emp_no = ? AND staff_id <> ? LIMIT 1');
            $d->execute([$f['emp_no'], $staffId]);
            if ($d->fetch()) $errors[] = 'That employee number is already assigned.';
        }
    }
    if (!$errors) {
        $n = fn($v) => $v !== '' ? $v : null;
        $pdo->prepare(
            'UPDATE staff SET staff_first_name = ?, staff_last_name = ?, staff_email = ?, staff_emp_no = ?, staff_phone = ?,
                staff_position = ?, staff_department = ?, staff_hire_date = ?, staff_birthdate = ?, staff_address = ?,
                staff_emergency_name = ?, staff_emergency_phone = ? WHERE staff_id = ?'
        )->execute([
            $f['first_name'], $f['last_name'], $f['email'], $n($f['emp_no']), $n($f['phone']),
            $n($f['position']), $n($f['department']), $n($f['hire_date']), $n($f['birthdate']), $n($f['address']),
            $n($f['emergency_name']), $n($f['emergency_phone']), $staffId,
        ]);
        $message = 'Profile saved.';
        $stmt->execute([$staffId]);
        $emp = $stmt->fetch();
    } else {
        // keep what was typed
        foreach (['first_name' => 'staff_first_name', 'last_name' => 'staff_last_name', 'email' => 'staff_email', 'emp_no' => 'staff_emp_no', 'phone' => 'staff_phone',
                  'position' => 'staff_position', 'department' => 'staff_department', 'hire_date' => 'staff_hire_date', 'birthdate' => 'staff_birthdate',
                  'address' => 'staff_address', 'emergency_name' => 'staff_emergency_name', 'emergency_phone' => 'staff_emergency_phone'] as $k => $col) {
            $emp[$col] = $f[$k];
        }
    }
}

// Teaching load (faculty only): advisory sections + subject assignments for the current school year.
$currentSy = get_current_school_year($pdo);
$advisory = [];
$teaching = [];
if ($emp['staff_role'] === 'faculty') {
    $a = $pdo->prepare(
        "SELECT s.section_id, s.section_name, s.section_grade_level, s.section_strand, sy.sy_label,
                (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_section_id = s.section_id) AS n
         FROM sections s JOIN school_years sy ON sy.sy_id = s.section_sy_id
         WHERE s.section_adviser_staff_id = ? AND s.section_sy_id = ? ORDER BY s.section_grade_level, s.section_name"
    );
    $a->execute([$staffId, $currentSy['sy_id']]);
    $advisory = $a->fetchAll();

    $t = $pdo->prepare(
        "SELECT ss.ss_id, sub.subject_name, s.section_name, s.section_grade_level
         FROM section_subjects ss
         JOIN sections s ON s.section_id = ss.ss_section_id
         JOIN subjects sub ON sub.subject_id = ss.ss_subject_id
         WHERE ss.ss_staff_id = ? AND s.section_sy_id = ? ORDER BY s.section_grade_level, s.section_name, sub.subject_name"
    );
    $t->execute([$staffId, $currentSy['sy_id']]);
    $teaching = $t->fetchAll();
}

$v = fn($k) => htmlspecialchars((string) ($emp[$k] ?? ''), ENT_QUOTES);
$initials = strtoupper(mb_substr($emp['staff_first_name'], 0, 1) . mb_substr($emp['staff_last_name'], 0, 1));
$isSelf = (int) $emp['staff_id'] === (int) $loggedInUserId;
$inp = UI_INPUT . ' w-full';

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header(
      $emp['staff_first_name'] . ' ' . $emp['staff_last_name'],
      'Employee profile · ' . htmlspecialchars($roleLabels[$emp['staff_role']] ?? $emp['staff_role']),
      '<a href="user_management.php?tab=staff" class="' . UI_BTN_NEUTRAL . '">← Back to Employees</a>'
  ) ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?= ui_alert_list('error', $errors) ?>

  <div class="grid lg:grid-cols-3 gap-6 items-start">

    <!-- Summary -->
    <div class="<?= UI_CARD_BODY ?> lg:col-span-1">
      <div class="flex flex-col items-center text-center">
        <div class="w-20 h-20 rounded-full bg-primary text-white text-2xl font-bold flex items-center justify-center mb-3"><?= htmlspecialchars($initials) ?></div>
        <p class="text-lg font-bold text-gray-900"><?= htmlspecialchars($emp['staff_first_name'] . ' ' . $emp['staff_last_name']) ?></p>
        <p class="text-sm text-gray-500 mb-3"><?= $emp['staff_position'] ? htmlspecialchars($emp['staff_position']) : htmlspecialchars($roleLabels[$emp['staff_role']] ?? '') ?></p>
        <div class="flex gap-2 flex-wrap justify-center">
          <?= ui_badge('blue', $roleLabels[$emp['staff_role']] ?? $emp['staff_role']) ?>
          <?= ui_badge($emp['staff_is_active'] ? 'green' : 'red', $emp['staff_is_active'] ? 'Active' : 'Deactivated') ?>
        </div>
      </div>
      <dl class="mt-6 pt-5 border-t border-gray-200 space-y-3 text-sm">
        <div><dt class="text-xs text-gray-500">Employee No.</dt><dd class="text-gray-900"><?= $emp['staff_emp_no'] ? htmlspecialchars($emp['staff_emp_no']) : '—' ?></dd></div>
        <div><dt class="text-xs text-gray-500">Email</dt><dd class="text-gray-900 break-all"><?= htmlspecialchars($emp['staff_email']) ?></dd></div>
        <div><dt class="text-xs text-gray-500">Phone</dt><dd class="text-gray-900"><?= $emp['staff_phone'] ? htmlspecialchars($emp['staff_phone']) : '—' ?></dd></div>
        <div><dt class="text-xs text-gray-500">Account created</dt><dd class="text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($emp['staff_created_at']))) ?></dd></div>
      </dl>
      <p class="text-xs text-gray-500 mt-5">Role, password reset and deactivation are managed from the Employees list.</p>
    </div>

    <div class="lg:col-span-2 space-y-6">

      <!-- Edit form -->
      <form method="POST" class="<?= UI_CARD_BODY ?>">
        <input type="hidden" name="action" value="save_profile">
        <input type="hidden" name="id" value="<?= (int) $staffId ?>">
        <h2 class="<?= UI_H2 ?>">Personal &amp; Work Details</h2>

        <div class="grid sm:grid-cols-2 gap-4">
          <div><label class="<?= UI_LABEL ?>" for="first_name">First name</label><input id="first_name" name="first_name" required value="<?= $v('staff_first_name') ?>" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="last_name">Last name</label><input id="last_name" name="last_name" required value="<?= $v('staff_last_name') ?>" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="email">Email</label><input id="email" type="email" name="email" required value="<?= $v('staff_email') ?>" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="phone">Phone</label><input id="phone" name="phone" maxlength="11" inputmode="numeric" pattern="[0-9]{11}" value="<?= $v('staff_phone') ?>" placeholder="09XXXXXXXXX" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="emp_no">Employee no.</label><input id="emp_no" name="emp_no" maxlength="20" value="<?= $v('staff_emp_no') ?>" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="position">Position / title</label><input id="position" name="position" maxlength="100" value="<?= $v('staff_position') ?>" placeholder="e.g. Senior High Teacher" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="department">Department</label><input id="department" name="department" maxlength="100" value="<?= $v('staff_department') ?>" placeholder="e.g. Science" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="hire_date">Date hired</label><input id="hire_date" type="date" name="hire_date" value="<?= $v('staff_hire_date') ?>" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="birthdate">Birthdate</label><input id="birthdate" type="date" name="birthdate" value="<?= $v('staff_birthdate') ?>" class="<?= $inp ?>"></div>
          <div class="sm:col-span-2"><label class="<?= UI_LABEL ?>" for="address">Home address</label><input id="address" name="address" maxlength="255" value="<?= $v('staff_address') ?>" class="<?= $inp ?>"></div>
        </div>

        <h3 class="<?= UI_H3 ?> mt-6 pt-5 border-t border-gray-200">Emergency Contact</h3>
        <div class="grid sm:grid-cols-2 gap-4">
          <div><label class="<?= UI_LABEL ?>" for="emergency_name">Contact name</label><input id="emergency_name" name="emergency_name" maxlength="100" value="<?= $v('staff_emergency_name') ?>" class="<?= $inp ?>"></div>
          <div><label class="<?= UI_LABEL ?>" for="emergency_phone">Contact number</label><input id="emergency_phone" name="emergency_phone" maxlength="11" inputmode="numeric" pattern="[0-9]{11}" value="<?= $v('staff_emergency_phone') ?>" placeholder="09XXXXXXXXX" class="<?= $inp ?>"></div>
        </div>

        <div class="flex justify-end mt-6">
          <button type="submit" class="<?= UI_BTN_PRIMARY ?>">Save profile</button>
        </div>
      </form>

      <?php if ($emp['staff_role'] === 'faculty'): ?>
      <!-- Teaching load -->
      <div class="<?= UI_CARD ?> overflow-hidden">
        <div class="p-6 pb-4">
          <h2 class="text-lg font-bold text-gray-900">Teaching Load</h2>
          <p class="text-sm text-gray-500">S.Y. <?= htmlspecialchars($currentSy['sy_label']) ?> · assigned under Teaching Load by the Registrar or Principal.</p>
        </div>
        <div class="border-t border-gray-200 overflow-x-auto">
          <table class="w-full text-sm">
            <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>">
              <th class="<?= UI_TH ?>">Role</th><th class="<?= UI_TH ?>">Class</th><th class="<?= UI_TH ?>">Subject / students</th>
            </tr></thead>
            <tbody class="divide-y divide-gray-200">
              <?php foreach ($advisory as $a): ?>
                <tr class="hover:bg-gray-50">
                  <td class="<?= UI_TD ?>"><?= ui_badge('green', 'Adviser') ?></td>
                  <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($a['section_grade_level'] . ' – ' . $a['section_name']) ?></td>
                  <td class="<?= UI_TD ?> text-gray-700"><?= (int) $a['n'] ?> student<?= (int) $a['n'] === 1 ? '' : 's' ?></td>
                </tr>
              <?php endforeach; ?>
              <?php foreach ($teaching as $t): ?>
                <tr class="hover:bg-gray-50">
                  <td class="<?= UI_TD ?>"><?= ui_badge('blue', 'Subject teacher') ?></td>
                  <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($t['section_grade_level'] . ' – ' . $t['section_name']) ?></td>
                  <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars($t['subject_name']) ?></td>
                </tr>
              <?php endforeach; ?>
              <?php if (!$advisory && !$teaching): ?>
                <tr><td colspan="3" class="px-5 py-8 text-center text-gray-500">No classes assigned yet for this school year.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Employee Profile — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
