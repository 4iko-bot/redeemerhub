<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/enrollment.php';
require_once __DIR__ . '/../includes/school.php';
require_once __DIR__ . '/../includes/hitpay.php';

$currentSy = get_current_school_year($pdo);
[$studentId, $student] = load_active_student_soft($pdo, $loggedInUserId);
$enrollment = null;
if ($studentId !== null) {
    $enrollStmt = $pdo->prepare('SELECT * FROM enrollments WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1');
    $enrollStmt->execute([$studentId, $currentSy['sy_id']]);
    $enrollment = $enrollStmt->fetch();
}
$enrollmentId = $enrollment ? (int) $enrollment['enrollment_id'] : null;

$docConfig = [
    'birth-cert'  => ['title' => 'Birth Certificate (PSA)', 'status' => 'required'],
    'report-card' => ['title' => 'Report Card (Form 138)', 'status' => 'required'],
    'good-moral'  => ['title' => 'Certificate of Good Moral', 'status' => 'required'],
    'esc-form'    => ['title' => 'ESC Form', 'status' => 'required'],
    'form-137'    => ['title' => 'Form 137/SF 10', 'status' => 'required'],
    'waiver'      => ['title' => 'Waiver Request of Document', 'status' => 'optional'],
];

// FEES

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
$scholarshipDiscount = 0;
$netAmountDue = $grossAssessment - $scholarshipDiscount;

function peso($amount) {
  return '₱' . number_format($amount, 2, '.', ',');
}

$currentStep = $studentId !== null ? get_enrollment_current_step($pdo, $studentId, $currentSy['sy_id']) : 0;
$currentStep = enrollment_display_step($currentStep, $enrollment);
$canUploadPayment = $currentStep >= 3 && $feesConfigured;

// ---- Payment plan chosen by the parent ----
$chosenPlan = $enrollment['enrollment_payment_plan'] ?? null;
if (!isset(PAYMENT_PLANS[(string) $chosenPlan])) $chosenPlan = null;

// Old payments made before plans existed keep using the Treasury-defined plan.
$legacyPlan = false;
if ($chosenPlan === null && $enrollmentId) {
    $lc = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE paym_enrollment_id = ? AND paym_status IN ('pending','verified')");
    $lc->execute([$enrollmentId]);
    $legacyPlan = (int) $lc->fetchColumn() > 0;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'set_plan') {
    $pick = $_POST['plan'] ?? '';
    if ($enrollmentId && $canUploadPayment && !$legacyPlan && isset(PAYMENT_PLANS[$pick])) {
        $cnt = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE paym_enrollment_id = ? AND paym_status IN ('pending','verified')");
        $cnt->execute([$enrollmentId]);
        if ((int) $cnt->fetchColumn() === 0) {
            $pdo->prepare('UPDATE enrollments SET enrollment_payment_plan = ? WHERE enrollment_id = ?')->execute([$pick, $enrollmentId]);
            header('Location: payments.php?plan=saved');
            exit;
        }
    }
    header('Location: payments.php?plan=locked');
    exit;
}

$hpPending = false;
if ($enrollmentId && $_SERVER['REQUEST_METHOD'] === 'GET') hitpay_sync_pending($pdo, $enrollmentId);

// ---- Parent just came back from HitPay checkout ----
$hpMessage = ['', ''];
$autoOpen = null;
if (($_GET['hp'] ?? '') === 'return' && $enrollmentId) {
    $hrRow = hitpay_sync_request($pdo, (string) ($_GET['reference'] ?? ''));
    if ($hrRow && (int) $hrRow['hr_enrollment_id'] === $enrollmentId && (int) $hrRow['hr_user_id'] === (int) $loggedInUserId) {
        if ($hrRow['hr_status'] === 'completed') {
            $hpMessage = ['success', 'Payment received by HitPay. Last step: upload your proof of payment and the reference number so Treasury can verify it.'];
            $autoOpen = ['key' => $hrRow['hr_installment_key'], 'req' => $hrRow['hr_request_id'], 'ref' => (string) ($hrRow['hr_payment_id'] ?? '')];
        } elseif ($hrRow['hr_status'] === 'claimed') {
            $hpMessage = ['success', 'Payment received and recorded. Thank you!'];
        } else {
            $hpPending = true;
            $hpMessage = ['info', 'Checking your payment with HitPay. This page refreshes by itself for about a minute; do not pay again if you were already charged.'];
        }
    }
}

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
    'badge' => $chosenPlan ? PAYMENT_PLANS[$chosenPlan]['label'] : 'INSTALLMENT',
    'installments' => ($feesConfigured && ($chosenPlan !== null || $legacyPlan))
        ? build_installments($pdo, (int) $currentSy['sy_id'], (float) $netAmountDue, $chosenPlan) : [],
];

