<?php
// My Classes — a teacher's advisory section and the subjects they teach this school year.
$allowedRoles = ['faculty'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';

$currentSy = get_current_school_year($pdo);

$adv = $pdo->prepare(
    "SELECT s.section_id, s.section_name, s.section_grade_level, s.section_strand,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_section_id = s.section_id) AS n
     FROM sections s JOIN grade_levels gl ON gl.gl_name = s.section_grade_level
     WHERE s.section_adviser_staff_id = ? AND s.section_sy_id = ? ORDER BY gl.gl_sort, s.section_name"
);
$adv->execute([$loggedInUserId, $currentSy['sy_id']]);
$advisory = $adv->fetchAll();

$cls = $pdo->prepare(
    "SELECT ss.ss_subject_id, sub.subject_name, s.section_id, s.section_name, s.section_grade_level, s.section_strand,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_section_id = s.section_id) AS n
     FROM section_subjects ss
     JOIN sections s ON s.section_id = ss.ss_section_id
     JOIN grade_levels gl ON gl.gl_name = s.section_grade_level
     JOIN subjects sub ON sub.subject_id = ss.ss_subject_id
     WHERE ss.ss_staff_id = ? AND s.section_sy_id = ?
     ORDER BY gl.gl_sort, s.section_name, sub.subject_name"
);
$cls->execute([$loggedInUserId, $currentSy['sy_id']]);
$classes = $cls->fetchAll();

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('My Classes', 'Your advisory section and the subjects you teach for S.Y. ' . htmlspecialchars($currentSy['sy_label']) . '.') ?>

  <?php if (!$advisory && !$classes): ?>
    <div class="<?= UI_EMPTY ?>">
      <p class="text-gray-900 font-semibold mb-1">No classes assigned yet</p>
      <p class="text-sm text-gray-500">The Registrar or Principal assigns teachers under Teaching Load. Check back once that's done.</p>
    </div>
  <?php endif; ?>

  <?php if ($advisory): ?>
  <div class="<?= UI_CARD ?> overflow-hidden mb-6">
    <div class="p-6 pb-4">
      <h2 class="text-lg font-bold text-gray-900">Advisory</h2>
      <p class="text-sm text-gray-500">Sections where you are the class adviser.</p>
    </div>
    <div class="border-t border-gray-200 overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>">
          <th class="<?= UI_TH ?>">Section</th><th class="<?= UI_TH ?>">Cluster</th><th class="<?= UI_TH ?>">Students</th><th class="<?= UI_TH ?> text-right">Action</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-200">
          <?php foreach ($advisory as $a): ?>
            <tr class="hover:bg-gray-50">
              <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($a['section_grade_level'] . ' – ' . $a['section_name']) ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= $a['section_strand'] ? htmlspecialchars($a['section_strand']) : '—' ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= (int) $a['n'] ?></td>
              <td class="<?= UI_TD ?> text-right"><a href="class_roster.php?id=<?= (int) $a['section_id'] ?>" class="<?= UI_BTN_OUTLINE_SM ?>">View roster</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

  <?php if ($classes): ?>
  <div class="<?= UI_CARD ?> overflow-hidden">
    <div class="p-6 pb-4">
      <h2 class="text-lg font-bold text-gray-900">Subjects I Teach</h2>
      <p class="text-sm text-gray-500">Open a class to encode grades.</p>
    </div>
    <div class="border-t border-gray-200 overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>">
          <th class="<?= UI_TH ?>">Subject</th><th class="<?= UI_TH ?>">Section</th><th class="<?= UI_TH ?>">Students</th><th class="<?= UI_TH ?> text-right">Action</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-200">
          <?php foreach ($classes as $c): ?>
            <tr class="hover:bg-gray-50">
              <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($c['subject_name']) ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars($c['section_grade_level'] . ' – ' . $c['section_name']) ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= (int) $c['n'] ?></td>
              <td class="<?= UI_TD ?> text-right">
                <div class="flex justify-end gap-2">
                  <a href="class_roster.php?id=<?= (int) $c['section_id'] ?>" class="<?= UI_BTN_NEUTRAL_SM ?>">Roster</a>
                  <a href="grade_entry.php?section=<?= (int) $c['section_id'] ?>&subject=<?= (int) $c['ss_subject_id'] ?>" class="<?= UI_BTN_PRIMARY_SM ?>">Encode grades</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'My Classes — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
