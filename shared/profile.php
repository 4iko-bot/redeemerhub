<?php
require_once __DIR__ . '/../includes/any_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';

$isStaffAccount = ($loggedInAccountType === 'staff');

// ===== BASIC ACCOUNT INFO =====
if ($isStaffAccount) {
    $userStmt = $pdo->prepare('SELECT staff_first_name AS user_first_name, staff_last_name AS user_last_name, staff_email AS user_email, NULL AS user_phone FROM staff WHERE staff_id = ?');
} else {
    $userStmt = $pdo->prepare('SELECT * FROM users WHERE user_id = ?');
}
$userStmt->execute([$loggedInUserId]);
$user = $userStmt->fetch();

$fullName = trim(($user['user_first_name'] ?? '') . ' ' . ($user['user_last_name'] ?? ''));

// ===== ACTIVE CHILD (parent/student accounts only): profile, enrollment, guardians, documents =====
$currentSy = get_current_school_year($pdo);
$activeStudentId = $isStaffAccount ? null : get_active_student_id();
$student = null;
$enrollment = null;
$guardianRows = ['father' => null, 'mother' => null, 'guardian' => null];
$documents = [];

if ($activeStudentId) {
    $stmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
    $stmt->execute([$activeStudentId]);
    $student = $stmt->fetch();

    if ($student) {
        $stmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
        $stmt->execute([$activeStudentId, $currentSy['sy_id']]);
        $enrollment = $stmt->fetch();

        $gStmt = $pdo->prepare('SELECT * FROM guardians WHERE guardian_student_id = ?');
        $gStmt->execute([$activeStudentId]);
        foreach ($gStmt->fetchAll() as $g) {
            $guardianRows[$g['guardian_relationship']] = $g;
        }

        if ($enrollment) {
            $docStmt = $pdo->prepare('SELECT * FROM required_documents WHERE doc_enrollment_id = ? ORDER BY doc_type');
            $docStmt->execute([$enrollment['enrollment_id']]);
            $documents = $docStmt->fetchAll();
        }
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
  <!-- ===== ACCOUNT HEADER (the logged-in parent/student) ===== -->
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
    <?php if (!$isStaffAccount): ?>
    <a href="../student/select_student.php" class="border border-gray-300 hover:border-primary hover:text-primary text-gray-700 font-medium text-sm px-4 py-2 rounded-lg transition-colors">
      Switch Child
    </a>
    <?php endif; ?>
  </div>

  <?php if ($isStaffAccount): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">No additional profile details for staff accounts.</p>
    </div>

  <?php elseif (!$student): ?>
    <div class="bg-card border border-gray-200 rounded-xl p-8 text-center">
      <p class="text-sm text-gray-500">
        No child selected yet.
        <a href="../student/select_student.php" class="text-primary hover:underline">Add or select a child</a> to see their profile here.
      </p>
    </div>

  <?php else: ?>
    <div class="bg-card border border-gray-200 rounded-xl p-4 mb-6 flex items-center gap-3">
      <div class="w-9 h-9 rounded-full bg-blue-50 flex items-center justify-center text-primary shrink-0">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5"><circle cx="12" cy="8" r="4" stroke-linecap="round" stroke-linejoin="round" /><path d="M4 20c0-4 3.5-6 8-6s8 2 8 6" stroke-linecap="round" stroke-linejoin="round" /></svg>
      </div>
      <div>
        <p class="text-sm font-semibold text-gray-900"><?= htmlspecialchars($student['student_first_name'] . ' ' . $student['student_last_name']) ?></p>
        <p class="text-xs text-gray-500">Viewing this child's profile · S.Y. <?= htmlspecialchars($currentSy['sy_label']) ?></p>
      </div>
    </div>

    <!-- ===== TABBED Personal / Educational / Family ===== -->
    <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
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
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Student Number:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_number']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">LRN:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_lrn']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Last Name:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_last_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">First Name:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_first_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Middle Name:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_middle_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Extension Name:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_extension_name']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Birth Date:</span><span class="text-gray-900 font-medium text-right"><?= $student['student_birth_date'] ? htmlspecialchars(date('F j, Y', strtotime($student['student_birth_date']))) : '—' ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Sex:</span><span class="text-gray-900 font-medium text-right"><?= val(ucfirst($student['student_sex'] ?? '')) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Religion:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_religion']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Grade Level:</span><span class="text-gray-900 font-medium text-right"><?= val($enrollment['enrollment_grade_level'] ?? null) ?></span></div>
          <?php if (!empty($enrollment['enrollment_strand'])): ?>
            <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Strand:</span><span class="text-gray-900 font-medium text-right"><?= val($enrollment['enrollment_strand']) ?></span></div>
          <?php endif; ?>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Address:</span><span class="text-gray-900 font-medium text-right"><?= val($student['student_address']) ?></span></div>
        </div>
      </div>

      <!-- Educational Background -->
      <div class="profile-tab-panel hidden" data-panel="education">
        <?php if (!$enrollment): ?>
          <p class="text-sm text-gray-500">No enrollment on file for S.Y. <?= htmlspecialchars($currentSy['sy_label']) ?> yet. <a href="../student/enrollment.php" class="text-primary hover:underline">Complete the registration form</a>.</p>
        <?php else: ?>
        <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Last School Attended:</span><span class="text-gray-900 font-medium text-right"><?= val($enrollment['enrollment_last_school_attended']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Address of School:</span><span class="text-gray-900 font-medium text-right"><?= val($enrollment['enrollment_school_address']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">General Average:</span><span class="text-gray-900 font-medium text-right"><?= val($enrollment['enrollment_general_average']) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3 md:col-span-2"><span class="text-gray-500">Reasons for Leaving:</span><span class="text-gray-900 font-medium text-right"><?= val($enrollment['enrollment_reasons_for_leaving']) ?></span></div>
        </div>
        <?php endif; ?>
      </div>

      <!-- Family Background -->
      <div class="profile-tab-panel hidden" data-panel="family">
        <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Father's Name:</span><span class="text-gray-900 font-medium text-right"><?= val($guardianRows['father']['guardian_name'] ?? null) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Father's Occupation:</span><span class="text-gray-900 font-medium text-right"><?= val($guardianRows['father']['guardian_occupation'] ?? null) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Mother's Name:</span><span class="text-gray-900 font-medium text-right"><?= val($guardianRows['mother']['guardian_name'] ?? null) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Mother's Occupation:</span><span class="text-gray-900 font-medium text-right"><?= val($guardianRows['mother']['guardian_occupation'] ?? null) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Guardian's Name:</span><span class="text-gray-900 font-medium text-right"><?= val($guardianRows['guardian']['guardian_name'] ?? null) ?></span></div>
          <div class="flex items-start justify-between gap-4 border-b border-gray-100 pb-3"><span class="text-gray-500">Guardian's Contact:</span><span class="text-gray-900 font-medium text-right"><?= val($guardianRows['guardian']['guardian_contact'] ?? null) ?></span></div>
        </div>
      </div>
    </div>

    <!-- ===== UPLOADED DOCUMENTS (for this child's current-year enrollment) ===== -->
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
    'activeChildName' => $student ? ($student['student_first_name'] . ' ' . $student['student_last_name']) : null,
    'signOutHref' => '../logout.php',
]);
?>