// Preview of every plan (shown in the "Pay Tuition" window)
$planPreviews = [];
if ($feesConfigured) {
    foreach (PAYMENT_PLANS as $type => $meta) {
        $planPreviews[$type] = build_installments($pdo, (int) $currentSy['sy_id'], (float) $netAmountDue, $type);
    }
}

// Paid online and confirmed by HitPay, but proof not submitted yet
$unclaimed = [];
if ($enrollmentId) {
    $uq = $pdo->prepare("SELECT * FROM hitpay_requests WHERE hr_enrollment_id = ? AND hr_status = 'completed' ORDER BY hr_id DESC");
    $uq->execute([$enrollmentId]);
    foreach ($uq->fetchAll() as $r) {
        if (!isset($unclaimed[$r['hr_installment_key']])) $unclaimed[$r['hr_installment_key']] = $r;
    }
}

//PAYMENT RECORDS BY INSTALLMENT =====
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
    'hitpay' => 'HitPay',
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

        // Proof after an online (HitPay) payment: the payment must really be confirmed by HitPay for this parent + installment.
        $hrClaim = null;
        if ($paymentMethod === 'hitpay') {
            $hq = $pdo->prepare("SELECT * FROM hitpay_requests WHERE hr_request_id = ? AND hr_enrollment_id = ? AND hr_user_id = ? AND hr_installment_key = ? AND hr_status = 'completed' LIMIT 1");
            $hq->execute([trim($_POST['hitpayRequestId'] ?? ''), $enrollmentId, $loggedInUserId, $installmentKey]);
            $hrClaim = $hq->fetch() ?: null;
        }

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
        } elseif ($paymentMethod === 'hitpay' && !$hrClaim) {
            $uploadMessage = 'We could not find a HitPay-confirmed payment for this installment. Please pay through online checkout first.';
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
                    'INSERT INTO payments (paym_user_id, paym_enrollment_id, paym_fee_type, paym_plan, paym_reference_number, paym_file_path, paym_amount, paym_status, paym_hitpay_request_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, "pending", ?)'
                );
                $stmt->execute([
                    $loggedInUserId,
                    $enrollmentId,
                    $installmentKey,
                    $methodLabels[$paymentMethod],
                    $referenceNumber,
                    $relativePath,
                    $installmentMeta['amount'],
                    $hrClaim ? $hrClaim['hr_request_id'] : null,
                ]);
                if ($hrClaim) {
                    $pdo->prepare("UPDATE hitpay_requests SET hr_status = 'claimed' WHERE hr_id = ?")->execute([$hrClaim['hr_id']]);
                    unset($unclaimed[$installmentKey]);
                }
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
$planFullyPaid = count($activePlan['installments']) > 0 && $verifiedCount === count($activePlan['installments']);

// PRICE LIST PDFs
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

