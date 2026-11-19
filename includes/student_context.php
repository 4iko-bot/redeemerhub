<?php
// includes/student_context.php — child + parent account linking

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

// Confirms $studentId actually belongs to $userId 
function user_owns_student(PDO $pdo, int $userId, int $studentId): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM user_students WHERE us_user_id = ? AND us_student_id = ? LIMIT 1');
    $stmt->execute([$userId, $studentId]);
    return (bool) $stmt->fetch();
}

// Sets the session's active_student_id, otherwise the session is left untouched and false is returned.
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

// Links a newly-created student to the account that just created them, and makes that student the active one.
function link_student_to_user(PDO $pdo, int $userId, int $studentId, string $relationship = 'guardian'): void {
    $stmt = $pdo->prepare(
        'INSERT INTO user_students (us_user_id, us_student_id, us_relationship) VALUES (?, ?, ?)'
    );
    $stmt->execute([$userId, $studentId, $relationship]);
    $_SESSION['active_student_id'] = $studentId;
}

// Looks up an EXISTING student record by LRN alone for user management page to link parent to student
function find_student_by_lrn(PDO $pdo, string $lrn): ?array {
    $stmt = $pdo->prepare(
        'SELECT student_id, student_first_name, student_last_name, student_lrn FROM students WHERE student_lrn = ? LIMIT 1'
    );
    $stmt->execute([trim($lrn)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// Removes a link between an account and a student
function unlink_student_from_user(PDO $pdo, int $userId, int $studentId): void {
    $stmt = $pdo->prepare('DELETE FROM user_students WHERE us_user_id = ? AND us_student_id = ?');
    $stmt->execute([$userId, $studentId]);
}

// Resolves which student the session should be operating on right now,
function resolve_active_student(PDO $pdo, int $userId): ?int {
    $active = get_active_student_id();
    if ($active !== null && user_owns_student($pdo, $userId, $active)) {
        return $active;
    }

    $linked = get_linked_students($pdo, $userId);
    if (count($linked) === 1) {
        $_SESSION['active_student_id'] = (int) $linked[0]['student_id'];
        return $_SESSION['active_student_id'];
    }

    return null;
}

// Where to send an account that has no active child selected.
// Parent with no children yet -> straight into the enrollment form.
// Parent with several children  -> the child picker.
function no_active_student_url(PDO $pdo, int $userId, string $prefix = ''): string {
    if (empty(get_linked_students($pdo, $userId))) {
        return $prefix . 'enrollment.php?new=1';
    }
    return $prefix . 'select_student.php';
}

function require_active_student(PDO $pdo, int $userId, string $userRole): int {
    $studentId = resolve_active_student($pdo, $userId);
    if ($studentId !== null) {
        return $studentId;
    }

    header('Location: ' . no_active_student_url($pdo, $userId));
    exit;
}

// Soft version of require_active_student(): pages like Payments / Payment Log / Scholarship
// stay viewable BEFORE the registration form is done (the page shows a "finish registration
// first" notice). Only sends the parent to the child picker when they have several children
// and none is selected. Returns [studentId|null, studentRow|null].
function load_active_student_soft(PDO $pdo, int $userId): array {
    $studentId = resolve_active_student($pdo, $userId);
    if ($studentId === null && !empty(get_linked_students($pdo, $userId))) {
        header('Location: select_student.php');
        exit;
    }
    $student = null;
    if ($studentId !== null) {
        $stmt = $pdo->prepare('SELECT * FROM students WHERE student_id = ?');
        $stmt->execute([$studentId]);
        $student = $stmt->fetch() ?: null;
        if (!$student) {
            clear_active_student();
            $studentId = null;
        }
    }
    return [$studentId, $student];
}
?>
