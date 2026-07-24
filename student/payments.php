<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/enroll_tracker.php';


$docConfig = [
    'birth-cert'  => ['title' => 'Birth Certificate (PSA)', 'status' => 'required'],
    'report-card' => ['title' => 'Report Card (Form 138)', 'status' => 'required'],
    'good-moral'  => ['title' => 'Certificate of Good Moral', 'status' => 'required'],
    'esc-form'    => ['title' => 'ESC Form', 'status' => 'required'],
    'form-137'    => ['title' => 'Form 137/SF 10', 'status' => 'required'],
    'waiver'      => ['title' => 'Waiver Request of Document', 'status' => 'optional'],
];

// ===== TUITION FEE BREAKDOWN (tabs removed — this page is tuition-only now;
// Book/Uniform fee info lives in the right-panel reference PDFs instead) =====
$tuitionFees = [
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
];

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];

$grossAssessment = array_sum(array_column($tuitionFees, 'amount'));
$scholarshipDiscount = 2250;
$netAmountDue = $grossAssessment - $scholarshipDiscount;

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

// ===== REGISTRATION STATUS =====
$existingStmt = $pdo->prepare('SELECT enrec_status FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
$existingStmt->execute([$loggedInUserId]);
$statusRow = $existingStmt->fetch();
$registrationStatus = $statusRow['enrec_status'] ?? null;
$registrationComplete = $registrationStatus === 'submitted' || $registrationStatus === 'documents_complete' || $registrationStatus === 'assessed';

// ===== DOCUMENT COMPLETION CHECK =====
$docStmt = $pdo->prepare('SELECT doc_type, doc_status FROM documents WHERE doc_user_id = ?');
$docStmt->execute([$loggedInUserId]);
$uploadedByType = [];
foreach ($docStmt->fetchAll() as $row) {
    $uploadedByType[$row['doc_type']] = $row['doc_status'];
}
$allRequiredDocsUploaded = true;
foreach ($docConfig as $id => $config) {
    if ($config['status'] === 'required') {
        if (($uploadedByType[$id] ?? null) !== 'uploaded') {
            $allRequiredDocsUploaded = false;
            break;
        }
    }
}

// ===== ASSESSMENT APPROVAL CHECK =====
$assessmentApproved = $registrationStatus === 'assessed';
$canUploadPayment = $registrationComplete && $allRequiredDocsUploaded && $assessmentApproved;

// ===== PAYMENT PLAN DEFINITIONS =====
// Each plan defines its own installment schedule. "key" values here are
// what gets stored in payments.paym_fee_type for each installment row,
// and in enrollment_records.enrec_payment_plan for the chosen plan.
$paymentPlans = [
    'quarterly' => [
        'label' => 'Quarterly',
        'badge' => 'QUARTERLY',
        'installments' => [
            ['key' => 'downpayment',   'label' => 'Downpayment',     'date' => 'Upon enrollment', 'amount' => 5000],
            ['key' => 'installment_1', 'label' => '1st Installment', 'date' => 'Aug 20, 2027',     'amount' => 5250],
            ['key' => 'installment_2', 'label' => '2nd Installment', 'date' => 'Sep 20, 2027',     'amount' => 5250],
            ['key' => 'installment_3', 'label' => '3rd Installment', 'date' => 'Oct 20, 2027',     'amount' => 5250],
        ],
    ],
    'full_cash' => [
        'label' => 'Full Cash (5% Discount)',
        'badge' => '5% OFF',
        'installments' => [
            ['key' => 'full_cash', 'label' => 'Full Payment', 'date' => 'By May 20, 2027', 'amount' => 19237.50],
        ],
    ],
    'semestral' => [
        'label' => 'Semestral',
        'badge' => '2 PAYMENTS',
        'installments' => [
            ['key' => 'semestral_1', 'label' => '1st Payment', 'date' => 'Jun 20, 2027', 'amount' => 10500],
            ['key' => 'semestral_2', 'label' => '2nd Payment', 'date' => 'Nov 20, 2027', 'amount' => 10500],
        ],
    ],
];

// ===== SELECT / CHANGE PAYMENT PLAN =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['selectPlan'])) {
    $chosenPlan = $_POST['selectPlan'];
    if (array_key_exists($chosenPlan, $paymentPlans)) {
        $updatePlan = $pdo->prepare('UPDATE enrollment_records SET enrec_payment_plan = ? WHERE enrec_user_id = ?');
        $updatePlan->execute([$chosenPlan, $loggedInUserId]);
        $statusRow['enrec_payment_plan'] = $chosenPlan;
    }
    header('Location: payments.php');
    exit;
}

