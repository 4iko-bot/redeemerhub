<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/stud_sidebar.php';
require_once __DIR__ . '/../includes/db.php';

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';
$typeFilter = $_GET['type'] ?? '';

$feeTypes = [
    'tuition' => 'Tuition',
    'books'   => 'Books',
    'uniform' => 'Uniform',
];

$sql = 'SELECT * FROM payments WHERE paym_user_id = ?';
$params = [$loggedInUserId];

if ($search !== '') {
    $sql .= ' AND (paym_fee_type LIKE ? OR paym_file_path LIKE ?)';
    $params[] = '%' . $search . '%';
    $params[] = '%' . $search . '%';
}
if (in_array($statusFilter, ['pending', 'verified', 'rejected'], true)) {
    $sql .= ' AND paym_status = ?';
    $params[] = $statusFilter;
}
if (array_key_exists($typeFilter, $feeTypes)) {
    $sql .= ' AND paym_fee_type = ?';
    $params[] = $typeFilter;
}
$sql .= ' ORDER BY paym_uploaded_at DESC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$statusStyles = [
    'pending'  => 'bg-status-amber-bg text-status-amber-text',
    'verified' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <!-- ===== PAYMENT LOG (title + intro + filters + table all merged into this card) ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
    <div class="flex items-start justify-between gap-4 flex-wrap mb-6">
      <div>
        <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">Payment Log</h1>
        <p class="text-gray-500 text-sm md:text-base">Every proof of payment you've submitted, with its current status.</p>
      </div>
      <a href="payments.php" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
        Return to Payments
      </a>
    </div>

    <!-- ===== SEARCH + FILTERS (instant, auto-submits on input/change) ===== -->
    <form method="GET" id="filterForm" class="border border-gray-200 rounded-xl p-5 mb-6 flex flex-wrap gap-3 items-end">
      <div class="flex-1 min-w-[200px]">
        <label class="block text-xs font-medium text-gray-600 mb-1">Search by fee type or filename</label>
        <input
          type="text"
          name="search"
          id="searchInput"
          value="<?= htmlspecialchars($search) ?>"
          placeholder="e.g. tuition"
          class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"
        >
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Fee Type</label>
        <select name="type" id="typeSelect" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="">All types</option>
          <?php foreach ($feeTypes as $value => $label): ?>
            <option value="<?= htmlspecialchars($value) ?>" <?= $typeFilter === $value ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
        <select name="status" id="statusSelect" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="">All statuses</option>
          <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
          <option value="verified" <?= $statusFilter === 'verified' ? 'selected' : '' ?>>Verified</option>
          <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
        </select>
      </div>
      <?php if ($search !== '' || $statusFilter !== '' || $typeFilter !== ''): ?>
        <a href="payment_log.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
      <?php endif; ?>
      <noscript>
        <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
          Filter
        </button>
      </noscript>
    </form>

    <!-- ===== RESULTS TABLE ===== -->
    <?php if (empty($payments)): ?>
      <div class="border border-gray-200 rounded-xl p-8 text-center">
        <p class="text-sm text-gray-500">No payment records match your search.</p>
      </div>
    <?php else: ?>
      <div class="border border-gray-200 rounded-xl overflow-hidden overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="bg-gray-50 border-b border-gray-200">
              <th class="text-left font-semibold text-gray-600 px-4 py-3">Fee Type</th>
              <th class="text-left font-semibold text-gray-600 px-4 py-3">Amount</th>
              <th class="text-left font-semibold text-gray-600 px-4 py-3">File</th>
              <th class="text-left font-semibold text-gray-600 px-4 py-3">Uploaded</th>
              <th class="text-left font-semibold text-gray-600 px-4 py-3">Status</th>
              <th class="text-right font-semibold text-gray-600 px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <?php foreach ($payments as $entry): ?>
              <?php $statusClass = $statusStyles[$entry['paym_status']] ?? 'bg-gray-100 text-gray-600'; ?>
              <tr class="hover:bg-gray-50 transition-colors">
                <td class="px-4 py-3 font-medium text-gray-900">
                  <?= htmlspecialchars(ucfirst($entry['paym_fee_type'])) ?>
                </td>
                <td class="px-4 py-3 text-gray-900">
                  <?= peso($entry['paym_amount']) ?>
                </td>
                <td class="px-4 py-3 text-gray-500 max-w-[220px] truncate">
                  <?= htmlspecialchars(basename($entry['paym_file_path'])) ?>
                </td>
                <td class="px-4 py-3 text-gray-500 whitespace-nowrap">
                  <?= htmlspecialchars(date('M j, Y g:i A', strtotime($entry['paym_uploaded_at']))) ?>
                </td>
                <td class="px-4 py-3">
                  <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusClass ?>">
                    <?= htmlspecialchars(strtoupper($entry['paym_status'])) ?>
                  </span>
                </td>
                <td class="px-4 py-3 text-right">
                  <a href="../<?= htmlspecialchars($entry['paym_file_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors inline-block">
                    View
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<script>
  (function () {
    var form = document.getElementById('filterForm');
    var search = document.getElementById('searchInput');
    var status = document.getElementById('statusSelect');
    var type = document.getElementById('typeSelect');
    var debounceTimer;

    // Dropdowns filter instantly on change
    status.addEventListener('change', function () {
      form.submit();
    });
    type.addEventListener('change', function () {
      form.submit();
    });

    // Search box filters instantly as you type, debounced so it doesn't
    // reload on every single keystroke
    search.addEventListener('input', function () {
      clearTimeout(debounceTimer);
      debounceTimer = setTimeout(function () {
        form.submit();
      }, 400);
    });
  })();
</script>
<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payment Log — enrollero',
    'sectionLabel' => 'Student',
    'breadcrumbs' => [
        ['label' => 'Payments', 'href' => 'payments.php'],
        ['label' => 'Payment Log', 'href' => null],
    ],
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>