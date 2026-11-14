<?php
require_once __DIR__ . '/../includes/auth_check.php';
require_once __DIR__ . '/../includes/sidebar.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/enroll_tracker.php';
require_once __DIR__ . '/../includes/student_context.php';
require_once __DIR__ . '/../includes/school_year.php';
require_once __DIR__ . '/../includes/fees.php';
require_once __DIR__ . '/../includes/review_reasons.php';

$currentSy = get_current_school_year($pdo);
$studentId = require_active_student($pdo, $loggedInUserId, $loggedInUserRole);
$studentStmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
$studentStmt->execute([$studentId]);
$student = $studentStmt->fetch();
if (!$student) {
    clear_active_student();
    header('Location: ' . no_active_student_url($pdo, $loggedInUserId));
    exit;
}
$enrollStmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
$enrollStmt->execute([$studentId, $currentSy['sy_id']]);
$enrollment = $enrollStmt->fetch();
$enrollmentId = $enrollment ? (int) $enrollment['enrollment_id'] : null;

$docConfig = [
    'birth-cert'  => ['title' => 'Birth Certificate (PSA)', 'status' => 'required'],
    'report-card' => ['title' => 'Report Card (Form 138)', 'status' => 'required'],
    'good-moral'  => ['title' => 'Certificate of Good Moral', 'status' => 'required'],
    'esc-form'    => ['title' => 'ESC Form', 'status' => 'required'],
    'form-137'    => ['title' => 'Form 137/SF 10', 'status' => 'required'],
    'waiver'      => ['title' => 'Waiver Request of Document', 'status' => 'optional'],
];

// Fees come from the Fee Schedule the Principal/Treasury maintain (staff/fee_schedule.php),
// for this school year and this child's grade level.
$tuitionFees = array_map(
    function ($f) { return ['label' => $f['fee_label'], 'amount' => (float) $f['fee_amount']]; },
    get_tuition_fees($pdo, (int) $currentSy['sy_id'], $enrollment['enrollment_grade_level'] ?? null)
);
$feesConfigured = !empty($tuitionFees);

$steps = [
  ['label' => 'Registration Form'],
  ['label' => 'Document submission'],
  ['label' => 'Assessment'],
  ['label' => 'Payment'],
  ['label' => 'Confirmation'],
];

$grossAssessment = array_sum(array_column($tuitionFees, 'amount'));
$scholarshipDiscount = 0; // no discount amounts are stored for scholarships yet
$netAmountDue = $grossAssessment - $scholarshipDiscount;

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

$currentStep = get_enrollment_current_step($pdo, $studentId, $currentSy['sy_id']);
$canUploadPayment = $currentStep >= 3 && $feesConfigured;

$uploadedByType = [];
if ($enrollmentId) {
    $docStmt = $pdo->prepare('SELECT doc_type, doc_status FROM required_documents WHERE doc_enrollment_id = ?');
    $docStmt->execute([$enrollmentId]);
    foreach ($docStmt->fetchAll() as $row) {
        $uploadedByType[$row['doc_type']] = $row['doc_status'];
    }
}
$allRequiredDocsUploaded = true;
foreach ($docConfig as $id => $config) {
    if ($config['status'] === 'required' && ($uploadedByType[$id] ?? null) !== 'uploaded') {
        $allRequiredDocsUploaded = false;
        break;
    }
}
$registrationComplete = $currentStep >= 1;

$activePlan = [
    'label' => 'Installment',
    'badge' => 'INSTALLMENT',
    'installments' => $feesConfigured ? build_installments($pdo, (int) $currentSy['sy_id'], (float) $netAmountDue) : [],
];

//PULL THIS CHILD'S PAYMENT RECORDS BY INSTALLMENT KEY =====
$paymentsByType = [];
if ($enrollmentId) {
    $paymentsStmt = $pdo->prepare('SELECT * FROM payments WHERE paym_enrollment_id = ? ORDER BY paym_uploaded_at DESC');
    $paymentsStmt->execute([$enrollmentId]);
    foreach ($paymentsStmt->fetchAll() as $row) {
        if (!isset($paymentsByType[$row['paym_fee_type']])) {
            $paymentsByType[$row['paym_fee_type']] = $row;
        }
    }
}

$uploadMessage = '';
$uploadDir = __DIR__ . '/../uploads/payments/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

