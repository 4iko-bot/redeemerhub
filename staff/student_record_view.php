<?php
$allowedRoles = ['registrar'];
require_once __DIR__ . '/../includes/staff_auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';

$studentId = (int) ($_GET['id'] ?? 0);
$from = $_GET['from'] ?? 'records'; // 'enrolled' or 'records' — controls breadcrumb/back target
$backHref = $from === 'enrolled' ? 'enrolled_students.php' : 'student_records.php';
$backLabel = $from === 'enrolled' ? 'Enrolled Students' : 'Student Records';

$message = '';

// Resolve this student's most recent enrollment row (any school year) —
// that's what "current status" means on an archive page like this one.
function getLatestEnrollment(PDO $pdo, int $studentId) {
    $stmt = $pdo->prepare(
        'SELECT * FROM enrollments WHERE enrollment_student_id = ? ORDER BY enrollment_sy_id DESC LIMIT 1'
    );
    $stmt->execute([$studentId]);
    return $stmt->fetch();
}

// ===== HANDLE STUDENT NUMBER + ENROLLMENT STATUS UPDATES =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $latestForUpdate = getLatestEnrollment($pdo, $studentId);

    if (isset($_POST['student_number'])) {
        $newNumber = trim($_POST['student_number']);
        $stmt = $pdo->prepare('UPDATE students SET student_number = ? WHERE student_id = ?');
        $stmt->execute([$newNumber !== '' ? $newNumber : null, $studentId]);
        $message = 'Student number updated.';
    }
    if (isset($_POST['enrollment_status']) && $latestForUpdate) {
        $newStatus = $_POST['enrollment_status'];
        if (in_array($newStatus, ['pending', 'enrolled', 'transferred', 'dropped_out', 'graduated'], true)) {
            $stmt = $pdo->prepare('UPDATE enrollments SET enrollment_enrollment_status = ? WHERE enrollment_id = ?');
            $stmt->execute([$newStatus, $latestForUpdate['enrollment_id']]);
            $message = 'Enrollment status updated to ' . strtoupper(str_replace('_', ' ', $newStatus)) . '.';
        }
    }
    header('Location: student_record_view.php?id=' . $studentId . '&from=' . $from . '&saved=1');
    exit;
}

$stmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
$stmt->execute([$studentId]);
$studentRow = $stmt->fetch();

if (!$studentRow) {
    header('Location: ' . $backHref);
    exit;
}

$enrollment = getLatestEnrollment($pdo, $studentId);

$submitterEmail = null;
if ($enrollment && $enrollment['enrollment_submitted_by']) {
    $uStmt = $pdo->prepare('SELECT user_email FROM users WHERE user_id = ?');
    $uStmt->execute([$enrollment['enrollment_submitted_by']]);
    $submitterEmail = $uStmt->fetchColumn();
}

$guardianRows = ['father' => null, 'mother' => null, 'guardian' => null];
$gStmt = $pdo->prepare('SELECT * FROM guardians WHERE guardian_student_id = ?');
$gStmt->execute([$studentId]);
foreach ($gStmt->fetchAll() as $g) {
    $guardianRows[$g['guardian_relationship']] = $g;
}

// ===== DOCUMENTS (this student's most recent enrollment) =====
$documents = [];
if ($enrollment) {
    $docsStmt = $pdo->prepare('SELECT * FROM required_documents WHERE doc_enrollment_id = ? ORDER BY doc_type');
    $docsStmt->execute([$enrollment['enrollment_id']]);
    $documents = $docsStmt->fetchAll();
}

// ===== LATEST TUITION PAYMENT (for reference) =====
$latestPayment = null;
if ($enrollment) {
    $payStmt = $pdo->prepare(
        "SELECT * FROM payments WHERE paym_enrollment_id = ? AND paym_fee_type = 'tuition'
         ORDER BY paym_uploaded_at DESC LIMIT 1"
    );
    $payStmt->execute([$enrollment['enrollment_id']]);
    $latestPayment = $payStmt->fetch();
}