$activePlanKey = $statusRow['enrec_payment_plan'] ?? 'quarterly';
if (!array_key_exists($activePlanKey, $paymentPlans)) {
    $activePlanKey = 'quarterly';
}
$activePlan = $paymentPlans[$activePlanKey];

// ===== PULL THIS USER'S PAYMENT RECORDS BY INSTALLMENT KEY =====
$paymentsStmt = $pdo->prepare('SELECT * FROM payments WHERE paym_user_id = ?');
$paymentsStmt->execute([$loggedInUserId]);
$paymentsByType = [];
foreach ($paymentsStmt->fetchAll() as $row) {
    // If multiple uploads exist for the same installment, keep the most
    // recent one (assuming DESC-friendly ordering isn't guaranteed here,
    // this just keeps the last one seen).
    $paymentsByType[$row['paym_fee_type']] = $row;
}

// ===== FILE UPLOAD =====
$uploadMessage = '';
$uploadDir = __DIR__ . '/../uploads/payments/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_FILES['proofFile'])
    && $_FILES['proofFile']['error'] === UPLOAD_ERR_OK
) {
    if (!$canUploadPayment) {
        $uploadMessage = 'You cannot upload proof of payment until your requirements are complete and your assessment has been approved.';
    } else {
        $file = $_FILES['proofFile'];
        $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $maxSize = 5 * 1024 * 1024;

        $paymentMethod = $_POST['paymentMethod'] ?? '';
        $referenceNumber = trim($_POST['referenceNumber'] ?? '');
        $installmentKey = $_POST['installmentKey'] ?? '';

        $installmentMeta = null;
        foreach ($activePlan['installments'] as $inst) {
            if ($inst['key'] === $installmentKey) {
                $installmentMeta = $inst;
                break;
            }
        }

        if (!$installmentMeta) {
            $uploadMessage = 'Invalid installment selected.';
        } elseif (!in_array($paymentMethod, ['bank_transfer', 'gcash'], true)) {
            $uploadMessage = 'Please select a payment method.';
        } elseif ($referenceNumber === '') {
            $uploadMessage = 'Please enter your reference number.';
        } elseif (!in_array($ext, $allowedExtensions, true) || $file['size'] > $maxSize) {
            $uploadMessage = 'Invalid file. Please upload a PDF, JPG, or PNG under 5MB.';
        } else {
            $newFilename = $loggedInUserId . '_' . $installmentKey . '_' . time() . '.' . $ext;
            $destination = $uploadDir . $newFilename;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $relativePath = 'uploads/payments/' . $newFilename;
                $stmt = $pdo->prepare(
                    'INSERT INTO payments (paym_user_id, paym_fee_type, paym_file_path, paym_amount, paym_status, paym_method, paym_reference_number)
                     VALUES (?, ?, ?, ?, "pending", ?, ?)
                     ON DUPLICATE KEY UPDATE paym_file_path = VALUES(paym_file_path), paym_amount = VALUES(paym_amount), paym_status = "pending", paym_method = VALUES(paym_method), paym_reference_number = VALUES(paym_reference_number)'
                );
                $stmt->execute([$loggedInUserId, $installmentKey, $relativePath, $installmentMeta['amount'], $paymentMethod, $referenceNumber]);
                $uploadMessage = 'Proof of payment uploaded successfully.';
                // Refresh in-memory record so the page below reflects it immediately
                $paymentsByType[$installmentKey] = [
                    'paym_fee_type' => $installmentKey,
                    'paym_file_path' => $relativePath,
                    'paym_amount' => $installmentMeta['amount'],
                    'paym_status' => 'pending',
                    'paym_method' => $paymentMethod,
                    'paym_reference_number' => $referenceNumber,
                ];
            } else {
                $uploadMessage = 'Something went wrong saving your file. Please try again.';
            }
        }
    }
}

