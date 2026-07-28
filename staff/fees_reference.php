<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';

$refDir = __DIR__ . '/../uploads/fee_references/';
if (!is_dir($refDir)) mkdir($refDir, 0755, true);

$files = [
    'uniform_fees' => 'Uniform Fee Schedule',
    'books_fees'   => 'Book Fee Schedule',
];

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['doc_key'], $_FILES['ref_file'])) {
    $key = $_POST['doc_key'];
    if (array_key_exists($key, $files) && $_FILES['ref_file']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['ref_file']['name'], PATHINFO_EXTENSION));
        if ($ext === 'pdf') {
            move_uploaded_file($_FILES['ref_file']['tmp_name'], $refDir . $key . '.pdf');
            $message = 'Uploaded successfully.';
        } else {
            $message = 'Only PDF files are accepted.';
        }
    }
}

ob_start();
?>
<div class="p-6 md:p-8 max-w-3xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl font-bold text-gray-900 mb-1">Fees Reference</h1>
    <p class="text-gray-500 text-sm">
      Upload the current fee schedule PDFs. These appear on students' Payments page as reference documents.
    </p>
  </div>

  <?php if ($message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      <?= htmlspecialchars($message) ?>
    </div>
  <?php endif; ?>

  <div class="space-y-4">
    <?php foreach ($files as $key => $label): ?>
      <?php
        $path = $refDir . $key . '.pdf';
        $exists = file_exists($path);
      ?>
      <div class="bg-card border border-gray-200 rounded-xl p-6 flex items-center justify-between gap-4 flex-wrap">
        <div>
          <p class="font-semibold text-gray-900"><?= htmlspecialchars($label) ?></p>
          <p class="text-xs text-gray-500 mt-0.5">
            <?= $exists ? 'Last updated ' . date('M j, Y g:i A', filemtime($path)) : 'Not yet uploaded' ?>
          </p>
        </div>
        <div class="flex items-center gap-2 shrink-0">
          <?php if ($exists): ?>
            <a href="../uploads/fee_references/<?= $key ?>.pdf" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">View</a>
          <?php endif; ?>
          <form method="POST" enctype="multipart/form-data" class="inline-flex">
            <input type="hidden" name="doc_key" value="<?= $key ?>">
            <input type="file" name="ref_file" id="file-<?= $key ?>" accept=".pdf" class="hidden" onchange="this.form.submit()">
            <label for="file-<?= $key ?>" class="cursor-pointer bg-forest hover:bg-forest-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
              <?= $exists ? 'Replace' : 'Upload' ?>
            </label>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Fees Reference — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>