<?php
// includes/cor.php — Certificate of Registration (printable, standalone page).
// Used by student/certificate.php (parent/student) and staff/certificate.php (staff).
// Only issued for officially enrolled students (enrollment_standing = 'enrolled').

require_once __DIR__ . '/fees.php';

const COR_SCHOOL_NAME = 'HRSK'; // change to the school's full name

// Loads everything the certificate shows; returns null if the enrollment doesn't exist.
function load_cor_data(PDO $pdo, int $enrollmentId): ?array {
    $stmt = $pdo->prepare(
        'SELECT e.*, s.student_first_name, s.student_middle_name, s.student_last_name, s.student_extension_name,
                s.student_lrn, s.student_number, s.student_sex, s.student_birth_date, s.student_address,
                sy.sy_label, sy.sy_start_date,
                sec.section_name
         FROM enrollments e
         JOIN students s ON s.student_id = e.enrollment_student_id
         JOIN school_years sy ON sy.sy_id = e.enrollment_sy_id
         LEFT JOIN sections sec ON sec.section_id = e.enrollment_section_id
         WHERE e.enrollment_id = ?'
    );
    $stmt->execute([$enrollmentId]);
    $e = $stmt->fetch();
    if (!$e) return null;

    $fees = get_tuition_fees($pdo, (int) $e['enrollment_sy_id'], $e['enrollment_grade_level']);
    $gross = array_sum(array_column($fees, 'fee_amount'));
    $plan = build_installments($pdo, (int) $e['enrollment_sy_id'], (float) $gross);

    $payStmt = $pdo->prepare("SELECT * FROM payments WHERE paym_enrollment_id = ? AND paym_status = 'verified' ORDER BY paym_reviewed_at");
    $payStmt->execute([$enrollmentId]);
    $verified = [];
    foreach ($payStmt->fetchAll() as $p) $verified[$p['paym_fee_type']] = $p;

    $paid = 0.0;
    foreach ($plan as &$inst) {
        $inst['paid'] = isset($verified[$inst['key']]);
        $inst['paid_on'] = $inst['paid'] ? $verified[$inst['key']]['paym_reviewed_at'] : null;
        if ($inst['paid']) $paid += (float) $verified[$inst['key']]['paym_amount'];
    }
    unset($inst);

    $first = $verified[FIRST_INSTALLMENT_KEY] ?? $verified['downpayment'] ?? $verified['tuition'] ?? null;

    return [
        'e' => $e, 'fees' => $fees, 'gross' => $gross, 'plan' => $plan,
        'paid' => $paid, 'balance' => max(0, $gross - $paid),
        'enrolled_on' => $first ? $first['paym_reviewed_at'] : null,
        'cor_no' => 'COR-' . date('Y', strtotime($e['sy_start_date'])) . '-' . str_pad((string) $e['enrollment_id'], 5, '0', STR_PAD_LEFT),
    ];
}

