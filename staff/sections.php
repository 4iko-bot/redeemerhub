<?php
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

$advisers = $pdo->query("SELECT staff_id, staff_first_name, staff_last_name FROM staff WHERE staff_role = 'faculty' AND staff_is_active = 1 ORDER BY staff_last_name, staff_first_name")->fetchAll();
$adviserIds = array_map('intval', array_column($advisers, 'staff_id'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'save_section') {
        $id    = (int) ($_POST['section_id'] ?? 0);
        $name  = trim($_POST['name'] ?? '');
        $grade = $_POST['grade_level'] ?? '';
        $strand = normalize_strand($grade, $_POST['strand'] ?? '');
        $adv   = (int) ($_POST['adviser'] ?? 0);

        if ($name === '') $errors[] = 'Enter a section name.';
        if (mb_strlen($name) > 50) $errors[] = 'Section name is too long (50 characters max).';
        if (!in_array($grade, get_grade_level_names(), true)) $errors[] = 'Pick a grade level.';
        if (grade_has_strand($grade) && $strand === '') $errors[] = 'Pick a strand for Senior High sections.';
        if ($adv && !in_array($adv, $adviserIds, true)) $errors[] = 'Invalid adviser.';

        if (!$errors) {
            $dup = $pdo->prepare('SELECT section_id FROM sections WHERE section_name = ? AND section_sy_id = ? AND section_id <> ?');
            $dup->execute([$name, $syId, $id]);
            if ($dup->fetch()) $errors[] = 'A section named "' . $name . '" already exists for this school year.';
        }
        if (!$errors) {
            $strandVal = $strand !== '' ? $strand : null;
            $advVal = $adv ?: null;
            if ($id) {
                // Changing grade/strand would strand already-placed students, so block it when the section has students.
                $old = $pdo->prepare('SELECT section_grade_level, section_strand FROM sections WHERE section_id = ? AND section_sy_id = ?');
                $old->execute([$id, $syId]);
                $o = $old->fetch();
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM enrollments WHERE enrollment_section_id = ?');
                $cnt->execute([$id]);
                if ($o && ($o['section_grade_level'] !== $grade || (string) $o['section_strand'] !== (string) $strandVal) && (int) $cnt->fetchColumn() > 0) {
                    $errors[] = 'This section already has students, so its grade level and strand can\'t be changed. Remove its students first.';
                } else {
                    $pdo->prepare('UPDATE sections SET section_name = ?, section_grade_level = ?, section_strand = ?, section_adviser_staff_id = ? WHERE section_id = ? AND section_sy_id = ?')
                        ->execute([$name, $grade, $strandVal, $advVal, $id, $syId]);
                    $message = 'Section updated.';
                }
            } else {
                $pdo->prepare('INSERT INTO sections (section_name, section_grade_level, section_strand, section_sy_id, section_adviser_staff_id) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$name, $grade, $strandVal, $syId, $advVal]);
                $message = 'Section added.';
            }
        }
    }

    if ($action === 'delete_section') {
        $id = (int) ($_POST['section_id'] ?? 0);
        $pdo->prepare('UPDATE enrollments SET enrollment_section_id = NULL WHERE enrollment_section_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM sections WHERE section_id = ? AND section_sy_id = ?')->execute([$id, $syId]);
        $message = 'Section deleted. Its students are unplaced again.';
    }

    // Spread every enrolled, unplaced student across the sections of their grade/strand, smallest section first.
    if ($action === 'auto_assign') {
        $secs = $pdo->prepare('SELECT s.section_id, s.section_grade_level, s.section_strand, (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_section_id = s.section_id) AS n FROM sections s WHERE s.section_sy_id = ?');
        $secs->execute([$syId]);
        $buckets = [];
        foreach ($secs->fetchAll() as $s) {
            $buckets[$s['section_grade_level'] . '|' . (string) $s['section_strand']][(int) $s['section_id']] = (int) $s['n'];
        }
        $stu = $pdo->prepare("SELECT e.enrollment_id, e.enrollment_grade_level, e.enrollment_strand, s.student_last_name, s.student_first_name
                              FROM enrollments e JOIN students s ON s.student_id = e.enrollment_student_id
                              WHERE e.enrollment_sy_id = ? AND e.enrollment_standing = 'enrolled' AND e.enrollment_section_id IS NULL
                              ORDER BY s.student_last_name, s.student_first_name");
        $stu->execute([$syId]);
        $upd = $pdo->prepare('UPDATE enrollments SET enrollment_section_id = ? WHERE enrollment_id = ?');
        $placed = 0; $skipped = 0;
        foreach ($stu->fetchAll() as $row) {
            $key = $row['enrollment_grade_level'] . '|' . (grade_has_strand($row['enrollment_grade_level']) ? (string) $row['enrollment_strand'] : '');
            if (empty($buckets[$key])) { $skipped++; continue; }
            asort($buckets[$key]);
            $target = array_key_first($buckets[$key]);
            $upd->execute([$target, $row['enrollment_id']]);
            $buckets[$key][$target]++;
            $placed++;
        }
        $message = "Placed $placed student" . ($placed === 1 ? '' : 's') . '.' . ($skipped ? " $skipped could not be placed because no section exists for their grade level/strand." : '');
    }
}

$stmt = $pdo->prepare(
    "SELECT s.*, st.staff_first_name, st.staff_last_name,
            (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_section_id = s.section_id) AS student_count
     FROM sections s
     JOIN grade_levels gl ON gl.gl_name = s.section_grade_level
     LEFT JOIN staff st ON st.staff_id = s.section_adviser_staff_id
     WHERE s.section_sy_id = ?
     ORDER BY gl.gl_sort, s.section_strand, s.section_name"
);
$stmt->execute([$syId]);
$sections = $stmt->fetchAll();

$unplaced = $pdo->prepare("SELECT COUNT(*) FROM enrollments WHERE enrollment_sy_id = ? AND enrollment_standing = 'enrolled' AND enrollment_section_id IS NULL");
$unplaced->execute([$syId]);
$unplacedCount = (int) $unplaced->fetchColumn();

$inputCls = 'border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?= ui_header(
      'Sections',
      'Create sections for the school year and place enrolled students in them. Class schedules aren\'t managed here — students see "' . CLASS_SCHEDULE_PLACEHOLDER . '".',
      '<button type="button" onclick="openSection(null)" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">+ Add Section</button>'
  ) ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if ($errors): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>
  <?php if ($unplacedCount > 0): ?>
    <?= ui_alert('warning', '<strong>' . $unplacedCount . '</strong> enrolled student' . ($unplacedCount === 1 ? ' has' : 's have') . ' no section yet.',
        '<form method="POST" onsubmit="return confirm(\'Place all unplaced students into sections of their grade level (smallest section first)?\');"><input type="hidden" name="action" value="auto_assign"><input type="hidden" name="sy" value="' . $syId . '"><button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Auto-assign</button></form>') ?>
  <?php endif; ?>

  <form method="GET" class="<?= UI_CARD ?> p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">School year</label>
      <select name="sy" class="<?= $inputCls ?>" onchange="this.form.submit()">
        <?php foreach ($years as $y): ?>
          <option value="<?= (int) $y['sy_id'] ?>" <?= (int) $y['sy_id'] === $syId ? 'selected' : '' ?>><?= htmlspecialchars($y['sy_label']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </form>

  <div class="<?= UI_CARD ?> overflow-hidden">
    <div class="px-5 py-4 border-b border-gray-200"><h2 class="text-lg font-bold text-gray-900">Sections · S.Y. <?= htmlspecialchars($syLabel) ?></h2></div>
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Section</th><th class="px-5 py-3">Grade level</th><th class="px-5 py-3">Strand</th>
            <th class="px-5 py-3">Adviser</th><th class="px-5 py-3">Students</th><th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php if (!$sections): ?>
            <tr><td colspan="6" class="px-5 py-8 text-center text-gray-500">No sections yet for this school year. Click "+ Add Section" to start.</td></tr>
          <?php endif; ?>
          <?php foreach ($sections as $s): ?>
            <tr>
              <td class="px-5 py-3 font-medium text-gray-900"><?= htmlspecialchars($s['section_name']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= htmlspecialchars($s['section_grade_level']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= $s['section_strand'] ? htmlspecialchars($s['section_strand']) : '—' ?></td>
              <td class="px-5 py-3 text-gray-600"><?= $s['staff_last_name'] ? htmlspecialchars($s['staff_last_name'] . ', ' . $s['staff_first_name']) : '<span class="text-gray-400">Not assigned</span>' ?></td>
              <td class="px-5 py-3 text-gray-900 font-medium"><?= (int) $s['student_count'] ?></td>
              <td class="px-5 py-3">
                <div class="flex items-center justify-end gap-2">
                  <a href="section_students.php?id=<?= (int) $s['section_id'] ?>" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Students</a>
                  <button type="button" onclick='openSection(<?= htmlspecialchars(json_encode(['id' => (int) $s['section_id'], 'name' => $s['section_name'], 'grade' => $s['section_grade_level'], 'strand' => $s['section_strand'], 'adviser' => (int) $s['section_adviser_staff_id']]), ENT_QUOTES) ?>)' class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Edit</button>
                  <form method="POST" class="inline" onsubmit="return confirm('Delete this section? Its <?= (int) $s['student_count'] ?> student(s) will become unplaced.');">
                    <input type="hidden" name="action" value="delete_section"><input type="hidden" name="section_id" value="<?= (int) $s['section_id'] ?>"><input type="hidden" name="sy" value="<?= $syId ?>">
                    <button type="submit" class="border border-status-red-text text-status-red-text hover:bg-status-red-bg font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Delete</button>
                  </form>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Add / edit modal -->
<div id="secModal" class="hidden fixed inset-0 bg-black/40 items-center justify-center z-50 p-4">
  <form method="POST" class="bg-white rounded-xl w-full max-w-md p-6 my-8">
    <h3 id="secTitle" class="text-lg font-bold text-gray-900 mb-4">Add Section</h3>
    <input type="hidden" name="action" value="save_section">
    <input type="hidden" name="sy" value="<?= $syId ?>">
    <input type="hidden" name="section_id" id="secId">
    <div class="space-y-4 mb-5">
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Section name</label>
        <input type="text" name="name" id="secName" maxlength="50" required placeholder="e.g. St. Francis" class="<?= $inputCls ?> w-full">
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Grade level</label>
        <select name="grade_level" id="secGrade" required class="<?= $inputCls ?> w-full">
          <?php foreach (get_grade_level_names() as $g): ?><option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div id="secStrandWrap" class="hidden">
        <label class="block text-xs font-medium text-gray-600 mb-1">Strand</label>
        <select name="strand" id="secStrand" class="<?= $inputCls ?> w-full">
          <?php foreach (get_strand_names() as $st): ?><option value="<?= htmlspecialchars($st) ?>"><?= htmlspecialchars($st) ?></option><?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Adviser (faculty)</label>
        <select name="adviser" id="secAdviser" class="<?= $inputCls ?> w-full">
          <option value="0">— None yet —</option>
          <?php foreach ($advisers as $a): ?><option value="<?= (int) $a['staff_id'] ?>"><?= htmlspecialchars($a['staff_last_name'] . ', ' . $a['staff_first_name']) ?></option><?php endforeach; ?>
        </select>
        <?php if (!$advisers): ?><p class="text-xs text-gray-500 mt-1">No faculty accounts yet — add them under User Management → Employees.</p><?php endif; ?>
      </div>
    </div>
    <div class="flex justify-end gap-2">
      <button type="button" onclick="closeSection()" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg">Cancel</button>
      <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg">Save</button>
    </div>
  </form>
</div>
<script>
  const secGrade = document.getElementById('secGrade');
  function syncStrand() {
    document.getElementById('secStrandWrap').classList.toggle('hidden', !<?= json_encode(get_strand_grade_names()) ?>.includes(secGrade.value));
  }
  secGrade.addEventListener('change', syncStrand);
  function openSection(s) {
    document.getElementById('secTitle').textContent = s ? 'Edit Section' : 'Add Section';
    document.getElementById('secId').value = s ? s.id : '';
    document.getElementById('secName').value = s ? s.name : '';
    secGrade.value = s ? s.grade : 'Grade 7';
    if (s && s.strand) document.getElementById('secStrand').value = s.strand;
    document.getElementById('secAdviser').value = s && s.adviser ? s.adviser : 0;
    syncStrand();
    const m = document.getElementById('secModal');
    m.classList.remove('hidden'); m.classList.add('flex');
  }
  function closeSection() {
    const m = document.getElementById('secModal');
    m.classList.add('hidden'); m.classList.remove('flex');
  }
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Sections — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
