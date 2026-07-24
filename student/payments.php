<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/navbar_side.php';
require_once __DIR__ . '/../includes/db.php';

$feeTabs = [
  [
    'key' => 'tuition',
    'label' => 'Tuition Assessment',
    'fees' => [
      ['label' => 'Tuition Fee (per unit) (₱977.00 × 15 units)', 'amount' => 14655],
      ['label' => 'Matriculation / Registration', 'amount' => 1500],
      ['label' => 'Library Resources Fee', 'amount' => 1000],
      ['label' => 'ID Fee', 'amount' => 231],
      ['label' => 'Athletics Development Fee', 'amount' => 200],
      ['label' => 'Academic Community Adv.', 'amount' => 340],
      ['label' => 'Guidance Counseling Fee', 'amount' => 274],
      ['label' => 'Medical & Clinic Fee', 'amount' => 274],
      ['label' => 'Utility & Security Fee', 'amount' => 600],
      ['label' => 'Information Technology Fee', 'amount' => 2306],
      ['label' => 'LMS Resources Fee', 'amount' => 1120],
    ],
  ],
];

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];

$activeTab = $_POST['activeTab'] ?? $_SESSION['activeTab'] ?? 'tuition';
$_SESSION['activeTab'] = $activeTab;

$currentFeeTab = null;
foreach ($feeTabs as $tab) {
  if ($tab['key'] === $activeTab) {
    $currentFeeTab = $tab;
    break;
  }
}
if (!$currentFeeTab) {
  $currentFeeTab = $feeTabs[0];
}

$currentFees = $currentFeeTab['fees'];
$grossAssessment = array_sum(array_column($currentFees, 'amount'));
$scholarshipDiscount = ($activeTab === 'tuition') ? 2250 : 0;
$netAmountDue = $grossAssessment - $scholarshipDiscount;
$isPayableTab = ($activeTab === 'tuition');

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

// ===== FILE UPLOAD =====
$uploadMessage = '';
$uploadDir = __DIR__ . '/../uploads/payments/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_FILES['proofFile']) && $_FILES['proofFile']['error'] === UPLOAD_ERR_OK) {
    $file = $_FILES['proofFile'];
    $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $maxSize = 5 * 1024 * 1024;

    if (in_array($ext, $allowedExtensions, true) && $file['size'] <= $maxSize) {
        $newFilename = $loggedInUserId . '_' . time() . '.' . $ext;
        $destination = $uploadDir . $newFilename;

        if (move_uploaded_file($file['tmp_name'], $destination)) {
            $relativePath = 'uploads/payments/' . $newFilename;
            $stmt = $pdo->prepare(
                'INSERT INTO payments (paym_user_id, paym_fee_type, paym_file_path, paym_amount, paym_status)
                 VALUES (?, "tuition", ?, ?, "pending")'
            );
            $stmt->execute([$loggedInUserId, $relativePath, $netAmountDue]);
            $uploadMessage = 'Proof of payment uploaded successfully.';
        } else {
            $uploadMessage = 'Something went wrong saving your file. Please try again.';
        }
    } else {
        $uploadMessage = 'Invalid file. Please upload a PDF, JPG, or PNG under 5MB.';
    }
}

$latestPaymentStmt = $pdo->prepare(
    'SELECT * FROM payments WHERE paym_user_id = ? ORDER BY paym_uploaded_at DESC LIMIT 1'
);
$latestPaymentStmt->execute([$loggedInUserId]);
$latestPayment = $latestPaymentStmt->fetch();


$currentStep = $latestPayment ? 3 : 0;

