<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

// ROLE ACCESS
$staffRoles = ['admissions', 'treasury', 'registrar', 'faculty', 'principal', 'ict_head', 'guidance'];
$isStaff = in_array($loggedInUserRole, $staffRoles, true);
$canManage = $loggedInUserRole === 'registrar';

$roleLabels = [
  'faculty' => 'Faculty', 'registrar' => 'Registrar', 'admissions' => 'Admissions', 'treasury' => 'Treasury',
  'principal' => 'Principal', 'ict_head' => 'ICT Head', 'guidance' => 'Guidance',
];

// UPLOAD SETTINGS
$uploadDir = __DIR__ . '/../uploads/handbook/';
$allowedExtensions = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx'];
$maxSize = 10 * 1024 * 1024;

$message = '';
$errors = [];

//HANDLE UPLOAD / EDIT / DELETE =====
if ($canManage && $_SERVER['REQUEST_METHOD'] === 'POST') {
  $action = $_POST['action'] ?? '';

  if ($action === 'upload') {
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $file = $_FILES['doc_file'] ?? null;

    if ($title === '') $errors[] = 'A title is required.';
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
      $errors[] = 'Please choose a file to upload.';
    } else {
      $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
      if (!in_array($ext, $allowedExtensions, true)) $errors[] = 'Only PDF, Word, Excel and PowerPoint files are accepted.';
      if ($file['size'] > $maxSize) $errors[] = 'File is too large. Maximum size is 10MB.';
    }

    if (!$errors) {
      if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
      $newName = date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
      if (move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
        $stmt = $pdo->prepare('INSERT INTO handbook_repository (res_title, res_description, res_file_path, res_uploaded_by) VALUES (?, ?, ?, ?)');
        $stmt->execute([$title, $description !== '' ? $description : null, 'uploads/handbook/' . $newName, $loggedInUserId]);
        $message = 'Document uploaded.';
      } else {
        $errors[] = 'Could not save the file. Check that the uploads folder is writable.';
      }
    }
  }

  if ($action === 'edit') {
    $resId = (int) ($_POST['res_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    if ($title === '') {
      $errors[] = 'A title is required.';
    } else {
      $stmt = $pdo->prepare('UPDATE handbook_repository SET res_title = ?, res_description = ? WHERE res_id = ?');
      $stmt->execute([$title, $description !== '' ? $description : null, $resId]);
      $message = 'Document updated.';
    }
  }

  if ($action === 'delete') {
    $resId = (int) ($_POST['res_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT res_file_path FROM handbook_repository WHERE res_id = ?');
    $stmt->execute([$resId]);
    $path = $stmt->fetchColumn();
    if ($path !== false) {
      $pdo->prepare('DELETE FROM handbook_repository WHERE res_id = ?')->execute([$resId]);
      $disk = $uploadDir . basename($path);
      if (is_file($disk)) unlink($disk);
      $message = 'Document deleted.';
    }
  }
}

// SEARCH
$query = trim($_GET['search'] ?? '');
$sql = 'SELECT r.*, s.staff_first_name, s.staff_last_name, s.staff_role
        FROM handbook_repository r
        LEFT JOIN staff s ON s.staff_id = r.res_uploaded_by';
$params = [];
if ($query !== '') {
  $sql .= ' WHERE r.res_title LIKE ? OR r.res_description LIKE ?';
  $params = ['%' . $query . '%', '%' . $query . '%'];
}
$sql .= ' ORDER BY r.res_uploaded_at DESC, r.res_id DESC';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$resources = $stmt->fetchAll();

ob_start();
?>

<div class="<?= UI_PAGE ?>">
  <?= ui_header('Document Repository', 'Access the handbook and guides for the current academic year.',
      $canManage ? '<button type="button" onclick="openDocModal()" class="bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">+ Upload Document</button>' : '') ?>

  <?php if ($message): ?><?= ui_alert('success', htmlspecialchars($message)) ?><?php endif; ?>
  <?php if ($errors): ?><?= ui_alert_list('error', $errors) ?><?php endif; ?>

  <div class="bg-card border border-gray-200 rounded-xl p-6">
    <div class="flex items-start justify-end gap-4 flex-wrap mb-6">

      <!-- Search -->
      <div class="relative w-full sm:w-64">
        <form method="GET" class="relative">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 text-gray-400 absolute left-3 top-1/2 -translate-y-1/2">
            <circle cx="11" cy="11" r="7" stroke-linecap="round" stroke-linejoin="round"></circle>
            <path d="m21 21-4.3-4.3" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          <input type="text" name="search" value="<?= htmlspecialchars($query) ?>" placeholder="Search resources..." class="w-full border border-gray-300 rounded-lg pl-9 pr-4 py-2.5 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-transparent">
        </form>
      </div>
    </div>

    <!-- Resources List -->
    <?php if (count($resources) === 0): ?>
      <div class="border border-gray-200 rounded-xl p-8 text-center">
        <p class="text-sm text-gray-500">
          <?= $query !== '' ? 'No resources match "' . htmlspecialchars($query) . '".' : 'No documents have been uploaded yet.' ?>
        </p>
      </div>
    <?php else: ?>
      <div class="space-y-4">
        <?php foreach ($resources as $resource): ?>
          <?php
          $fileName = basename($resource['res_file_path']);
          $fileExists = is_file($uploadDir . $fileName);
          $uploader = trim(($resource['staff_first_name'] ?? '') . ' ' . ($resource['staff_last_name'] ?? ''));
          $uploaderRole = $roleLabels[$resource['staff_role'] ?? ''] ?? '';
          ?>
          <div class="border border-gray-200 rounded-xl p-6 flex items-center justify-between gap-4 flex-wrap">
            <div class="flex items-center gap-4 min-w-0">
              <!-- Document Icon -->
              <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center shrink-0">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary">
                  <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20" stroke-linecap="round" stroke-linejoin="round"></path>
                  <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
              </div>
              <div class="min-w-0">
                <p class="font-semibold text-gray-900"><?= htmlspecialchars($resource['res_title']) ?></p>
                <p class="text-xs text-gray-400 mt-0.5">
                  Uploaded on <?= htmlspecialchars(date('F j, Y', strtotime($resource['res_uploaded_at']))) ?><?= $uploader ? ' · By ' . htmlspecialchars($uploader) . ($uploaderRole ? ' (' . htmlspecialchars($uploaderRole) . ')' : '') : '' ?>
                </p>
                <?php if ($resource['res_description']): ?>
                  <p class="text-sm text-gray-600 mt-1"><?= htmlspecialchars($resource['res_description']) ?></p>
                <?php endif; ?>
              </div>
            </div>
            <div class="flex items-center gap-3 shrink-0">
              <?php if ($canManage): ?>
                <button type="button" class="text-xs font-medium text-primary hover:underline"
                  onclick="openDocModal(<?= htmlspecialchars(json_encode(['id' => (int) $resource['res_id'], 'title' => $resource['res_title'], 'description' => (string) $resource['res_description']], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)">Edit</button>
                <form method="POST" class="inline" onsubmit="return confirm('Delete this document? The file will be removed.')">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="res_id" value="<?= (int) $resource['res_id'] ?>">
                  <button type="submit" class="text-xs font-medium text-status-red-text hover:underline">Delete</button>
                </form>
              <?php endif; ?>
              <?php if ($fileExists): ?>
                <a href="../uploads/handbook/<?= rawurlencode($fileName) ?>" target="_blank" rel="noopener" class="bg-primary hover:bg-primary-hover text-white text-sm font-medium px-4 py-2 rounded-lg transition-colors">View</a>
              <?php else: ?>
                <span class="text-xs font-medium text-gray-400 px-3 py-2 rounded-lg bg-gray-100">File missing</span>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($canManage): ?>
<!--UPLOAD/EDIT MODAL-->
<div id="docModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-md p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900" id="docModalTitle">Upload Document</h3>
      <button type="button" onclick="closeDocModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <form method="POST" enctype="multipart/form-data" class="space-y-4">
      <input type="hidden" name="action" id="doc_action" value="upload">
      <input type="hidden" name="res_id" id="doc_id" value="">
      <div>
        <label class="<?= UI_LABEL ?>">Title <span class="text-red-500">*</span></label>
        <input type="text" name="title" id="doc_title" required maxlength="200" class="w-full <?= UI_INPUT ?>">
      </div>
      <div>
        <label class="<?= UI_LABEL ?>">Description</label>
        <textarea name="description" id="doc_desc" rows="3" class="w-full <?= UI_INPUT ?>"></textarea>
      </div>
      <div id="doc_file_wrap">
        <label class="<?= UI_LABEL ?>">File <span class="text-red-500">*</span></label>
        <input type="file" name="doc_file" id="doc_file" accept=".pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx" class="w-full text-sm text-gray-700">
        <p class="text-xs text-gray-500 mt-1">PDF, Word, Excel or PowerPoint, up to 10MB.</p>
      </div>
      <div class="flex gap-3 pt-2">
        <button type="submit" class="flex-1 <?= UI_BTN_PRIMARY ?>">Save</button>
        <button type="button" onclick="closeDocModal()" class="flex-1 border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-2.5 rounded-lg transition-colors">Cancel</button>
      </div>
    </form>
  </div>
</div>

<script>
  //UPLOAD/EDIT MODAL
  function openDocModal(doc) {
    var modal = document.getElementById('docModal');
    document.getElementById('docModalTitle').textContent = doc ? 'Edit Document' : 'Upload Document';
    document.getElementById('doc_action').value = doc ? 'edit' : 'upload';
    document.getElementById('doc_id').value = doc ? doc.id : '';
    document.getElementById('doc_title').value = doc ? doc.title : '';
    document.getElementById('doc_desc').value = doc ? doc.description : '';
    document.getElementById('doc_file_wrap').style.display = doc ? 'none' : 'block';
    document.getElementById('doc_file').value = '';
    modal.classList.remove('hidden');
    modal.classList.add('flex');
  }
  function closeDocModal() {
    var modal = document.getElementById('docModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }
</script>
<?php endif; ?>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Document Repository — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