<div class="<?= UI_PAGE ?>">
  <?= ui_header('Payments', 'View payment history and manage upcoming payments for this child.', '<a href="payment_log.php" class="border border-gray-300 hover:border-primary hover:text-primary text-gray-700 font-medium text-sm px-4 py-2 rounded-lg transition-colors">Payment Log</a>') ?>

  <?php
    $flashMap = [
      'plan:saved'   => ['success', 'Payment plan confirmed. You can now pay the first installment below.'],
      'plan:locked'  => ['error', 'The payment plan cannot be changed once a payment has been submitted.'],
      'hp:failed'    => ['error', 'We could not start the online payment. Please try again, or pay by QR and upload your proof instead.'],
      'hp:config'    => ['error', 'Online checkout is not set up yet. Please pay by QR and upload your proof instead.'],
      'hp:invalid'   => ['error', 'That installment is not available for payment right now.'],
      'hp:already'   => ['error', 'That installment already has a payment on file.'],
      'hp:unclaimed' => ['info', 'You already paid this installment online. Click "Submit proof" on it to finish.'],
    ];
    $flashKey = isset($_GET['plan']) ? 'plan:' . $_GET['plan'] : (isset($_GET['hp']) ? 'hp:' . $_GET['hp'] : '');
  ?>
  <?php if ($hpMessage[0] !== ''): ?><?= ui_alert($hpMessage[0], htmlspecialchars($hpMessage[1])) ?>
  <?php elseif (isset($flashMap[$flashKey])): ?><?= ui_alert($flashMap[$flashKey][0], htmlspecialchars($flashMap[$flashKey][1])) ?><?php endif; ?>

  <?php if ($enrollment && ($enrollment['enrollment_standing'] ?? '') === 'enrolled'): ?>
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm flex items-center justify-between gap-3 flex-wrap">
      <span><span class="font-semibold">Officially enrolled.</span> Your downpayment has been verified by Treasury.</span>
      <a href="certificate.php" class="border border-status-green-text font-medium text-xs px-3 py-1.5 rounded-lg hover:bg-white/50 transition-colors">View Certificate of Registration</a>
    </div>
  <?php endif; ?>

  <?php if (!$canUploadPayment): ?>
    <div class="bg-status-amber-bg text-status-amber-text rounded-xl px-4 py-3 mb-6 text-sm"><p>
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
    <div class="bg-status-green-bg text-status-green-text rounded-xl px-4 py-3 mb-6 text-sm"><p>
        <span class="font-semibold">Payment complete.</span>
        Enrollment is confirmed for this school year.
        <a href="certificate.php" class="underline font-semibold">View Certificate of Registration</a>
      </p>
    </div>
  <?php elseif ($anyPending): ?>
    <div class="bg-status-blue-bg text-status-blue-text rounded-xl px-4 py-3 mb-6 text-sm"><p>
        <span class="font-semibold">One or more payments is pending verification.</span>
        The Treasury Office will review them and update their status.
      </p>
    </div>
  <?php elseif (!$hpPending): ?>
    <div class="bg-status-blue-bg text-status-blue-text rounded-xl px-4 py-3 mb-6 text-sm"><p>
        <span class="font-semibold">Clear to pay!</span>
        The application has been approved. Upload proof of payment below once tuition has been settled.
      </p>
    </div>
  <?php endif; ?>

  <div class="bg-card border border-gray-200 rounded-xl p-6 mb-6">
    <h2 class="text-lg font-bold text-gray-900 mb-5">Enrollment Steps</h2>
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
    <div class="bg-card border border-gray-200 rounded-xl p-6">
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
          <div class="mb-4 px-4 py-3 rounded-xl <?= strpos($uploadMessage, 'successfully') !== false ? 'bg-status-green-bg text-status-green-text' : 'bg-status-red-bg text-status-red-text' ?> text-sm">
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
          <?php if (!$activePlan['installments']): ?>
            <p class="text-sm text-gray-600 mb-3">Choose how you want to pay: in full, per term, or monthly. You will see the total before you confirm.</p>
            <button type="button" onclick="openPlanModal()" class="w-full bg-forest hover:bg-forest-hover text-white font-medium py-2.5 rounded-lg transition-colors">Pay Tuition</button>
          <?php else: ?>
          <p class="text-sm text-gray-600 mb-3">
            Plan: <span class="font-semibold text-gray-900"><?= htmlspecialchars($chosenPlan ? PAYMENT_PLANS[$chosenPlan]['label'] : 'Installment plan') ?></span>.
            Pay each installment, then upload your proof of payment and the reference number.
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
                    <?php if (!empty($rec['paym_file_path'])): ?><a href="../<?= htmlspecialchars($rec['paym_file_path']) ?>" target="_blank" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">View</a><?php else: ?><span class="text-xs text-gray-400">No file</span><?php endif; ?>
                    <?php if ($rec['paym_status'] !== 'verified'): ?>
                      <button type="button" onclick="openPaymentModal('<?= htmlspecialchars($inst['key']) ?>')" class="border border-gray-300 text-gray-700 hover:bg-gray-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Replace</button>
                    <?php endif; ?>
                  <?php else: ?>
                    <?php if (isset($unclaimed[$inst['key']])): $uc = $unclaimed[$inst['key']]; ?>
                      <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-status-amber-bg text-status-amber-text">PAID ONLINE · PROOF NEEDED</span>
                      <button type="button" onclick='openHitpayProof(<?= json_encode($inst['key']) ?>, <?= json_encode($uc['hr_request_id']) ?>, <?= json_encode((string) ($uc['hr_payment_id'] ?? '')) ?>)' class="bg-forest hover:bg-forest-hover text-white font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Submit proof</button>
                    <?php else: ?>
                      <span class="text-xs font-semibold px-2 py-0.5 rounded-md bg-status-red-bg text-status-red-text">UNPAID</span>
                      <button type="button" onclick="openPaymentModal('<?= htmlspecialchars($inst['key']) ?>')" class="border border-primary text-primary hover:bg-blue-50 font-medium text-xs px-3 py-1.5 rounded-lg transition-colors">Pay</button>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
          <?php endif; ?>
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
          <?php if (!$activePlan['installments']): ?><p class="text-sm text-gray-500">No payment plan selected yet. Click "Pay Tuition" to choose one.</p><?php endif; ?>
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
          <?php if ($activePlan['installments']): ?>
          <div class="flex items-center justify-between border-t border-gray-200 pt-3">
            <span class="text-xs font-semibold text-gray-500">TOTAL VALUE</span>
            <span class="font-bold text-gray-900"><?= peso($totalPlanValue) ?></span>
          </div>
          <?php endif; ?>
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

