<?php
$allowedRoles = ['principal', 'registrar'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/curriculum.php';

$message = '';
$errors = [];

$grade  = $_REQUEST['grade'] ?? 'Grade 7';
if (!in_array($grade, get_grade_level_names(), true)) $grade = 'Grade 7';
$strand = normalize_strand($grade, $_REQUEST['strand'] ?? '');
if (grade_has_strand($grade) && $strand === '') $strand = (get_strand_names()[0] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_subject' || $action === 'rename_subject') {
        $name = trim($_POST['subject_name'] ?? '');
        $id = (int) ($_POST['subject_id'] ?? 0);
        if ($name === '') {
            $errors[] = 'Enter a subject name.';
        } elseif (mb_strlen($name) > 100) {
            $errors[] = 'Subject name is too long (100 characters max).';
        } else {
            $dup = $pdo->prepare('SELECT subject_id FROM subjects WHERE subject_name = ? AND subject_id <> ?');
            $dup->execute([$name, $id]);
            if ($dup->fetch()) {
                $errors[] = 'A subject named "' . $name . '" already exists.';
            } elseif ($action === 'add_subject') {
                $pdo->prepare('INSERT INTO subjects (subject_name) VALUES (?)')->execute([$name]);
                $message = 'Subject added.';
            } else {
                $pdo->prepare('UPDATE subjects SET subject_name = ? WHERE subject_id = ?')->execute([$name, $id]);
                $message = 'Subject renamed.';
            }
        }
    }

    if ($action === 'toggle_subject') {
        $pdo->prepare('UPDATE subjects SET subject_is_active = 1 - subject_is_active WHERE subject_id = ?')
            ->execute([(int) ($_POST['subject_id'] ?? 0)]);
        $message = 'Subject status updated.';
    }

    if ($action === 'delete_subject') {
        $id = (int) ($_POST['subject_id'] ?? 0);
        try {
            $pdo->prepare('DELETE FROM subjects WHERE subject_id = ?')->execute([$id]); // curriculum rows cascade
            $message = 'Subject deleted (and removed from every grade level).';
        } catch (PDOException $ex) {
            $errors[] = 'This subject already has recorded grades, so it can\'t be deleted. Deactivate it instead.';
        }
    }

    if ($action === 'add_strand') {
        $name = trim($_POST['strand_name'] ?? '');
        if ($name === '' || mb_strlen($name) > 50) {
            $errors[] = 'Enter a strand/track name (50 characters max).';
        } else {
            $dup = $pdo->prepare('SELECT 1 FROM strands WHERE strand_name = ?');
            $dup->execute([$name]);
            if ($dup->fetch()) { $errors[] = '"' . $name . '" already exists.'; }
            else { $pdo->prepare('INSERT INTO strands (strand_name) VALUES (?)')->execute([$name]); $message = 'Strand added.'; }
        }
    }

    if ($action === 'toggle_strand') {
        $pdo->prepare('UPDATE strands SET strand_is_active = 1 - strand_is_active WHERE strand_name = ?')->execute([$_POST['strand_name'] ?? '']);
        $message = 'Strand status updated.';
    }

    if ($action === 'delete_strand') {
        try {
            $pdo->prepare('DELETE FROM curriculum WHERE cur_strand = ?')->execute([$_POST['strand_name'] ?? '']);
            $pdo->prepare('DELETE FROM strands WHERE strand_name = ?')->execute([$_POST['strand_name'] ?? '']);
            $message = 'Strand deleted.';
        } catch (PDOException $ex) {
            $errors[] = 'That strand is used by enrollments or sections, so it can\'t be deleted. Deactivate it instead.';
        }
    }

    if ($action === 'save_curriculum') {
        $picked = array_map('intval', (array) ($_POST['subjects'] ?? []));
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM curriculum WHERE cur_grade_level = ? AND cur_strand = ?')->execute([$grade, $strand]);
            $ins = $pdo->prepare('INSERT IGNORE INTO curriculum (cur_subject_id, cur_grade_level, cur_strand) SELECT subject_id, ?, ? FROM subjects WHERE subject_id = ?');
            foreach (array_unique($picked) as $sid) $ins->execute([$grade, $strand, $sid]);
            $pdo->commit();
            $message = 'Curriculum for ' . $grade . ($strand !== '' ? ' — ' . $strand : '') . ' saved (' . count(array_unique($picked)) . ' subjects).';
        } catch (PDOException $ex) {
            $pdo->rollBack();
            $errors[] = 'Could not save the curriculum. Please try again.';
        }
    }

    if ($action === 'copy_curriculum') {
        $from = $_POST['from_grade'] ?? '';
        $fromStrand = normalize_strand($from, $_POST['from_strand'] ?? '');
        if (!in_array($from, get_grade_level_names(), true) || ($from === $grade && $fromStrand === $strand)) {
            $errors[] = 'Pick a different grade level to copy from.';
        } else {
            $pdo->prepare('INSERT IGNORE INTO curriculum (cur_subject_id, cur_grade_level, cur_strand) SELECT cur_subject_id, ?, ? FROM curriculum WHERE cur_grade_level = ? AND cur_strand = ?')
                ->execute([$grade, $strand, $from, $fromStrand]);
            $message = 'Copied subjects from ' . $from . ($fromStrand !== '' ? ' — ' . $fromStrand : '') . '. Existing subjects here were kept.';
        }
    }
}

