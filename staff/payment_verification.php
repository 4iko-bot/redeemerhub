<?php
$allowedRoles = ['treasury'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/review_reasons.php';
require_once __DIR__ . '/../includes/fees.php';

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

$actionMessage = '';
$actionError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paym_id'], $_POST['action'])) {
    $paymId = (int) $_POST['paym_id'];
    $action = $_POST['action'];

    if (in_array($action, ['verify', 'reject'], true)) {
        $reason = trim($_POST['review_reason'] ?? '');
        $note   = trim($_POST['review_note'] ?? '');

        if (empty($_POST['viewed_proof'])) {
            $actionError = 'You must open and view the proof of payment before verifying or rejecting.';
        } elseif ($action === 'reject' && ($err = validate_reject_review($reason, $note, PAYMENT_REJECT_REASONS)) !== '') {
            $actionError = $err;
        } else {
            $newStatus = $action === 'verify' ? 'verified' : 'rejected';
            $pdo->beginTransaction();
            try {
                // Verify keeps only the optional note; reject keeps reason + note.
                $stmt = $pdo->prepare(
                    'UPDATE payments SET paym_status = ?, paym_reviewed_by = ?, paym_reviewed_at = NOW(),
                            paym_review_reason = ?, paym_review_note = ?
                     WHERE paym_id = ? AND paym_status = "pending"'
                );
                $stmt->execute([
                    $newStatus, $loggedInUserId,
                    $action === 'reject' ? $reason : null,
                    $note !== '' ? $note : null,
                    $paymId,
                ]);

                // Verifying the first installment makes the student officially enrolled.
                if ($action === 'verify' && $stmt->rowCount() > 0) {
                    $pStmt = $pdo->prepare('SELECT paym_enrollment_id, paym_fee_type FROM payments WHERE paym_id = ?');
                    $pStmt->execute([$paymId]);
                    $pRow = $pStmt->fetch();
                    if ($pRow && $pRow['paym_enrollment_id'] && in_array($pRow['paym_fee_type'], [FIRST_INSTALLMENT_KEY, 'downpayment', 'tuition'], true)) {
                        mark_enrolled($pdo, (int) $pRow['paym_enrollment_id']);
                    }
                }
                $pdo->commit();
                $actionMessage = 'Payment ' . $newStatus . ' successfully.';
            } catch (Exception $e) {
                $pdo->rollBack();
                $actionError = 'Something went wrong saving the review. Please try again.';
            }
        }
    }
}

$search = trim($_GET['search'] ?? '');
$statusFilter = $_GET['status'] ?? '';

$sql = "SELECT p.*, u.user_email,
               s.student_first_name, s.student_last_name
        FROM payments p
        LEFT JOIN users u ON u.user_id = p.paym_user_id
        LEFT JOIN enrollments e ON e.enrollment_id = p.paym_enrollment_id
        LEFT JOIN students s ON s.student_id = e.enrollment_student_id
        WHERE 1=1";
$params = [];
if ($search !== '') {
    $sql .= ' AND (s.student_first_name LIKE ? OR s.student_last_name LIKE ? OR u.user_email LIKE ?)';
    $params[] = "%$search%"; $params[] = "%$search%"; $params[] = "%$search%";
}
if (in_array($statusFilter, ['pending', 'verified', 'rejected'], true)) {
    $sql .= ' AND p.paym_status = ?';
    $params[] = $statusFilter;
}
$sql .= ' ORDER BY p.paym_uploaded_at ASC';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$payments = $stmt->fetchAll();

$statsStmt = $pdo->query(
    "SELECT COUNT(*) AS total, SUM(paym_status = 'pending') AS pending,
            SUM(paym_status = 'verified') AS verified, SUM(paym_status = 'rejected') AS rejected
     FROM payments"
);
$stats = $statsStmt->fetch();