<?php if ($canUploadPayment && !$activePlan['installments']): ?>
<div id="planModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-lg p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900">Pay Tuition</h3>
      <button type="button" onclick="closePlanModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>

    <div id="planPick">
      <p class="text-sm text-gray-600 mb-4">Choose a payment plan. Total tuition: <span class="font-semibold text-gray-900"><?= peso($netAmountDue) ?></span></p>
      <div class="space-y-3">
        <?php foreach (PAYMENT_PLANS as $type => $meta): $rows = $planPreviews[$type] ?? []; ?>
          <button type="button" onclick="showPlan('<?= $type ?>')" class="w-full text-left border border-gray-300 hover:border-primary hover:bg-blue-50 rounded-lg p-4 transition-colors">
            <p class="font-semibold text-gray-900"><?= htmlspecialchars($meta['label']) ?></p>
            <p class="text-xs text-gray-500 mt-0.5"><?= htmlspecialchars($meta['summary']) ?></p>
            <p class="text-sm text-primary font-medium mt-1"><?= count($rows) ?> payment<?= count($rows) === 1 ? '' : 's' ?> · about <?= peso($rows[0]['amount'] ?? 0) ?> each</p>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <?php foreach (PAYMENT_PLANS as $type => $meta): $rows = $planPreviews[$type] ?? []; ?>
      <form method="POST" class="plan-confirm hidden" id="planConfirm-<?= $type ?>">
        <input type="hidden" name="action" value="set_plan">
        <input type="hidden" name="plan" value="<?= $type ?>">
        <button type="button" onclick="backToPlans()" class="text-xs text-gray-500 hover:text-gray-700 mb-3 inline-flex items-center gap-1">← Back to plans</button>
        <p class="font-semibold text-gray-900 mb-2"><?= htmlspecialchars($meta['label']) ?></p>
        <div class="rounded-lg border border-gray-200 divide-y divide-gray-100 mb-3">
          <?php foreach ($rows as $r): ?>
            <div class="flex items-center justify-between px-3 py-2 text-sm">
              <div><p class="text-gray-900"><?= htmlspecialchars($r['label']) ?></p><p class="text-xs text-gray-500"><?= htmlspecialchars($r['date']) ?></p></div>
              <span class="font-medium text-gray-900"><?= peso($r['amount']) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="flex items-center justify-between rounded-lg bg-gray-50 px-4 py-3 mb-3">
          <span class="text-sm font-medium text-gray-700">Total to be paid</span>
          <span class="text-lg font-bold text-primary"><?= peso($netAmountDue) ?></span>
        </div>
        <p class="text-xs text-gray-500 mb-4">Once a payment is submitted, the plan can no longer be changed.</p>
        <button type="submit" class="w-full bg-forest hover:bg-forest-hover text-white font-medium py-2.5 rounded-lg transition-colors">Confirm payment plan</button>
      </form>
    <?php endforeach; ?>
  </div>
