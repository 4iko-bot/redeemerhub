<?php
// Teaching Load — who teaches which subject in each section (Registrar / Principal).
$allowedRoles = ['registrar', 'principal'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/school_year.php';
require_once __DIR__ . '/../includes/curriculum.php';

$message = '';
$errors = [];

$years = $pdo->query('SELECT sy_id, sy_label FROM school_years ORDER BY sy_start_date DESC')->fetchAll();
$currentSy = get_current_school_year($pdo);
$syId = (int) ($_REQUEST['sy'] ?? $currentSy['sy_id']);
$syLabel = '';
foreach ($years as $y) { if ((int) $y['sy_id'] === $syId) $syLabel = $y['sy_label']; }
if ($syLabel === '') { $syId = (int) $currentSy['sy_id']; $syLabel = $currentSy['sy_label']; }

$teachers = $pdo->query("SELECT staff_id, staff_first_name, staff_last_name FROM staff WHERE staff_role = 'faculty' AND staff_is_active = 1 ORDER BY staff_last_name, staff_first_name")->fetchAll();
$teacherIds = array_map('intval', array_column($teachers, 'staff_id'));

$secStmt = $pdo->prepare(
    "SELECT s.* FROM sections s JOIN grade_levels gl ON gl.gl_name = s.section_grade_level
     WHERE s.section_sy_id = ? ORDER BY gl.gl_sort, s.section_strand, s.section_name"
);
$secStmt->execute([$syId]);
$sections = $secStmt->fetchAll();
$sectionById = [];
foreach ($sections as $s) $sectionById[(int) $s['section_id']] = $s;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_load') {
    $secId = (int) ($_POST['section_id'] ?? 0);
    if (!isset($sectionById[$secId])) {
        $errors[] = 'Section not found.';
    } else {
        $sec = $sectionById[$secId];
        $valid = array_map('intval', array_column(get_curriculum_subjects($pdo, $sec['section_grade_level'], $sec['section_strand']), 'subject_id'));
        $up = $pdo->prepare('INSERT INTO section_subjects (ss_section_id, ss_subject_id, ss_staff_id) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE ss_staff_id = VALUES(ss_staff_id)');
        $n = 0;
        foreach ((array) ($_POST['teacher'] ?? []) as $subId => $staffId) {
            $subId = (int) $subId; $staffId = (int) $staffId;
            if (!in_array($subId, $valid, true)) continue;
            $up->execute([$secId, $subId, in_array($staffId, $teacherIds, true) ? $staffId : null]);
            $n++;
        }
        $message = 'Saved teaching load for ' . $sec['section_grade_level'] . ' – ' . $sec['section_name'] . '.';
    }
}

$assigned = [];
if ($sections) {
    $a = $pdo->prepare('SELECT ss_section_id, ss_subject_id, ss_staff_id FROM section_subjects WHERE ss_section_id IN (' . implode(',', array_keys($sectionById)) . ')');
    $a->execute();
    foreach ($a->fetchAll() as $r) $assigned[(int) $r['ss_section_id']][(int) $r['ss_subject_id']] = (int) $r['ss_staff_id'];
}

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Teaching Load', 'Choose the teacher for each subject in each section. Teachers see their classes under My Classes and encode grades there.') ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?= ui_alert_list('error', $errors) ?>

  <form method="GET" class="<?= UI_CARD ?> p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div>
      <label class="<?= UI_LABEL ?>">School year</label>
      <select name="sy" class="<?= UI_INPUT ?>" onchange="this.form.submit()">
        <?php foreach ($years as $y): ?>
          <option value="<?= (int) $y['sy_id'] ?>" <?= (int) $y['sy_id'] === $syId ? 'selected' : '' ?>><?= htmlspecialchars($y['sy_label']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </form>

  <?php if (!$teachers): ?>
    <?= ui_alert('warning', 'No active faculty accounts yet. The ICT Head can add them under User Management → Employees.') ?>
  <?php endif; ?>

  <?php if (!$sections): ?>
    <div class="<?= UI_EMPTY ?>"><p class="text-gray-500">No sections exist for S.Y. <?= htmlspecialchars($syLabel) ?> yet. Create them under Sections first.</p></div>
  <?php endif; ?>

  <div class="space-y-6">
  <?php foreach ($sections as $sec):
      $secId = (int) $sec['section_id'];
      $subjects = get_curriculum_subjects($pdo, $sec['section_grade_level'], $sec['section_strand']);
      $done = 0;
      foreach ($subjects as $sub) if (!empty($assigned[$secId][(int) $sub['subject_id']])) $done++;
  ?>
    <form method="POST" class="<?= UI_CARD ?> overflow-hidden">
      <input type="hidden" name="action" value="save_load">
      <input type="hidden" name="section_id" value="<?= $secId ?>">
      <input type="hidden" name="sy" value="<?= $syId ?>">
      <div class="p-6 pb-4 flex items-start justify-between gap-3 flex-wrap">
        <div>
          <h2 class="text-lg font-bold text-gray-900"><?= htmlspecialchars($sec['section_grade_level'] . ' – ' . $sec['section_name']) ?></h2>
          <p class="text-sm text-gray-500"><?= $sec['section_strand'] ? htmlspecialchars($sec['section_strand']) . ' · ' : '' ?><?= $done ?> of <?= count($subjects) ?> subjects have a teacher</p>
        </div>
        <?php if ($subjects && $teachers): ?><button type="submit" class="<?= UI_BTN_PRIMARY ?>">Save</button><?php endif; ?>
      </div>
      <div class="border-t border-gray-200 overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>"><th class="<?= UI_TH ?>">Subject</th><th class="<?= UI_TH ?>">Teacher</th></tr></thead>
          <tbody class="divide-y divide-gray-200">
            <?php foreach ($subjects as $sub): $cur = $assigned[$secId][(int) $sub['subject_id']] ?? 0; ?>
              <tr class="hover:bg-gray-50">
                <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($sub['subject_name']) ?></td>
                <td class="<?= UI_TD ?>">
                  <select name="teacher[<?= (int) $sub['subject_id'] ?>]" class="<?= UI_INPUT ?> w-full max-w-xs">
                    <option value="0">— Not assigned —</option>
                    <?php foreach ($teachers as $t): ?>
                      <option value="<?= (int) $t['staff_id'] ?>" <?= $cur === (int) $t['staff_id'] ? 'selected' : '' ?>><?= htmlspecialchars($t['staff_last_name'] . ', ' . $t['staff_first_name']) ?></option>
                    <?php endforeach; ?>
                  </select>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$subjects): ?>
              <tr><td colspan="2" class="px-5 py-8 text-center text-gray-500">No subjects in the curriculum for this grade level<?= $sec['section_strand'] ? ' and cluster' : '' ?> yet. Add them under Curriculum.</td></tr>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </form>
  <?php endforeach; ?>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Teaching Load — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
