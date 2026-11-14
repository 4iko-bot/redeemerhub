<?php
$allowedRoles = ['principal'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$message = '';
$errors = [];

// Requirement presets shown as checkboxes: whatever labels have already been
// used on any scholarship, so the list grows with real usage instead of
// staying a fixed guess. A small starter set covers a brand-new install.
$existingLabels = $pdo->query('SELECT DISTINCT screq_label FROM scholar_requirements ORDER BY screq_label')->fetchAll(PDO::FETCH_COLUMN);
$starterLabels = ['Report Card (Form 138)', 'Certificate of Good Moral Character', 'Birth Certificate (PSA)', 'Certificate of Indigency', 'Barangay Certificate of Residency', '2x2 ID Photo'];
$presetLabels = array_values(array_unique(array_merge($existingLabels, $starterLabels)));
sort($presetLabels);

// ===== HANDLE ACTIONS =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_program') {
        $title = trim($_POST['title'] ?? '');
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $deadline = trim($_POST['deadline'] ?? '');
        $tags = trim($_POST['tags'] ?? '');

        // requirements[] holds both the checked presets and any custom labels
        // added client-side — both arrive the same way, so no special-casing.
        $requirements = array_values(array_unique(array_filter(array_map('trim', $_POST['requirements'] ?? []))));

        if ($title === '') $errors[] = 'A scholarship title is required.';

        if (empty($errors)) {
            $insert = $pdo->prepare('INSERT INTO scholarships (schol_title, schol_status, schol_deadline, schol_tags) VALUES (?, ?, ?, ?)');
            $insert->execute([$title, $status, $deadline !== '' ? $deadline : null, $tags !== '' ? $tags : null]);
            $scholId = (int) $pdo->lastInsertId();

            $reqInsert = $pdo->prepare('INSERT INTO scholar_requirements (screq_schol_id, screq_order, screq_label) VALUES (?, ?, ?)');
            $order = 1;
            foreach ($requirements as $label) {
                $reqInsert->execute([$scholId, $order, $label]);
                $order++;
            }
            $message = 'Scholarship program "' . htmlspecialchars($title) . '" created.';
        }
    }

    if ($action === 'update_program') {
        $scholId = (int) ($_POST['schol_id'] ?? 0);
        $title = trim($_POST['title'] ?? '');
        $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';
        $deadline = trim($_POST['deadline'] ?? '');
        $tags = trim($_POST['tags'] ?? '');

        if ($title === '') $errors[] = 'A scholarship title is required.';

        if (empty($errors) && $scholId) {
            $update = $pdo->prepare('UPDATE scholarships SET schol_title = ?, schol_status = ?, schol_deadline = ?, schol_tags = ? WHERE schol_id = ?');
            $update->execute([$title, $status, $deadline !== '' ? $deadline : null, $tags !== '' ? $tags : null, $scholId]);
            $message = 'Scholarship program updated.';
        }
    }

    if ($action === 'toggle_program_status') {
        $scholId = (int) ($_POST['schol_id'] ?? 0);
        if ($scholId) {
            $stmt = $pdo->prepare("UPDATE scholarships SET schol_status = CASE WHEN schol_status = 'active' THEN 'inactive' ELSE 'active' END WHERE schol_id = ?");
            $stmt->execute([$scholId]);
            $message = 'Scholarship program status updated.';
        }
    }

    if ($action === 'add_requirement') {
        $scholId = (int) ($_POST['schol_id'] ?? 0);
        $label = trim($_POST['label'] ?? '');
        if ($scholId && $label !== '') {
            $orderStmt = $pdo->prepare('SELECT COALESCE(MAX(screq_order), 0) FROM scholar_requirements WHERE screq_schol_id = ?');
            $orderStmt->execute([$scholId]);
            $nextOrder = (int) $orderStmt->fetchColumn() + 1;
            $pdo->prepare('INSERT INTO scholar_requirements (screq_schol_id, screq_order, screq_label) VALUES (?, ?, ?)')
                ->execute([$scholId, $nextOrder, $label]);
            $message = 'Requirement added.';
        }
    }

    if ($action === 'remove_requirement') {
        $screqId = (int) ($_POST['screq_id'] ?? 0);
        if ($screqId) {
            // Don't orphan a requirement that an applicant has already uploaded
            // a file against — that file would become undeletable dead weight,
            // and the applicant's submission would silently lose a document.
            $usedStmt = $pdo->prepare('SELECT COUNT(*) FROM scholarship_app_files WHERE scholappfile_req_id = ?');
            $usedStmt->execute([$screqId]);
            $usedCount = (int) $usedStmt->fetchColumn();

            if ($usedCount > 0) {
                $errors[] = "Can't remove this requirement — $usedCount applicant" . ($usedCount === 1 ? ' has' : 's have') . ' already uploaded a file for it.';
            } else {
                $pdo->prepare('DELETE FROM scholar_requirements WHERE screq_id = ?')->execute([$screqId]);
                $message = 'Requirement removed.';
            }
        }
    }
}