$methodLabels = [
    'bank_transfer' => 'Bank Transfer',
    'gcash' => 'Gcash',
];

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_FILES['proofFile'])
    && $_FILES['proofFile']['error'] === UPLOAD_ERR_OK
) {
    if (!$canUploadPayment || !$enrollmentId) {
        $uploadMessage = 'You cannot upload proof of payment until your requirements are complete and your application has been approved.';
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
        } elseif (!isset($methodLabels[$paymentMethod])) {
            $uploadMessage = 'Please select a payment method.';
        } elseif ($referenceNumber === '') {
            $uploadMessage = 'Please enter your reference number.';
        } elseif (!in_array($ext, $allowedExtensions, true)) {
            $uploadMessage = 'Invalid file type. Only PDF, JPG, and PNG are accepted.';
        } elseif ($file['size'] > $maxSize) {
            $uploadMessage = 'File is too large. Maximum size is 5MB.';
        } else {
            $newFilename = $studentId . '_' . $installmentKey . '_' . time() . '.' . $ext;
            $destination = $uploadDir . $newFilename;

            if (move_uploaded_file($file['tmp_name'], $destination)) {
                $relativePath = 'uploads/payments/' . $newFilename;
                $stmt = $pdo->prepare(
                    'INSERT INTO payments (paym_user_id, paym_enrollment_id, paym_fee_type, paym_plan, paym_reference_number, paym_file_path, paym_amount, paym_status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, "pending")'
                );
                $stmt->execute([
                    $loggedInUserId,
                    $enrollmentId,
                    $installmentKey,
                    $methodLabels[$paymentMethod],
                    $referenceNumber,
                    $relativePath,
                    $installmentMeta['amount'],
                ]);
                $uploadMessage = 'Proof of payment uploaded successfully.';
                $paymentsByType[$installmentKey] = [
                    'paym_fee_type' => $installmentKey,
                    'paym_file_path' => $relativePath,
                    'paym_amount' => $installmentMeta['amount'],
                    'paym_status' => 'pending',
                ];
            } else {
                $uploadMessage = 'Something went wrong saving your file. Please try again.';
            }
        }
    }
}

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

// Optional price-list PDFs attached on the Fee Schedule page (per school year).
$priceListDir = __DIR__ . '/../uploads/fee_references/';
$priceLists = [];
foreach (['uniform' => 'Uniform Fees', 'books' => 'Book Fee Schedule'] as $kind => $label) {
    $file = (int) $currentSy['sy_id'] . '_' . $kind . '_fees.pdf';
    if (file_exists($priceListDir . $file)) {
        $priceLists[] = ['label' => $label, 'href' => '../uploads/fee_references/' . $file];
    }
}

ob_start();
?>