// ===== STAFF-UPLOADED FEE REFERENCE PDFs =====
$feeReferenceDir = __DIR__ . '/../uploads/fee_references/';
$uniformPdfExists = file_exists($feeReferenceDir . 'uniform_fees.pdf');
$booksPdfExists   = file_exists($feeReferenceDir . 'books_fees.pdf');

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?php if ($currentStep === 0): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5">
        <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-amber-800">
        <span class="font-semibold">No payment submitted yet.</span>
        Upload your proof of payment below once you've settled your tuition through an authorized channel.
      </p>
    </div>
  <?php else: ?>
    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary shrink-0 mt-0.5">
        <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round"></circle>
        <path d="M12 16v-4M12 8h.01" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-primary">
        <span class="font-semibold">Your latest payment is pending verification.</span>
        The Treasury Office will review your proof of payment and update its status.
      </p>
    </div>
  <?php endif; ?>

  <!-- ===== ENROLLMENT STEPS TRACKER ===== -->
  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-4">Enrollment Steps</h2>
    <div class="flex flex-wrap items-center gap-x-6 gap-y-3">
      <?php foreach ($steps as $index => $step): ?>
        <?php
        $isComplete = $index < $currentStep;
        $isCurrent = $index === $currentStep;
        $bgClass = $isComplete ? 'bg-forest text-white' : ($isCurrent ? 'bg-primary text-white' : 'bg-gray-200 text-gray-500');
        $textClass = ($isComplete || $isCurrent) ? 'text-gray-900' : 'text-gray-400';
        ?>
        <div class="flex items-center gap-2">
          <div class="w-6 h-6 rounded-full flex items-center justify-center text-xs font-semibold shrink-0 <?= $bgClass ?>">
            <?= $isComplete ? '✓' : ($index + 1) ?>
          </div>
          <div>
            <p class="text-sm font-medium <?= $textClass ?>"><?= htmlspecialchars($step['label']) ?></p>
            <?php if ($isComplete): ?>
              <p class="text-xs text-forest">Complete</p>
            <?php elseif ($isCurrent): ?>
              <p class="text-xs text-primary">In progress</p>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <!-- ===== MAIN GRID: FEE BREAKDOWN + ACTIVE PLAN ===== -->
  <div class="grid lg:grid-cols-[1.6fr_1fr] gap-6">
    <!-- LEFT: Title Fee Breakdown -->
    <div class="bg-card border border-gray-200 rounded-xl p-6 md:p-8">
      <div class="flex items-start justify-between gap-4 flex-wrap mb-2">
        <h1 class="text-2xl md:text-3xl font-bold text-gray-900">Payments</h1>
        <a href="payment_log.php" class="inline-flex items-center gap-1.5 border border-gray-300 hover:border-primary hover:text-primary text-gray-700 font-medium text-sm px-3 py-2 rounded-lg transition-colors shrink-0">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
            <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round"></circle>
            <path d="M12 7v5l3 3" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          Payment Log
        </a>
      </div>
      <p class="text-gray-500 text-sm md:text-base mb-6">View your payment history and manage upcoming payments.</p>

      <?php if (!$isPayableTab): ?>
        <div class="bg-blue-50 border border-blue-100 rounded-lg px-4 py-3 mb-5 text-sm text-primary flex items-start gap-2">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4 shrink-0 mt-0.5">
            <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round"></circle>
            <path d="M12 16v-4M12 8h.01" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          <span>
            <?= htmlspecialchars($currentFeeTab['label']) ?> are shown here for reference only.
            No proof of payment is required for this category — see the Tuition
            Assessment tab for actual payment submission.
          </span>
        </div>
      <?php endif; ?>

      <h2 class="text-lg font-bold text-gray-900 mb-5">Fee Breakdown</h2>

      <div class="divide-y divide-gray-100">
        <?php foreach ($currentFees as $fee): ?>
          <div class="flex items-center justify-between py-3 text-sm">
            <span class="text-gray-600"><?= htmlspecialchars($fee['label']) ?></span>
            <span class="font-medium text-gray-900"><?= peso($fee['amount']) ?></span>
          </div>
        <?php endforeach; ?>
      </div>

      <div class="border-t border-gray-200 mt-4 pt-4 space-y-2">
        <div class="flex items-center justify-between text-sm">
          <span class="text-gray-500">Gross Assessment</span>
          <span class="font-medium text-gray-900"><?= peso($grossAssessment) ?></span>
        </div>
        <?php if ($scholarshipDiscount > 0): ?>
          <div class="flex items-center justify-between text-sm">
            <span class="text-gray-500">Scholarships / Discounts</span>
            <span class="font-medium text-status-green-text">(<?= peso($scholarshipDiscount) ?>)</span>
          </div>
        <?php endif; ?>
        <div class="flex items-center justify-between pt-2">
          <span class="font-semibold text-gray-900">Net Amount Due</span>
          <span class="text-2xl font-bold text-primary"><?= peso($netAmountDue) ?></span>
        </div>
      </div>

      <?php if ($isPayableTab): ?>
        <div class="mt-6 pt-6 border-t border-gray-200">
          <p class="text-sm text-gray-600 mb-3">
            Settle this amount through one of the authorized channels below,
            then upload your proof of payment here for verification.
          </p>

          <form method="POST" enctype="multipart/form-data" id="uploadForm">
            <input type="file" id="fileInput" name="proofFile" accept=".pdf,.jpg,.jpeg,.png" class="hidden" onchange="document.getElementById('uploadForm').submit()">

            <?php if ($uploadMessage): ?>
              <div class="mb-3 p-3 rounded-lg <?= strpos($uploadMessage, 'successfully') !== false ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' ?> text-sm">
                <?= htmlspecialchars($uploadMessage) ?>
              </div>
            <?php endif; ?>

            <?php if ($latestPayment): ?>
              <div class="flex items-center justify-between gap-3 flex-wrap bg-status-green-bg rounded-lg px-4 py-3">
                <div class="flex items-center gap-2 min-w-0">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-status-green-text shrink-0">
                    <path d="m20 6-11 11-5-5" stroke-linecap="round" stroke-linejoin="round"></path>
                  </svg>
                  <span class="text-sm font-medium text-status-green-text truncate">
                    <?= htmlspecialchars(basename($latestPayment['paym_file_path'])) ?>
                    <span class="ml-2 text-xs font-semibold px-2 py-0.5 rounded bg-status-amber-bg text-status-amber-text">
                      <?= htmlspecialchars(strtoupper($latestPayment['paym_status'])) ?>
                    </span>
                  </span>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                  <a href="../<?= htmlspecialchars($latestPayment['paym_file_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-sm px-4 py-2 rounded-lg transition-colors">
                    View
                  </a>
                  <button type="button" onclick="document.getElementById('fileInput').click()" class="border border-gray-300 text-gray-700 hover:bg-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">
                    Upload New
                  </button>
                </div>
              </div>
            <?php else: ?>
              <button type="button" onclick="document.getElementById('fileInput').click()" class="w-full border border-primary text-primary hover:bg-blue-50 font-medium py-2.5 rounded-lg transition-colors flex items-center justify-center gap-2">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
                  <path d="M12 3v14m0-14 5 5m-5-5-5 5M4 21h16" stroke-linecap="round" stroke-linejoin="round"></path>
                </svg>
                Upload Proof of Payment
              </button>
            <?php endif; ?>
          </form>
        </div>
      <?php endif; ?>
    </div>

    <!-- RIGHT: Fee Reference Docs + Active Plan + Alternatives -->
    <div class="space-y-6">
      <!-- ===== NEW: FEE REFERENCE DOCUMENTS (staff-uploaded PDFs) ===== -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <p class="text-xs font-semibold text-gray-500 tracking-wide mb-3">FEE REFERENCE DOCUMENTS</p>
        <div class="space-y-2">
          <?php if ($uniformPdfExists): ?>
            <a href="../uploads/fee_references/uniform_fees.pdf" target="_blank" class="flex items-center justify-between border border-gray-200 hover:border-primary hover:bg-blue-50 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:text-primary transition-colors">
              Uniform Fees
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M7 17 17 7M7 7h10v10" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            </a>
          <?php else: ?>
            <div class="flex items-center justify-between border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-400">
              Uniform Fees
              <span class="text-xs">Not yet uploaded</span>
            </div>
          <?php endif; ?>

          <?php if ($booksPdfExists): ?>
            <a href="../uploads/fee_references/books_fees.pdf" target="_blank" class="flex items-center justify-between border border-gray-200 hover:border-primary hover:bg-blue-50 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:text-primary transition-colors">
              Book Fee Schedule
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M7 17 17 7M7 7h10v10" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            </a>
          <?php else: ?>
            <div class="flex items-center justify-between border border-gray-200 rounded-lg px-3 py-2.5 text-sm text-gray-400">
              Book Fee Schedule
              <span class="text-xs">Not yet uploaded</span>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <!-- Active Plan -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <div class="flex items-center justify-between mb-4">
          <p class="text-xs font-semibold text-gray-500 tracking-wide">ACTIVE PLAN</p>
          <span class="text-xs font-semibold px-2.5 py-1 rounded-md bg-blue-50 text-primary">QUARTERLY</span>
        </div>

        <p class="text-xs font-semibold text-gray-500 mb-1">DOWNPAYMENT</p>
        <div class="flex items-center justify-between mb-3">
          <span class="text-2xl font-bold text-status-red-text">₱5,000.00</span>
          <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-status-red-bg text-status-red-text">UNPAID</span>
        </div>

        <div class="space-y-3">
          <?php
          $installments = [
            ['label' => '1st Installment', 'date' => 'Aug 20, 2027', 'amount' => 5250, 'tag' => 'UPCOMING'],
            ['label' => '2nd Installment', 'date' => 'Sep 20, 2027', 'amount' => 5250, 'tag' => null],
            ['label' => '3rd Installment', 'date' => 'Oct 20, 2027', 'amount' => 5250, 'tag' => null],
          ];
          ?>
          <?php foreach ($installments as $row): ?>
            <div class="flex items-center justify-between text-sm border-t border-gray-100 pt-3">
              <div>
                <p class="font-medium text-gray-900"><?= htmlspecialchars($row['label']) ?></p>
                <p class="text-xs text-gray-500">
                  <?= htmlspecialchars($row['date']) ?>
                  <?php if ($row['tag']): ?>
                    <span class="ml-2 text-primary font-semibold"><?= htmlspecialchars($row['tag']) ?></span>
                  <?php endif; ?>
                </p>
              </div>
              <span class="font-medium text-gray-900"><?= peso($row['amount']) ?></span>
            </div>
          <?php endforeach; ?>
          <div class="flex items-center justify-between border-t border-gray-200 pt-3">
            <span class="text-xs font-semibold text-gray-500">TOTAL VALUE</span>
            <span class="font-bold text-gray-900">₱20,750.00</span>
          </div>
        </div>
      </div>

      <!-- Alternative Plans -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <p class="text-xs font-semibold text-gray-500 tracking-wide mb-3">ALTERNATIVE PLANS</p>
        <div class="space-y-3">
          <div class="border border-status-green-text/30 bg-status-green-bg rounded-lg p-3">
            <p class="text-xs font-semibold text-status-green-text">FULL CASH (5% DISCOUNT)</p>
            <p class="text-xs text-gray-600 mb-1">By May 20, 2027</p>
            <p class="font-bold text-gray-900">₱19,237.50</p>
          </div>
          <div class="border border-gray-200 rounded-lg p-3">
            <p class="text-xs font-semibold text-gray-600">SEMESTRAL PLAN</p>
            <p class="text-xs text-gray-500 mb-1">2 Equal Payments</p>
            <p class="font-bold text-gray-900">₱21,000.00</p>
          </div>
        </div>
      </div>

      <!-- Authorized channels -->
      <div class="bg-card border border-gray-200 rounded-xl p-6 text-center">
        <p class="text-xs font-semibold text-gray-500 tracking-wide mb-2">AUTHORIZED PAYMENT CHANNELS</p>
        <p class="text-sm text-gray-600 mb-2">BDO · GCash</p>
        <p class="text-xs text-gray-400">
          Payments are settled directly through these channels, then verified
          here using your proof of payment upload — enrollero does not
          process payments directly.
        </p>
      </div>
    </div>
  </div>
</div>

<?php
$pageContent = ob_get_clean();

render_app_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payments — enrollero',
    'sectionLabel' => 'Student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>