// ===== LIST =====
$scholarships = $pdo->query('SELECT * FROM scholarships ORDER BY schol_status ASC, schol_title')->fetchAll();

$requirementsBySchol = [];
$reqStmt = $pdo->query('SELECT * FROM scholar_requirements ORDER BY screq_schol_id, screq_order');
foreach ($reqStmt->fetchAll() as $req) {
    $requirementsBySchol[$req['screq_schol_id']][] = $req;
}

// How many applicants have used each requirement, so the UI can explain why
// a Remove button is disabled instead of just failing silently.
$reqUsage = [];
$usageStmt = $pdo->query('SELECT scholappfile_req_id, COUNT(*) AS cnt FROM scholarship_app_files GROUP BY scholappfile_req_id');
foreach ($usageStmt->fetchAll() as $row) {
    $reqUsage[$row['scholappfile_req_id']] = (int) $row['cnt'];
}

ob_start();
?>
<div class="p-6 md:p-8 max-w-5xl w-full mx-auto">
  <div class="flex items-start justify-between gap-4 flex-wrap mb-6">
    <div>
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Scholarship Programs</h1>
      <p class="text-gray-500 text-sm md:text-base">Add and update the scholarships and discounts families can apply for.</p>
    </div>
    <button type="button" onclick="openAddModal()" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
      + Add Scholarship Program
    </button>
  </div>

  <?php if ($message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>
  <?php if (!empty($errors)): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm space-y-1">
      <?php foreach ($errors as $error): ?><p><?= htmlspecialchars($error) ?></p><?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if (empty($scholarships)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No scholarship programs yet. Click "+ Add Scholarship Program" to create the first one.</p>
    </div>
  <?php endif; ?>

  <div class="space-y-4">
    <?php foreach ($scholarships as $schol): ?>
      <?php
        $requirements = $requirementsBySchol[$schol['schol_id']] ?? [];
        $tags = $schol['schol_tags'] ? explode(',', $schol['schol_tags']) : [];
        $isActive = $schol['schol_status'] === 'active';
      ?>
      <div class="bg-card border border-gray-200 rounded-xl p-6 <?= $isActive ? '' : 'opacity-60' ?>">
        <div class="flex items-start justify-between gap-4 flex-wrap mb-3">
          <div>
            <h2 class="text-lg font-bold text-gray-900"><?= htmlspecialchars($schol['schol_title']) ?></h2>
            <div class="flex flex-wrap gap-2 mt-1.5">
              <?php foreach ($tags as $tag): ?>
                <?php if (trim($tag) !== ''): ?>
                  <span class="text-xs font-medium px-2 py-0.5 rounded-md bg-blue-50 text-primary"><?= htmlspecialchars(trim($tag)) ?></span>
                <?php endif; ?>
              <?php endforeach; ?>
            </div>
          </div>
          <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $isActive ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?>">
            <?= $isActive ? 'ACTIVE' : 'INACTIVE' ?>
          </span>
        </div>
        <?php if ($schol['schol_deadline']): ?>
          <p class="text-xs text-gray-500 mb-4">Deadline: <?= htmlspecialchars($schol['schol_deadline']) ?></p>
        <?php endif; ?>

        <div class="mb-4">
          <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-2">Required Documents</p>
          <?php if (empty($requirements)): ?>
            <p class="text-sm text-gray-400">No requirements set.</p>
          <?php else: ?>
            <div class="space-y-1.5">
              <?php foreach ($requirements as $req): ?>
                <?php $usedCount = $reqUsage[$req['screq_id']] ?? 0; ?>
                <div class="flex items-center justify-between text-sm border border-gray-100 rounded-lg px-3 py-1.5">
                  <span class="text-gray-700"><?= htmlspecialchars($req['screq_label']) ?></span>
                  <?php if ($usedCount > 0): ?>
                    <span class="text-xs text-gray-400" title="<?= $usedCount ?> applicant(s) already uploaded a file for this requirement">In use — can't remove</span>
                  <?php else: ?>
                    <form method="POST" onsubmit="return confirm('Remove this requirement?');">
                      <input type="hidden" name="action" value="remove_requirement">
                      <input type="hidden" name="screq_id" value="<?= $req['screq_id'] ?>">
                      <button type="submit" class="text-xs text-status-red-text hover:underline font-medium">Remove</button>
                    </form>
                  <?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>

          <form method="POST" class="flex gap-2 mt-2">
            <input type="hidden" name="action" value="add_requirement">
            <input type="hidden" name="schol_id" value="<?= $schol['schol_id'] ?>">
            <input type="text" name="label" placeholder="Add another requirement..." class="flex-1 text-sm border border-gray-300 rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <button type="submit" class="text-xs font-medium px-3 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50 transition-colors">Add</button>
          </form>
        </div>

        <div class="flex gap-2 pt-3 border-t border-gray-100">
          <button type="button"
            onclick='openEditModal(<?= json_encode([
              "id" => $schol['schol_id'],
              "title" => $schol['schol_title'],
              "status" => $schol['schol_status'],
              "deadline" => $schol['schol_deadline'],
              "tags" => $schol['schol_tags'],
            ]) ?>)'
            class="text-xs font-medium px-3 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50 transition-colors">
            Edit Details
          </button>
          <form method="POST" onsubmit="return confirm('<?= $isActive ? 'Deactivate' : 'Activate' ?> this scholarship program? <?= $isActive ? 'Families will no longer see it in the application list.' : 'Families will be able to apply for it again.' ?>');">
            <input type="hidden" name="action" value="toggle_program_status">
            <input type="hidden" name="schol_id" value="<?= $schol['schol_id'] ?>">
            <button type="submit" class="text-xs font-medium px-3 py-1.5 rounded-lg border <?= $isActive ? 'border-status-red-text text-status-red-text hover:bg-status-red-bg' : 'border-status-green-text text-status-green-text hover:bg-status-green-bg' ?> transition-colors">
              <?= $isActive ? 'Deactivate' : 'Activate' ?>
            </button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<!--ADD MODAL-->
