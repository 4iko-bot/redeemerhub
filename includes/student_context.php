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
// a brand-new `students` row, and by the ICT Head's User Management page
// when linking an account to an existing student record.
function link_student_to_user(PDO $pdo, int $userId, int $studentId, string $relationship = 'guardian'): void {
    $stmt = $pdo->prepare(
        'INSERT INTO user_students (us_user_id, us_student_id, us_relationship) VALUES (?, ?, ?)'
    );
    $stmt->execute([$userId, $studentId, $relationship]);
    $_SESSION['active_student_id'] = $studentId;
}

// Looks up an EXISTING student record by LRN alone — used on the ICT Head's
// User Management page when linking a parent/student account to an existing
// student record. Staff verify identity in person, so LRN alone is enough
// (unlike a self-serve parent flow, which would need more to confirm a
// match).
function find_student_by_lrn(PDO $pdo, string $lrn): ?array {
    $stmt = $pdo->prepare(
        'SELECT student_id, student_first_name, student_last_name, student_lrn FROM students WHERE student_lrn = ? LIMIT 1'
    );
    $stmt->execute([trim($lrn)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// Removes a link between an account and a student — e.g. an ICT Head
// correcting a mistaken link. Safe to call even if no such link exists.
function unlink_student_from_user(PDO $pdo, int $userId, int $studentId): void {
    $stmt = $pdo->prepare('DELETE FROM user_students WHERE us_user_id = ? AND us_student_id = ?');
    $stmt->execute([$userId, $studentId]);
}

// Resolves which student the session should be operating on right now,
// self-healing where it safely can:
// - an already-set, still-owned active_student_id is trusted as-is
// - exactly one linked student (the common case for a 'student' account,
//   which only ever represents the one person signed in) is auto-selected
// Returns null when there's genuine ambiguity (0 or 2+ candidates) that only
// the user can resolve — see require_active_student().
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

// Every student/parent page that needs an active child calls this right
// after auth_check — it resolves one and returns it, or redirects and exits.
// Where it sends an unresolved user depends on role: a 'student' account
// only ever represents itself, so with zero children linked it goes
// straight into its own registration form rather than a "pick a child"
// screen that doesn't apply to it. A 'parent' (or a 'student' account with
// an unexpected 2+ children) goes to the child picker.
function require_active_student(PDO $pdo, int $userId, string $userRole): int {
    $studentId = resolve_active_student($pdo, $userId);
    if ($studentId !== null) {
        return $studentId;
    }

    if (strtolower($userRole) === 'student') {
        header('Location: enrollment.php?new=1');
    } else {
        header('Location: select_student.php');
    }
    exit;
}
?>