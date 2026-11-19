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
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?= ui_header('Curriculum', 'Manage the subject list, then choose which subjects each grade level (and SHS strand) takes. Students see these on their Certificate of Registration.') ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if ($errors): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>

  <div class="grid lg:grid-cols-2 gap-6">
    <!-- Subjects -->
    <div class="<?= UI_CARD ?> overflow-hidden self-start">
      <div class="p-6 border-b border-gray-200">
        <h2 class="<?= UI_H2 ?>">Subjects</h2>
        <form method="POST" class="flex gap-2">
          <input type="hidden" name="action" value="add_subject">
          <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>">
          <input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
          <input type="text" name="subject_name" maxlength="100" placeholder="New subject name" required class="<?= $inputCls ?> flex-1">
          <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">+ Add</button>
        </form>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead class="bg-gray-50 border-b border-gray-200">
            <tr class="text-left text-xs font-semibold text-gray-500">
              <th class="px-5 py-3">Subject</th><th class="px-5 py-3">Used in</th><th class="px-5 py-3">Status</th><th class="px-5 py-3 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php if (!$subjects): ?>
              <tr><td colspan="4" class="px-5 py-8 text-center text-gray-500">No subjects yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($subjects as $s): ?>
              <tr class="<?= $s['subject_is_active'] ? '' : 'opacity-60' ?>">
                <td class="px-5 py-3 font-medium text-gray-900"><?= htmlspecialchars($s['subject_name']) ?></td>
                <td class="px-5 py-3 text-gray-600"><?= (int) $s['used_in'] ?> grade<?= (int) $s['used_in'] === 1 ? '' : 's' ?></td>
                <td class="px-5 py-3"><span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $s['subject_is_active'] ? 'bg-status-green-bg text-status-green-text' : 'bg-gray-100 text-gray-600' ?>"><?= $s['subject_is_active'] ? 'ACTIVE' : 'INACTIVE' ?></span></td>
                <td class="px-5 py-3">
                  <div class="flex items-center justify-end gap-2">
                    <button type="button" onclick='renameSubject(<?= (int) $s['subject_id'] ?>, <?= htmlspecialchars(json_encode($s['subject_name']), ENT_QUOTES) ?>)' class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Rename</button>
                    <form method="POST" class="inline">
                      <input type="hidden" name="action" value="toggle_subject"><input type="hidden" name="subject_id" value="<?= (int) $s['subject_id'] ?>">
                      <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
                      <button type="submit" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors"><?= $s['subject_is_active'] ? 'Deactivate' : 'Activate' ?></button>
                    </form>
                    <form method="POST" class="inline" onsubmit="return confirm('Delete this subject? It will be removed from every grade level.');">
                      <input type="hidden" name="action" value="delete_subject"><input type="hidden" name="subject_id" value="<?= (int) $s['subject_id'] ?>">
                      <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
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

    <!-- Curriculum per grade -->
    <div class="<?= UI_CARD ?> p-6 self-start">
      <h2 class="<?= UI_H2 ?>">Subjects per grade level</h2>
      <form method="GET" class="flex flex-wrap gap-3 items-end mb-5">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Grade level</label>
          <select name="grade" id="gradeSel" class="<?= $inputCls ?>" onchange="this.form.submit()">
            <?php foreach (get_grade_level_names() as $g): ?>
              <option value="<?= htmlspecialchars($g) ?>" <?= $g === $grade ? 'selected' : '' ?>><?= htmlspecialchars($g) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if (grade_has_strand($grade)): ?>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Strand</label>
            <select name="strand" class="<?= $inputCls ?>" onchange="this.form.submit()">
              <?php foreach (get_strand_names() as $st): ?>
                <option value="<?= htmlspecialchars($st) ?>" <?= $st === $strand ? 'selected' : '' ?>><?= htmlspecialchars($st) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <noscript><button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Go</button></noscript>
      </form>

      <form method="POST">
        <input type="hidden" name="action" value="save_curriculum">
        <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>">
        <input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
        <?php $activeSubjects = array_filter($subjects, fn($s) => $s['subject_is_active']); ?>
        <?php if (!$activeSubjects): ?>
          <p class="text-sm text-gray-500 mb-4">Add at least one active subject first.</p>
        <?php else: ?>
          <div class="grid sm:grid-cols-2 gap-2 mb-5">
            <?php foreach ($activeSubjects as $s): ?>
              <label class="flex items-center gap-2 border border-gray-200 rounded-lg px-3 py-2 text-sm text-gray-800 cursor-pointer hover:bg-gray-50">
                <input type="checkbox" name="subjects[]" value="<?= (int) $s['subject_id'] ?>" <?= in_array((int) $s['subject_id'], $assigned, true) ? 'checked' : '' ?> class="rounded border-gray-300 text-primary focus:ring-primary">
                <?= htmlspecialchars($s['subject_name']) ?>
              </label>
            <?php endforeach; ?>
          </div>
          <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Save subjects for <?= htmlspecialchars($grade) ?></button>
        <?php endif; ?>
      </form>

      <form method="POST" class="mt-6 pt-5 border-t border-gray-200 flex flex-wrap gap-2 items-end" onsubmit="return confirm('Copy subjects into <?= htmlspecialchars($grade) ?>? Subjects already here are kept.');">
        <input type="hidden" name="action" value="copy_curriculum">
        <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>">
        <input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Copy subjects from</label>
          <select name="from_grade" class="<?= $inputCls ?>">
            <?php foreach (get_grade_level_names() as $g): if ($g === $grade) continue; ?>
              <option value="<?= htmlspecialchars($g) ?>"><?= htmlspecialchars($g) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <?php if (grade_has_strand($grade)): ?>
          <div>
            <label class="block text-xs font-medium text-gray-600 mb-1">Strand</label>
            <select name="from_strand" class="<?= $inputCls ?>">
              <?php foreach (get_strand_names() as $st): ?><option value="<?= htmlspecialchars($st) ?>"><?= htmlspecialchars($st) ?></option><?php endforeach; ?>
            </select>
          </div>
        <?php endif; ?>
        <button type="submit" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Copy</button>
      </form>
    </div>
  </div>

  <!-- Strands / tracks (Senior High) -->
  <div class="<?= UI_CARD ?> p-6 mt-6">
    <h2 class="<?= UI_H2 ?>">Senior High strands</h2>
    <p class="text-sm text-gray-500 -mt-3 mb-4">These are the options parents pick for Grade 11–12 and that sections and curriculum use. Deactivate one to hide it from new applications.</p>
    <form method="POST" class="flex gap-2 mb-4 max-w-md">
      <input type="hidden" name="action" value="add_strand">
      <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
      <input type="text" name="strand_name" maxlength="50" placeholder="e.g. STEM" required class="<?= $inputCls ?> flex-1">
      <button type="submit" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">+ Add</button>
    </form>
    <div class="divide-y divide-gray-100 border border-gray-200 rounded-lg">
      <?php foreach ($allStrands as $st): ?>
        <div class="flex items-center justify-between gap-3 px-4 py-3 <?= $st['strand_is_active'] ? '' : 'opacity-60' ?>">
          <div>
            <span class="text-sm font-medium text-gray-900"><?= htmlspecialchars($st['strand_name']) ?></span>
            <span class="text-xs text-gray-500 ml-2"><?= (int) $st['used_in'] ?> enrollment<?= (int) $st['used_in'] === 1 ? '' : 's' ?></span>
          </div>
          <div class="flex items-center gap-2">
            <form method="POST" class="inline">
              <input type="hidden" name="action" value="toggle_strand"><input type="hidden" name="strand_name" value="<?= htmlspecialchars($st['strand_name']) ?>">
              <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
              <button type="submit" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors"><?= $st['strand_is_active'] ? 'Deactivate' : 'Activate' ?></button>
            </form>
            <form method="POST" class="inline" onsubmit="return confirm('Delete this strand and its curriculum?');">
              <input type="hidden" name="action" value="delete_strand"><input type="hidden" name="strand_name" value="<?= htmlspecialchars($st['strand_name']) ?>">
              <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>"><input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
              <button type="submit" class="border border-status-red-text text-status-red-text hover:bg-status-red-bg font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Delete</button>
            </form>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- Rename modal -->