<div class="p-6 md:p-8 max-w-6xl w-full mx-auto">
  <?php if ($enrollment && ($enrollment['enrollment_standing'] ?? '') === 'enrolled'): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm flex items-center justify-between gap-3 flex-wrap">
      <span><span class="font-semibold">Officially enrolled.</span> Your downpayment has been verified by Treasury.</span>
      <a href="certificate.php" class="border border-status-green-text font-medium text-xs px-3 py-1.5 rounded-lg hover:bg-white/50 transition-colors">View Certificate of Registration</a>
    </div>
  <?php endif; ?>

  <?php if (!$canUploadPayment): ?>
    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-amber-600 shrink-0 mt-0.5">
        <path d="M12 9v4m0 4h.01M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-amber-800">
        <?php if ($currentStep >= 3 && !$feesConfigured): ?>
          <span class="font-semibold">Tuition fees aren't set for this grade level yet.</span>
          The school is still finalizing the fee schedule. Please check back soon.
        <?php elseif (!$registrationComplete): ?>
          <span class="font-semibold">Please finish the Registration Form for this child first.</span>
          Payment can only be submitted once registration, requirements, and assessment are complete.
        <?php elseif (!$allRequiredDocsUploaded): ?>
          <span class="font-semibold">Please finish uploading requirements first.</span>
          Visit the Requirements page to submit all required documents before proceeding to payment.
        <?php else: ?>
          <span class="font-semibold">Waiting for application approval.</span>
          Once the Admissions Office reviews and approves the application, proof of payment can be uploaded here.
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
        Enrollment is confirmed for this school year.
        <a href="certificate.php" class="underline font-semibold">View Certificate of Registration</a>
      </p>
    </div>
  <?php elseif ($anyPending): ?>
    <div class="bg-blue-50 border border-blue-100 rounded-xl p-4 mb-6 flex items-start gap-3">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 text-primary shrink-0 mt-0.5">
        <circle cx="12" cy="12" r="9" stroke-linecap="round" stroke-linejoin="round"></circle>
        <path d="M12 16v-4M12 8h.01" stroke-linecap="round" stroke-linejoin="round"></path>
      </svg>
      <p class="text-sm text-primary">
        <span class="font-semibold">One or more payments is pending verification.</span>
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
        <span class="font-semibold">Clear to pay!</span>
        The application has been approved. Upload proof of payment below once tuition has been settled.
      </p>
    </div>
  <?php endif; ?>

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

  <div class="grid lg:grid-cols-[1.6fr_1fr] gap-6">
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
      <p class="text-gray-500 text-sm md:text-base mb-6">View payment history and manage upcoming payments for this child.</p>

      <h2 class="text-lg font-bold text-gray-900 mb-5">Fee Breakdown</h2>

      <?php if (!$feesConfigured): ?>
        <p class="text-sm text-gray-500 py-4"><?= $enrollment ? 'Tuition fees for this grade level have not been set yet.' : 'Your fee breakdown will appear here once the registration form is submitted.' ?></p>
      <?php endif; ?>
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
                  <?php if ($rec && $rec['paym_status'] === 'rejected'): ?>
                    <?php $rejNote = review_text($rec['paym_review_reason'] ?? null, $rec['paym_review_note'] ?? null, PAYMENT_REJECT_REASONS); ?>
                    <p class="text-xs text-status-red-text mt-1">Returned by Treasury<?= $rejNote !== '' ? ': ' . htmlspecialchars($rejNote) : '' ?>. Please upload a new proof.</p>
                  <?php elseif ($rec && $rec['paym_status'] === 'verified' && !empty($rec['paym_review_note'])): ?>
                    <p class="text-xs text-gray-500 mt-1">Treasury note: <?= htmlspecialchars($rec['paym_review_note']) ?></p>
                  <?php endif; ?>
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

    <div class="space-y-6">
      <?php if (!empty($priceLists)): ?>
      <div class="bg-card border border-gray-200 rounded-xl p-6">
        <p class="text-xs font-semibold text-gray-500 tracking-wide mb-3">PRICE LISTS</p>
        <div class="space-y-2">
          <?php foreach ($priceLists as $pl): ?>
            <a href="<?= htmlspecialchars($pl['href']) ?>" target="_blank" class="flex items-center justify-between border border-gray-200 hover:border-primary hover:bg-blue-50 rounded-lg px-3 py-2.5 text-sm font-medium text-gray-700 hover:text-primary transition-colors">
              <?= htmlspecialchars($pl['label']) ?>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4"><path d="M7 17 17 7M7 7h10v10" stroke-linecap="round" stroke-linejoin="round"></path></svg>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>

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

      <div class="bg-card border border-gray-200 rounded-xl p-6 text-center">
        <p class="text-xs font-semibold text-gray-500 tracking-wide mb-2">AUTHORIZED PAYMENT CHANNELS</p>
        <p class="text-sm text-gray-600 mb-2">BDO · GCash</p>
        <p class="text-xs text-gray-400">
          Payments are settled directly through these channels, then verified
          here using your proof of payment upload — RedeemerHub does not
          process payments directly.
        </p>
      </div>
    </div>
  </div>
</div>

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
        <label class="block text-sm font-medium text-gray-700 mb-1">Reference Number <span class="text-red-500">*</span></label>
        <input type="text" name="referenceNumber" required placeholder="e.g. 000123456789" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
      </div>

      <div class="mb-1">
        <label class="block text-sm font-medium text-gray-700 mb-1">Proof of Payment <span class="text-red-500">*</span></label>
        <input type="file" name="proofFile" required accept=".pdf,.jpg,.jpeg,.png" class="w-full text-sm text-gray-700 border border-gray-300 rounded-lg px-3 py-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:bg-blue-50 file:text-primary file:text-sm file:font-medium">
      </div>
      <p class="text-xs text-gray-400 mb-4">One file only — PDF, JPG, or PNG, max 5MB.</p>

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
    'pageTitle' => 'Payments — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'activeChildName' => $student['student_first_name'] . ' ' . $student['student_last_name'],
    'signOutHref' => '../logout.php',
]);
?>