<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';

$currentSy = get_current_school_year($pdo);
$studentId = require_active_student($pdo, $loggedInUserId, $loggedInUserRole);
$studentStmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
$studentStmt->execute([$studentId]);
$student = $studentStmt->fetch();
if (!$student) {
    clear_active_student();
    header('Location: ' . (strtolower($loggedInUserRole) === 'student' ? 'enrollment.php?new=1' : 'select_student.php'));
    exit;
}
$enrollStmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
$enrollStmt->execute([$studentId, $currentSy['sy_id']]);
$enrollment = $enrollStmt->fetch();

$payments = [];
if ($enrollment) {
    $stmt = $pdo->prepare(
        'SELECT p.*, s.staff_first_name, s.staff_last_name
         FROM payments p
         LEFT JOIN staff s ON s.staff_id = p.paym_reviewed_by
         WHERE p.paym_enrollment_id = ?
         ORDER BY p.paym_uploaded_at DESC'
    );
    $stmt->execute([$enrollment['enrollment_id']]);
    $payments = $stmt->fetchAll();
}

function peso($amount) {
  return $amount !== null ? '₱' . number_format($amount, 2, '.', ',') : '—';
}

function statusBadgeClasses(string $status): string {
  return match ($status) {
    'verified' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
    default => 'bg-status-amber-bg text-status-amber-text',
  };
}

ob_start();
?>
<div class="p-6 md:p-8 max-w-5xl w-full mx-auto">
  <div class="flex items-center justify-between gap-4 flex-wrap mb-6">
    <div>
      <h1 class="text-2xl md:text-3xl font-bold text-gray-900">Payment Log</h1>
      <p class="text-gray-500 text-sm md:text-base">Full payment history for this child.</p>
    </div>
    <a href="payments.php" class="border border-gray-300 hover:border-primary hover:text-primary text-gray-700 font-medium text-sm px-4 py-2 rounded-lg transition-colors">← Back to Payments</a>
  </div>

  <div class="bg-card border border-gray-200 rounded-xl overflow-hidden">
    <?php if (empty($payments)): ?>
      <div class="p-10 text-center text-sm text-gray-500">No payments submitted yet for this school year.</div>
    <?php else: ?>
      <table class="w-full text-sm">
        <thead class="bg-gray-50 text-gray-500 text-xs uppercase tracking-wide">
          <tr>
            <th class="text-left px-5 py-3 font-semibold">Fee Type</th>
            <th class="text-left px-5 py-3 font-semibold">Method</th>
            <th class="text-left px-5 py-3 font-semibold">Reference No.</th>
            <th class="text-right px-5 py-3 font-semibold">Amount</th>
            <th class="text-left px-5 py-3 font-semibold">Status</th>
            <th class="text-left px-5 py-3 font-semibold">Reviewed By</th>
            <th class="text-left px-5 py-3 font-semibold">Submitted</th>
            <th class="text-left px-5 py-3 font-semibold">Proof</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
          <?php foreach ($payments as $p): ?>
            <tr>
              <td class="px-5 py-3 text-gray-900 font-medium"><?= htmlspecialchars($p['paym_fee_type']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= htmlspecialchars($p['paym_plan']) ?></td>
              <td class="px-5 py-3 text-gray-600"><?= htmlspecialchars($p['paym_reference_number'] ?? '—') ?></td>
              <td class="px-5 py-3 text-right text-gray-900"><?= peso($p['paym_amount']) ?></td>
              <td class="px-5 py-3">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-md <?= statusBadgeClasses($p['paym_status']) ?>">
                  <?= htmlspecialchars(strtoupper($p['paym_status'])) ?>
                </span>
              </td>
              <td class="px-5 py-3 text-gray-600">
                <?= $p['staff_first_name'] ? htmlspecialchars($p['staff_first_name'] . ' ' . $p['staff_last_name']) : '—' ?>
              </td>
              <td class="px-5 py-3 text-gray-500"><?= htmlspecialchars(date('M j, Y g:i A', strtotime($p['paym_uploaded_at']))) ?></td>
              <td class="px-5 py-3">
                <a href="../<?= htmlspecialchars($p['paym_file_path']) ?>" target="_blank" class="text-primary hover:underline">View</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payment Log — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'activeChildName' => $student['student_first_name'] . ' ' . $student['student_last_name'],
    'signOutHref' => '../logout.php',
]);
?>