<div id="renameModal" class="hidden fixed inset-0 bg-black/40 items-center justify-center z-50 p-4">
  <form method="POST" class="bg-white rounded-xl w-full max-w-sm p-6 my-8">
    <h3 class="text-lg font-bold text-gray-900 mb-4">Rename subject</h3>
    <input type="hidden" name="action" value="rename_subject">
    <input type="hidden" name="subject_id" id="renameId">
    <input type="hidden" name="grade" value="<?= htmlspecialchars($grade) ?>">
    <input type="hidden" name="strand" value="<?= htmlspecialchars($strand) ?>">
    <input type="text" name="subject_name" id="renameName" maxlength="100" required class="<?= $inputCls ?> w-full mb-5">
    <div class="flex justify-end gap-2">
      <button type="button" onclick="closeRename()" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg">Cancel</button>
      <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg">Save</button>
    </div>
  </form>
</div>
<script>
  function renameSubject(id, name) {
    document.getElementById('renameId').value = id;
    document.getElementById('renameName').value = name;
    const m = document.getElementById('renameModal');
    m.classList.remove('hidden'); m.classList.add('flex');
    document.getElementById('renameName').focus();
  }
  function closeRename() {
    const m = document.getElementById('renameModal');
    m.classList.add('hidden'); m.classList.remove('flex');
  }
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
