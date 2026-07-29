<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/allow_role.php';
require_once __DIR__ . '/../includes/sidebar.php';

$refDir = __DIR__ . '/../uploads/fee_references/';
if (!is_dir($refDir)) mkdir($refDir, 0755, true);

$files = [
    'uniform_fees' => ['label' => 'Uniform Fee Schedule', 'category' => 'uniform'],
    'books_fees'   => ['label' => 'Book Fee Schedule', 'category' => 'books'],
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

$search = trim($_GET['search'] ?? '');
$category = $_GET['category'] ?? '';

$filtered = array_filter($files, function ($f, $key) use ($search, $category) {
    $matchesSearch = $search === '' || stripos($f['label'], $search) !== false;
    $matchesCategory = $category === '' || $f['category'] === $category;
    return $matchesSearch && $matchesCategory;
}, ARRAY_FILTER_USE_BOTH);

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Fees Reference</h1>
    <p class="text-gray-500 text-sm md:text-base">
      Upload the current fee schedule PDFs. These appear on students' Payments page as reference documents.
    </p>
  </div>

  <?php if ($message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>

  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search reference documents</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. uniform" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Category</label>
      <select name="category" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All categories</option>
        <option value="uniform" <?= $category === 'uniform' ? 'selected' : '' ?>>Tuition</option>
        <option value="uniform" <?= $category === 'uniform' ? 'selected' : '' ?>>Uniform</option>
        <option value="books" <?= $category === 'books' ? 'selected' : '' ?>>Books</option>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $category !== ''): ?>
      <a href="fees_reference.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($filtered)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No reference documents match your search.</p>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($filtered as $key => $f): ?>
        <?php
          $path = $refDir . $key . '.pdf';
          $exists = file_exists($path);
        ?>
        <div class="bg-card border border-gray-200 rounded-xl p-6 flex items-center justify-between gap-4 flex-wrap">
          <div>
            <p class="font-semibold text-gray-900"><?= htmlspecialchars($f['label']) ?></p>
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
  <?php endif; ?>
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