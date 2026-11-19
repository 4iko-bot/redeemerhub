<?php
$allowedRoles = ['admissions'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/review_reasons.php';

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

//HANDLE APPROVE/REJECT FROM THIS PAGE TOO =====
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
        $reason = trim($_POST['review_reason'] ?? '');
        $note   = trim($_POST['review_note'] ?? '');

        if ($action === 'reject' && ($err = validate_reject_review($reason, $note, ADMISSIONS_REJECT_REASONS)) !== '') {
            header('Location: admissions_view.php?id=' . $enrollmentId . '&error=' . ($reason === '' ? 'need_reason' : 'need_note'));
            exit;
        }

        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        // $loggedInUserId here is the staff_id (see staff_auth_check.php)
        $stmt = $pdo->prepare(
            'UPDATE enrollments
             SET enrollment_status = ?, enrollment_reviewed_by = ?, enrollment_reviewed_at = NOW(),
                 enrollment_review_reason = ?, enrollment_review_note = ?
             WHERE enrollment_id = ?'
        );
        $stmt->execute([
            $newStatus, $loggedInUserId,
            $action === 'reject' ? $reason : null,
            $note !== '' ? $note : null,
            $enrollmentId,
        ]);
        header('Location: admissions.php?updated=1');
        exit;
    }
}

//THIS ENROLLMENT'S UPLOADED DOCUMENTS =====
$docsStmt = $pdo->prepare('SELECT * FROM required_documents WHERE doc_enrollment_id = ? ORDER BY doc_type');
$docsStmt->execute([$enrollmentId]);
$documents = $docsStmt->fetchAll();

// Payment history incl. Treasury notes, so Admissions sees any payment issues on this application.
$payStmt = $pdo->prepare('SELECT * FROM payments WHERE paym_enrollment_id = ? ORDER BY paym_uploaded_at DESC');
$payStmt->execute([$enrollmentId]);
$paymentHistory = $payStmt->fetchAll();

