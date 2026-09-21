<?php
$allowedRoles = ['admissions'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$enrollmentId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT e.*, s.student_first_name, s.student_last_name, s.student_lrn, s.student_birth_date, s.student_sex, s.student_address,
            u.user_email, u.user_phone
     FROM enrollments e
     JOIN students s ON s.student_id = e.enrollment_student_id
     LEFT JOIN users u ON u.user_id = e.enrollment_submitted_by
     WHERE e.enrollment_id = ?"
);
$stmt->execute([$enrollmentId]);
$app = $stmt->fetch();

if (!$app) {
    header('Location: admissions.php');
    exit;
}

// ===== HANDLE APPROVE/REJECT FROM THIS PAGE TOO =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Server-side enforcement: even if someone bypassed the disabled
    // button via devtools, an approve action REQUIRES the confirmation
    // checkbox to have actually been submitted. Reject doesn't require it,
    // since rejecting doesn't claim the documents were verified.
    if ($action === 'approve' && empty($_POST['confirmed_review'])) {
        header('Location: admissions_view.php?id=' . $enrollmentId . '&error=must_confirm');
        exit;
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        // $loggedInUserId here is the staff_id (see staff_auth_check.php)
        $stmt = $pdo->prepare(
            'UPDATE enrollments
             SET enrollment_status = ?, enrollment_reviewed_by = ?, enrollment_reviewed_at = NOW()
             WHERE enrollment_id = ?'
        );
        $stmt->execute([$newStatus, $loggedInUserId, $enrollmentId]);
        header('Location: admissions.php?updated=1');
        exit;
    }
}

// ===== THIS ENROLLMENT'S UPLOADED DOCUMENTS =====
$docsStmt = $pdo->prepare('SELECT * FROM required_documents WHERE doc_enrollment_id = ? ORDER BY doc_type');
$docsStmt->execute([$enrollmentId]);
$documents = $docsStmt->fetchAll();

$statusStyles = [
    'submitted' => 'bg-status-amber-bg text-status-amber-text',
    'approved'  => 'bg-status-green-bg text-status-green-text',
    'rejected'  => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <!-- ===== HEADER CARD ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
      <div>
        <h1 class="text-2xl font-bold text-gray-900 mb-1">
          <?= htmlspecialchars($app['student_first_name'] . ' ' . $app['student_last_name']) ?>
        </h1>
        <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$app['enrollment_status']] ?? 'bg-gray-100 text-gray-600' ?>">
          <?= htmlspecialchars(strtoupper($app['enrollment_status'])) ?>
        </span>
      </div>
      <a href="admissions.php" class="text-sm font-medium text-primary hover:underline shrink-0">
        ← Back to Applications
      </a>
    </div>
  </div>

  <?php if (isset($_GET['error']) && $_GET['error'] === 'must_confirm'): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      You must confirm that you've reviewed the submitted documents before approving.
    </div>
  <?php endif; ?>

  <!-- ===== STUDENT INFORMATION ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Student Information</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">LRN:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['student_lrn']) ?></span></div>
      <div><span class="text-gray-500">Email:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['user_email']) ?></span></div>
      <div><span class="text-gray-500">Birth Date:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($app['student_birth_date']))) ?></span></div>
      <div><span class="text-gray-500">Sex:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(ucfirst($app['student_sex'])) ?></span></div>
      <div><span class="text-gray-500">Grade Level:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_grade_level']) ?></span></div>
      <?php if ($app['enrollment_strand']): ?>
        <div><span class="text-gray-500">Strand:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_strand']) ?></span></div>
      <?php endif; ?>
      <div class="md:col-span-2"><span class="text-gray-500">Address:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['student_address']) ?></span></div>
      <div class="md:col-span-2"><span class="text-gray-500">Last School Attended:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_last_school_attended']) ?></span></div>
      <div><span class="text-gray-500">General Average:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_general_average']) ?></span></div>
    </div>
  </div>

  <!-- ===== SUBMITTED DOCUMENTS ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Submitted Documents</h2>
    <?php if (empty($documents)): ?>
      <p class="text-sm text-gray-500">No documents uploaded yet.</p>
    <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($documents as $doc): ?>
          <div class="border border-gray-200 rounded-lg px-4 py-3 flex items-center justify-between gap-3">
            <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars(ucwords(str_replace('-', ' ', $doc['doc_type']))) ?></span>
            <?php if ($doc['doc_status'] === 'uploaded' && $doc['doc_file_path']): ?>
              <a href="<?= htmlspecialchars($doc['doc_file_path']) ?>" target="_blank" class="doc-view-link border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                View
              </a>
            <?php else: ?>
              <span class="text-xs text-gray-400">Not uploaded</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ===== APPROVE/REJECT ACTIONS ===== -->
  <?php if ($app['enrollment_status'] === 'submitted'): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
      <label class="flex items-start gap-3 mb-5 cursor-pointer">
        <input type="checkbox" id="confirm-review" class="mt-1 w-4 h-4 rounded accent-primary">
        <span class="text-sm text-gray-700">
          I have opened and reviewed all submitted documents above, and confirm this application is ready for a decision.
        </span>
      </label>

      <div class="flex gap-3">
        <form method="POST" id="approveForm">
          <input type="hidden" name="action" value="approve">
          <input type="hidden" name="confirmed_review" id="confirmed_review_input" value="">
          <button type="submit" id="approveBtn" disabled
            class="bg-forest hover:bg-forest-hover disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-medium px-6 py-2.5 rounded-lg transition-colors">
            Approve Application
          </button>
        </form>
        <form method="POST" id="rejectForm">
          <input type="hidden" name="action" value="reject">
          <button type="submit" id="rejectBtn" disabled
            class="border border-status-red-text text-status-red-text hover:bg-status-red-bg disabled:border-gray-300 disabled:text-gray-300 disabled:cursor-not-allowed font-medium px-6 py-2.5 rounded-lg transition-colors">
            Reject Application
          </button>
        </form>
      </div>
      <p class="text-xs text-gray-400 mt-3">
        Check the box above to enable these actions.
      </p>
    </div>
  <?php endif; ?>
</div>

<script>
  const confirmBox = document.getElementById('confirm-review');
  const approveBtn = document.getElementById('approveBtn');
  const rejectBtn = document.getElementById('rejectBtn');
  const confirmedInput = document.getElementById('confirmed_review_input');

  if (confirmBox) {
    confirmBox.addEventListener('change', function () {
      approveBtn.disabled = !this.checked;
      rejectBtn.disabled = !this.checked;
      confirmedInput.value = this.checked ? '1' : '';
    });
  }

  const approveForm = document.getElementById('approveForm');
  if (approveForm) {
    approveForm.addEventListener('submit', function (e) {
      if (!confirm('Approve this application? This will notify the student to proceed to payment.')) {
        e.preventDefault();
      }
    });
  }

  const rejectForm = document.getElementById('rejectForm');
  if (rejectForm) {
    rejectForm.addEventListener('submit', function (e) {
      if (!confirm('Reject this application? This action can be reconsidered later, but the student will need to be informed separately.')) {
        e.preventDefault();
      }
    });
  }
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Application Detail — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>