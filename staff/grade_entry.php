<?php
// Grade entry — a teacher encodes one term's grades for one subject in one section.
$allowedRoles = ['faculty'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

const GRADE_TERMS = ['1st' => '1st Term', '2nd' => '2nd Term', '3rd' => '3rd Term'];

$secId = (int) ($_REQUEST['section'] ?? 0);
$subId = (int) ($_REQUEST['subject'] ?? 0);
$term  = $_REQUEST['term'] ?? '1st';
if (!isset(GRADE_TERMS[$term])) $term = '1st';

$stmt = $pdo->prepare(
    'SELECT s.*, sy.sy_label, sub.subject_name, ss.ss_staff_id
     FROM section_subjects ss
     JOIN sections s ON s.section_id = ss.ss_section_id
     JOIN school_years sy ON sy.sy_id = s.section_sy_id
     JOIN subjects sub ON sub.subject_id = ss.ss_subject_id
     WHERE ss.ss_section_id = ? AND ss.ss_subject_id = ?'
);
$stmt->execute([$secId, $subId]);
$cls = $stmt->fetch();
if (!$cls || ($loggedInUserRole !== 'ict_head' && (int) $cls['ss_staff_id'] !== (int) $loggedInUserId)) {
    header('Location: my_classes.php'); exit;
}

$m = $pdo->prepare(
    "SELECT e.enrollment_id, s.student_lrn, s.student_last_name, s.student_first_name, s.student_middle_name
     FROM enrollments e JOIN students s ON s.student_id = e.enrollment_student_id
     WHERE e.enrollment_section_id = ? AND e.enrollment_standing = 'enrolled'
     ORDER BY s.student_last_name, s.student_first_name"
);
$m->execute([$secId]);
$students = $m->fetchAll();
$validIds = array_map('intval', array_column($students, 'enrollment_id'));

$message = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_grades') {
    $save = $pdo->prepare(
        'INSERT INTO student_grades (grade_enrollment_id, grade_subject_id, grade_quarter, grade_value, grade_encoded_by) VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE grade_value = VALUES(grade_value), grade_encoded_by = VALUES(grade_encoded_by)'
    );
    $clear = $pdo->prepare('DELETE FROM student_grades WHERE grade_enrollment_id = ? AND grade_subject_id = ? AND grade_quarter = ?');
    $saved = 0;
    foreach ((array) ($_POST['grade'] ?? []) as $eid => $raw) {
        $eid = (int) $eid;
        if (!in_array($eid, $validIds, true)) continue;
        $raw = trim((string) $raw);
        if ($raw === '') { $clear->execute([$eid, $subId, $term]); continue; }
        if (!is_numeric($raw) || (float) $raw < 0 || (float) $raw > 100) {
            $errors[] = 'Grades must be numbers from 0 to 100 (got "' . $raw . '").';
            continue;
        }
        $save->execute([$eid, $subId, $term, round((float) $raw, 2), $loggedInUserId]);
        $saved++;
    }
    if (!$errors) $message = "Saved $saved grade" . ($saved === 1 ? '' : 's') . ' for ' . GRADE_TERMS[$term] . '.';
}

$g = $pdo->prepare('SELECT grade_enrollment_id, grade_value FROM student_grades WHERE grade_subject_id = ? AND grade_quarter = ? AND grade_enrollment_id IN (' . ($validIds ? implode(',', $validIds) : '0') . ')');
$g->execute([$subId, $term]);
$grades = [];
foreach ($g->fetchAll() as $r) $grades[(int) $r['grade_enrollment_id']] = $r['grade_value'];

$filled = count($grades);

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header(
      $cls['subject_name'] . ' — ' . $cls['section_grade_level'] . ' ' . $cls['section_name'],
      'Grade entry · S.Y. ' . htmlspecialchars($cls['sy_label']),
      '<a href="my_classes.php" class="' . UI_BTN_NEUTRAL . '">← Back to My Classes</a>'
  ) ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?= ui_alert_list('error', $errors) ?>

  <!-- Term tabs -->
  <div class="inline-flex gap-1 bg-gray-100 rounded-lg p-1 mb-6">
    <?php foreach (GRADE_TERMS as $key => $label): $on = $key === $term; ?>
      <a href="?section=<?= $secId ?>&subject=<?= $subId ?>&term=<?= $key ?>"
         class="px-4 py-2 text-sm rounded-md transition-colors <?= $on ? 'bg-white text-primary font-semibold shadow-sm ring-1 ring-gray-200' : 'text-gray-500 font-medium hover:text-gray-700' ?>"
         <?= $on ? 'aria-current="page"' : '' ?>><?= htmlspecialchars($label) ?></a>
    <?php endforeach; ?>
  </div>

  <form method="POST" class="<?= UI_CARD ?> overflow-hidden">
    <input type="hidden" name="action" value="save_grades">
    <input type="hidden" name="section" value="<?= $secId ?>">
    <input type="hidden" name="subject" value="<?= $subId ?>">
    <input type="hidden" name="term" value="<?= htmlspecialchars($term) ?>">
    <div class="p-6 pb-4 flex items-center justify-between gap-3 flex-wrap">
      <div>
        <h2 class="text-lg font-bold text-gray-900"><?= htmlspecialchars(GRADE_TERMS[$term]) ?></h2>
        <p class="text-sm text-gray-500"><?= $filled ?> of <?= count($students) ?> graded · enter 0–100, leave blank if not yet graded.</p>
      </div>
      <?php if ($students): ?><button type="submit" class="<?= UI_BTN_PRIMARY ?>">Save grades</button><?php endif; ?>
    </div>
    <div class="border-t border-gray-200 overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>">
          <th class="<?= UI_TH ?> w-12">#</th><th class="<?= UI_TH ?>">Student</th><th class="<?= UI_TH ?>">LRN</th><th class="<?= UI_TH ?> w-40">Grade</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-200">
          <?php foreach ($students as $i => $s): $eid = (int) $s['enrollment_id']; ?>
            <tr class="hover:bg-gray-50">
              <td class="<?= UI_TD ?> text-gray-500"><?= $i + 1 ?></td>
              <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($s['student_last_name'] . ', ' . $s['student_first_name']) ?></td>
              <td class="<?= UI_TD ?> text-gray-700"><?= htmlspecialchars($s['student_lrn']) ?></td>
              <td class="<?= UI_TD ?>"><input type="number" step="0.01" min="0" max="100" name="grade[<?= $eid ?>]" value="<?= isset($grades[$eid]) ? htmlspecialchars(rtrim(rtrim((string) $grades[$eid], '0'), '.')) : '' ?>" aria-label="Grade for <?= htmlspecialchars($s['student_first_name'] . ' ' . $s['student_last_name']) ?>" class="<?= UI_INPUT ?> w-28"></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$students): ?><tr><td colspan="4" class="px-5 py-8 text-center text-gray-500">No enrolled students are placed in this section yet.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </form>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Grade Entry — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