// ===== HOW MUCH OF THE ACTIVE PLAN IS ACTUALLY PAID? =====
$totalPlanValue = array_sum(array_column($activePlan['installments'], 'amount'));
$verifiedCount = 0;
$anyPending = false;
foreach ($activePlan['installments'] as $inst) {
    $rec = $paymentsByType[$inst['key']] ?? null;
    if ($rec && $rec['paym_status'] === 'verified') {
        $verifiedCount++;
    } elseif ($rec && $rec['paym_status'] === 'pending') {
        $anyPending = true;
    }
}
$planFullyPaid = $verifiedCount === count($activePlan['installments']);

// ===== ACCURATE STEP CALCULATION =====
if (!$registrationComplete) {
    $currentStep = 0;
} elseif (!$allRequiredDocsUploaded) {
    $currentStep = 1;
} elseif (!$assessmentApproved) {
    $currentStep = 2;
} elseif (!$planFullyPaid) {
    $currentStep = 3;
} else {
    $currentStep = 4;
}

// ===== STAFF-UPLOADED FEE REFERENCE PDFs (Book / Uniform fee info) =====
$feeReferenceDir = __DIR__ . '/../uploads/fee_references/';
$uniformPdfExists = file_exists($feeReferenceDir . 'uniform_fees.pdf');
$booksPdfExists   = file_exists($feeReferenceDir . 'books_fees.pdf');

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?php if (!$canUploadPayment): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5">
        <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-amber-800">
        <?php if (!$registrationComplete): ?>
          <span class="font-semibold">Please finish your Registration Form first.</span>
          Payment can only be submitted once your registration, requirements, and assessment are complete.
        <?php elseif (!$allRequiredDocsUploaded): ?>
          <span class="font-semibold">Please finish uploading your requirements first.</span>
          Visit the Requirements page to submit all required documents before proceeding to payment.
        <?php else: ?>
          <span class="font-semibold">Waiting for assessment approval.</span>
          Once the Admissions Office reviews and approves your documents, you'll be able to upload proof of payment here.
        <?php endif; ?>
      </p>
    </div>
  <?php elseif ($planFullyPaid): ?>
    <div class="bg-status-green-bg border border-status-green-text/30 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-status-green-text shrink-0 mt-0.5">
        <path d="m20 6-11 11-5-5" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-status-green-text">
        <span class="font-semibold">Payment complete.</span>
        Your enrollment is confirmed for this school year.
      </p>
    </div>
  <?php elseif ($anyPending): ?>
    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary shrink-0 mt-0.5">
        <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round"></circle>
        <path d="M12 16v-4M12 8h.01" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-primary">
        <span class="font-semibold">One or more of your payments is pending verification.</span>
        The Treasury Office will review them and update their status.
      </p>
    </div>
  <?php else: ?>
    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary shrink-0 mt-0.5">
        <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round"></circle>
        <path d="M12 16v-4M12 8h.01" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-primary">
        <span class="font-semibold">You're clear to pay!</span>
        Your assessment has been approved. Upload your proof of payment below once you've settled your tuition.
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
    <!-- LEFT: Title + Fee Breakdown (tuition only) -->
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

      <h2 class="text-lg font-bold text-gray-900 mb-5">Fee Breakdown</h2>

      <div class="divide-y divide-gray-100">
        <?php foreach ($tuitionFees as $fee): ?>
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
        <div class="flex items-center justify-between text-sm">
          <span class="text-gray-500">Scholarships / Discounts</span>
          <span class="font-medium text-status-green-text">(<?= peso($scholarshipDiscount) ?>)</span>
        </div>
        <div class="flex items-center justify-between pt-2">
          <span class="font-semibold text-gray-900">Net Amount Due</span>
          <span class="text-2xl font-bold text-primary"><?= peso($netAmountDue) ?></span>
        </div>
      </div>

      <!-- ===== INSTALLMENT UPLOAD LIST (based on the active plan) ===== -->
      <div class="mt-6 pt-6 border-t border-gray-200">
        <?php if ($uploadMessage): ?>
          <div class="mb-3 p-3 rounded-lg <?= strpos($uploadMessage, 'successfully') !== false ? 'bg-green-50 text-green-700' : 'bg-red-50 text-red-700' ?> text-sm">
            <?= htmlspecialchars($uploadMessage) ?>
          </div>
        <?php endif; ?>

        <?php if (!$canUploadPayment): ?>
          <button type="button" disabled class="w-full border border-gray-300 text-gray-400 bg-gray-50 font-medium py-2.5 rounded-lg cursor-not-allowed flex items-center justify-center gap-2">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
              <rect x="4" y="10" width="16" height="10" rx="2" stroke-linecap="round" stroke-linejoin="round"></rect>
              <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke-linecap="round" stroke-linejoin="round"></path>
            </svg>
            Upload Proof of Payment (Locked)
          </button>
        <?php else: ?>
          <p class="text-sm text-gray-600 mb-3">
            Settle each installment below through Bank Transfer or GCash, then upload proof for verification.
          </p>
          <div class="space-y-2">
            <?php foreach ($activePlan['installments'] as $inst): ?>
              <?php $rec = $paymentsByType[$inst['key']] ?? null; ?>
              <div class="flex items-center justify-between gap-3 flex-wrap border border-gray-200 rounded-lg px-4 py-3">
                <div class="min-w-0">
                  <p class="text-sm font-medium text-gray-900"><?= htmlspecialchars($inst['label']) ?></p>
                  <p class="text-xs text-gray-500"><?= htmlspecialchars($inst['date']) ?> · <?= peso($inst['amount']) ?></p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                  <?php if ($rec): ?>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-md <?=
                      $rec['paym_status'] === 'verified' ? 'bg-status-green-bg text-status-green-text' :
                      ($rec['paym_status'] === 'rejected' ? 'bg-status-red-bg text-status-red-text' : 'bg-status-amber-bg text-status-amber-text')
                    ?>"><?= htmlspecialchars(strtoupper($rec['paym_status'])) ?></span>
                    <a href="../<?= htmlspecialchars($rec['paym_file_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">View</a>
                    <?php if ($rec['paym_status'] !== 'verified'): ?>
                      <button type="button" onclick="openPaymentModal('<?= htmlspecialchars($inst['key']) ?>')" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Replace</button>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-status-red-bg text-status-red-text">UNPAID</span>
                    <button type="button" onclick="openPaymentModal('<?= htmlspecialchars($inst['key']) ?>')" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Upload</button>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- RIGHT: Fee Reference Docs + Active Plan + Alternatives -->
    <div class="space-y-6">
      <!-- FEE REFERENCE DOCUMENTS (Book / Uniform fees live here, not as tabs) -->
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

      <!-- Active Plan — now reflects real payment data -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <div class="flex items-center justify-between mb-4">
          <p class="text-xs font-semibold text-gray-500 tracking-wide">ACTIVE PLAN</p>
          <span class="text-xs font-semibold px-2.5 py-1 rounded-md bg-blue-50 text-primary"><?= htmlspecialchars($activePlan['badge']) ?></span>
        </div>

        <div class="space-y-3">
          <?php foreach ($activePlan['installments'] as $inst): ?>
            <?php $rec = $paymentsByType[$inst['key']] ?? null; ?>
            <div class="flex items-center justify-between text-sm border-t border-gray-100 pt-3 first:border-t-0 first:pt-0">
              <div>
                <p class="font-medium text-gray-900"><?= htmlspecialchars($inst['label']) ?></p>
                <p class="text-xs text-gray-500"><?= htmlspecialchars($inst['date']) ?></p>
              </div>
              <div class="text-right">
                <p class="font-medium text-gray-900"><?= peso($inst['amount']) ?></p>
                <span class="text-xs font-semibold <?=
                  $rec && $rec['paym_status'] === 'verified' ? 'text-status-green-text' :
                  ($rec && $rec['paym_status'] === 'pending' ? 'text-status-amber-text' : 'text-status-red-text')
                ?>">
                  <?= $rec ? htmlspecialchars(strtoupper($rec['paym_status'])) : 'UNPAID' ?>
                </span>
              </div>
            </div>
          <?php endforeach; ?>
          <div class="flex items-center justify-between border-t border-gray-200 pt-3">
            <span class="text-xs font-semibold text-gray-500">TOTAL VALUE</span>
            <span class="font-bold text-gray-900"><?= peso($totalPlanValue) ?></span>
          </div>
        </div>
      </div>

      <!-- Alternative Plans — now clickable, switches the active plan -->
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <p class="text-xs font-semibold text-gray-500 tracking-wide mb-3">CHOOSE A PAYMENT PLAN</p>
        <div class="space-y-3">
          <?php foreach ($paymentPlans as $planKey => $plan): ?>
            <?php
              $planTotal = array_sum(array_column($plan['installments'], 'amount'));
              $isSelected = $planKey === $activePlanKey;
            ?>
            <form method="POST">
              <input type="hidden" name="selectPlan" value="<?= htmlspecialchars($planKey) ?>">
              <button
                type="submit"
                <?= $isSelected ? 'disabled' : '' ?>
                class="w-full text-left rounded-lg p-3 transition-colors border <?=
                  $isSelected
                    ? 'border-primary bg-blue-50 cursor-default'
                    : 'border-gray-200 hover:border-primary hover:bg-blue-50/50 cursor-pointer'
                ?>"
              >
                <div class="flex items-center justify-between mb-1">
                  <p class="text-xs font-semibold <?= $isSelected ? 'text-primary' : 'text-gray-600' ?>"><?= htmlspecialchars(strtoupper($plan['label'])) ?></p>
                  <?php if ($isSelected): ?>
                    <span class="text-xs font-semibold text-primary flex items-center gap-1">
                      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3.5 h-3.5"><path d="m20 6-11 11-5-5" stroke-linecap="round" stroke-linejoin="round"></path></svg>
                      Selected
                    </span>
                  <?php endif; ?>
                </div>
                <p class="text-xs text-gray-500 mb-1"><?= count($plan['installments']) ?> payment<?= count($plan['installments']) > 1 ? 's' : '' ?></p>
                <p class="font-bold text-gray-900"><?= peso($planTotal) ?></p>
              </button>
            </form>
          <?php endforeach; ?>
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

