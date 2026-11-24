<?php
// Class roster — students in one section. Faculty can open sections they advise or teach in.
$allowedRoles = ['faculty'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$secId = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare('SELECT s.*, sy.sy_label FROM sections s JOIN school_years sy ON sy.sy_id = s.section_sy_id WHERE s.section_id = ?');
$stmt->execute([$secId]);
$sec = $stmt->fetch();

$allowed = false;
if ($sec) {
    if ($loggedInUserRole === 'ict_head' || (int) $sec['section_adviser_staff_id'] === (int) $loggedInUserId) {
        $allowed = true;
    } else {
        $t = $pdo->prepare('SELECT 1 FROM section_subjects WHERE ss_section_id = ? AND ss_staff_id = ? LIMIT 1');
        $t->execute([$secId, $loggedInUserId]);
        $allowed = (bool) $t->fetchColumn();
    }
}
if (!$sec || !$allowed) { header('Location: my_classes.php'); exit; }

$m = $pdo->prepare(
    "SELECT s.student_lrn, s.student_last_name, s.student_first_name, s.student_middle_name, s.student_sex
     FROM enrollments e JOIN students s ON s.student_id = e.enrollment_student_id
     WHERE e.enrollment_section_id = ? ORDER BY s.student_last_name, s.student_first_name"
);
$m->execute([$secId]);
$students = $m->fetchAll();
$isAdviser = (int) $sec['section_adviser_staff_id'] === (int) $loggedInUserId;

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header(
      $sec['section_grade_level'] . ' – ' . $sec['section_name'],
      'Class roster · S.Y. ' . htmlspecialchars($sec['sy_label']) . ($sec['section_strand'] ? ' · ' . htmlspecialchars($sec['section_strand']) : ''),
      '<a href="my_classes.php" class="' . UI_BTN_NEUTRAL . '">← Back to My Classes</a>'
  ) ?>

  <div class="<?= UI_CARD ?> overflow-hidden">
    <div class="p-6 pb-4 flex items-center justify-between gap-3 flex-wrap">
      <h2 class="text-lg font-bold text-gray-900"><?= count($students) ?> student<?= count($students) === 1 ? '' : 's' ?></h2>
      <?php if ($isAdviser): ?><?= ui_badge('green', 'You are the adviser') ?><?php endif; ?>
    </div>
    <div class="border-t border-gray-200 overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>">
          <th class="<?= UI_TH ?> w-12">#</th><th class="<?= UI_TH ?>">Name</th><th class="<?= UI_TH ?>">LRN</th><th class="<?= UI_TH ?>">Sex</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-200">
          <?php foreach ($students as $i => $s): ?>
            <tr class="hover:bg-gray-50">
              <td class="<?= UI_TD ?> text-gray-500"><?= $i + 1 ?></td>
              <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($s['student_last_name'] . ', ' . $s['student_first_name'] . ($s['student_middle_name'] ? ' ' . mb_substr($s['student_middle_name'], 0, 1) . '.' : '')) ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars($s['student_lrn']) ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars((string) ($s['student_sex'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$students): ?><tr><td colspan="4" class="px-5 py-8 text-center text-gray-500">No students have been placed in this section yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Class Roster — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
