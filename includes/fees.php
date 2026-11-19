<?php
// includes/fees.php — tuition assessment + payment plan, driven by the Fee Schedule
// (staff/fee_schedule.php). Parents' Payments page and the Certificate of Registration
// both read from here so the numbers always agree.

const FIRST_INSTALLMENT_KEY = 'installment_1'; // verifying this payment confirms enrollment

function peso_fmt($amount): string {
    return '₱' . number_format((float) $amount, 2, '.', ',');
}

// Active tuition lines for a school year that apply to a grade level
// (a fee with no grade level applies to every grade).
function get_tuition_fees(PDO $pdo, int $syId, ?string $gradeLevel): array {
    if ($gradeLevel === null || $gradeLevel === '') return [];
    $stmt = $pdo->prepare(
        "SELECT fee_id, fee_label, fee_amount, fee_grade_level
         FROM fee_schedule
         WHERE fee_sy_id = ? AND fee_is_active = 1 AND fee_category = 'tuition'
           AND (fee_grade_level IS NULL OR fee_grade_level = '' OR fee_grade_level = ?)
         ORDER BY fee_id"
    );
    $stmt->execute([$syId, $gradeLevel]);
    return $stmt->fetchAll();
}

// Splits $total across the school year's installments by percentage.
// The last installment absorbs any rounding difference so the plan always adds up exactly.
function build_installments(PDO $pdo, int $syId, float $total): array {
    $stmt = $pdo->prepare('SELECT * FROM payment_installments WHERE pi_sy_id = ? ORDER BY pi_order');
    $stmt->execute([$syId]);
    $rows = $stmt->fetchAll();

    $plan = [];
    $allocated = 0.0;
    $count = count($rows);
    foreach ($rows as $i => $r) {
        $amount = ($i === $count - 1)
            ? round($total - $allocated, 2)
            : round($total * ((float) $r['pi_percent']) / 100, 2);
        $allocated += $amount;
        $plan[] = [
            'key'    => 'installment_' . (int) $r['pi_order'],
            'order'  => (int) $r['pi_order'],
            'label'  => $r['pi_label'],
            'due'    => $r['pi_due_date'],
            'date'   => $r['pi_due_date'] ? date('M j, Y', strtotime($r['pi_due_date'])) : 'Upon enrollment',
            'amount' => $amount,
        ];
    }
    return $plan;
}

// Marks an enrollment as officially enrolled. Called when Treasury verifies (or records) the first installment.
// Admissions already approved the application before payment, so the verified payment completes enrollment.
function mark_enrolled(PDO $pdo, int $enrollmentId): void {
    $pdo->prepare("UPDATE enrollments SET enrollment_standing = 'enrolled' WHERE enrollment_id = ? AND enrollment_standing = 'pending'")
        ->execute([$enrollmentId]);
}
