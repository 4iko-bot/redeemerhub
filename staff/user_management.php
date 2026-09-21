<?php
$allowedRoles = ['ict_head'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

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
}

//  TAB / FILTERS 
$tab = $_GET['tab'] ?? 'staff';
$search = trim($_GET['search'] ?? '');

//  STAFF LIST 
$staffSql = "SELECT * FROM staff WHERE 1=1";
$staffParams = [];
if ($search !== '' && $tab === 'staff') {
    $staffSql .= ' AND (staff_first_name LIKE ? OR staff_last_name LIKE ? OR staff_email LIKE ?)';
    $staffParams = ["%$search%", "%$search%", "%$search%"];
}
$staffSql .= ' ORDER BY staff_is_active DESC, staff_last_name';
$staffStmt = $pdo->prepare($staffSql);
$staffStmt->execute($staffParams);
$staffList = $staffStmt->fetchAll();

// PARENT/STUDENT ACCOUNT LIST (with linked-children count)
$userSql = "SELECT u.*, COUNT(us.us_student_id) AS child_count
            FROM users u
            LEFT JOIN user_students us ON us.us_user_id = u.user_id
            WHERE 1=1";
$userParams = [];
if ($search !== '' && $tab === 'accounts') {
    $userSql .= ' AND (u.user_first_name LIKE ? OR u.user_last_name LIKE ? OR u.user_email LIKE ?)';
    $userParams = ["%$search%", "%$search%", "%$search%"];
}
$userSql .= ' GROUP BY u.user_id ORDER BY u.user_is_active DESC, u.user_last_name';
$userStmt = $pdo->prepare($userSql);
$userStmt->execute($userParams);
$userList = $userStmt->fetchAll();

$roleLabels = [
    'faculty' => 'Faculty', 'registrar' => 'Registrar', 'admissions' => 'Admissions',
    'treasury' => 'Treasury', 'principal' => 'Principal', 'ict_head' => 'ICT Head',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="flex items-start justify-between gap-4 flex-wrap mb-6">
    <div>
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900">User Management</h1>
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

  <div class="flex gap-2 mb-6 border-b border-gray-200">
    <a href="?tab=staff" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px <?= $tab === 'staff' ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">Staff Accounts</a>
    <a href="?tab=accounts" class="px-4 py-2.5 text-sm font-medium border-b-2 -mb-px <?= $tab === 'accounts' ? 'border-primary text-primary' : 'border-transparent text-gray-500 hover:text-gray-700' ?>">Parent / Student Accounts</a>
  </div>

  <form method="GET" class="mb-5">
    <input type="hidden" name="tab" value="<?= htmlspecialchars($tab) ?>">
    <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="Search by name or email..." class="w-full max-w-sm border border-gray-300 rounded-lg px-4 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
  </form>

  <?php if ($tab === 'staff'): ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
          <tr>
            <th class="text-left px-5 py-3 font-semibold">Name</th>
            <th class="text-left px-5 py-3 font-semibold">Email</th>
            <th class="text-left px-5 py-3 font-semibold">Role</th>
            <th class="text-left px-5 py-3 font-semibold">Status</th>
            <th class="text-left px-5 py-3 font-semibold">Joined</th>
            <th class="text-right px-5 py-3 font-semibold">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (empty($staffList)): ?>
            <tr><td colspan="6" class="px-5 py-8 text-center text-gray-500">No staff accounts found.</td></tr>
          <?php endif; ?>
          <?php foreach ($staffList as $s): ?>
            <tr class="<?= $s['staff_is_active'] ? '' : 'opacity-50' ?>">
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
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
          <tr>
            <th class="text-left px-5 py-3 font-semibold">Name</th>
            <th class="text-left px-5 py-3 font-semibold">Email</th>
            <th class="text-left px-5 py-3 font-semibold">Account Type</th>
            <th class="text-left px-5 py-3 font-semibold">Linked Children</th>
            <th class="text-left px-5 py-3 font-semibold">Status</th>
            <th class="text-left px-5 py-3 font-semibold">Joined</th>
            <th class="text-right px-5 py-3 font-semibold">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (empty($userList)): ?>
            <tr><td colspan="7" class="px-5 py-8 text-center text-gray-500">No accounts found.</td></tr>
          <?php endif; ?>
          <?php foreach ($userList as $u): ?>
            <tr class="<?= $u['user_is_active'] ? '' : 'opacity-50' ?>">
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
                <form method="POST" class="inline-flex" onsubmit="return confirm('<?= $u['user_is_active'] ? 'Deactivate' : 'Reactivate' ?> this account?');">
                  <input type="hidden" name="action" value="toggle_user_active">
                  <input type="hidden" name="user_id" value="<?= $u['user_id'] ?>">
                  <button type="submit" class="text-xs font-medium px-3 py-1.5 rounded-lg border <?= $u['user_is_active'] ? 'border-status-red-text text-status-red-text hover:bg-status-red-bg' : 'border-status-green-text text-status-green-text hover:bg-status-green-bg' ?> transition-colors">
                    <?= $u['user_is_active'] ? 'Deactivate' : 'Reactivate' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <p class="text-xs text-gray-400 mt-3">
      Deactivating a parent/student account blocks their login but keeps their enrollment, payment, and document history intact — use this once a student has graduated or a family has left the school.
    </p>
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
        <p class="text-xs text-gray-400 mt-1">Share this with the new staff member directly — there's no reset-password flow yet, so they'll need to log in with exactly this.</p>
      </div>
      <button type="submit" class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors mt-2">Create Staff Account</button>
    </form>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'User Management — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>