<!-- ===== PAYMENT METHOD MODAL ===== -->
<div id="paymentModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50">
  <div class="bg-white rounded-xl w-full max-w-sm p-6">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900" id="modalTitle">Choose Payment Method</h3>
      <button type="button" onclick="closePaymentModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>

    <div id="methodChoiceStep">
      <div class="grid grid-cols-2 gap-3 mb-2">
        <button type="button" onclick="selectMethod('bank_transfer')" class="border border-gray-300 hover:border-primary hover:bg-blue-50 rounded-lg p-4 text-center transition-colors">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-6 h-6 mx-auto mb-2 text-primary">
            <path d="M3 21h18M4 21V9l8-6 8 6v12M9 21v-6h6v6" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          <span class="text-sm font-medium text-gray-900">Bank Transfer</span>
        </button>
        <button type="button" onclick="selectMethod('gcash')" class="border border-gray-300 hover:border-primary hover:bg-blue-50 rounded-lg p-4 text-center transition-colors">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-6 h-6 mx-auto mb-2 text-primary">
            <rect x="5" y="2" width="14" height="20" rx="2" stroke-linecap="round" stroke-linejoin="round"></rect>
            <path d="M11 18h2" stroke-linecap="round" stroke-linejoin="round"></path>
          </svg>
          <span class="text-sm font-medium text-gray-900">GCash</span>
        </button>
      </div>
    </div>

    <form method="POST" enctype="multipart/form-data" id="paymentUploadForm" class="hidden" onsubmit="return validateBeforeSubmit()">
      <input type="hidden" name="paymentMethod" id="paymentMethodInput" value="">
      <input type="hidden" name="installmentKey" id="installmentKeyInput" value="">

      <button type="button" onclick="backToMethodChoice()" class="text-xs text-gray-500 hover:text-gray-700 mb-3 inline-flex items-center gap-1">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3 h-3"><path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        Back
      </button>

      <div class="text-center mb-4">
        <img id="qrImage" src="" alt="Payment QR code" class="w-40 h-40 mx-auto border border-gray-200 rounded-lg object-contain">
        <p id="qrCaption" class="text-xs text-gray-500 mt-2"></p>
      </div>

      <div class="mb-3">
        <label class="block text-sm font-medium text-gray-700 mb-1">Reference Number</label>
        <input type="text" name="referenceNumber" required placeholder="e.g. 000123456789" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>

      <div class="mb-4">
        <label class="block text-sm font-medium text-gray-700 mb-1">Proof of Payment</label>
        <input type="file" name="proofFile" required accept=".pdf,.jpg,.jpeg,.png" class="w-full text-sm text-gray-700 border border-gray-300 rounded-lg px-3 py-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:bg-blue-50 file:text-primary file:text-sm file:font-medium">
      </div>

      <button type="submit" class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors">
        Submit Payment
      </button>
    </form>
  </div>
