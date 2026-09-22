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

$scholarships = $pdo->query("SELECT * FROM scholarships WHERE schol_status = 'active' ORDER BY schol_title")->fetchAll();

$requirementsBySchol = [];
$reqStmt = $pdo->query('SELECT * FROM scholar_requirements ORDER BY screq_schol_id, screq_order');
foreach ($reqStmt->fetchAll() as $req) {
    $requirementsBySchol[$req['screq_schol_id']][] = $req;
}

// This child's applications for this school year's enrollment
$applications = [];
if ($enrollment) {
    $appStmt = $pdo->prepare('SELECT * FROM scholarship_applications WHERE scholapp_enrollment_id = ?');
    $appStmt->execute([$enrollment['enrollment_id']]);
    foreach ($appStmt->fetchAll() as $app) {
        $applications[$app['scholapp_schol_id']] = $app;
    }
}

$uploadDir = __DIR__ . '/../uploads/scholarships/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['apply_schol_id'])) {
    if (!$enrollment) {
        $message = 'Please finish the Registration Form for this child before applying for a scholarship.';
    } else {
        $scholId = (int) $_POST['apply_schol_id'];

        $existing = $pdo->prepare('SELECT scholapp_id FROM scholarship_applications WHERE scholapp_enrollment_id = ? AND scholapp_schol_id = ? LIMIT 1');
        $existing->execute([$enrollment['enrollment_id'], $scholId]);
        $existingApp = $existing->fetch();

        if ($existingApp) {
            $scholappId = $existingApp['scholapp_id'];
        } else {
            $insert = $pdo->prepare('INSERT INTO scholarship_applications (scholapp_enrollment_id, scholapp_schol_id, scholapp_status) VALUES (?, ?, "pending")');
            $insert->execute([$enrollment['enrollment_id'], $scholId]);
            $scholappId = $pdo->lastInsertId();
        }

        $requirements = $requirementsBySchol[$scholId] ?? [];
        $uploadedAny = false;

        foreach ($requirements as $req) {
            $fieldName = 'req_file_' . $req['screq_id'];
            if (isset($_FILES[$fieldName]) && $_FILES[$fieldName]['error'] === UPLOAD_ERR_OK) {
                $file = $_FILES[$fieldName];
                $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true) || $file['size'] > 5 * 1024 * 1024) {
                    continue;
                }
                $safeName = $studentId . '-' . $req['screq_id'] . '-' . time() . '.' . $ext;
                $destPath = $uploadDir . $safeName;
                if (move_uploaded_file($file['tmp_name'], $destPath)) {
                    $relativePath = 'uploads/scholarships/' . $safeName;
                    $existingFile = $pdo->prepare('SELECT scholappfile_id FROM scholarship_app_files WHERE scholappfile_app_id = ? AND scholappfile_req_id = ?');
                    $existingFile->execute([$scholappId, $req['screq_id']]);
                    if ($existingFile->fetch()) {
                        $pdo->prepare('UPDATE scholarship_app_files SET scholappfile_path = ?, scholappfile_uploaded_at = NOW() WHERE scholappfile_app_id = ? AND scholappfile_req_id = ?')
                            ->execute([$relativePath, $scholappId, $req['screq_id']]);
                    } else {
                        $pdo->prepare('INSERT INTO scholarship_app_files (scholappfile_app_id, scholappfile_req_id, scholappfile_path) VALUES (?, ?, ?)')
                            ->execute([$scholappId, $req['screq_id'], $relativePath]);
                    }
                    $uploadedAny = true;
                }
            }
        }

        $message = $uploadedAny
            ? 'Application submitted with your uploaded requirements.'
            : 'Application submitted. Upload the requirements below to complete it.';

        // refresh applications
        $appStmt = $pdo->prepare('SELECT * FROM scholarship_applications WHERE scholapp_enrollment_id = ?');
        $appStmt->execute([$enrollment['enrollment_id']]);
        $applications = [];
        foreach ($appStmt->fetchAll() as $app) {
            $applications[$app['scholapp_schol_id']] = $app;
        }
    }
}

