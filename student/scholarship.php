<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/navbar_side.php';

// Define scholarships data
$scholarships = [
  [
    'id' => 'trustees',
    'title' => 'Board of Trustees (Discount)',
    'tags' => ['Merit-based', '₱11,000 grant'],
    'requirements' => ['Letter of Intent', 'Certificate of Good Moral Character'],
    'deadline' => null,
  ],
  [
    'id' => 'alumni',
    'title' => 'HRSK Alumni (Discount)',
    'tags' => ['Alumni Parents', '25% off'],
    'requirements' => ['Letter of Intent', 'ID of Alumni Parents'],
    'deadline' => 'May 15, 2027',
  ],
  [
    'id' => 'academic',
    'title' => 'Academic Awardee',
    'tags' => ['Grades Focused', '25% off'],
    'requirements' => ['Letter of Intent', 'Report Card of previous year'],
    'deadline' => 'May 15, 2027',
  ],
  [
    'id' => 'sibling',
    'title' => 'Sibling Discount',
    'tags' => ['HRSK Siblings', '10% off per Sibling'],
    'requirements' => ['Letter of Intent', 'Birth Certificates of you and your siblings'],
    'deadline' => 'May 15, 2027',
  ],
  [
    'id' => 'esc',
    'title' => 'Education Service Contracting (ESC) Voucher',
    'tags' => ['Government Funded', '₱11,000 grant'],
    'requirements' => ['ESC Application Form', 'Certificate of Eligibility'],
    'deadline' => 'May 15, 2027',
  ],
];

session_start();

// Initialize applied map from session
$appliedMap = $_SESSION['scholarships'] ?? [];

// Handle scholarship application submission
$modalScholarship = null;
$uploadMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  if ($_POST['action'] === 'apply' && isset($_FILES['scholarshipFile']) && isset($_POST['scholarshipId'])) {
    $scholarshipId = $_POST['scholarshipId'];
    $file = $_FILES['scholarshipFile'];
    $allowedTypes = ['application/pdf', 'image/jpeg', 'image/png'];
    $maxSize = 5 * 1024 * 1024;

    if ($file['error'] === UPLOAD_ERR_OK) {
      if (in_array($file['type'], $allowedTypes) && $file['size'] <= $maxSize) {
        // Store application info in session
        $_SESSION['scholarships'][$scholarshipId] = [
          'status' => 'pending',
          'applied' => date('F j, Y'),
          'fileName' => basename($file['name']),
          'tmp_name' => $file['tmp_name'],
        ];
        $appliedMap = $_SESSION['scholarships'];
        $uploadMessage = 'Application submitted successfully.';
      } else {
        $uploadMessage = 'Invalid file. Please upload a PDF, JPG, or PNG under 5MB.';
      }
    }
  } elseif ($_POST['action'] === 'openModal' && isset($_POST['scholarshipId'])) {
    // Find and set the modal scholarship
    $reqId = $_POST['scholarshipId'];
    foreach ($scholarships as $s) {
      if ($s['id'] === $reqId) {
        $modalScholarship = $s;
        break;
      }
    }
  }
}

// Sort scholarships: applied ones first
usort($scholarships, function($a, $b) {
  $aApplied = isset($appliedMap[$a['id']]) ? 0 : 1;
  $bApplied = isset($appliedMap[$b['id']]) ? 0 : 1;
  return $aApplied - $bApplied;
});

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <!-- ===== SCHOLARSHIPS CARD ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
    <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">Scholarship Programs</h1>
    <p class="text-gray-500 text-sm md:text-base mb-6">Apply for scholarships and view your application status.</p>

    <h2 class="text-lg font-bold text-gray-900 mb-5">Available Scholarships</h2>

    <div class="space-y-4">
      <?php foreach ($scholarships as $s): ?>
        <?php
        $applied = isset($appliedMap[$s['id']]) ? $appliedMap[$s['id']] : null;
        $borderClass = $applied ? 'border-primary/30 bg-blue-50/40' : 'border-gray-200';
        ?>
        <div class="rounded-xl p-5 flex items-start justify-between gap-4 flex-wrap border <?= $borderClass ?>">
          <div class="flex items-start gap-4 min-w-0">
            <!-- Scholarship Icon -->
            <div class="w-10 h-10 rounded-lg bg-blue-50 flex items-center justify-center shrink-0">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary">
                <circle cx="12" cy="8" r="6" stroke-linecap="round" stroke-linejoin="round"></circle>
                <path d="m9 13.5-1.5 7L12 18l4.5 2.5-1.5-7" stroke-linecap="round" stroke-linejoin="round"></path>
                <path d="M9.5 8.5 11 10l3.5-3.5" stroke-linecap="round" stroke-linejoin="round"></path>
              </svg>
            </div>

            <div class="min-w-0">
              <p class="font-semibold text-gray-900"><?= htmlspecialchars($s['title']) ?></p>
              
              <div class="flex flex-wrap gap-2 mt-1.5 mb-2">
                <?php foreach ($s['tags'] as $tag): ?>
                  <span class="text-xs font-medium px-2 py-0.5 rounded-md bg-gray-100 text-gray-600">
                    <?= htmlspecialchars($tag) ?>
                  </span>
                <?php endforeach; ?>
              </div>

              <?php if ($applied): ?>
                <p class="text-xs text-gray-500">
                  <span class="font-medium">Applied:</span> <?= htmlspecialchars($applied['applied']) ?>
                </p>
              <?php else: ?>
                <p class="text-xs text-gray-500">
                  <span class="font-medium text-gray-700">Requirements:</span>
                  <?= htmlspecialchars(implode(' · ', $s['requirements'])) ?>
                </p>
                <?php if ($s['deadline']): ?>
                  <p class="text-xs font-medium text-status-amber-text mt-0.5">
                    Application deadline: <?= htmlspecialchars($s['deadline']) ?>
                  </p>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>

          <?php if ($applied): ?>
            <div class="flex items-center gap-2 shrink-0">
              <span class="text-xs font-semibold px-2.5 py-1 rounded-md bg-status-amber-bg text-status-amber-text">
                <?= strtoupper(htmlspecialchars($applied['status'])) ?>
              </span>
              <button type="button" onclick="viewFile('<?= htmlspecialchars($s['id']) ?>')" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">
                View
              </button>
            </div>
          <?php else: ?>
            <form method="POST" style="display: inline;">
              <input type="hidden" name="action" value="openModal">
              <input type="hidden" name="scholarshipId" value="<?= htmlspecialchars($s['id']) ?>">
              <button type="submit" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors shrink-0">
                Apply now
              </button>
            </form>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<!-- ===== APPLY MODAL ===== -->
