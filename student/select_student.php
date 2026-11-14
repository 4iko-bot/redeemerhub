<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';

//HANDLE SWITCH =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['switch_to'])) {
    $targetId = (int) $_POST['switch_to'];
    if (set_active_student($pdo, $loggedInUserId, $targetId)) {
        header('Location: enrollment.php');
        exit;
    }
    header('Location: select_student.php?error=not_yours');
    exit;
}

$currentSy = get_current_school_year($pdo);
$children = get_linked_students($pdo, $loggedInUserId);

// Pull this school year's enrollment status for each linked child, so the
// switcher shows something more useful than just a name.
$statusByStudent = [];
if (!empty($children)) {
    $ids = array_column($children, 'student_id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "SELECT enrollment_student_id, enrollment_status, enrollment_grade_level
         FROM enrollments WHERE enrollment_sy_id = ? AND enrollment_student_id IN ($placeholders)"
    );
    $stmt->execute(array_merge([$currentSy['sy_id']], $ids));
    foreach ($stmt->fetchAll() as $row) {
        $statusByStudent[(int) $row['enrollment_student_id']] = $row;
    }
}

$activeStudentId = get_active_student_id();

ob_start();
?>
<div class="p-6 md:p-8 max-w-3xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Your Children</h1>
    <p class="text-gray-500 text-sm md:text-base">Switch between children linked to your account, or start a new enrollment. If your child already has a record but it's not showing here, contact the ICT office to have it linked to your account.</p>
  </div>

  <?php if (isset($_GET['error'])): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      That child isn't linked to your account.
    </div>
  <?php endif; ?>

  <div class="space-y-4 mb-6">
    <?php foreach ($children as $child): ?>
      <?php
        $status = $statusByStudent[$child['student_id']] ?? null;
        $isActive = $activeStudentId === (int) $child['student_id'];
      ?>
      <div class="bg-card border rounded-xl p-5 flex items-center justify-between gap-4 flex-wrap <?= $isActive ? 'border-primary' : 'border-gray-200' ?>">
        <div class="min-w-0">
          <p class="font-semibold text-gray-900">
            <?= htmlspecialchars($child['student_first_name'] . ' ' . $child['student_last_name']) ?>
            <?php if ($isActive): ?><span class="text-xs font-semibold text-primary ml-2">CURRENTLY VIEWING</span><?php endif; ?>
          </p>
          <p class="text-xs text-gray-500 mt-0.5">
            LRN: <?= htmlspecialchars($child['student_lrn']) ?>
            <?php if ($status): ?>
              · <?= htmlspecialchars($status['enrollment_grade_level']) ?>
              · Status: <?= htmlspecialchars(strtoupper($status['enrollment_status'])) ?>
            <?php else: ?>
              · No enrollment on file for S.Y. <?= htmlspecialchars($currentSy['sy_label']) ?> yet
            <?php endif; ?>
          </p>
        </div>
        <?php if (!$isActive): ?>
          <form method="POST">
            <input type="hidden" name="switch_to" value="<?= $child['student_id'] ?>">
            <button type="submit" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">
              Switch to this child
            </button>
          </form>
        <?php else: ?>
          <a href="enrollment.php" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
            Go to Enrollment
          </a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>

    <?php if (empty($children)): ?>
      <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
        <p class="text-sm text-gray-500">No children linked to your account yet.</p>
      </div>
    <?php endif; ?>
  </div>

  <a href="enrollment.php?new=1" class="block w-full text-center bg-forest hover:bg-forest-hover text-white font-medium py-3 rounded-lg transition-colors">
    + Add / Enroll Another Child
  </a>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Your Children — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>