$statusStyles = [
    'submitted' => 'bg-status-amber-bg text-status-amber-text',
    'approved'  => 'bg-status-green-bg text-status-green-text',
    'rejected'  => 'bg-status-red-bg text-status-red-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <!--HEADER CARD-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
      <div>
        <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">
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
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm">
      You must confirm that you've reviewed the submitted documents before approving.
    </div>
  <?php endif; ?>

  <?php if (isset($_GET['error']) && in_array($_GET['error'], ['need_reason', 'need_note'], true)): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm">
      <?= $_GET['error'] === 'need_reason' ? 'Please choose a reason for rejecting this application.' : 'Please type out the reason when choosing "Other".' ?>
    </div>
  <?php endif; ?>

  <?php $prevReview = review_text($app['enrollment_review_reason'] ?? null, $app['enrollment_review_note'] ?? null, ADMISSIONS_REJECT_REASONS); ?>
  <?php if ($prevReview !== ''): ?>
    <div class="bg-status-amber-bg text-status-amber-text rounded-xl px-4 py-3 mb-6 text-sm">
      <span class="font-semibold">Review note on file:</span> <?= htmlspecialchars($prevReview) ?>
    </div>
  <?php endif; ?>

  <!--STUDENT INFORMATION-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Student Information</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">LRN:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['student_lrn']) ?></span></div>
      <div><span class="text-gray-500">Email:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['user_email']) ?></span></div>
      <div><span class="text-gray-500">Birth Date:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($app['student_birth_date']))) ?></span></div>
      <div><span class="text-gray-500">Sex:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(ucfirst($app['student_sex'])) ?></span></div>
      <div><span class="text-gray-500">Grade Level:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_grade_level']) ?></span></div>
      <?php if (($app['enrollment_interview_status'] ?? 'not_required') !== 'not_required'): ?>
        <div><span class="text-gray-500">Intended Course:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_intended_course'] ?? '—') ?></span></div>
        <div><span class="text-gray-500">Cluster:</span> <span class="font-medium text-gray-900"><?= $app['enrollment_strand'] ? htmlspecialchars($app['enrollment_strand']) : 'Not assigned yet' ?></span></div>
        <div><span class="text-gray-500">Career Interview:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(['pending' => 'Waiting for schedule', 'scheduled' => 'Scheduled', 'completed' => 'Completed'][$app['enrollment_interview_status']] ?? '') ?></span> <a href="interviews.php" class="text-primary hover:underline text-xs ml-1">Open interviews</a></div>
      <?php endif; ?>
      <div class="md:col-span-2"><span class="text-gray-500">Address:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['student_address']) ?></span></div>
      <div class="md:col-span-2"><span class="text-gray-500">Last School Attended:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_last_school_attended']) ?></span></div>
      <div><span class="text-gray-500">General Average:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_general_average']) ?></span></div>
    </div>
  </div>

  <!--SUBMITTED DOCUMENTS-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Submitted Documents</h2>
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

  <!--PAYMENT HISTORY + TREASURY NOTES-->
  <?php if (!empty($paymentHistory)): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
      <h2 class="text-lg font-bold text-gray-900 mb-5">Payments &amp; Treasury Notes</h2>
      <div class="space-y-3">
        <?php foreach ($paymentHistory as $pay): ?>
          <?php $pNote = review_text($pay['paym_review_reason'] ?? null, $pay['paym_review_note'] ?? null, PAYMENT_REJECT_REASONS); ?>
          <div class="border border-gray-200 rounded-lg px-4 py-3">
            <div class="flex items-center justify-between gap-3 flex-wrap">
              <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars(ucwords(str_replace('_', ' ', $pay['paym_fee_type']))) ?> · ₱<?= number_format((float) $pay['paym_amount'], 2) ?></span>
              <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $pay['paym_status'] === 'verified' ? 'bg-status-green-bg text-status-green-text' : ($pay['paym_status'] === 'rejected' ? 'bg-status-red-bg text-status-red-text' : 'bg-status-amber-bg text-status-amber-text') ?>">
                <?= htmlspecialchars(strtoupper($pay['paym_status'])) ?>
              </span>
            </div>
            <?php if ($pNote !== ''): ?>
              <p class="text-xs text-gray-500 mt-1.5">Treasury note: <?= htmlspecialchars($pNote) ?></p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <!--APPROVE/REJECT ACTIONS-->
  <?php if ($app['enrollment_status'] === 'submitted'): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <label class="flex items-start gap-3 mb-5 cursor-pointer">
        <input type="checkbox" id="confirm-review" class="mt-1 w-4 h-4 rounded accent-primary">
        <span class="text-sm text-gray-700">
          I have opened and reviewed all submitted documents above, and confirm this application is ready for a decision.
        </span>
      </label>

      <form method="POST" id="decisionForm" class="space-y-4">
        <input type="hidden" name="confirmed_review" id="confirmed_review_input" value="">
        <div class="grid md:grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Reason <span class="text-gray-400 font-normal">(required to reject)</span></label>
            <select name="review_reason" id="reviewReason" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
              <option value="">Select a reason…</option>
              <?php foreach (ADMISSIONS_REJECT_REASONS as $code => $label): ?>
                <option value="<?= $code ?>"><?= htmlspecialchars($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Note <span class="text-gray-400 font-normal">(optional; required for "Other")</span></label>
            <textarea name="review_note" id="reviewNote" rows="2" maxlength="500" placeholder="Add details the parent should see…" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"></textarea>
          </div>
        </div>
        <div class="flex gap-3">
          <button type="submit" name="action" value="approve" id="approveBtn" disabled
            class="bg-forest hover:bg-forest-hover disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
            Approve Application
          </button>
          <button type="submit" name="action" value="reject" id="rejectBtn" disabled
            class="border border-status-red-text text-status-red-text hover:bg-status-red-bg disabled:border-gray-300 disabled:text-gray-300 disabled:cursor-not-allowed font-medium px-6 py-2.5 rounded-lg transition-colors">
            Reject Application
          </button>
        </div>
      </form>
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

  const decisionForm = document.getElementById('decisionForm');
  if (decisionForm) {
    decisionForm.addEventListener('submit', function (e) {
      const action = e.submitter ? e.submitter.value : '';
      if (action === 'reject') {
        const reason = document.getElementById('reviewReason').value;
        const note = document.getElementById('reviewNote').value.trim();
        if (!reason) { e.preventDefault(); alert('Please choose a reason for rejecting.'); return; }
        if (reason === 'other' && note === '') { e.preventDefault(); alert('Please type out the reason.'); return; }
        if (!confirm('Reject this application? The parent will see your reason and can fix and resubmit.')) e.preventDefault();
      } else if (action === 'approve') {
        if (!confirm('Approve this application? This will notify the student to proceed to payment.')) e.preventDefault();
      }
    });
  }
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Application Detail — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>