<?php if ($modalScholarship): ?>
<div class="fixed inset-0 bg-black/40 flex items-center justify-center p-4 z-50">
  <div class="bg-white rounded-xl w-full max-w-md p-6">
    <div class="flex items-start justify-between mb-1">
      <h3 class="text-lg font-bold text-gray-900">Apply for <?= htmlspecialchars($modalScholarship['title']) ?></h3>
      <a href="?noscript=1" class="text-gray-400 hover:text-gray-600 text-xl leading-none" aria-label="Close">×</a>
    </div>
    <p class="text-sm text-gray-500 mb-4">Upload one supporting document to submit your application.</p>

    <!-- Requirements List -->
    <div class="bg-gray-50 rounded-lg p-4 mb-4">
      <p class="text-xs font-semibold text-gray-500 mb-2">REQUIREMENTS</p>
      <ul class="space-y-1">
        <?php foreach ($modalScholarship['requirements'] as $req): ?>
          <li class="text-sm text-gray-700 flex gap-2">
            <span class="text-primary">•</span>
            <?= htmlspecialchars($req) ?>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($modalScholarship['deadline']): ?>
        <p class="text-xs font-medium text-status-amber-text mt-3">
          Application deadline: <?= htmlspecialchars($modalScholarship['deadline']) ?>
        </p>
      <?php endif; ?>
    </div>

    <!-- File Upload -->
    <form method="POST" enctype="multipart/form-data" id="scholarshipForm">
      <input type="hidden" name="action" value="apply">
      <input type="hidden" name="scholarshipId" value="<?= htmlspecialchars($modalScholarship['id']) ?>">
      <input type="file" id="scholarshipFileInput" name="scholarshipFile" accept=".pdf,.jpg,.jpeg,.png" class="hidden" onchange="showFileName()">

      <?php if ($uploadMessage): ?>
        <div class="mb-3 p-3 rounded-lg <?= strpos($uploadMessage, 'successfully') !== false ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' ?> text-sm">
          <?= htmlspecialchars($uploadMessage) ?>
        </div>
      <?php endif; ?>

      <div id="fileDisplay" class="mb-4">
        <button type="button" onclick="document.getElementById('scholarshipFileInput').click()" class="w-full border border-dashed border-gray-300 hover:border-primary hover:bg-blue-50 text-gray-600 hover:text-primary font-medium text-sm py-4 rounded-lg transition-colors flex flex-col items-center gap-1">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5">
            <path d="M12 3v14m0-14 5 5m-5-5-5 5M4 21h16" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          Upload PDF, JPG, or PNG
        </button>
      </div>

      <div class="flex gap-3">
        <a href="?" class="flex-1 border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium py-2.5 rounded-lg transition-colors text-center">
          Cancel
        </a>
        <button type="submit" id="submitBtn" disabled class="flex-1 bg-primary hover:bg-primary-hover disabled:bg-gray-300 disabled:cursor-not-allowed text-white font-medium py-2.5 rounded-lg transition-colors">
          Submit Application
        </button>
      </div>
    </form>
  </div>
</div>

<script>
function showFileName() {
  const input = document.getElementById('scholarshipFileInput');
  const file = input.files[0];
  const display = document.getElementById('fileDisplay');
  const submitBtn = document.getElementById('submitBtn');
  
  if (file) {
    display.innerHTML = `
      <div class="flex items-center justify-between gap-3 bg-status-green-bg rounded-lg px-4 py-3">
        <span class="text-sm font-medium text-status-green-text truncate">${file.name}</span>
        <button type="button" onclick="document.getElementById('scholarshipFileInput').click()" class="text-xs font-semibold text-status-green-text hover:underline shrink-0">
          Change
        </button>
      </div>
    `;
    submitBtn.disabled = false;
  }
  input.value = '';
}

function viewFile(scholarshipId) {
  alert('View functionality would open the uploaded application file for ' + scholarshipId);
}
</script>
<?php endif; ?>

<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Scholarships — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>
