<?php
// includes/school.php - school years, curriculum, fees

// ===== School years =====


function get_current_school_year(PDO $pdo): array {
    $stmt = $pdo->query("SELECT * FROM school_years WHERE sy_is_current = 1 ORDER BY sy_id DESC LIMIT 1");
    $sy = $stmt->fetch();
    if ($sy) {
        return $sy;
    }

    // FALLBACK: LATEST YEAR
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

// ENROLLMENT OPEN CHECK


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

// CLOSED MESSAGE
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




const CLASS_SCHEDULE_PLACEHOLDER = 'TBA';

// GRADE LEVEL ROWS
function get_grade_level_rows(): array {
    static $rows = null;
    if ($rows === null) {
        global $pdo;
        $rows = $pdo->query('SELECT gl_name, gl_group, gl_has_strand FROM grade_levels ORDER BY gl_sort')->fetchAll();
    }
    return $rows;
}

// GRADE LEVEL NAMES
function get_grade_level_names(): array {
    return array_column(get_grade_level_rows(), 'gl_name');
}

// GRADE LEVELS BY GROUP
function get_grade_level_groups(): array {
    $groups = [];
    foreach (get_grade_level_rows() as $r) $groups[$r['gl_group']][] = $r['gl_name'];
    return $groups;
}

// SHS GRADES
function get_strand_grade_names(): array {
    return array_column(array_filter(get_grade_level_rows(), fn($r) => (int) $r['gl_has_strand'] === 1), 'gl_name');
}

function grade_has_strand(string $grade): bool {
    return in_array($grade, get_strand_grade_names(), true);
}

// STRAND NAMES
function get_strand_names(bool $activeOnly = true): array {
    global $pdo;
    $sql = 'SELECT strand_name FROM strands' . ($activeOnly ? ' WHERE strand_is_active = 1' : '') . ' ORDER BY strand_name';
    return $pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN);
}

// NORMALIZE STRAND
function normalize_strand(string $grade, ?string $strand): string {
    if (!grade_has_strand($grade)) return '';
    return ($strand !== null && in_array($strand, get_strand_names(false), true)) ? $strand : '';
}

// CURRICULUM SUBJECTS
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




const FIRST_INSTALLMENT_KEY = 'installment_1';

function peso_fmt($amount): string {
    return '₱' . number_format((float) $amount, 2, '.', ',');
}

// TUITION FEES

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

// BUILD INSTALLMENTS

// Payment plans a parent can pick. Edit counts/labels here.
const PAYMENT_PLANS = [
    'full'      => ['label' => 'Full Matriculation Payment', 'count' => 1,  'summary' => 'Pay the whole amount once, upon enrollment.'],
    'semestral' => ['label' => 'Semestral (3 payments)',     'count' => 3,  'summary' => 'Split into 3 payments, one per term.'],
    'monthly'   => ['label' => 'Monthly (10 payments)',      'count' => 10, 'summary' => 'Split into 10 equal monthly payments.'],
];

// Installment rows for a plan type. First row is always the downpayment ("Upon enrollment").
function plan_rows(string $planType, string $syStart): array {
    $count = PAYMENT_PLANS[$planType]['count'];
    $step  = $planType === 'semestral' ? 4 : 1; // months between payments
    $pct   = round(100 / $count, 2);
    $rows  = [];
    for ($i = 1; $i <= $count; $i++) {
        if ($planType === 'full')           $label = 'Full Payment';
        elseif ($planType === 'semestral')  $label = ['1st', '2nd', '3rd'][$i - 1] . ' Term';
        else                                $label = 'Month ' . $i;
        if ($i === 1 && $planType !== 'full') $label .= ' (Downpayment)';
        $due = $i === 1 ? null : date('Y-m-d', strtotime($syStart . ' +' . (($i - 1) * $step) . ' months'));
        $rows[] = ['pi_order' => $i, 'pi_label' => $label, 'pi_due_date' => $due, 'pi_percent' => $pct];
    }
    return $rows;
}

// $planType null = use the Treasury-defined plan in payment_installments (old behaviour).
function build_installments(PDO $pdo, int $syId, float $total, ?string $planType = null): array {
    if ($planType !== null && isset(PAYMENT_PLANS[$planType])) {
        $sy = $pdo->prepare('SELECT sy_start_date FROM school_years WHERE sy_id = ?');
        $sy->execute([$syId]);
        $rows = plan_rows($planType, (string) ($sy->fetchColumn() ?: date('Y-06-01')));
    } else {
        $stmt = $pdo->prepare('SELECT * FROM payment_installments WHERE pi_sy_id = ? ORDER BY pi_order');
        $stmt->execute([$syId]);
        $rows = $stmt->fetchAll();
    }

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

// TRACKER: enrolled = every step done (including Confirmation)
function enrollment_display_step($step, $enrollment): int {
    return ($enrollment && ($enrollment['enrollment_standing'] ?? '') === 'enrolled') ? 5 : (int) $step;
}

// MARK ENROLLED

function mark_enrolled(PDO $pdo, int $enrollmentId): void {
    $pdo->prepare("UPDATE enrollments SET enrollment_standing = 'enrolled' WHERE enrollment_id = ? AND enrollment_standing = 'pending'")
        ->execute([$enrollmentId]);
}
