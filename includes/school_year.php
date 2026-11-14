<?php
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
?>