$subjects = $pdo->query(
    'SELECT s.*, (SELECT COUNT(*) FROM curriculum c WHERE c.cur_subject_id = s.subject_id) AS used_in
     FROM subjects s ORDER BY s.subject_name'
)->fetchAll();

$sel = $pdo->prepare('SELECT cur_subject_id FROM curriculum WHERE cur_grade_level = ? AND cur_strand = ?');
$sel->execute([$grade, $strand]);
$assigned = array_map('intval', $sel->fetchAll(PDO::FETCH_COLUMN));

$allStrands = $pdo->query('SELECT s.strand_name, s.strand_is_active,
        (SELECT COUNT(*) FROM enrollments e WHERE e.enrollment_strand = s.strand_name) AS used_in
        FROM strands s ORDER BY s.strand_name')->fetchAll();

$inputCls = 'border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary';

ob_start();
?>
<?php
  $gradeRows = get_grade_level_rows();
  $byGroup = [];
  foreach ($gradeRows as $gr) $byGroup[$gr['gl_group']][] = $gr;
  $groupLabels = ['Kindergarten' => 'Kindergarten', 'Elementary' => 'Elementary', 'Junior High' => 'Junior High', 'Senior High' => 'Senior High'];
  $activeSubjects = array_values(array_filter($subjects, function ($x) { return $x['subject_is_active']; }));
  $title = $grade . ($strand !== '' ? ' · ' . $strand : '');
?>
<div class="<?= UI_PAGE ?>">
  <?= ui_header('Curriculum', 'Build the subject list once, then choose which subjects each grade level (and Senior High cluster) takes. Students see these on their Certificate of Registration.') ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if ($errors): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>

  <!-- 1. Pick a grade level -->
  <div class="<?= UI_CARD_BODY ?> mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-4">Grade level</h2>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-5">
      <?php foreach ($byGroup as $grp => $list): ?>
        <div>
          <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2"><?= htmlspecialchars($groupLabels[$grp] ?? $grp) ?></p>
          <div class="flex flex-wrap gap-2">
            <?php foreach ($list as $gr): $on = $gr['gl_name'] === $grade; ?>
              <a href="?grade=<?= urlencode($gr['gl_name']) ?>" class="<?= $on ? UI_BTN_PRIMARY_SM : UI_BTN_NEUTRAL_SM ?>"><?= htmlspecialchars($gr['gl_name']) ?></a>
            <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <?php if (grade_has_strand($grade)): ?>
      <div class="mt-5 pt-5 border-t border-gray-200">
        <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Cluster for <?= htmlspecialchars($grade) ?></p>
        <div class="flex flex-wrap gap-2">
          <?php foreach (get_strand_names() as $st): ?>
            <a href="?grade=<?= urlencode($grade) ?>&strand=<?= urlencode($st) ?>" class="<?= $st === $strand ? UI_BTN_PRIMARY_SM : UI_BTN_NEUTRAL_SM ?>"><?= htmlspecialchars($st) ?></a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>

  <!-- 2. Subjects for the picked grade -->
  <form method="POST" class="<?= UI_CARD_BODY ?> mb-6">
    <input type="hidden" name="action" value="save_curriculum">
    <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
    <div class="flex items-start justify-between gap-3 flex-wrap mb-5">
      <div>
        <h2 class="text-lg font-bold text-gray-900">Subjects for <?= htmlspecialchars($title) ?></h2>
        <p class="text-sm text-gray-500"><span id="pickedCount"><?= count($assigned) ?></span> of <?= count($activeSubjects) ?> subjects selected</p>
      </div>
      <button type="submit" class="<?= UI_BTN_PRIMARY ?>">Save subjects</button>
    </div>
    <?php if (!$activeSubjects): ?>
      <p class="text-sm text-gray-500">No active subjects yet. Add some in the Subject list below.</p>
    <?php else: ?>
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
        <?php foreach ($activeSubjects as $sub): $on = in_array((int) $sub['subject_id'], $assigned, true); ?>
          <label class="flex items-center gap-3 rounded-lg border px-4 py-3 cursor-pointer text-sm <?= $on ? 'border-primary bg-blue-50/50' : 'border-gray-200 hover:bg-gray-50' ?>">
            <input type="checkbox" name="subjects[]" value="<?= (int) $sub['subject_id'] ?>" <?= $on ? 'checked' : '' ?> class="w-4 h-4 rounded accent-primary pick" onchange="pickCount()">
            <span class="text-gray-900"><?= htmlspecialchars($sub['subject_name']) ?></span>
          </label>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </form>
  <form method="POST" class="<?= UI_CARD ?> p-4 mb-6 flex flex-wrap items-end gap-3">
    <input type="hidden" name="action" value="copy_curriculum">
    <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
    <div><label class="<?= UI_LABEL ?>">Copy subjects into <?= htmlspecialchars($title) ?> from</label>
      <select name="from_grade" class="<?= UI_INPUT ?> bg-white"><?php foreach (get_grade_level_names() as $g): ?><option><?= htmlspecialchars($g) ?></option><?php endforeach; ?></select></div>
    <div><label class="<?= UI_LABEL ?>">Cluster <span class="text-gray-400">(Grade 11/12 only)</span></label>
      <select name="from_strand" class="<?= UI_INPUT ?> bg-white"><option value="">—</option><?php foreach (get_strand_names() as $st): ?><option><?= htmlspecialchars($st) ?></option><?php endforeach; ?></select></div>
    <button type="submit" class="<?= UI_BTN_NEUTRAL ?>">Copy</button>
    <p class="text-xs text-gray-500 w-full">Existing subjects here are kept; the copy only adds.</p>
  </form>

  <div class="grid lg:grid-cols-2 gap-6 items-start">
    <!-- Subject list -->
    <div class="<?= UI_CARD ?> overflow-hidden">
      <div class="p-6 pb-4">
        <h2 class="text-lg font-bold text-gray-900 mb-1">Subject list</h2>
        <p class="text-sm text-gray-500 mb-4">Every subject the school offers.</p>
        <form method="POST" class="flex gap-2">
          <input type="hidden" name="action" value="add_subject"><input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
          <input type="text" name="subject_name" maxlength="100" required placeholder="New subject name" class="<?= UI_INPUT ?> flex-1 min-w-0">
          <button class="<?= UI_BTN_FOREST ?>">+ Add</button>
        </form>
      </div>
      <div class="divide-y divide-gray-100 border-t border-gray-200">
        <?php foreach ($subjects as $sub): ?>
          <div class="px-6 py-3 flex items-center gap-3 flex-wrap <?= $sub['subject_is_active'] ? '' : 'opacity-60' ?>">
            <div class="min-w-0 flex-1">
              <p class="text-sm font-medium text-gray-900 truncate"><?= htmlspecialchars($sub['subject_name']) ?></p>
              <p class="text-xs text-gray-500">Used in <?= (int) $sub['used_in'] ?> grade level<?= (int) $sub['used_in'] === 1 ? '' : 's' ?><?= $sub['subject_is_active'] ? '' : ' · Inactive' ?></p>
            </div>
            <div class="flex items-center gap-1.5">
              <button type="button" onclick='renameSubject(<?= (int) $sub['subject_id'] ?>, <?= htmlspecialchars(json_encode($sub['subject_name']), ENT_QUOTES) ?>)' class="<?= UI_BTN_OUTLINE_SM ?>">Rename</button>
              <form method="POST" class="inline"><input type="hidden" name="action" value="toggle_subject"><input type="hidden" name="subject_id" value="<?= (int) $sub['subject_id'] ?>"><input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
                <button class="<?= UI_BTN_NEUTRAL_SM ?>"><?= $sub['subject_is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
              <form method="POST" class="inline" onsubmit="return confirm('Delete this subject? It is also removed from every grade level.');"><input type="hidden" name="action" value="delete_subject"><input type="hidden" name="subject_id" value="<?= (int) $sub['subject_id'] ?>"><input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
                <button class="<?= UI_BTN_DANGER_SM ?>">Delete</button></form>
            </div>
          </div>
        <?php endforeach; ?>
        <?php if (!$subjects): ?><p class="px-6 py-8 text-sm text-gray-500 text-center">No subjects yet.</p><?php endif; ?>
      </div>
    </div>

    <!-- SHS clusters -->
    <div class="<?= UI_CARD ?> overflow-hidden">
      <div class="p-6 pb-4">
        <h2 class="text-lg font-bold text-gray-900 mb-1">Senior High clusters</h2>
        <p class="text-sm text-gray-500 mb-4">Assigned to Grade 11/12 students after their career interview. Clusters don't mix within a section.</p>
        <form method="POST" class="flex gap-2">
          <input type="hidden" name="action" value="add_strand"><input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
          <input type="text" name="strand_name" maxlength="50" required placeholder="e.g. Edu-Bus-Tec" class="<?= UI_INPUT ?> flex-1 min-w-0">
          <button class="<?= UI_BTN_FOREST ?>">+ Add</button>
        </form>
      </div>
      <div class="divide-y divide-gray-100 border-t border-gray-200">
        <?php foreach ($allStrands as $st): ?>
          <div class="px-6 py-3 flex items-center gap-3 flex-wrap <?= $st['strand_is_active'] ? '' : 'opacity-60' ?>">
            <div class="min-w-0 flex-1">
              <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($st['strand_name']) ?></p>
              <p class="text-xs text-gray-500"><?= (int) $st['used_in'] ?> enrollment<?= (int) $st['used_in'] === 1 ? '' : 's' ?><?= $st['strand_is_active'] ? '' : ' · Inactive' ?></p>
            </div>
            <div class="flex items-center gap-1.5">
              <form method="POST" class="inline"><input type="hidden" name="action" value="toggle_strand"><input type="hidden" name="strand_name" value="<?= htmlspecialchars($st['strand_name']) ?>"><input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>">
                <button class="<?= UI_BTN_NEUTRAL_SM ?>"><?= $st['strand_is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
              <form method="POST" class="inline" onsubmit="return confirm('Delete this cluster and its subject list?');"><input type="hidden" name="action" value="delete_strand"><input type="hidden" name="strand_name" value="<?= htmlspecialchars($st['strand_name']) ?>"><input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>">
                <button class="<?= UI_BTN_DANGER_SM ?>">Delete</button></form>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</div>

<!-- Rename modal -->
<div id="renameModal" class="hidden fixed inset-0 bg-black/40 items-center justify-center z-50 p-4 overflow-y-auto">
  <form method="POST" class="bg-white rounded-xl w-full max-w-sm p-6 my-8">
    <h3 class="text-lg font-bold text-gray-900 mb-4">Rename subject</h3>
    <input type="hidden" name="action" value="rename_subject">
    <input type="hidden" name="subject_id" id="renameId">
    <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
    <label class="<?= UI_LABEL ?>">Subject name</label>
    <input type="text" name="subject_name" id="renameName" maxlength="100" required class="<?= UI_INPUT ?> w-full mb-5">
    <div class="flex justify-end gap-2">
      <button type="button" onclick="closeRename()" class="<?= UI_BTN_NEUTRAL ?>">Cancel</button>
      <button class="<?= UI_BTN_PRIMARY ?>">Save</button>
    </div>
  </form>
</div>
<script>
  function pickCount() { document.getElementById('pickedCount').textContent = document.querySelectorAll('.pick:checked').length; }
  function renameSubject(id, name) {
    document.getElementById('renameId').value = id;
    document.getElementById('renameName').value = name;
    var m = document.getElementById('renameModal'); m.classList.remove('hidden'); m.classList.add('flex');
    document.getElementById('renameName').focus();
  }
  function closeRename() { var m = document.getElementById('renameModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Curriculum — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
