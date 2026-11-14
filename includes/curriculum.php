<?php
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