// Merge into a single $student array so the render section below (which
// mirrors the old enrollment_records field layout) needs minimal changes.
$student = array_merge($studentRow, [
    'user_email' => $submitterEmail,
    'enrec_status' => $enrollment['enrollment_status'] ?? 'draft',
    'enrec_enrollment_status' => $enrollment['enrollment_enrollment_status'] ?? 'pending',
    'enrec_grade_level' => $enrollment['enrollment_grade_level'] ?? '—',
    'enrec_strand' => $enrollment['enrollment_strand'] ?? null,
    'enrec_last_school_attended' => $enrollment['enrollment_last_school_attended'] ?? null,
    'enrec_school_address' => $enrollment['enrollment_school_address'] ?? null,
    'enrec_general_average' => $enrollment['enrollment_general_average'] ?? null,
    'enrec_reasons_for_leaving' => $enrollment['enrollment_reasons_for_leaving'] ?? null,
    'enrec_first_name' => $studentRow['student_first_name'],
    'enrec_last_name' => $studentRow['student_last_name'],
    'enrec_middle_name' => $studentRow['student_middle_name'],
    'enrec_lrn' => $studentRow['student_lrn'],
    'enrec_birth_date' => $studentRow['student_birth_date'],
    'enrec_sex' => $studentRow['student_sex'],
    'enrec_religion' => $studentRow['student_religion'],
    'enrec_address' => $studentRow['student_address'],
    'enrec_student_number' => $studentRow['student_number'],
    'enrec_father_name' => $guardianRows['father']['guardian_name'] ?? null,
    'enrec_father_occupation' => $guardianRows['father']['guardian_occupation'] ?? null,
    'enrec_mother_name' => $guardianRows['mother']['guardian_name'] ?? null,
    'enrec_mother_occupation' => $guardianRows['mother']['guardian_occupation'] ?? null,
    'enrec_guardian_name' => $guardianRows['guardian']['guardian_name'] ?? null,
    'enrec_guardian_relationship' => $guardianRows['guardian'] ? 'Guardian' : null,
]);

$appStatusStyles = [
    'draft' => 'bg-gray-100 text-gray-600',
    'submitted' => 'bg-status-amber-bg text-status-amber-text',
    'approved' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
];
$enrollStatusStyles = [
    'pending' => 'bg-gray-100 text-gray-600',
    'enrolled' => 'bg-status-green-bg text-status-green-text',
    'transferred' => 'bg-blue-50 text-primary',
    'dropped_out' => 'bg-status-red-bg text-status-red-text',
    'graduated' => 'bg-status-amber-bg text-status-amber-text',
];

