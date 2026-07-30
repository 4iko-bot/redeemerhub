<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$isStudent = ($loggedInUserRole === 'student');

// ===== BASIC ACCOUNT INFO (every role has this) =====
$userStmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
$userStmt->execute([$loggedInUserId]);
$user = $userStmt->fetch();

$fullName = trim(($user['user_first_name'] ?? '') . ' ' . ($user['user_last_name'] ?? ''));

// ===== STUDENT-ONLY: enrollment record + documents =====
$enrec = null;
$documents = [];

if ($isStudent) {
    $enrecStmt = $pdo->prepare('SELECT * FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
    $enrecStmt->execute([$loggedInUserId]);
    $enrec = $enrecStmt->fetch();

    if ($enrec) {
        $docStmt = $pdo->prepare('SELECT * FROM documents WHERE doc_user_id = ? ORDER BY doc_type');
        $docStmt->execute([$loggedInUserId]);
        $documents = $docStmt->fetchAll();
    }
}

$docLabels = [
    'birth-cert'   => 'Birth Certificate (PSA)',
    'report-card'  => 'Report Card (Form 138)',
    'good-moral'   => 'Certificate of Good Moral',
    'esc-form'     => 'ESC Form',
    'form-137'     => 'Form 137/SF 10',
    'waiver'       => 'Waiver Request of Document',
];

function val($v) {
    return ($v !== null && $v !== '') ? htmlspecialchars($v) : '—';
}

ob_start();
?>
<div class="p-6 md:p-8 max-w-5xl w-full mx-auto">
  <!-- ===== HEADER CARD (same for every role) ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6 flex items-center justify-between gap-4 flex-wrap">
    <div>
      <h1 class="text-2xl font-bold text-gray-900"><?= htmlspecialchars($fullName ?: 'User') ?></h1>
      <p class="text-sm text-gray-500 mt-1">
        Account Type: <span class="font-medium text-gray-700"><?= htmlspecialchars(ucfirst($loggedInUserRole)) ?></span>
        · Email: <span class="font-medium text-gray-700"><?= htmlspecialchars($user['user_email'] ?? '—') ?></span>
        <?php if (!empty($user['user_phone'])): ?>
          · Phone: <span class="font-medium text-gray-700"><?= htmlspecialchars($user['user_phone']) ?></span>
        <?php endif; ?>
      </p>
    </div>
    <button class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
      Edit Profile
    </button>
  </div>

  <?php if (!$isStudent): ?>
    <!-- ===== STAFF: no enrollment data exists, nothing more to show ===== -->
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No additional profile details for staff accounts.</p>
    </div>

  <?php elseif (!$enrec): ?>
    <!-- ===== STUDENT who hasn't filled out My Enrollment yet ===== -->
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">
        No enrollment information on file yet.
        <a href="../student/enrollment.php" class="text-primary hover:underline">Complete your enrollment form</a> to see it here.
      </p>
    </div>

  <?php else: ?>
    <!-- ===== STUDENT: tabbed Personal / Educational / Family ===== -->
    <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
      <!-- Tab buttons -->
      <div class="flex flex-wrap gap-2 mb-6 border-b border-gray-200 pb-4">
        <button type="button" class="profile-tab-btn active-tab bg-primary text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors" data-tab="personal">
          Personal Information
        </button>
        <button type="button" class="profile-tab-btn bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors" data-tab="education">
          Educational Background
        </button>
        <button type="button" class="profile-tab-btn bg-white border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors" data-tab="family">
          Family Background
        </button>
      </div>

      <!-- Personal Information -->
      <div class="profile-tab-panel" data-panel="personal">
        <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Student Number:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_student_number']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">LRN:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_lrn']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Last Name:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_last_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">First Name:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_first_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Middle Name:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_middle_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Extension Name:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_extension_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Birth Date:</span><span class="text-gray-900 font-medium text-right"><?= $enrec['enrec_birth_date'] ? htmlspecialchars(date('F j, Y', strtotime($enrec['enrec_birth_date']))) : '—' ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Sex:</span><span class="text-gray-900 font-medium text-right"><?= val(ucfirst($enrec['enrec_sex'] ?? '')) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Religion:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_religion']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Grade Level:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_grade_level']) ?></span></div>
          <?php if (!empty($enrec['enrec_strand'])): ?>
            <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Strand:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_strand']) ?></span></div>
          <?php endif; ?>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Address:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_address']) ?></span></div>
        </div>
      </div>

      <!-- Educational Background -->
      <div class="profile-tab-panel hidden" data-panel="education">
        <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Last School Attended:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_last_school_attended']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Address of School:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_school_address']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">General Average:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_general_average']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Reasons for Leaving:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_reasons_for_leaving']) ?></span></div>
        </div>
      </div>

      <!-- Family Background -->
      <div class="profile-tab-panel hidden" data-panel="family">
        <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Father's Name:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_father_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Father's Occupation:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_father_occupation']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Mother's Name:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_mother_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Mother's Occupation:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_mother_occupation']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Guardian's Name:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_guardian_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Relationship to Student:</span><span class="text-gray-900 font-medium text-right"><?= val($enrec['enrec_guardian_relationship']) ?></span></div>
        </div>
      </div>
    </div>

    <!-- ===== UPLOADED DOCUMENTS (students only) ===== -->
    <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
      <h2 class="text-xl font-bold text-gray-900 mb-5">Uploaded Documents</h2>
      <?php if (empty($documents)): ?>
        <p class="text-sm text-gray-500">
          No documents uploaded yet. <a href="../student/requirements.php" class="text-primary hover:underline">Go to Requirements</a> to upload.
        </p>
      <?php else: ?>
        <div class="space-y-3">
          <?php foreach ($documents as $doc): ?>
            <div class="border border-gray-200 rounded-lg px-4 py-3 flex items-center justify-between gap-3 flex-wrap">
              <span class="text-sm font-medium text-gray-700">
                <?= htmlspecialchars($docLabels[$doc['doc_type']] ?? ucwords(str_replace('-', ' ', $doc['doc_type']))) ?>
              </span>
              <div class="flex items-center gap-2 shrink-0">
                <span class="text-xs font-semibold px-2 py-0.5 rounded-md <?= $doc['doc_status'] === 'uploaded' ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?>">
                  <?= htmlspecialchars(strtoupper($doc['doc_status'])) ?>
                </span>
                <?php if ($doc['doc_status'] === 'uploaded' && $doc['doc_file_path']): ?>
                  <a href="<?= htmlspecialchars($doc['doc_file_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">View</a>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>

<script>
  document.querySelectorAll('.profile-tab-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
      const target = this.dataset.tab;

      document.querySelectorAll('.profile-tab-btn').forEach(function (b) {
        b.classList.remove('bg-primary', 'text-white', 'active-tab');
        b.classList.add('bg-white', 'border', 'border-gray-300', 'text-gray-700');
      });
      this.classList.remove('bg-white', 'border', 'border-gray-300', 'text-gray-700');
      this.classList.add('bg-primary', 'text-white', 'active-tab');

      document.querySelectorAll('.profile-tab-panel').forEach(function (panel) {
        panel.classList.toggle('hidden', panel.dataset.panel !== target);
      });
    });
  });
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'My Profile — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
]);
?>