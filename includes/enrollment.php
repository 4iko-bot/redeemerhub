<?php
// includes/enrollment.php - linking, tracker, review reasons

function get_linked_students(PDO $pdo, int $userId): array {
    $stmt = $pdo->prepare(
        'SELECT s.student_id, s.student_first_name, s.student_last_name, s.student_lrn, sl.sl_relationship
         FROM student_links sl
         JOIN students s ON s.student_id = sl.sl_student_id
         WHERE sl.sl_user_id = ?
         ORDER BY s.student_last_name, s.student_first_name'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

// OWNERSHIP CHECK
function user_owns_student(PDO $pdo, int $userId, int $studentId): bool {
    $stmt = $pdo->prepare('SELECT 1 FROM student_links WHERE sl_user_id = ? AND sl_student_id = ? LIMIT 1');
    $stmt->execute([$userId, $studentId]);
    return (bool) $stmt->fetch();
}

// SET ACTIVE STUDENT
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

// LINK NEW STUDENT
function link_student_to_user(PDO $pdo, int $userId, int $studentId, string $relationship = 'guardian'): void {
    $stmt = $pdo->prepare(
        'INSERT INTO student_links (sl_user_id, sl_student_id, sl_relationship) VALUES (?, ?, ?)'
    );
    $stmt->execute([$userId, $studentId, $relationship]);
    $_SESSION['active_student_id'] = $studentId;
}

// FIND STUDENT BY LRN
function find_student_by_lrn(PDO $pdo, string $lrn): ?array {
    $stmt = $pdo->prepare(
        'SELECT student_id, student_first_name, student_last_name, student_lrn FROM students WHERE student_lrn = ? LIMIT 1'
    );
    $stmt->execute([trim($lrn)]);
    $row = $stmt->fetch();
    return $row ?: null;
}

// UNLINK STUDENT
function unlink_student_from_user(PDO $pdo, int $userId, int $studentId): void {
    $stmt = $pdo->prepare('DELETE FROM student_links WHERE sl_user_id = ? AND sl_student_id = ?');
    $stmt->execute([$userId, $studentId]);
}

// RESOLVE ACTIVE STUDENT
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

// ===== Enrollment progress/tracker =====

const ENROLLMENT_REQUIRED_DOC_TYPES = ['birth-cert', 'report-card', 'good-moral', 'esc-form', 'form-137'];

function get_enrollment_current_step(PDO $pdo, int $studentId, int $syId): int {
    $stmt = $pdo->prepare(
        'SELECT enrollment_id, enrollment_status, enrollment_interview_status FROM enrollments
         WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1'
    );
    $stmt->execute([$studentId, $syId]);
    $enrollment = $stmt->fetch();

    // NO RECORD / DRAFT
    if (!$enrollment) {
        return 0;
    }
    if (in_array($enrollment['enrollment_status'], ['draft', 'rejected'], true)) {
        return 1;
    }

    $enrollmentId = (int) $enrollment['enrollment_id'];

    // REQUIRED DOCUMENTS CHECK
    $docStmt = $pdo->prepare('SELECT doc_type, doc_status FROM required_documents WHERE doc_enrollment_id = ?');
    $docStmt->execute([$enrollmentId]);
    $uploaded = [];
    foreach ($docStmt->fetchAll() as $row) {
        if ($row['doc_status'] === 'uploaded') {
            $uploaded[$row['doc_type']] = true;
        }
    }
    $allRequiredUploaded = true;
    foreach (ENROLLMENT_REQUIRED_DOC_TYPES as $type) {
        if (empty($uploaded[$type])) {
            $allRequiredUploaded = false;
            break;
        }
    }

    if ($enrollment['enrollment_status'] === 'submitted') {
        return $allRequiredUploaded ? 2 : 1;
    }

    if ($enrollment['enrollment_status'] === 'approved') {
        // SHS INTERVIEW LOCK
        if (($enrollment['enrollment_interview_status'] ?? 'not_required') !== 'not_required'
            && $enrollment['enrollment_interview_status'] !== 'completed') {
            return 2;
        }
        // PAYMENT CHECK
        $payStmt = $pdo->prepare(
            "SELECT paym_status FROM payments
             WHERE paym_enrollment_id = ? AND paym_fee_type IN ('installment_1', 'downpayment', 'tuition')
             ORDER BY paym_uploaded_at DESC LIMIT 1"
        );
        $payStmt->execute([$enrollmentId]);
        $payment = $payStmt->fetch();

        if ($payment && $payment['paym_status'] === 'verified') {
            return 4;
        }
        return 3;
    }

    return 0;
}

// ===== "Your Children" panel =====



function render_children_panel(PDO $pdo, int $userId, array $currentSy, ?int $activeStudentId, string $actionUrl, bool $addNewMode = false): string {
    $children = get_linked_students($pdo, $userId);

    $statusByStudent = [];
    if ($children) {
        $ids = array_column($children, 'student_id');
        $ph = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT enrollment_student_id, enrollment_status, enrollment_grade_level FROM enrollments WHERE enrollment_sy_id = ? AND enrollment_student_id IN ($ph)");
        $stmt->execute(array_merge([$currentSy['sy_id']], $ids));
        foreach ($stmt->fetchAll() as $row) $statusByStudent[(int) $row['enrollment_student_id']] = $row;
    }

    $tone  = ['draft' => 'gray', 'submitted' => 'amber', 'approved' => 'green', 'rejected' => 'red'];
    $label = ['draft' => 'Draft', 'submitted' => 'Under review', 'approved' => 'Approved', 'rejected' => 'Returned'];

    ob_start(); ?>
    <div class="<?= UI_CARD_BODY ?>" id="children">
      <div class="flex items-start justify-between gap-3 flex-wrap mb-5">
        <div>
          <h2 class="text-lg font-bold text-gray-900">Your Children</h2>
          <p class="text-sm text-gray-500">Everything on these pages (enrollment, requirements, payments) is for the child marked "Viewing". Switch any time.</p>
        </div>
        <a href="enrollment.php?new=1" class="<?= UI_BTN_FOREST ?>">+ Add another child</a>
      </div>

      <?php if (!$children): ?>
        <p class="text-sm text-gray-500">No children linked to your account yet. Fill out the registration form above to add your first child.</p>
      <?php else: ?>
      <div class="grid sm:grid-cols-2 gap-4">
        <?php foreach ($children as $child):
            $sid = (int) $child['student_id'];
            $st = $statusByStudent[$sid] ?? null;
            $isActive = !$addNewMode && $activeStudentId === $sid;
            $initials = strtoupper(mb_substr($child['student_first_name'], 0, 1) . mb_substr($child['student_last_name'], 0, 1));
        ?>
          <div class="rounded-xl border p-4 flex items-center gap-4 <?= $isActive ? 'border-primary bg-blue-50/40' : 'border-gray-200' ?>">
            <div class="w-11 h-11 rounded-full flex items-center justify-center text-sm font-bold shrink-0 <?= $isActive ? 'bg-primary text-white' : 'bg-gray-100 text-gray-600' ?>"><?= htmlspecialchars($initials) ?></div>
            <div class="min-w-0 flex-1">
              <p class="font-semibold text-gray-900 truncate"><?= htmlspecialchars($child['student_first_name'] . ' ' . $child['student_last_name']) ?></p>
              <p class="text-xs text-gray-500 truncate">LRN <?= htmlspecialchars($child['student_lrn']) ?><?= $st ? ' · ' . htmlspecialchars($st['enrollment_grade_level']) : '' ?></p>
              <div class="mt-1.5">
                <?php if ($st): ?><?= ui_badge($tone[$st['enrollment_status']] ?? 'gray', $label[$st['enrollment_status']] ?? $st['enrollment_status']) ?>
                <?php else: ?><span class="text-xs text-gray-400">No enrollment for S.Y. <?= htmlspecialchars($currentSy['sy_label']) ?> yet</span><?php endif; ?>
              </div>
            </div>
            <div class="shrink-0">
              <?php if ($isActive): ?>
                <?= ui_badge('blue', 'Viewing') ?>
              <?php else: ?>
                <form method="POST" action="<?= htmlspecialchars($actionUrl) ?>">
                  <input type="hidden" name="switch_to" value="<?= $sid ?>">
                  <button type="submit" class="<?= UI_BTN_OUTLINE_SM ?>">Switch</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

// ===== Review reasons =====



const PAYMENT_REJECT_REASONS = [
    'unclear_proof'   => 'Proof of payment is not clear / unreadable',
    'wrong_amount'    => 'Amount does not match the installment due',
    'ref_mismatch'    => 'Reference number cannot be verified',
    'wrong_channel'   => 'Paid to the wrong account or channel',
    'duplicate'       => 'Duplicate submission',
    'other'           => 'Other (see note)',
];

const ADMISSIONS_REJECT_REASONS = [
    'unclear_docs'    => 'Files are not clear / unreadable',
    'incomplete_docs' => 'Incomplete or missing requirements',
    'wrong_docs'      => 'Wrong or invalid document submitted',
    'info_mismatch'   => 'Information does not match the documents',
    'other'           => 'Other (see note)',
];

// REVIEW REASON TEXT
function review_reason_label(?string $code, array $reasons): string {
    if ($code === null || $code === '') return '';
    return $reasons[$code] ?? $code;
}

// VALIDATE REJECT

function validate_reject_review(?string $code, string $note, array $reasons): string {
    if ($code === null || !array_key_exists($code, $reasons)) {
        return 'Please choose a reason for rejecting.';
    }
    if ($code === 'other' && trim($note) === '') {
        return 'Please type out the reason when choosing "Other".';
    }
    return '';
}

// REVIEW TEXT
function review_text(?string $code, ?string $note, array $reasons): string {
    $parts = [];
    $label = review_reason_label($code, $reasons);
    if ($label !== '' && $code !== 'other') $parts[] = $label;
    if ($note !== null && trim($note) !== '') $parts[] = trim($note);
    return implode(' — ', $parts);
}