function render_cor_page(array $d, string $backHref): void {
    $e = $d['e'];
    $name = trim($e['student_last_name'] . ', ' . $e['student_first_name'] . ' ' . ($e['student_middle_name'] ?? '') . ' ' . ($e['student_extension_name'] ?? ''));
    $h = fn($v) => htmlspecialchars((string) $v);
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
  <title>Certificate of Registration — <?= $h($d['cor_no']) ?></title>
  <?php require __DIR__ . '/css_assets.php'; ?>
  <style>
    @media print {
      body { background: #fff !important; }
      .no-print { display: none !important; }
      .cor-sheet { border: none !important; box-shadow: none !important; margin: 0 !important; max-width: none !important; }
      @page { margin: 14mm; }
    }
  </style>
</head>
<body class="min-h-screen bg-page text-slate-800">
  <div class="no-print max-w-3xl mx-auto px-4 pt-6 flex items-center justify-between gap-3">
    <a href="<?= $h($backHref) ?>" class="text-sm font-medium text-primary hover:underline">← Back</a>
    <button type="button" onclick="window.print()" class="bg-primary hover:bg-primary-hover text-white font-medium text-sm px-4 py-2 rounded-lg transition-colors">Print / Save as PDF</button>
  </div>

  <div class="cor-sheet max-w-3xl mx-auto my-6 bg-white border border-gray-200 rounded-xl p-8 md:p-10">
    <div class="text-center border-b border-gray-300 pb-5 mb-6">
      <p class="text-xl font-bold text-gray-900 tracking-wide"><?= $h(COR_SCHOOL_NAME) ?></p>
      <h1 class="text-2xl font-bold text-primary mt-1">CERTIFICATE OF REGISTRATION</h1>
      <p class="text-sm text-gray-600 mt-1">School Year <?= $h($e['sy_label']) ?></p>
    </div>

    <div class="grid grid-cols-2 gap-x-8 gap-y-2 text-sm mb-6">
      <div><span class="text-gray-500">COR No.:</span> <span class="font-semibold"><?= $h($d['cor_no']) ?></span></div>
      <div><span class="text-gray-500">Date enrolled:</span> <span class="font-semibold"><?= $d['enrolled_on'] ? $h(date('F j, Y', strtotime($d['enrolled_on']))) : '—' ?></span></div>
      <div class="col-span-2"><span class="text-gray-500">Student:</span> <span class="font-semibold"><?= $h($name) ?></span></div>
      <div><span class="text-gray-500">LRN:</span> <span class="font-semibold"><?= $h($e['student_lrn']) ?></span></div>
      <div><span class="text-gray-500">Student No.:</span> <span class="font-semibold"><?= $e['student_number'] ? $h($e['student_number']) : 'To be assigned' ?></span></div>
      <div><span class="text-gray-500">Grade level:</span> <span class="font-semibold"><?= $h($e['enrollment_grade_level']) ?></span></div>
      <div><span class="text-gray-500">Strand:</span> <span class="font-semibold"><?= $e['enrollment_strand'] ? $h($e['enrollment_strand']) : '—' ?></span></div>
      <div><span class="text-gray-500">Section:</span> <span class="font-semibold"><?= $e['section_name'] ? $h($e['section_name']) : 'To be assigned' ?></span></div>
      <div><span class="text-gray-500">Sex:</span> <span class="font-semibold"><?= $h(ucfirst($e['student_sex'])) ?></span></div>
    </div>

    <h2 class="text-sm font-bold text-gray-900 tracking-wide mb-2">ASSESSMENT OF FEES</h2>
    <table class="w-full text-sm mb-6">
      <tbody class="divide-y divide-gray-100">
        <?php foreach ($d['fees'] as $f): ?>
          <tr><td class="py-1.5 text-gray-700"><?= $h($f['fee_label']) ?></td><td class="py-1.5 text-right font-medium"><?= $h(peso_fmt($f['fee_amount'])) ?></td></tr>
        <?php endforeach; ?>
        <tr class="border-t-2 border-gray-300"><td class="py-2 font-bold">Total assessment</td><td class="py-2 text-right font-bold"><?= $h(peso_fmt($d['gross'])) ?></td></tr>
      </tbody>
    </table>

    <h2 class="text-sm font-bold text-gray-900 tracking-wide mb-2">PAYMENT SCHEDULE</h2>
    <table class="w-full text-sm mb-2">
      <thead>
        <tr class="text-left text-xs text-gray-500 border-b border-gray-300">
          <th class="py-1.5">Installment</th><th class="py-1.5">Due</th><th class="py-1.5 text-right">Amount</th><th class="py-1.5 text-right">Status</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-100">
        <?php foreach ($d['plan'] as $i): ?>
          <tr>
            <td class="py-1.5"><?= $h($i['label']) ?></td>
            <td class="py-1.5 text-gray-600"><?= $h($i['date']) ?></td>
            <td class="py-1.5 text-right"><?= $h(peso_fmt($i['amount'])) ?></td>
            <td class="py-1.5 text-right font-medium <?= $i['paid'] ? 'text-status-green-text' : 'text-gray-500' ?>">
              <?= $i['paid'] ? 'PAID' . ($i['paid_on'] ? ' · ' . $h(date('M j, Y', strtotime($i['paid_on']))) : '') : 'UNPAID' ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <div class="flex justify-end gap-8 text-sm mb-10">
      <p><span class="text-gray-500">Total paid:</span> <span class="font-semibold"><?= $h(peso_fmt($d['paid'])) ?></span></p>
      <p><span class="text-gray-500">Balance:</span> <span class="font-bold"><?= $h(peso_fmt($d['balance'])) ?></span></p>
    </div>

    <div class="grid grid-cols-2 gap-10 text-center text-xs text-gray-600 mt-12">
      <div><div class="border-t border-gray-400 pt-1.5">Registrar</div></div>
      <div><div class="border-t border-gray-400 pt-1.5">Parent / Guardian</div></div>
    </div>
    <p class="text-[11px] text-gray-400 text-center mt-8">Computer-generated from RedeemerHub on <?= $h(date('F j, Y')) ?>. Valid for S.Y. <?= $h($e['sy_label']) ?> once signed by the Registrar.</p>
  </div>
</body>
</html>
<?php
}
