<?php
// includes/school.php — school setup data: school years, grade levels / strands / curriculum, and fees.

// ===== School years =====
// includes/school_year.php

function get_current_school_year(PDO $pdo): array {
    $stmt = $pdo->query("SELECT * FROM school_years WHERE sy_is_current = 1 ORDER BY sy_id DESC LIMIT 1");
    $sy = $stmt->fetch();
    if ($sy) {
        return $sy;
    }

    // No row flagged current — fall back to the most recently-started one.
    $stmt = $pdo->query('SELECT * FROM school_years ORDER BY sy_start_date DESC LIMIT 1');
    $sy = $stmt->fetch();
    if ($sy) {
        return $sy;
    }

    $year = (int) date('Y');
    $month = (int) date('n');
    $startYear = $month >= 7 ? $year : $year - 1;
    $label = $startYear . '-' . ($startYear + 1);
    $startDate = $startYear . '-06-01';
    $endDate = ($startYear + 1) . '-05-31';

    $insert = $pdo->prepare(
        'INSERT INTO school_years (sy_label, sy_start_date, sy_end_date, sy_is_current) VALUES (?, ?, ?, 1)'
    );
    $insert->execute([$label, $startDate, $endDate]);

    return [
        'sy_id' => (int) $pdo->lastInsertId(),
        'sy_label' => $label,
        'sy_start_date' => $startDate,
        'sy_end_date' => $endDate,
        'sy_is_current' => 1,
    ];
}

// Is enrollment currently open for this school year row?
// Open = the manual switch is ON and today falls inside the optional date window.
// (Rows from before migration 001 have no switch column and are treated as open.)
function is_enrollment_open(array $sy): bool {
    if (!array_key_exists('sy_enrollment_status', $sy)) {
        return true;
    }
    if ($sy['sy_enrollment_status'] !== 'open') {
        return false;
    }
    $today = date('Y-m-d');
    if (!empty($sy['sy_enrollment_start']) && $today < $sy['sy_enrollment_start']) {
        return false;
    }
    if (!empty($sy['sy_enrollment_end']) && $today > $sy['sy_enrollment_end']) {
        return false;
    }
    return true;
}

// One-line reason shown to parents when enrollment is closed.
function enrollment_closed_message(array $sy): string {
    if (($sy['sy_enrollment_status'] ?? 'closed') === 'open') {
        if (!empty($sy['sy_enrollment_start']) && date('Y-m-d') < $sy['sy_enrollment_start']) {
            return 'Enrollment for S.Y. ' . $sy['sy_label'] . ' opens on ' . date('F j, Y', strtotime($sy['sy_enrollment_start'])) . '.';
        }
        return 'The enrollment period for S.Y. ' . $sy['sy_label'] . ' ended on ' . date('F j, Y', strtotime($sy['sy_enrollment_end'])) . '.';
    }
    return 'Enrollment for S.Y. ' . $sy['sy_label'] . ' is currently closed.';
}

// ===== Grade levels, strands, curriculum =====
// includes/curriculum.php — grade levels, strands, curriculum and sections helpers.
// Grade levels and strands live in the `grade_levels` and `strands` tables (not hardcoded).
// Class schedules are NOT part of the system: students get subjects + a section, schedule shows "TBA".

const CLASS_SCHEDULE_PLACEHOLDER = 'TBA';

// All grade levels in school order: [['gl_name'=>..., 'gl_group'=>..., 'gl_has_strand'=>...], ...]
function get_grade_level_rows(): array {
    static $rows = null;
    if ($rows === null) {
        global $pdo;
        $rows = $pdo->query('SELECT gl_name, gl_group, gl_has_strand FROM grade_levels ORDER BY gl_sort')->fetchAll();
    }
    return $rows;
}

// Just the names, in school order.
function get_grade_level_names(): array {
    return array_column(get_grade_level_rows(), 'gl_name');
}

// Grade level names grouped by band: ['Kindergarten' => [...], 'Elementary' => [...], ...]
function get_grade_level_groups(): array {
    $groups = [];
    foreach (get_grade_level_rows() as $r) $groups[$r['gl_group']][] = $r['gl_name'];
    return $groups;
}

// Grades that have strands (Senior High).
function get_strand_grade_names(): array {
    return array_column(array_filter(get_grade_level_rows(), fn($r) => (int) $r['gl_has_strand'] === 1), 'gl_name');
}

function grade_has_strand(string $grade): bool {
    return in_array($grade, get_strand_grade_names(), true);
}

// Strand names. $activeOnly = true for pickers on forms; false to manage them.
function get_strand_names(bool $activeOnly = true): array {
    global $pdo;
    $sql = 'SELECT strand_name FROM strands' . ($activeOnly ? ' WHERE strand_is_active = 1' : '') . ' ORDER BY strand_name';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

// Normalises a strand for a grade: '' for grades without strands or unknown strands.
function normalize_strand(string $grade, ?string $strand): string {
    if (!grade_has_strand($grade)) return '';
    return ($strand !== null && in_array($strand, get_strand_names(false), true)) ? $strand : '';
}

// Active subjects in the curriculum of one grade level (and strand, for SHS), alphabetical.
function get_curriculum_subjects(PDO $pdo, string $grade, ?string $strand): array {
    $stmt = $pdo->prepare(
        'SELECT s.subject_id, s.subject_name
         FROM curriculum c
         JOIN subjects s ON s.subject_id = c.cur_subject_id
         WHERE c.cur_grade_level = ? AND c.cur_strand = ? AND s.subject_is_active = 1
         ORDER BY s.subject_name'
    );
    $stmt->execute([$grade, normalize_strand($grade, $strand)]);
    return $stmt->fetchAll();
}

// ===== Fees and payment plan =====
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
