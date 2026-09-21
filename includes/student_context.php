<?php
// includes/student_context.php — resolves the "active child" for a logged-in
// parent/student user. A user can be linked to more than one student via
// user_students, so every student-facing page needs to know which child
// it's currently looking at, not just which account is logged in.

function get_linked_students(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare(
        'SELECT s.student_id, s.student_first_name, s.student_last_name, s.student_lrn, us.us_relationship
         FROM user_students us
         JOIN students s ON s.student_id = us.us_student_id
         WHERE us.us_user_id = ?
         ORDER BY s.student_last_name, s.student_first_name'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

// Confirms $studentId actually belongs to $userId — call this before trusting
// any student_id that came from a query string, form field, or session.
function user_owns_student(PDO $pdo, int $userId, int $studentId): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM user_students WHERE us_user_id = ? AND us_student_id = ? LIMIT 1');
    $stmt->execute([$userId, $studentId]);
    return (bool) $stmt->fetch();
}

// Sets the session's active_student_id, but only if this user actually owns
// that student — otherwise the session is left untouched and false is returned.
function set_active_student(PDO $pdo, int $userId, int $studentId): bool {
    if (!user_owns_student($pdo, $userId, $studentId)) {
        return false;
    }
    $_SESSION['active_student_id'] = $studentId;
    return true;
}

function get_active_student_id(): ?int {
    return isset($_SESSION['active_student_id']) ? (int) $_SESSION['active_student_id'] : null;
}

function clear_active_student(): void {
    unset($_SESSION['active_student_id']);
}

// Links a newly-created student to the account that just created them, and
// makes that student the active one. Used right after enrollment.php inserts
// a brand-new `students` row.
function link_student_to_user(PDO $pdo, int $userId, int $studentId, string $relationship = 'guardian'): void {
    $stmt = $pdo->prepare(
        'INSERT INTO user_students (us_user_id, us_student_id, us_relationship) VALUES (?, ?, ?)'
    );
    $stmt->execute([$userId, $studentId, $relationship]);
    $_SESSION['active_student_id'] = $studentId;
}
?>