</div>

<script>
  var qrPaths = {
    bank_transfer: { src: '../images/qr/bank_transfer_qr.png', caption: 'Scan to pay via Bank Transfer (BDO)' },
    gcash:         { src: '../images/qr/gcash_qr.png',         caption: 'Scan to pay via GCash' }
  };

  function openPaymentModal(installmentKey) {
    document.getElementById('installmentKeyInput').value = installmentKey;
    document.getElementById('paymentModal').classList.remove('hidden');
    document.getElementById('paymentModal').classList.add('flex');
    backToMethodChoice();
  }

  function closePaymentModal() {
    document.getElementById('paymentModal').classList.add('hidden');
    document.getElementById('paymentModal').classList.remove('flex');
  }

  function selectMethod(method) {
    document.getElementById('paymentMethodInput').value = method;
    document.getElementById('qrImage').src = qrPaths[method].src;
    document.getElementById('qrCaption').textContent = qrPaths[method].caption;
    document.getElementById('modalTitle').textContent = method === 'gcash' ? 'Pay with GCash' : 'Pay with Bank Transfer';
    document.getElementById('methodChoiceStep').classList.add('hidden');
    document.getElementById('paymentUploadForm').classList.remove('hidden');
  }

  function backToMethodChoice() {
    document.getElementById('modalTitle').textContent = 'Choose Payment Method';
    document.getElementById('methodChoiceStep').classList.remove('hidden');
    document.getElementById('paymentUploadForm').classList.add('hidden');
    document.getElementById('paymentMethodInput').value = '';
  }

  function validateBeforeSubmit() {
    return document.getElementById('paymentMethodInput').value !== '';
  }
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payments — enrollero',
    'sectionLabel' => 'student',
    'userName' => $loggedInUserName,
    'userRole' => ucfirst($loggedInUserRole),
    'brandPrimary' => 'HRSK',
    'brandSecondary' => 'enrollero',
    'signOutHref' => '../logout.php',
]);
?>