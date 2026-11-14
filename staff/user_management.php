<?php
$allowedRoles = ['ict_head'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/student_context.php';

$staffRoleOptions = ['faculty', 'registrar', 'admissions', 'treasury', 'principal', 'ict_head'];
$message = '';
$errors = [];

// HANDLE ACTIONS 
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_staff') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName  = trim($_POST['last_name'] ?? '');
        $email     = trim($_POST['email'] ?? '');
        $role      = $_POST['role'] ?? '';
        $password  = $_POST['password'] ?? '';

        if ($firstName === '') $errors[] = 'First name is required.';
        if ($lastName === '') $errors[] = 'Last name is required.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'A valid email is required.';
        if (!in_array($role, $staffRoleOptions, true)) $errors[] = 'Please select a valid role.';
        if (strlen($password) < 8) $errors[] = 'Password must be at least 8 characters.';

        if (empty($errors)) {
            $dupe = $pdo->prepare('SELECT staff_id FROM staff WHERE staff_email = ? LIMIT 1');
            $dupe->execute([$email]);
            if ($dupe->fetch()) {
                $errors[] = 'That email is already registered to a staff account.';
            }
        }
        // Staff/parent/student accounts share the login form and are matched
        // by email — block a staff email from colliding with a parent/student one.
        if (empty($errors)) {
            $dupeUser = $pdo->prepare('SELECT user_id FROM users WHERE user_email = ? LIMIT 1');
            $dupeUser->execute([$email]);
            if ($dupeUser->fetch()) {
                $errors[] = 'That email is already registered to a parent/student account.';
            }
        }

        if (empty($errors)) {
            $stmt = $pdo->prepare(
                'INSERT INTO staff (staff_first_name, staff_last_name, staff_email, staff_password, staff_role) VALUES (?, ?, ?, ?, ?)'
            );
            $stmt->execute([$firstName, $lastName, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
            $message = 'Staff account created for ' . htmlspecialchars($firstName . ' ' . $lastName) . '.';
        }
    }

    if ($action === 'update_staff_role') {
        $staffId = (int) ($_POST['staff_id'] ?? 0);
        $role = $_POST['role'] ?? '';
        if ($staffId && in_array($role, $staffRoleOptions, true)) {
            if ($staffId === (int) $loggedInUserId && $role !== 'ict_head') {
                $errors[] = "You can't remove your own ICT Head role.";
            } else {
                $stmt = $pdo->prepare('UPDATE staff SET staff_role = ? WHERE staff_id = ?');
                $stmt->execute([$role, $staffId]);
                $message = 'Staff role updated.';
            }
        }
    }

    if ($action === 'toggle_staff_active') {
        $staffId = (int) ($_POST['staff_id'] ?? 0);
        if ($staffId === (int) $loggedInUserId) {
            $errors[] = "You can't deactivate your own account.";
        } elseif ($staffId) {
            $stmt = $pdo->prepare('UPDATE staff SET staff_is_active = 1 - staff_is_active WHERE staff_id = ?');
            $stmt->execute([$staffId]);
            $message = 'Staff account status updated.';
        }
    }

    if ($action === 'toggle_user_active') {
        $userId = (int) ($_POST['user_id'] ?? 0);
        if ($userId) {
            $stmt = $pdo->prepare('UPDATE users SET user_is_active = 1 - user_is_active WHERE user_id = ?');
            $stmt->execute([$userId]);
            $message = 'Account status updated.';
        }
    }

    if ($action === 'link_student') {
        $userId       = (int) ($_POST['user_id'] ?? 0);
        $lrn          = trim($_POST['lrn'] ?? '');
        $relationship = $_POST['relationship'] ?? '';

        if (!$userId) {
            $errors[] = 'Missing account.';
        } elseif ($lrn === '') {
            $errors[] = 'Please enter the student\'s LRN.';
        } elseif (!in_array($relationship, ['self', 'father', 'mother', 'guardian'], true)) {
            $errors[] = 'Please select a relationship.';
        } else {
            $match = find_student_by_lrn($pdo, $lrn);
            if (!$match) {
                $errors[] = "No student found with LRN $lrn.";
            } elseif (user_owns_student($pdo, $userId, (int) $match['student_id'])) {
                $errors[] = 'That student is already linked to this account.';
            } else {
                // link_student_to_user() also sets active_student_id in the
                // session, but that's meaningless here — it's this staff
                // member's session, not the parent/student's — so it's
                // harmless, just a no-op side effect for this call site.
                link_student_to_user($pdo, $userId, (int) $match['student_id'], $relationship);
                $message = 'Linked ' . htmlspecialchars($match['student_first_name'] . ' ' . $match['student_last_name']) . ' (LRN ' . htmlspecialchars($match['student_lrn']) . ') to the account.';
            }
        }
    }

    if ($action === 'unlink_student') {
        $userId    = (int) ($_POST['user_id'] ?? 0);
        $studentId = (int) ($_POST['student_id'] ?? 0);
        if ($userId && $studentId) {
            unlink_student_from_user($pdo, $userId, $studentId);
            $message = 'Student unlinked from the account.';
        }
    }
}

// ===== TAB / FILTERS / SORT =====
$tab = (($_GET['tab'] ?? 'staff') === 'accounts') ? 'accounts' : 'staff';
$search = trim($_GET['search'] ?? '');

$statusFilter = $_GET['status'] ?? '';
if (!in_array($statusFilter, ['active', 'inactive'], true)) {
    $statusFilter = '';
}

// Role filter (staff tab) and account-type filter (parent/student tab).
$userRoleOptions = array_values(array_filter(
    $pdo->query('SELECT DISTINCT user_role FROM users ORDER BY user_role')->fetchAll(PDO::FETCH_COLUMN)
));
$roleFilter = $_GET['role'] ?? '';
if ($tab !== 'staff' || !in_array($roleFilter, $staffRoleOptions, true)) {
    $roleFilter = '';
}
$typeFilter = $_GET['type'] ?? '';
if ($tab !== 'accounts' || !in_array($typeFilter, $userRoleOptions, true)) {
    $typeFilter = '';
}

// Sorting — only whitelisted keys ever reach the SQL.
// Each column is [sql column, mode]: 'dir' = follow the chosen direction,
// 'inv' = inverted (so "ascending" status means Active first), 'asc' = fixed tie-breaker.
$staffSortMap = [
    'name'   => [['staff_last_name', 'dir'], ['staff_first_name', 'dir']],
    'email'  => [['staff_email', 'dir']],
    'role'   => [['staff_role', 'dir'], ['staff_last_name', 'asc']],
    'status' => [['staff_is_active', 'inv'], ['staff_last_name', 'asc']],
    'joined' => [['staff_created_at', 'dir']],
];
$userSortMap = [
    'name'     => [['u.user_last_name', 'dir'], ['u.user_first_name', 'dir']],
    'email'    => [['u.user_email', 'dir']],
    'type'     => [['u.user_role', 'dir'], ['u.user_last_name', 'asc']],
    'children' => [['child_count', 'dir'], ['u.user_last_name', 'asc']],
    'status'   => [['u.user_is_active', 'inv'], ['u.user_last_name', 'asc']],
    'joined'   => [['u.user_created_at', 'dir']],
];
$activeSortMap = ($tab === 'staff') ? $staffSortMap : $userSortMap;

$sortKey = $_GET['sort'] ?? '';
if (!isset($activeSortMap[$sortKey])) {
    $sortKey = '';
}
$sortDir = (($_GET['dir'] ?? '') === 'desc') ? 'desc' : 'asc';

function build_order_by(array $sortMap, string $key, string $dir, string $default): string {
    if (!isset($sortMap[$key])) {
        return $default;
    }
    $parts = [];
    foreach ($sortMap[$key] as [$column, $mode]) {
        if ($mode === 'asc') {
            $d = 'ASC';
        } elseif ($mode === 'inv') {
            $d = ($dir === 'asc') ? 'DESC' : 'ASC';
        } else {
            $d = strtoupper($dir);
        }
        $parts[] = "$column $d";
    }
    return implode(', ', $parts);
}

// ===== STAFF LIST =====
$staffList = [];
if ($tab === 'staff') {
    $staffSql = 'SELECT * FROM staff WHERE 1=1';
    $staffParams = [];
    if ($search !== '') {
        $staffSql .= ' AND (staff_first_name LIKE ? OR staff_last_name LIKE ? OR staff_email LIKE ?)';
        $staffParams = ["%$search%", "%$search%", "%$search%"];
    }
    if ($roleFilter !== '') {
        $staffSql .= ' AND staff_role = ?';
        $staffParams[] = $roleFilter;
    }
    if ($statusFilter !== '') {
        $staffSql .= ' AND staff_is_active = ' . ($statusFilter === 'active' ? '1' : '0');
    }
    $staffSql .= ' ORDER BY ' . build_order_by($staffSortMap, $sortKey, $sortDir, 'staff_is_active DESC, staff_last_name');
    $staffStmt = $pdo->prepare($staffSql);
    $staffStmt->execute($staffParams);
    $staffList = $staffStmt->fetchAll();
}

// ===== PARENT/STUDENT ACCOUNT LIST (with linked-children count) =====
$userList = [];
if ($tab === 'accounts') {
    $userSql = 'SELECT u.*, COUNT(us.us_student_id) AS child_count
                FROM users u
                LEFT JOIN user_students us ON us.us_user_id = u.user_id
                WHERE 1=1';
    $userParams = [];
    if ($search !== '') {
        $userSql .= ' AND (u.user_first_name LIKE ? OR u.user_last_name LIKE ? OR u.user_email LIKE ?)';
        $userParams = ["%$search%", "%$search%", "%$search%"];
    }
    if ($typeFilter !== '') {
        $userSql .= ' AND u.user_role = ?';
        $userParams[] = $typeFilter;
    }
    if ($statusFilter !== '') {
        $userSql .= ' AND u.user_is_active = ' . ($statusFilter === 'active' ? '1' : '0');
    }
    $userSql .= ' GROUP BY u.user_id ORDER BY ' . build_order_by($userSortMap, $sortKey, $sortDir, 'u.user_is_active DESC, u.user_last_name');
    $userStmt = $pdo->prepare($userSql);
    $userStmt->execute($userParams);
    $userList = $userStmt->fetchAll();
}

// ===== LINKED CHILDREN, per account shown above (for the link/unlink modal) =====
$linkedChildrenByUser = [];
if ($tab === 'accounts' && !empty($userList)) {
    $ids = array_column($userList, 'user_id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $childStmt = $pdo->prepare(
        "SELECT us.us_user_id, us.us_relationship, s.student_id, s.student_first_name, s.student_last_name, s.student_lrn
         FROM user_students us
         JOIN students s ON s.student_id = us.us_student_id
         WHERE us.us_user_id IN ($placeholders)
         ORDER BY s.student_last_name, s.student_first_name"
    );
    $childStmt->execute($ids);
    foreach ($childStmt->fetchAll() as $row) {
        $linkedChildrenByUser[(int) $row['us_user_id']][] = $row;
    }
}

// Totals for the tab badges (always unfiltered).
$staffTotal = (int) $pdo->query('SELECT COUNT(*) FROM staff')->fetchColumn();
$userTotal  = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();

$roleLabels = [
    'faculty' => 'Faculty', 'registrar' => 'Registrar', 'admissions' => 'Admissions',
    'treasury' => 'Treasury', 'principal' => 'Principal', 'ict_head' => 'ICT Head',
];
$relationshipLabels = ['self' => 'Self', 'father' => 'Father', 'mother' => 'Mother', 'guardian' => 'Guardian'];

$hasFilters = $search !== '' || $statusFilter !== '' || $roleFilter !== '' || $typeFilter !== '';
$shownCount = ($tab === 'staff') ? count($staffList) : count($userList);
$totalCount = ($tab === 'staff') ? $staffTotal : $userTotal;

// ----- URL helpers: keep search/filters/sort when clicking tabs & column headers -----
$baseParams = [
    'tab'    => $tab,
    'search' => $search,
    'status' => $statusFilter,
    'role'   => $roleFilter,
    'type'   => $typeFilter,
    'sort'   => $sortKey,
    'dir'    => $sortKey !== '' ? $sortDir : '',
];
$url = function (array $override = []) use ($baseParams): string {
    $params = array_filter(array_merge($baseParams, $override), function ($v) {
        return $v !== '' && $v !== null;
    });
    return '?' . http_build_query($params);
};
$blankFilters = ['search' => '', 'status' => '', 'role' => '', 'type' => '', 'sort' => '', 'dir' => ''];
$sortUrl = function (string $key) use ($sortKey, $sortDir, $url): string {
    $nextDir = ($sortKey === $key && $sortDir === 'asc') ? 'desc' : 'asc';
    return $url(['sort' => $key, 'dir' => $nextDir]);
};

// Renders one clickable, sortable <th> with an up/down indicator.
$sortableTh = function (string $key, string $label) use ($sortKey, $sortDir, $sortUrl): void {
    $isActive = ($sortKey === $key);
    $ariaSort = $isActive ? ($sortDir === 'asc' ? 'ascending' : 'descending') : 'none';
    if ($isActive && $sortDir === 'asc') {
        $arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-3 h-3 text-primary"><path d="m6 15 6-6 6 6" stroke-linecap="round" stroke-linejoin="round" /></svg>';
    } elseif ($isActive) {
        $arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" class="w-3 h-3 text-primary"><path d="m6 9 6 6 6-6" stroke-linecap="round" stroke-linejoin="round" /></svg>';
    } else {
        $arrow = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3 h-3 text-gray-300"><path d="m8 9 4-4 4 4M8 15l4 4 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>';
    }
    echo '<th class="px-5 py-3" aria-sort="' . $ariaSort . '">'
       . '<a href="' . htmlspecialchars($sortUrl($key)) . '" class="inline-flex items-center gap-1 hover:text-gray-800 transition-colors ' . ($isActive ? 'text-gray-800' : '') . '">'
       . htmlspecialchars($label) . $arrow
       . '</a></th>';
};

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <!--HEADER CARD-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6 flex items-start justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">User Management</h1>
      <p class="text-gray-500 text-sm md:text-base">Manage staff accounts and parent/student account access.</p>
    </div>
    <?php if ($tab === 'staff'): ?>
      <button type="button" onclick="document.getElementById('addStaffModal').classList.remove('hidden'); document.getElementById('addStaffModal').classList.add('flex');" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
        + Add Staff Account
      </button>
    <?php endif; ?>
  </div>

  <?php if ($message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>
  <?php if (!empty($errors)): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm space-y-1">
      <?php foreach ($errors as $error): ?><p><?= htmlspecialchars($error) ?></p><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <!--TABS-->
  <div class="inline-flex bg-gray-100 rounded-lg p-1 mb-6">
    <a href="<?= htmlspecialchars($url(['tab' => 'staff'] + $blankFilters)) ?>" <?= $tab === 'staff' ? 'aria-current="page"' : '' ?> class="flex items-center gap-2 px-4 py-2 text-sm rounded-md transition-colors <?= $tab === 'staff' ? 'bg-white text-primary font-semibold shadow-sm ring-1 ring-gray-200' : 'text-gray-500 font-medium hover:text-gray-700' ?>">
      Staff Accounts
      <span class="text-xs font-semibold px-1.5 py-0.5 rounded-md <?= $tab === 'staff' ? 'bg-primary/10 text-primary' : 'bg-gray-200 text-gray-600' ?>"><?= $staffTotal ?></span>
    </a>
    <a href="<?= htmlspecialchars($url(['tab' => 'accounts'] + $blankFilters)) ?>" <?= $tab === 'accounts' ? 'aria-current="page"' : '' ?> class="flex items-center gap-2 px-4 py-2 text-sm rounded-md transition-colors <?= $tab === 'accounts' ? 'bg-white text-primary font-semibold shadow-sm ring-1 ring-gray-200' : 'text-gray-500 font-medium hover:text-gray-700' ?>">
      Parent / Student Accounts
      <span class="text-xs font-semibold px-1.5 py-0.5 rounded-md <?= $tab === 'accounts' ? 'bg-primary/10 text-primary' : 'bg-gray-200 text-gray-600' ?>"><?= $userTotal ?></span>
    </a>
  </div>

  <!--FILTERS-->
  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
    <?php if ($sortKey !== ''): ?>
      <input type="hidden" name="sort" value="<?= htmlspecialchars($sortKey) ?>">
      <input type="hidden" name="dir" value="<?= htmlspecialchars($sortDir) ?>">
    <?php endif; ?>
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search by name or email</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Dela Cruz" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <?php if ($tab === 'staff'): ?>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Role</label>
        <select name="role" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="">All roles</option>
          <?php foreach ($staffRoleOptions as $r): ?>
            <option value="<?= $r ?>" <?= $roleFilter === $r ? 'selected' : '' ?>><?= htmlspecialchars($roleLabels[$r]) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php else: ?>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Account type</label>
        <select name="type" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="">All types</option>
          <?php foreach ($userRoleOptions as $t): ?>
            <option value="<?= htmlspecialchars($t) ?>" <?= $typeFilter === $t ? 'selected' : '' ?>><?= htmlspecialchars(ucfirst($t)) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
    <?php endif; ?>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
      <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All statuses</option>
        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
        <option value="inactive" <?= $statusFilter === 'inactive' ? 'selected' : '' ?>>Deactivated</option>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($hasFilters || $sortKey !== ''): ?>
      <a href="<?= htmlspecialchars($url($blankFilters)) ?>" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <?php if ($hasFilters): ?>
    <p class="text-xs text-gray-500 mb-3">Showing <?= $shownCount ?> of <?= $totalCount ?> accounts</p>
  <?php endif; ?>

  <?php if ($tab === 'staff'): ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <?php $sortableTh('name', 'Name'); ?>
            <?php $sortableTh('email', 'Email'); ?>
            <?php $sortableTh('role', 'Role'); ?>
            <?php $sortableTh('status', 'Status'); ?>
            <?php $sortableTh('joined', 'Joined'); ?>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (empty($staffList)): ?>
            <tr><td colspan="6" class="px-5 py-8 text-center text-gray-500">No staff accounts match your search.</td></tr>
          <?php endif; ?>
          <?php foreach ($staffList as $s): ?>
            <tr class="hover:bg-gray-50 <?= $s['staff_is_active'] ? '' : 'opacity-50' ?>">
              <td class="px-5 py-3 text-gray-900 font-medium"><?= htmlspecialchars($s['staff_first_name'] . ' ' . $s['staff_last_name']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= htmlspecialchars($s['staff_email']) ?></td>
              <td class="px-5 py-3">
                <form method="POST" class="inline-flex items-center gap-1.5">
                  <input type="hidden" name="action" value="update_staff_role">
                  <input type="hidden" name="staff_id" value="<?= $s['staff_id'] ?>">
                  <select name="role" onchange="this.form.submit()" class="text-xs border border-gray-300 rounded-md px-2 py-1 bg-white focus:outline-none focus:ring-1 focus:ring-primary" <?= $s['staff_id'] == $loggedInUserId ? 'disabled title="Change your own role from another ICT Head account"' : '' ?>>
                    <?php foreach ($staffRoleOptions as $r): ?>
                      <option value="<?= $r ?>" <?= $s['staff_role'] === $r ? 'selected' : '' ?>><?= htmlspecialchars($roleLabels[$r]) ?></option>
                    <?php endforeach; ?>
                  </select>
                </form>
              </td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-md <?= $s['staff_is_active'] ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?>">
                  <?= $s['staff_is_active'] ? 'ACTIVE' : 'DEACTIVATED' ?>
                </span>
              </td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars(date('M j, Y', strtotime($s['staff_created_at']))) ?></td>
              <td class="px-5 py-3 text-right">
                <?php if ($s['staff_id'] != $loggedInUserId): ?>
                  <form method="POST" class="inline-flex" onsubmit="return confirm('<?= $s['staff_is_active'] ? 'Deactivate' : 'Reactivate' ?> this staff account?');">
                    <input type="hidden" name="action" value="toggle_staff_active">
                    <input type="hidden" name="staff_id" value="<?= $s['staff_id'] ?>">
                    <button type="submit" class="text-xs font-medium px-3 py-1.5 rounded-lg border <?= $s['staff_is_active'] ? 'border-status-red-text text-status-red-text hover:bg-status-red-bg' : 'border-status-green-text text-status-green-text hover:bg-status-green-bg' ?> transition-colors">
                      <?= $s['staff_is_active'] ? 'Deactivate' : 'Reactivate' ?>
                    </button>
                  </form>
                <?php else: ?>
                  <span class="text-xs text-gray-400">This is you</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <?php $sortableTh('name', 'Name'); ?>
            <?php $sortableTh('email', 'Email'); ?>
            <?php $sortableTh('type', 'Account Type'); ?>
            <?php $sortableTh('children', 'Linked Children'); ?>
            <?php $sortableTh('status', 'Status'); ?>
            <?php $sortableTh('joined', 'Joined'); ?>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (empty($userList)): ?>
            <tr><td colspan="7" class="px-5 py-8 text-center text-gray-500">No accounts match your search.</td></tr>
          <?php endif; ?>
          <?php foreach ($userList as $u): ?>
            <tr class="hover:bg-gray-50 <?= $u['user_is_active'] ? '' : 'opacity-50' ?>">
              <td class="px-5 py-3 text-gray-900 font-medium"><?= htmlspecialchars($u['user_first_name'] . ' ' . $u['user_last_name']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= htmlspecialchars($u['user_email']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= htmlspecialchars(ucfirst($u['user_role'])) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= (int) $u['child_count'] ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-md <?= $u['user_is_active'] ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?>">
                  <?= $u['user_is_active'] ? 'ACTIVE' : 'DEACTIVATED' ?>
                </span>
              </td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars(date('M j, Y', strtotime($u['user_created_at']))) ?></td>
              <td class="px-5 py-3 text-right">
                <div class="inline-flex items-center gap-2">
                  <button type="button" onclick="document.getElementById('manageChildrenModal<?= $u['user_id'] ?>').classList.remove('hidden'); document.getElementById('manageChildrenModal<?= $u['user_id'] ?>').classList.add('flex');" class="text-xs font-medium px-3 py-1.5 rounded-lg border border-gray-300 text-gray-700 hover:bg-gray-50 transition-colors">
                    Manage Children
                  </button>
                  <form method="POST" class="inline-flex" onsubmit="return confirm('<?= $u['user_is_active'] ? 'Deactivate' : 'Reactivate' ?> this account?');">
                    <input type="hidden" name="action" value="toggle_user_active">
                    <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                    <button type="submit" class="text-xs font-medium px-3 py-1.5 rounded-lg border <?= $u['user_is_active'] ? 'border-status-red-text text-status-red-text hover:bg-status-red-bg' : 'border-status-green-text text-status-green-text hover:bg-status-green-bg' ?> transition-colors">
                      <?= $u['user_is_active'] ? 'Deactivate' : 'Reactivate' ?>
                    </button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="text-xs text-gray-400 mt-3">
      Deactivating a parent/student account blocks their login but keeps their enrollment, payment, and document history intact - use this once a student has graduated or a family has left the school.
    </p>

    <!--PER-ROW "MANAGE CHILDREN" MODALS-->
    <?php foreach ($userList as $u): ?>
      <div id="manageChildrenModal<?= $u['user_id'] ?>" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50">
        <div class="bg-white rounded-xl w-full max-w-md p-6">
          <div class="flex items-start justify-between mb-4">
            <div>
              <h3 class="text-lg font-bold text-gray-900">Manage Children</h3>
              <p class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($u['user_first_name'] . ' ' . $u['user_last_name']) ?> · <?= htmlspecialchars(ucfirst($u['user_role'])) ?> account</p>
            </div>
            <button type="button" onclick="document.getElementById('manageChildrenModal<?= $u['user_id'] ?>').classList.add('hidden'); document.getElementById('manageChildrenModal<?= $u['user_id'] ?>').classList.remove('flex');" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
          </div>

          <?php $linkedChildren = $linkedChildrenByUser[(int) $u['user_id']] ?? []; ?>
          <?php if (empty($linkedChildren)): ?>
            <p class="text-sm text-gray-500 mb-4">No children linked to this account yet.</p>
          <?php else: ?>
            <div class="space-y-2 mb-4">
              <?php foreach ($linkedChildren as $child): ?>
                <div class="flex items-center justify-between gap-3 border border-gray-200 rounded-lg px-3 py-2">
                  <div class="min-w-0">
                    <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($child['student_first_name'] . ' ' . $child['student_last_name']) ?></p>
                    <p class="text-xs text-gray-500">LRN <?= htmlspecialchars($child['student_lrn']) ?> · <?= htmlspecialchars($relationshipLabels[$child['us_relationship']] ?? ucfirst($child['us_relationship'])) ?></p>
                  </div>
                  <form method="POST" onsubmit="return confirm('Unlink this student from the account?');">
                    <input type="hidden" name="action" value="unlink_student">
                    <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                    <input type="hidden" name="student_id" value="<?= $child['student_id'] ?>">
                    <button type="submit" class="text-xs font-medium px-2.5 py-1 rounded-md border border-status-red-text text-status-red-text hover:bg-status-red-bg transition-colors shrink-0">Unlink</button>
                  </form>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="POST" class="border-t border-gray-200 pt-4 space-y-3">
            <input type="hidden" name="action" value="link_student">
            <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
            <p class="text-xs font-semibold text-gray-500 tracking-wide">LINK A STUDENT TO THIS ACCOUNT</p>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">Student LRN</label>
              <input type="text" name="lrn" required maxlength="12" inputmode="numeric" oninput="this.value=this.value.replace(/[^0-9]/g,'')" placeholder="12-digit LRN" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            </div>
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">Relationship</label>
              <select name="relationship" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
                <option value="">Select</option>
                <?php if ($u['user_role'] === 'student'): ?>
                  <option value="self">Self</option>
                <?php endif; ?>
                <option value="father">Father</option>
                <option value="mother">Mother</option>
                <option value="guardian">Guardian</option>
              </select>
            </div>
            <button type="submit" class="w-full bg-primary hover:bg-primary-hover text-white font-medium text-sm py-2 rounded-lg transition-colors">Link Student</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</div>

<div id="addStaffModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50">
  <div class="bg-white rounded-xl w-full max-w-md p-6">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900">Add Staff Account</h3>
      <button type="button" onclick="document.getElementById('addStaffModal').classList.add('hidden'); document.getElementById('addStaffModal').classList.remove('flex');" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="action" value="add_staff">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">First Name</label>
          <input type="text" name="first_name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Last Name</label>
          <input type="text" name="last_name" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        </div>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
        <input type="email" name="email" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Role</label>
        <select name="role" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="">Select a role</option>
          <?php foreach ($staffRoleOptions as $r): ?>
            <option value="<?= $r ?>"><?= htmlspecialchars($roleLabels[$r]) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Temporary Password</label>
        <input type="text" name="password" required minlength="8" placeholder="At least 8 characters" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <p class="text-xs text-gray-400 mt-1">Share this with the new staff member direcy — there's no reset-password flow yet, so they'll need to log in with exactly this.</p>
      </div>
      <button type="submit" class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors mt-2">Create Staff Account</button>
    </form>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'User Management — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>