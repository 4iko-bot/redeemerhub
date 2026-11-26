<?php
// Grades — a student's term grades for the current school year, as encoded by their teachers.
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/enrollment.php';
require_once __DIR__ . '/../includes/school.php';

$currentSy = get_current_school_year($pdo);
[$studentId, $student] = load_active_student_soft($pdo, $loggedInUserId);

$enrollment = null;
if ($studentId !== null) {
    $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
    $stmt->execute([$studentId, $currentSy['sy_id']]);
    $enrollment = $stmt->fetch() ?: null;
}
$enrolled = $enrollment && $enrollment['enrollment_standing'] === 'enrolled';

$terms = ['1st' => '1st Term', '2nd' => '2nd Term', '3rd' => '3rd Term'];
$rows = [];
if ($enrolled) {
    // Subjects of the curriculum, plus any subject that already has a grade.
    foreach (get_curriculum_subjects($pdo, $enrollment['enrollment_grade_level'], $enrollment['enrollment_strand']) as $s) {
        $rows[(int) $s['subject_id']] = ['name' => $s['subject_name'], 'g' => []];
    }
    $g = $pdo->prepare('SELECT g.grade_subject_id, g.grade_quarter, g.grade_value, sub.subject_name
                        FROM student_grades g JOIN subjects sub ON sub.subject_id = g.grade_subject_id
                        WHERE g.grade_enrollment_id = ? AND g.grade_value IS NOT NULL');
    $g->execute([$enrollment['enrollment_id']]);
    foreach ($g->fetchAll() as $r) {
        $id = (int) $r['grade_subject_id'];
        if (!isset($rows[$id])) $rows[$id] = ['name' => $r['subject_name'], 'g' => []];
        $rows[$id]['g'][$r['grade_quarter']] = (float) $r['grade_value'];
    }
    uasort($rows, fn($a, $b) => strcmp($a['name'], $b['name']));
}
$fmt = fn($v) => rtrim(rtrim(number_format($v, 2), '0'), '.');
$passing = 75;

ob_start();
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Grades', 'Term grades for S.Y. ' . htmlspecialchars($currentSy['sy_label']) . ', posted by the subject teachers.') ?>

  <?php if (!$enrolled): ?>
    <div class="<?= UI_EMPTY ?>">
      <p class="text-gray-900 font-semibold mb-1">Grades appear once the student is enrolled</p>
      <p class="text-sm text-gray-500">Finish the enrollment steps and the first installment payment. Grades show up here as teachers post them.</p>
    </div>
  <?php else: ?>
    <div class="<?= UI_CARD ?> overflow-hidden">
      <div class="p-6 pb-4 flex items-start justify-between gap-3 flex-wrap">
        <div>
          <h2 class="text-lg font-bold text-gray-900"><?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></h2>
          <p class="text-sm text-gray-500"><?= htmlspecialchars($enrollment['enrollment_grade_level']) ?><?= $enrollment['enrollment_strand'] ? ' · ' . htmlspecialchars($enrollment['enrollment_strand']) : '' ?></p>
        </div>
        <p class="text-xs text-gray-500">Passing grade: <?= $passing ?></p>
      </div>
      <div class="border-t border-gray-200 overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 border-b border-gray-200"><tr class="<?= UI_THEAD_ROW ?>">
            <th class="<?= UI_TH ?>">Subject</th>
            <?php foreach ($terms as $lbl): ?><th class="<?= UI_TH ?> text-center"><?= $lbl ?></th><?php endforeach; ?>
            <th class="<?= UI_TH ?> text-center">Final</th>
          </tr></thead>
          <tbody class="divide-y divide-gray-200">
            <?php foreach ($rows as $r):
                $complete = count($r['g']) === count($terms);
                $final = $complete ? array_sum($r['g']) / count($terms) : null;
            ?>
              <tr class="hover:bg-gray-50">
                <td class="<?= UI_TD ?> font-medium text-gray-900"><?= htmlspecialchars($r['name']) ?></td>
                <?php foreach ($terms as $k => $_): $v = $r['g'][$k] ?? null; ?>
                  <td class="<?= UI_TD ?> text-center <?= $v === null ? 'text-gray-400' : ($v < $passing ? 'text-status-red-text font-semibold' : 'text-gray-700') ?>"><?= $v === null ? '—' : $fmt($v) ?></td>
                <?php endforeach; ?>
                <td class="<?= UI_TD ?> text-center">
                  <?php if ($final === null): ?><span class="text-gray-400">—</span>
                  <?php else: ?><?= ui_badge($final >= $passing ? 'green' : 'red', $fmt($final)) ?><?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?><tr><td colspan="5" class="px-5 py-8 text-center text-gray-500">No subjects are set for this grade level yet.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
    <p class="text-xs text-gray-500 mt-3">The final grade is the average of the three terms and shows once all three are posted.</p>
  <?php endif; ?>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Grades — RedeemerHub',
    'sectionLabel' => 'student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'activeChildName' => $student ? ($student['student_first_name'] . ' ' . $student['student_last_name']) : null,
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'RedeemerHub',
    'signOutHref' => '../logout.php',
]);