function statusBadgeClasses(string $status): string {
  return match ($status) {
    'approved' => 'bg-status-green-bg text-status-green-text',
    'rejected' => 'bg-status-red-bg text-status-red-text',
    default => 'bg-status-amber-bg text-status-amber-text',
  };
}

ob_start();
?>
<div class="p-6 md:p-8 max-w-5xl w-full mx-auto">
  <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-1">Scholarships & Discounts</h1>
  <p class="text-gray-500 text-sm md:text-base mb-6">Available scholarships for S.Y. <?= htmlspecialchars($currentSy['sy_label']) ?>.</p>

  <?php if (!$enrollment): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 text-sm text-amber-800">
      Please finish the Registration Form for this child first — scholarship applications are tied to this year's enrollment.
    </div>
  <?php endif; ?>

  <?php if ($message): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm font-medium"><?= htmlspecialchars($message) ?></div>
  <?php endif; ?>

  <div class="space-y-4">
    <?php foreach ($scholarships as $schol): ?>
      <?php
        $app = $applications[$schol['schol_id']] ?? null;
        $requirements = $requirementsBySchol[$schol['schol_id']] ?? [];
        $tags = $schol['schol_tags'] ? explode(',', $schol['schol_tags']) : [];
      ?>
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <div class="flex items-start justify-between gap-4 flex-wrap mb-3">
          <div>
            <h2 class="text-lg font-bold text-gray-900"><?= htmlspecialchars($schol['schol_title']) ?></h2>
            <div class="flex flex-wrap gap-2 mt-1.5">
              <?php foreach ($tags as $tag): ?>
                <span class="text-xs font-medium px-2 py-0.5 rounded-md bg-blue-50 text-primary"><?= htmlspecialchars(trim($tag)) ?></span>
              <?php endforeach; ?>
            </div>
          </div>
          <?php if ($app): ?>
            <span class="text-xs font-semibold px-2.5 py-1 rounded-md <?= statusBadgeClasses($app['scholapp_status']) ?>"><?= htmlspecialchars(strtoupper($app['scholapp_status'])) ?></span>
          <?php endif; ?>
        </div>
        <?php if ($schol['schol_deadline']): ?>
          <p class="text-xs text-gray-500 mb-4">Deadline: <?= htmlspecialchars($schol['schol_deadline']) ?></p>
        <?php endif; ?>

        <?php if (!$app): ?>
          <form method="POST" enctype="multipart/form-data" class="space-y-3">
            <input type="hidden" name="apply_schol_id" value="<?= $schol['schol_id'] ?>">
            <?php foreach ($requirements as $req): ?>
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1"><?= htmlspecialchars($req['screq_label']) ?></label>
                <input type="file" name="req_file_<?= $req['screq_id'] ?>" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-sm text-gray-700 border border-gray-300 rounded-lg px-3 py-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:bg-blue-50 file:text-primary file:text-sm file:font-medium">
              </div>
            <?php endforeach; ?>
            <button type="submit" <?= $enrollment ? '' : 'disabled' ?> class="bg-forest hover:bg-forest-hover disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
              Apply for this Scholarship
            </button>
          </form>
        <?php else: ?>
          <div class="space-y-2">
            <?php foreach ($requirements as $req): ?>
              <?php
                $fileStmt = $pdo->prepare('SELECT scholappfile_path FROM scholarship_app_files WHERE scholappfile_app_id = ? AND scholappfile_req_id = ?');
                $fileStmt->execute([$app['scholapp_id'], $req['screq_id']]);
                $filePath = $fileStmt->fetchColumn();
              ?>
              <div class="flex items-center justify-between text-sm border border-gray-100 rounded-lg px-3 py-2">
                <span class="text-gray-700"><?= htmlspecialchars($req['screq_label']) ?></span>
                <?php if ($filePath): ?>
                  <a href="../<?= htmlspecialchars($filePath) ?>" target="_blank" class="text-primary hover:underline text-xs font-medium">View uploaded file</a>
                <?php else: ?>
                  <span class="text-status-red-text text-xs font-medium">Not uploaded</span>
                <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>
<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Scholarships — enrollero',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'activeChildName' => $student['student_first_name'] . ' ' . $student['student_last_name'],
    'signOutHref' => '../logout.php',
]);
?>