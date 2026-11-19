<?php
$allowedRoles = ['registrar', 'principal'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/curriculum.php';

$secId = (int) ($_REQUEST['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT s.*, sy.sy_label, st.staff_first_name, st.staff_last_name
     FROM sections s JOIN school_years sy ON sy.sy_id = s.section_sy_id
     LEFT JOIN staff st ON st.staff_id = s.section_adviser_staff_id
     WHERE s.section_id = ?'
);
$stmt->execute([$secId]);
$sec = $stmt->fetch();
if (!$sec) { header('Location: sections.php'); exit; }

$message = '';
$errors = [];
$strandVal = grade_has_strand($sec['section_grade_level']) ? (string) $sec['section_strand'] : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $ids = array_map('intval', (array) ($_POST['enrollment_ids'] ?? []));
        if (!$ids) {
            $errors[] = 'Tick at least one student to add.';
        } else {
            // Only enrolled, unplaced students of the same year/grade/strand can be added.
            $upd = $pdo->prepare(
                "UPDATE enrollments SET enrollment_section_id = ?
                 WHERE enrollment_id = ? AND enrollment_sy_id = ? AND enrollment_standing = 'enrolled'
                   AND enrollment_grade_level = ? AND enrollment_section_id IS NULL
                   AND (? = '' OR enrollment_strand = ?)"
            );
            $n = 0;
            foreach (array_unique($ids) as $eid) {
                $upd->execute([$secId, $eid, $sec['section_sy_id'], $sec['section_grade_level'], $strandVal, $strandVal]);
                $n += $upd->rowCount();
            }
            $message = "Added $n student" . ($n === 1 ? '' : 's') . '.';
        }
    }

    if ($action === 'remove') {
        $pdo->prepare('UPDATE enrollments SET enrollment_section_id = NULL WHERE enrollment_id = ? AND enrollment_section_id = ?')
            ->execute([(int) ($_POST['enrollment_id'] ?? 0), $secId]);
        $message = 'Student removed from the section.';
    }
}

$cols = 'e.enrollment_id, s.student_lrn, s.student_number, s.student_last_name, s.student_first_name, s.student_middle_name';

$in = $pdo->prepare("SELECT $cols FROM enrollments e JOIN students s ON s.student_id = e.enrollment_student_id WHERE e.enrollment_section_id = ? ORDER BY s.student_last_name, s.student_first_name");
$in->execute([$secId]);
$members = $in->fetchAll();

$out = $pdo->prepare(
    "SELECT $cols FROM enrollments e JOIN students s ON s.student_id = e.enrollment_student_id
     WHERE e.enrollment_sy_id = ? AND e.enrollment_standing = 'enrolled' AND e.enrollment_grade_level = ?
       AND e.enrollment_section_id IS NULL AND (? = '' OR e.enrollment_strand = ?)
     ORDER BY s.student_last_name, s.student_first_name"
);
$out->execute([$sec['section_sy_id'], $sec['section_grade_level'], $strandVal, $strandVal]);
$available = $out->fetchAll();

$fullName = fn($r) => $r['student_last_name'] . ', ' . $r['student_first_name'] . ($r['student_middle_name'] ? ' ' . mb_substr($r['student_middle_name'], 0, 1) . '.' : '');
$sub = htmlspecialchars($sec['section_grade_level'] . ($sec['section_strand'] ? ' · ' . $sec['section_strand'] : '') . ' · S.Y. ' . $sec['sy_label'])
     . ' · Adviser: ' . ($sec['staff_last_name'] ? htmlspecialchars($sec['staff_last_name'] . ', ' . $sec['staff_first_name']) : 'not assigned');

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?= ui_header('Section ' . $sec['section_name'], $sub, '<a href="sections.php?sy=' . (int) $sec['section_sy_id'] . '" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">← All sections</a>') ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if ($errors): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>

  <div class="grid lg:grid-cols-2 gap-6">
    <div class="<?= UI_CARD ?> overflow-hidden self-start">
      <div class="px-5 py-4 border-b border-gray-200"><h2 class="text-lg font-bold text-gray-900">In this section (<?= count($members) ?>)</h2></div>
      <div class="overflow-x-auto"><table class="w-full text-sm">
        <tbody class="divide-y divide-gray-100">
          <?php if (!$members): ?><tr><td class="px-5 py-8 text-center text-gray-500">No students placed yet.</td></tr><?php endif; ?>
          <?php foreach ($members as $m): ?>
            <tr>
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars($fullName($m)) ?></p>
                <p class="text-xs text-gray-500">LRN <?= htmlspecialchars($m['student_lrn']) ?><?= $m['student_number'] ? ' · No. ' . htmlspecialchars($m['student_number']) : '' ?></p>
              </td>
              <td class="px-5 py-3 text-right">
                <form method="POST" class="inline">
                  <input type="hidden" name="action" value="remove"><input type="hidden" name="id" value="<?= $secId ?>"><input type="hidden" name="enrollment_id" value="<?= (int) $m['enrollment_id'] ?>">
                  <button type="submit" class="border border-status-red-text text-status-red-text hover:bg-status-red-bg font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Remove</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table></div>
    </div>

    <form method="POST" class="<?= UI_CARD ?> overflow-hidden self-start">
      <input type="hidden" name="action" value="add"><input type="hidden" name="id" value="<?= $secId ?>">
      <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between gap-3">
        <h2 class="text-lg font-bold text-gray-900">Unplaced <?= htmlspecialchars($sec['section_grade_level']) ?> students (<?= count($available) ?>)</h2>
        <?php if ($available): ?><label class="text-xs text-gray-600 flex items-center gap-1.5 cursor-pointer"><input type="checkbox" id="checkAll" class="rounded border-gray-300 text-primary focus:ring-primary"> Select all</label><?php endif; ?>
      </div>
      <div class="divide-y divide-gray-100">
        <?php if (!$available): ?>
          <p class="px-5 py-8 text-center text-gray-500 text-sm">Every officially enrolled <?= htmlspecialchars($sec['section_grade_level']) ?> student<?= $strandVal !== '' ? ' in this strand' : '' ?> already has a section.</p>
        <?php endif; ?>
        <?php foreach ($available as $a): ?>
          <label class="flex items-center gap-3 px-5 py-3 cursor-pointer hover:bg-gray-50">
            <input type="checkbox" name="enrollment_ids[]" value="<?= (int) $a['enrollment_id'] ?>" class="pick rounded border-gray-300 text-primary focus:ring-primary">
            <span>
              <span class="block text-sm font-medium text-gray-900"><?= htmlspecialchars($fullName($a)) ?></span>
              <span class="block text-xs text-gray-500">LRN <?= htmlspecialchars($a['student_lrn']) ?></span>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
      <?php if ($available): ?>
        <div class="px-5 py-4 border-t border-gray-200 bg-gray-50">
          <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Add selected to section</button>
        </div>
      <?php endif; ?>
    </form>
  </div>
</div>
<script>
  const all = document.getElementById('checkAll');
  if (all) all.addEventListener('change', () => document.querySelectorAll('.pick').forEach(c => c.checked = all.checked));
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Section ' . $sec['section_name'] . ' — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