<div id="addModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-lg p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900">Add Scholarship Program</h3>
      <button type="button" onclick="closeModal('addModal')" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="action" value="add_program">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Title</label>
        <input type="text" name="title" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
          <select name="status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <option value="active" selected>Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Deadline (optional)</label>
          <input type="date" name="deadline" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        </div>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Tags (comma-separated, optional)</label>
        <input type="text" name="tags" placeholder="e.g. merit, full-tuition" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>

      <div>
        <label class="block text-sm font-medium text-gray-700 mb-2">Required Documents</label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-x-3 gap-y-1.5 mb-2" id="presetChecklist">
          <?php foreach ($presetLabels as $label): ?>
            <label class="flex items-center gap-2 text-sm text-gray-700 cursor-pointer">
              <input type="checkbox" name="requirements[]" value="<?= htmlspecialchars($label) ?>" class="w-4 h-4 rounded accent-primary">
              <?= htmlspecialchars($label) ?>
            </label>
          <?php endforeach; ?>
        </div>
        <div id="customRequirementChips" class="flex flex-wrap gap-2 mb-2"></div>
        <div class="flex gap-2">
          <input type="text" id="customRequirementInput" placeholder="Or type a custom requirement..." class="flex-1 text-sm border border-gray-300 rounded-lg px-3 py-1.5 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <button type="button" onclick="addCustomRequirement()" class="text-xs font-medium px-3 py-1.5 rounded-lg border border-gray-300 text-gray-600 hover:bg-gray-50 transition-colors">+ Add</button>
        </div>
      </div>

      <button type="submit" class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors mt-2">Create Scholarship Program</button>
    </form>
  </div>