ob_start();
?>
<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <div class="flex items-start justify-between gap-4 flex-wrap">
      <div>
        <h1 class="text-2xl font-bold text-gray-900 mb-2">
          <?= htmlspecialchars($student['enrec_first_name'] . ' ' . $student['enrec_last_name']) ?>
        </h1>
        <div class="flex flex-wrap gap-2">
          <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $appStatusStyles[$student['enrec_status']] ?? 'bg-gray-100 text-gray-600' ?>">
            APPLICATION: <?= htmlspecialchars(strtoupper($student['enrec_status'])) ?>
          </span>
          <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $enrollStatusStyles[$student['enrec_enrollment_status']] ?? 'bg-gray-100 text-gray-600' ?>">
            <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $student['enrec_enrollment_status']))) ?>
          </span>
        </div>
      </div>
      <a href="<?= htmlspecialchars($backHref) ?>" class="text-sm font-medium text-primary hover:underline shrink-0">
        ← Back to <?= htmlspecialchars($backLabel) ?>
      </a>
    </div>
  </div>

  <?php if (isset($_GET['saved']) || $message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium">
      <?= $message ?: 'Saved successfully.' ?>
    </div>
  <?php endif; ?>

  <!-- ===== ENROLLMENT STATUS MANAGEMENT ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-4">Enrollment Status</h2>
    <?php if ($student['enrec_status'] !== 'approved'): ?>
      <p class="text-sm text-gray-500">
        This application hasn't been approved by Admissions yet — enrollment status can be set once it is.
      </p>
    <?php else: ?>
      <form method="POST" class="flex flex-wrap gap-3 items-end">
        <div>
          <label class="block text-xs font-medium text-gray-600 mb-1">Set Status</label>
          <select name="enrollment_status" class="border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 bg-white focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
            <option value="pending" <?= $student['enrec_enrollment_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
            <option value="enrolled" <?= $student['enrec_enrollment_status'] === 'enrolled' ? 'selected' : '' ?>>Enrolled</option>
            <option value="transferred" <?= $student['enrec_enrollment_status'] === 'transferred' ? 'selected' : '' ?>>Transferred</option>
            <option value="dropped_out" <?= $student['enrec_enrollment_status'] === 'dropped_out' ? 'selected' : '' ?>>Dropped Out</option>
            <option value="graduated" <?= $student['enrec_enrollment_status'] === 'graduated' ? 'selected' : '' ?>>Graduated</option>
          </select>
        </div>
        <button type="submit" onclick="return confirm('Update this student\'s enrollment status?')" class="bg-primary hover:bg-primary-hover text-white font-medium px-5 py-2 rounded-lg transition-colors">
          Update Status
        </button>
      </form>
    <?php endif; ?>
  </div>

  <!-- ===== STUDENT NUMBER ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-3">Student Number</h2>
    <form method="POST" class="flex gap-3">
      <input type="text" name="student_number" value="<?= htmlspecialchars($student['enrec_student_number'] ?? '') ?>" placeholder="e.g. HRSK-20901" class="flex-1 max-w-xs border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium px-5 py-2.5 rounded-lg transition-colors">Save</button>
    </form>
  </div>

  <!-- ===== STUDENT INFORMATION ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Student Information</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">LRN:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_lrn']) ?></span></div>
      <div><span class="text-gray-500">Email:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['user_email']) ?></span></div>
      <div><span class="text-gray-500">Middle Name:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_middle_name'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Birth Date:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(date('M j, Y', strtotime($student['enrec_birth_date']))) ?></span></div>
      <div><span class="text-gray-500">Sex:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars(ucfirst($student['enrec_sex'])) ?></span></div>
      <div><span class="text-gray-500">Religion:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_religion']) ?></span></div>
      <div><span class="text-gray-500">Grade Level:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_grade_level']) ?></span></div>
      <?php if ($student['enrec_strand']): ?>
        <div><span class="text-gray-500">Strand:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_strand']) ?></span></div>
      <?php endif; ?>
      <div class="md:col-span-2"><span class="text-gray-500">Address:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_address']) ?></span></div>
    </div>
  </div>

  <!-- ===== EDUCATIONAL BACKGROUND ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Educational Background</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div class="md:col-span-2"><span class="text-gray-500">Last School Attended:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_last_school_attended']) ?></span></div>
      <div class="md:col-span-2"><span class="text-gray-500">Address of School:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_school_address']) ?></span></div>
      <div><span class="text-gray-500">General Average:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_general_average']) ?></span></div>
      <?php if ($student['enrec_reasons_for_leaving']): ?>
        <div class="md:col-span-2"><span class="text-gray-500">Reasons for Leaving:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_reasons_for_leaving']) ?></span></div>
      <?php endif; ?>
    </div>
  </div>

  <!-- ===== FAMILY BACKGROUND ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Family Background</h2>
    <div class="grid md:grid-cols-2 gap-x-8 gap-y-4 text-sm">
      <div><span class="text-gray-500">Father's Name:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_father_name'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Father's Occupation:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_father_occupation'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Mother's Name:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_mother_name'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Mother's Occupation:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_mother_occupation'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Guardian's Name:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_guardian_name'] ?: '—') ?></span></div>
      <div><span class="text-gray-500">Relationship:</span> <span class="font-medium text-gray-900"><?= htmlspecialchars($student['enrec_guardian_relationship'] ?: '—') ?></span></div>
    </div>
  </div>

  <!-- ===== SUBMITTED DOCUMENTS ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-8 mb-6">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Submitted Documents</h2>
    <?php if (empty($documents)): ?>
      <p class="text-sm text-gray-500">No documents uploaded.</p>
    <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($documents as $doc): ?>
          <div class="border border-gray-200 rounded-lg px-4 py-3 flex items-center justify-between gap-3">
            <span class="text-sm font-medium text-gray-700"><?= htmlspecialchars(ucwords(str_replace('-', ' ', $doc['doc_type']))) ?></span>
            <?php if ($doc['doc_status'] === 'uploaded' && $doc['doc_file_path']): ?>
              <a href="<?= htmlspecialchars($doc['doc_file_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">View</a>
            <?php else: ?>
              <span class="text-xs text-gray-400">Not uploaded</span>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ===== PAYMENT REFERENCE ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-8">
    <h2 class="text-xl font-bold text-gray-900 mb-5">Latest Tuition Payment</h2>
    <?php if (!$latestPayment): ?>
      <p class="text-sm text-gray-500">No tuition payment submitted yet.</p>
    <?php else: ?>
      <div class="flex items-center justify-between gap-4 flex-wrap text-sm">
        <div>
          <p class="font-medium text-gray-900">₱<?= number_format($latestPayment['paym_amount'], 2) ?></p>
          <p class="text-xs text-gray-500">Submitted <?= htmlspecialchars(date('M j, Y', strtotime($latestPayment['paym_uploaded_at']))) ?></p>
        </div>
        <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= $latestPayment['paym_status'] === 'verified' ? 'bg-status-green-bg text-status-green-text' : ($latestPayment['paym_status'] === 'rejected' ? 'bg-status-red-bg text-status-red-text' : 'bg-status-amber-bg text-status-amber-text') ?>">
          <?= htmlspecialchars(strtoupper($latestPayment['paym_status'])) ?>
        </span>
      </div>
    <?php endif; ?>
  </div>
</div>
<?php
$pageContent = ob_get_clean();
render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Student Record — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'signOutHref' => '../logout.php',
    'breadcrumbs' => [
        ['label' => $backLabel, 'href' => $backHref],
        ['label' => $student['enrec_first_name'] . ' ' . $student['enrec_last_name']],
    ],
]);
?>