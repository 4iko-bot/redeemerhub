<?php
$allowedRoles = ['principal'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$scholappId = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare(
    "SELECT sa.*, e.enrollment_grade_level, e.enrollment_strand, e.enrollment_general_average,
            s.student_first_name, s.student_last_name, s.student_lrn, s.student_birth_date, s.student_sex, s.student_address,
            u.user_email, u.user_phone,
            sc.schol_title, sc.schol_deadline, sc.schol_tags
     FROM scholarship_applications sa
     JOIN enrollments e ON e.enrollment_id = sa.scholapp_enrollment_id
     JOIN students s ON s.student_id = e.enrollment_student_id
     LEFT JOIN users u ON u.user_id = e.enrollment_submitted_by
     JOIN scholarships sc ON sc.schol_id = sa.scholapp_schol_id
     WHERE sa.scholapp_id = ?"
);
$stmt->execute([$scholappId]);
$app = $stmt->fetch();

if (!$app) {
    header('Location: scholarships.php');
    exit;
}

// scholapp_reviewed_by / scholapp_reviewed_at / scholapp_remarks are optional —
// older installs may not have them yet, so we detect them instead of assuming.
function column_exists(PDO $pdo, string $table, string $column): bool {
    try {
        $pdo->query("SELECT $column FROM $table LIMIT 0");
        return true;
    } catch (PDOException $e) {
        return false;
    }
}
$hasReviewedBy = column_exists($pdo, 'scholarship_applications', 'scholapp_reviewed_by');
$hasReviewedAt = column_exists($pdo, 'scholarship_applications', 'scholapp_reviewed_at');
$hasRemarks    = column_exists($pdo, 'scholarship_applications', 'scholapp_remarks');

// ===== HANDLE APPROVE/REJECT =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];

    // Server-side enforcement: approving requires the confirmation checkbox
    // to have actually been submitted, even if the disabled button was
    // bypassed via devtools. Rejecting doesn't require it, since rejecting
    // doesn't claim the documents were verified.
    if ($action === 'approve' && empty($_POST['confirmed_review'])) {
        header('Location: scholarship_view.php?id=' . $scholappId . '&error=must_confirm');
        exit;
    }

    if (in_array($action, ['approve', 'reject'], true)) {
        $newStatus = $action === 'approve' ? 'approved' : 'rejected';
        $remarks = trim($_POST['remarks'] ?? '');

        $setClauses = ['scholapp_status = ?'];
        $updateParams = [$newStatus];
        if ($hasReviewedBy) { $setClauses[] = 'scholapp_reviewed_by = ?'; $updateParams[] = $loggedInUserId; }
        if ($hasReviewedAt) { $setClauses[] = 'scholapp_reviewed_at = NOW()'; }
        if ($hasRemarks)    { $setClauses[] = 'scholapp_remarks = ?'; $updateParams[] = ($remarks !== '' ? $remarks : null); }
        $updateParams[] = $scholappId;

        $stmt = $pdo->prepare('UPDATE scholarship_applications SET ' . implode(', ', $setClauses) . ' WHERE scholapp_id = ?');
        $stmt->execute($updateParams);
        header('Location: scholarships.php?updated=1');
        exit;
    }
}

// ===== REQUIREMENTS + UPLOADED FILES FOR THIS SCHOLARSHIP =====
$reqStmt = $pdo->prepare('SELECT * FROM scholar_requirements WHERE screq_schol_id = ? ORDER BY screq_order');
$reqStmt->execute([$app['scholapp_schol_id']]);
$requirements = $reqStmt->fetchAll();

$filesByReq = [];
$fileStmt = $pdo->prepare('SELECT * FROM scholarship_app_files WHERE scholappfile_app_id = ?');
$fileStmt->execute([$scholappId]);
foreach ($fileStmt->fetchAll() as $f) {
    $filesByReq[$f['scholappfile_req_id']] = $f;
}