</div>
<?php endif; ?>

<div id="paymentModal" class="fixed inset-0 bg-black/40 hidden items-center justify-center p-4 z-50 overflow-y-auto">
  <div class="bg-white rounded-xl w-full max-w-sm p-6 my-8">
    <div class="flex items-start justify-between mb-4">
      <h3 class="text-lg font-bold text-gray-900" id="modalTitle">Choose Payment Method</h3>
      <button type="button" onclick="closePaymentModal()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">×</button>
    </div>

    <div id="methodChoiceStep">
      <div class="space-y-2 mb-3">
        <button type="button" onclick="selectMethod('bank_transfer')" class="w-full text-left border border-gray-300 hover:border-primary hover:bg-blue-50 rounded-lg px-4 py-3 transition-colors">
          <span class="block text-sm font-medium text-gray-900">Bank Transfer (BDO)</span>
          <span class="block text-xs text-gray-500">Scan the QR code in your banking app</span>
        </button>
        <button type="button" onclick="selectMethod('gcash')" class="w-full text-left border border-gray-300 hover:border-primary hover:bg-blue-50 rounded-lg px-4 py-3 transition-colors">
          <span class="block text-sm font-medium text-gray-900">GCash</span>
          <span class="block text-xs text-gray-500">Scan the QR code in the GCash app</span>
        </button>
        <form method="POST" action="pay_online.php">
          <input type="hidden" name="installmentKey" id="hitpayKeyInput" value="">
          <button type="submit" class="w-full text-left border border-gray-300 hover:border-primary hover:bg-blue-50 rounded-lg px-4 py-3 transition-colors">
            <span class="block text-sm font-medium text-gray-900">Online checkout (HitPay)</span>
            <span class="block text-xs text-gray-500">GCash, Maya and more. You will return to this page afterwards.</span>
          </button>
        </form>
      </div>
      <p class="text-xs text-gray-400">After paying, come back here and upload your proof of payment with the reference number.</p>
    </div>

    <form method="POST" enctype="multipart/form-data" id="paymentUploadForm" class="hidden" onsubmit="return validateBeforeSubmit()">
      <input type="hidden" name="paymentMethod" id="paymentMethodInput" value="">
      <input type="hidden" name="installmentKey" id="installmentKeyInput" value="">
      <input type="hidden" name="hitpayRequestId" id="hitpayRequestInput" value="">

      <button type="button" onclick="backToMethodChoice()" class="text-xs text-gray-500 hover:text-gray-700 mb-3 inline-flex items-center gap-1">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-3 h-3"><path d="m15 18-6-6 6-6" stroke-linecap="round" stroke-linejoin="round"></path></svg>
        Back
      </button>

      <div id="qrBlock" class="text-center mb-4">
        <img id="qrImage" src="" alt="Payment QR code" class="w-40 h-40 mx-auto border border-gray-200 rounded-lg object-contain">
        <p id="qrCaption" class="text-xs text-gray-500 mt-2"></p>
      </div>

      <p id="hitpayNote" class="hidden text-xs text-status-green-text bg-status-green-bg rounded-lg px-3 py-2 mb-3">Your online payment was confirmed by HitPay. Upload a screenshot of the receipt and check the reference number below.</p>
      <div class="mb-3">
        <label class="block text-sm font-medium text-gray-700 mb-1">Reference Number <span class="text-red-500">*</span> <span class="text-gray-400 font-normal">(copy it from the app or site you paid with)</span></label>
        <input type="text" id="referenceInput" name="referenceNumber" required placeholder="e.g. 000123456789" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary">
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
  function el(id) { return document.getElementById(id); }
  function showModal(id) { el(id).classList.remove('hidden'); el(id).classList.add('flex'); }
  function hideModal(id) { el(id).classList.add('hidden'); el(id).classList.remove('flex'); }

  // ----- Step 1-2: choose and confirm a payment plan -----
  function openPlanModal() { backToPlans(); showModal('planModal'); }
  function closePlanModal() { hideModal('planModal'); }
  function showPlan(type) {
    el('planPick').classList.add('hidden');
    document.querySelectorAll('.plan-confirm').forEach(function (f) { f.classList.add('hidden'); });
    el('planConfirm-' + type).classList.remove('hidden');
  }
  function backToPlans() {
    el('planPick').classList.remove('hidden');
    document.querySelectorAll('.plan-confirm').forEach(function (f) { f.classList.add('hidden'); });
  }

  // ----- Step 3-5: payment method, then proof + reference number -----
  function openPaymentModal(installmentKey) {
    el('installmentKeyInput').value = installmentKey;
    el('hitpayKeyInput').value = installmentKey;
    el('hitpayRequestInput').value = '';
    el('referenceInput').value = '';
    showModal('paymentModal');
    backToMethodChoice();
  }
  function openHitpayProof(installmentKey, requestId, ref) {
    el('installmentKeyInput').value = installmentKey;
    el('paymentMethodInput').value = 'hitpay';
    el('hitpayRequestInput').value = requestId;
    el('referenceInput').value = ref || '';
    el('modalTitle').textContent = 'Upload Proof of Payment';
    el('methodChoiceStep').classList.add('hidden');
    el('paymentUploadForm').classList.remove('hidden');
    el('qrBlock').classList.add('hidden');
    el('hitpayNote').classList.remove('hidden');
    showModal('paymentModal');
  }
  function closePaymentModal() { hideModal('paymentModal'); }
  function selectMethod(method) {
    el('paymentMethodInput').value = method;
    el('qrImage').src = qrPaths[method].src;
    el('qrCaption').textContent = qrPaths[method].caption;
    el('qrBlock').classList.remove('hidden');
    el('hitpayNote').classList.add('hidden');
    el('modalTitle').textContent = method === 'gcash' ? 'Pay with GCash' : 'Pay with Bank Transfer';
    el('methodChoiceStep').classList.add('hidden');
    el('paymentUploadForm').classList.remove('hidden');
  }
  function backToMethodChoice() {
    el('modalTitle').textContent = 'Choose Payment Method';
    el('methodChoiceStep').classList.remove('hidden');
    el('paymentUploadForm').classList.add('hidden');
    el('paymentMethodInput').value = '';
    el('hitpayRequestInput').value = '';
    el('qrBlock').classList.remove('hidden');
    el('hitpayNote').classList.add('hidden');
  }
  function validateBeforeSubmit() { return el('paymentMethodInput').value !== ''; }

    <?php if ($hpPending && (int) ($_GET['try'] ?? 0) < 15): ?>
  setTimeout(function () {
    var u = new URL(location.href);
    u.searchParams.set('try', (+u.searchParams.get('try') || 0) + 1);
    location.replace(u);
  }, 4000);
  <?php endif; ?>
<?php if ($autoOpen): ?>
  document.addEventListener('DOMContentLoaded', function () {
    openHitpayProof(<?= json_encode($autoOpen['key']) ?>, <?= json_encode($autoOpen['req']) ?>, <?= json_encode($autoOpen['ref']) ?>);
  });
  <?php endif; ?>
</script>

<?php
$pageContent = ob_get_clean();

render_shell([
    'pageContent' => $pageContent,
    'pageTitle' => 'Payments — RedeemerHub',
    'userName' => $loggedInUserName,
    'userRole' => $loggedInUserRole,
    'activeChildName' => $student ? $student['student_first_name'] . ' ' . $student['student_last_name'] : null,
    'signOutHref' => '../logout.php',
]);
?>