$statusStyles = [
    'pending' => 'bg-status-amber-bg text-status-amber-text',
    'verified' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Payment Verification</h1>
    <p class="text-gray-500 text-sm md:text-base">Review and verify student proof-of-payment submissions.</p>
  </div>

  <?php if ($actionMessage): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($actionMessage) ?></div>
  <?php endif; ?>
  <?php if ($actionError): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($actionError) ?></div>
  <?php endif; ?>

  <div class="grid sm:grid-cols-4 gap-4 mb-6">
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">TOTAL SUBMISSIONS</p>
      <p class="text-2xl font-bold text-gray-900"><?= (int) $stats['total'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">PENDING</p>
      <p class="text-2xl font-bold text-status-amber-text"><?= (int) $stats['pending'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">VERIFIED</p>
      <p class="text-2xl font-bold text-status-green-text"><?= (int) $stats['verified'] ?></p>
    </div>
    <div class="bg-card border border-gray-200 rounded-xl p-5">
      <p class="text-xs font-semibold text-gray-500 mb-1">REJECTED</p>
      <p class="text-2xl font-bold text-status-red-text"><?= (int) $stats['rejected'] ?></p>
    </div>
  </div>

  <form method="GET" class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex flex-wrap gap-3 items-end">
    <div class="flex-1 min-w-[200px]">
      <label class="block text-xs font-medium text-gray-600 mb-1">Search by student name or email</label>
      <input type="text" name="search" value="<?= htmlspecialchars($search) ?>" placeholder="e.g. Dela Cruz" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
    </div>
    <div>
      <label class="block text-xs font-medium text-gray-600 mb-1">Status</label>
      <select name="status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
        <option value="">All statuses</option>
        <option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="verified" <?= $statusFilter === 'verified' ? 'selected' : '' ?>>Verified</option>
        <option value="rejected" <?= $statusFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
      </select>
    </div>
    <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Filter</button>
    <?php if ($search !== '' || $statusFilter !== ''): ?>
      <a href="payment_verification.php" class="text-sm text-gray-500 hover:text-gray-700 px-2 py-2">Clear</a>
    <?php endif; ?>
  </form>

  <?php if (empty($payments)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No payment submissions match your search.</p>
    </div>
  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
      <table class="w-full text-sm">
        <thead class="bg-gray-50 border-b border-gray-200">
          <tr class="text-left text-xs font-semibold text-gray-500">
            <th class="px-5 py-3">Student</th>
            <th class="px-5 py-3">Fee Type</th>
            <th class="px-5 py-3">Amount</th>
            <th class="px-5 py-3">Submitted</th>
            <th class="px-5 py-3">Status</th>
            <th class="px-5 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($payments as $p): ?>
            <tr class="hover:bg-gray-50">
              <td class="px-5 py-3">
                <p class="font-medium text-gray-900"><?= htmlspecialchars(trim(($p['student_first_name'] ?? '') . ' ' . ($p['student_last_name'] ?? '')) ?: 'Unknown student') ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($p['user_email']) ?></p>
              </td>
              <td class="px-5 py-3 text-gray-700"><?= htmlspecialchars(ucfirst($p['paym_fee_type'])) ?></td>
              <td class="px-5 py-3 font-medium text-gray-900"><?= peso($p['paym_amount']) ?></td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($p['paym_uploaded_at']))) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$p['paym_status']] ?? 'bg-gray-100 text-gray-600' ?>">
                  <?= htmlspecialchars(strtoupper($p['paym_status'])) ?>
                </span>
                <?php $noteText = review_text($p['paym_review_reason'] ?? null, $p['paym_review_note'] ?? null, PAYMENT_REJECT_REASONS); ?>
                <?php if ($noteText !== ''): ?>
                  <p class="text-xs text-gray-500 mt-1 max-w-[220px]">Note: <?= htmlspecialchars($noteText) ?></p>
                <?php endif; ?>
              </td>
              <td class="px-5 py-3">
                <div class="flex items-center justify-end gap-2 flex-wrap">
                  <a href="../<?= htmlspecialchars($p['paym_file_path']) ?>" target="_blank"
                     class="view-link border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors"
                     data-viewed-for="<?= $p['paym_id'] ?>">
                    View Proof
                  </a>

                  <?php if ($p['paym_status'] === 'pending'): ?>
                    <button type="button" data-for="<?= $p['paym_id'] ?>" disabled
                      onclick="openReview(<?= (int) $p['paym_id'] ?>, 'verify', <?= htmlspecialchars(json_encode(trim(($p['student_first_name'] ?? '') . ' ' . ($p['student_last_name'] ?? ''))), ENT_QUOTES) ?>)"
                      class="action-btn bg-forest hover:bg-forest-hover disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                      Verify
                    </button>
                    <button type="button" data-for="<?= $p['paym_id'] ?>" disabled
                      onclick="openReview(<?= (int) $p['paym_id'] ?>, 'reject', <?= htmlspecialchars(json_encode(trim(($p['student_first_name'] ?? '') . ' ' . ($p['student_last_name'] ?? ''))), ENT_QUOTES) ?>)"
                      class="action-btn border border-status-red-text text-status-red-text hover:bg-status-red-bg disabled:border-gray-300 disabled:text-gray-300 disabled:cursor-not-allowed font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                      Reject
                    </button>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</div>

<!-- REVIEW MODAL (verify = optional note, reject = reason + note) -->
<div id="reviewModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-md p-6 my-8">
    <div class="flex items-start justify-between mb-1">
      <h3 class="text-lg font-bold text-gray-900" id="reviewTitle">Review payment</h3>
      <button type="button" onclick="closeReview()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>
    <p class="text-sm text-gray-500 mb-4" id="reviewSubtitle"></p>
    <form method="POST" class="space-y-3" id="reviewForm">
      <input type="hidden" name="paym_id" id="reviewPaymId">
      <input type="hidden" name="action" id="reviewAction">
      <input type="hidden" name="viewed_proof" value="1">
      <div id="reasonWrap" class="hidden">
        <label class="block text-sm font-medium text-gray-700 mb-1">Reason <span class="text-red-500">*</span></label>
        <select name="review_reason" id="reviewReason" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
          <option value="">Select a reason…</option>
          <?php foreach (PAYMENT_REJECT_REASONS as $code => $label): ?>
            <option value="<?= $code ?>"><?= htmlspecialchars($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-sm font-medium text-gray-700 mb-1" id="noteLabel">Note (optional)</label>
        <textarea name="review_note" id="reviewNote" rows="3" maxlength="500" placeholder="Add details the parent should see…" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"></textarea>
        <p class="text-xs text-gray-400 mt-1">The parent can see this note on their Payments page.</p>
      </div>
      <p id="reviewError" class="hidden text-sm text-status-red-text"></p>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeReview()" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Cancel</button>
        <button type="submit" id="reviewSubmit" class="font-medium text-sm px-4 py-2 rounded-lg text-white transition-colors"></button>
      </div>
    </form>
  </div>
</div>

<script>
  // Action buttons stay disabled until the proof has been opened.
  document.querySelectorAll('.view-link').forEach(function (link) {
    link.addEventListener('click', function () {
      const id = this.dataset.viewedFor;
      document.querySelectorAll('.action-btn[data-for="' + id + '"]').forEach(function (el) { el.disabled = false; });
    });
  });

  function openReview(paymId, mode, studentName) {
    const isReject = mode === 'reject';
    document.getElementById('reviewPaymId').value = paymId;
    document.getElementById('reviewAction').value = mode;
    document.getElementById('reviewTitle').textContent = isReject ? 'Reject payment' : 'Verify payment';
    document.getElementById('reviewSubtitle').textContent = (studentName || 'Student') + (isReject ? ' — choose why, so the parent knows what to fix.' : ' — confirms the amount and proof are correct.');
    document.getElementById('reasonWrap').classList.toggle('hidden', !isReject);
    document.getElementById('reviewReason').value = '';
    document.getElementById('reviewNote').value = '';
    document.getElementById('noteLabel').textContent = isReject ? 'Note (required if reason is "Other")' : 'Note (optional)';
    document.getElementById('reviewError').classList.add('hidden');
    const btn = document.getElementById('reviewSubmit');
    btn.textContent = isReject ? 'Reject payment' : 'Verify payment';
    btn.className = 'font-medium text-sm px-4 py-2 rounded-lg text-white transition-colors ' + (isReject ? 'bg-danger hover:bg-red-900' : 'bg-forest hover:bg-forest-hover');
    document.getElementById('reviewModal').classList.remove('hidden');
    document.getElementById('reviewModal').classList.add('flex');
  }
  function closeReview() {
    document.getElementById('reviewModal').classList.add('hidden');
    document.getElementById('reviewModal').classList.remove('flex');
  }
  document.getElementById('reviewForm').addEventListener('submit', function (e) {
    const isReject = document.getElementById('reviewAction').value === 'reject';
    const err = document.getElementById('reviewError');
    if (isReject) {
      const reason = document.getElementById('reviewReason').value;
      const note = document.getElementById('reviewNote').value.trim();
      if (!reason) { e.preventDefault(); err.textContent = 'Please choose a reason.'; err.classList.remove('hidden'); return; }
      if (reason === 'other' && note === '') { e.preventDefault(); err.textContent = 'Please type out the reason.'; err.classList.remove('hidden'); return; }
    }
  });
</script>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payment Verification — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>