$statusStyles = [
    'pending'  => 'bg-status-amber-bg text-status-amber-text',
    'approved' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
];
$tags = $app['schol_tags'] ? explode(',', $app['schol_tags']) : [];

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
        <p class="text-gray-500 text-sm md:text-base mb-2"><?= htmlspecialchars($app['schol_title']) ?></p>
        <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $statusStyles[$app['scholapp_status']] ?? 'bg-gray-100 text-gray-600' ?>">
          <?= htmlspecialchars(strtoupper($app['scholapp_status'])) ?>
        </span>
      </div>
      <a href="scholarships.php" class="text-sm font-medium text-primary hover:underline shrink-0">
        ← Back to Scholarship Applications
      </a>
    </div>
  </div>

  <?php if (isset($_GET['error']) && $_GET['error'] === 'must_confirm'): ?>
    <div class="bg-status-red-bg text-status-red-text rounded-xl px-4 py-3 mb-6 text-sm">
      You must confirm that you've reviewed the submitted requirements before approving.
    </div>
  <?php endif; ?>

  <!--STUDENT INFORMATION-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Student Information</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">LRN:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['student_lrn']) ?></span></div>
      <div><span class="text-gray-500">Email:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['user_email'] ?? '—') ?></span></div>
      <div><span class="text-gray-500">Birth Date:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($app['student_birth_date']))) ?></span></div>
      <div><span class="text-gray-500">Sex:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(ucfirst($app['student_sex'])) ?></span></div>
      <div><span class="text-gray-500">Grade Level:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_grade_level']) ?></span></div>
      <?php if ($app['enrollment_strand']): ?>
        <div><span class="text-gray-500">Strand:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_strand']) ?></span></div>
      <?php endif; ?>
      <?php if ($app['enrollment_general_average']): ?>
        <div><span class="text-gray-500">General Average:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['enrollment_general_average']) ?></span></div>
      <?php endif; ?>
      <div class="md:col-span-2"><span class="text-gray-500">Address:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($app['student_address']) ?></span></div>
    </div>
  </div>

  <!--SCHOLARSHIP INFO-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Scholarship</h2>
    <div class="flex flex-wrap gap-2 mb-2">
      <?php foreach ($tags as $tag): ?>
        <span class="text-xs font-medium px-2 py-0.5 rounded-md bg-blue-50 text-primary"><?= htmlspecialchars(trim($tag)) ?></span>
      <?php endforeach; ?>
    </div>
    <?php if ($app['schol_deadline']): ?>
      <p class="text-xs text-gray-500">Deadline: <?= htmlspecialchars($app['schol_deadline']) ?></p>
    <?php endif; ?>
  </div>

  <!--SUBMITTED REQUIREMENTS-->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Submitted Requirements</h2>
    <?php if (empty($requirements)): ?>
      <p class="text-sm text-gray-500">This scholarship has no requirement documents configured.</p>
    <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($requirements as $req): ?>
          <?php $file = $filesByReq[$req['screq_id']] ?? null; ?>
          <div class="border border-gray-200 rounded-lg px-4 py-3 flex items-center justify-between gap-3">
            <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars($req['screq_label']) ?></span>
            <?php if ($file): ?>
              <a href="../<?= htmlspecialchars($file['scholappfile_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">
                View
              </a>
            <?php else: ?>
              <span class="text-xs text-status-red-text font-medium">Not uploaded</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <?php if ($hasRemarks && $app['scholapp_remarks'] && $app['scholapp_status'] !== 'pending'): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
      <h2 class="text-lg font-bold text-gray-900 mb-5">Remarks</h2>
      <p class="text-sm text-gray-700 whitespace-pre-line"><?= htmlspecialchars($app['scholapp_remarks']) ?></p>
    </div>
  <?php endif; ?>

  <!--APPROVE/REJECT ACTIONS-->
  <?php if ($app['scholapp_status'] === 'pending'): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-6">
      <?php if ($hasRemarks): ?>
        <div class="mb-5">
          <label class="block text-sm font-medium text-gray-700 mb-1">Remarks (optional)</label>
          <textarea name="remarks" id="remarksInput" rows="2" placeholder="Internal note — e.g. reason for rejection, or conditions of approval" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"></textarea>
        </div>
      <?php endif; ?>

      <label class="flex items-start gap-3 mb-5 cursor-pointer">
        <input type="checkbox" id="confirm-review" class="mt-1 w-4 h-4 rounded accent-primary">
        <span class="text-sm text-gray-700">
          I have reviewed the submitted requirements above and confirm this application is ready for a decision.
        </span>
      </label>

      <div class="flex gap-3">
        <form method="POST" id="approveForm">
          <input type="hidden" name="action" value="approve">
          <input type="hidden" name="confirmed_review" id="confirmed_review_input" value="">
          <?php if ($hasRemarks): ?><input type="hidden" name="remarks" id="approveRemarks"><?php endif; ?>
          <button type="submit" id="approveBtn" disabled
            class="bg-forest hover:bg-forest-hover disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
            Approve Application
          </button>
        </form>
        <form method="POST" id="rejectForm">
          <input type="hidden" name="action" value="reject">
          <?php if ($hasRemarks): ?><input type="hidden" name="remarks" id="rejectRemarks"><?php endif; ?>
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
  const remarksInput = document.getElementById('remarksInput');
  const approveRemarks = document.getElementById('approveRemarks');
  const rejectRemarks = document.getElementById('rejectRemarks');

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
      if (remarksInput && approveRemarks) approveRemarks.value = remarksInput.value;
      if (!confirm('Approve this scholarship application?')) {
        e.preventDefault();
      }
    });
  }

  const rejectForm = document.getElementById('rejectForm');
  if (rejectForm) {
    rejectForm.addEventListener('submit', function (e) {
      if (remarksInput && rejectRemarks) rejectRemarks.value = remarksInput.value;
      if (!confirm('Reject this scholarship application? The applicant will need to be informed separately.')) {
        e.preventDefault();
      }
    });
  }
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Scholarship Application — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>
