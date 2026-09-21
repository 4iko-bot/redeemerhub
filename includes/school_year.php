<?php
// includes/school_year.php — resolves the current school year row, creating
// one automatically on a fresh install so the app never blocks on missing
// setup data.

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

    // Nothing on file at all — bootstrap one from today's date. School years
    // here run roughly June–May, so before July we're still in the year that
    // started the previous calendar year.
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
?>