</div>

<!--EDIT MODAL (details only — requirements are managed per-card above)-->
<div id="editModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50">
  <div class="bg-white rounded-xl w-full max-w-md p-6">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900">Edit Scholarship Details</h3>
      <button type="button" onclick="closeModal('editModal')" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" class="space-y-3">
      <input type="hidden" name="action" value="update_program">
      <input type="hidden" name="schol_id" id="edit_schol_id">
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Title</label>
        <input type="text" name="title" id="edit_title" required class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Status</label>
          <select name="status" id="edit_status" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <option value="active">Active</option>
            <option value="inactive">Inactive</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Deadline</label>
          <input type="date" name="deadline" id="edit_deadline" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        </div>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1">Tags (comma-separated)</label>
        <input type="text" name="tags" id="edit_tags" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>
      <button type="submit" class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors mt-2">Save Changes</button>
    </form>
  </div>
</div>

<script>
  function openAddModal() {
    document.getElementById('addModal').classList.remove('hidden');
    document.getElementById('addModal').classList.add('flex');
  }
  function closeModal(id) {
    document.getElementById(id).classList.add('hidden');
    document.getElementById(id).classList.remove('flex');
  }
  function openEditModal(schol) {
    document.getElementById('edit_schol_id').value = schol.id;
    document.getElementById('edit_title').value = schol.title || '';
    document.getElementById('edit_status').value = schol.status || 'active';
    document.getElementById('edit_deadline').value = schol.deadline || '';
    document.getElementById('edit_tags').value = schol.tags || '';
    document.getElementById('editModal').classList.remove('hidden');
    document.getElementById('editModal').classList.add('flex');
  }

  function addCustomRequirement() {
    const input = document.getElementById('customRequirementInput');
    const label = input.value.trim();
    if (label === '') return;
    const chipContainer = document.getElementById('customRequirementChips');

    const chip = document.createElement('span');
    chip.className = 'inline-flex items-center gap-1.5 text-xs font-medium pl-2.5 pr-1.5 py-1 rounded-md bg-blue-50 text-primary';
    chip.textContent = label;

    const hiddenInput = document.createElement('input');
    hiddenInput.type = 'hidden';
    hiddenInput.name = 'requirements[]';
    hiddenInput.value = label;
    chip.appendChild(hiddenInput);

    const removeBtn = document.createElement('button');
    removeBtn.type = 'button';
    removeBtn.textContent = '×';
    removeBtn.className = 'text-primary hover:text-primary-hover leading-none';
    removeBtn.onclick = function () { chip.remove(); };
    chip.appendChild(removeBtn);

    chipContainer.appendChild(chip);
    input.value = '';
  }

  document.getElementById('customRequirementInput').addEventListener('keydown', function (e) {
    if (e.key === 'Enter') {
      e.preventDefault();
      addCustomRequirement();
    }
  });
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Scholarship Programs — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>