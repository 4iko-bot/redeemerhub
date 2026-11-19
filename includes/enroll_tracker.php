<?php
// includes/enroll_tracker.php - used in student pages  - Tracks progress for one child's enrollment in ONE school year

const ENROLLMENT_REQUIRED_DOC_TYPES = ['birth-cert', 'report-card', 'good-moral', 'esc-form', 'form-137'];

function get_enrollment_current_step(PDO $pdo, int $studentId, int $syId): int {
    $stmt = $pdo->prepare(
        'SELECT enrollment_id, enrollment_status, enrollment_interview_status FROM enrollments
         WHERE enrollment_student_id = ? AND enrollment_sy_id = ? LIMIT 1'
    );
    $stmt->execute([$studentId, $syId]);
    $enrollment = $stmt->fetch();

    // No record yet, still a draft, or was rejected — back to square one.
    if (!$enrollment || in_array($enrollment['enrollment_status'], ['draft', 'rejected'], true)) {
        return 0; // Registration Form
    }

    $enrollmentId = (int) $enrollment['enrollment_id'];

    // Check if every REQUIRED document has actually been uploaded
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
        return $allRequiredUploaded ? 2 : 1; // 2 = Assessment (waiting on Admissions), 1 = Document submission
    }

    if ($enrollment['enrollment_status'] === 'approved') {
        // Senior High: the career interview is part of Assessment, so payment stays locked until it is done.
        if (($enrollment['enrollment_interview_status'] ?? 'not_required') !== 'not_required'
            && $enrollment['enrollment_interview_status'] !== 'completed') {
            return 2;
        }
        // Admissions approved — now it depends on payment verification.
        $payStmt = $pdo->prepare(
            "SELECT paym_status FROM payments
             WHERE paym_enrollment_id = ? AND paym_fee_type IN ('installment_1', 'downpayment', 'tuition')
             ORDER BY paym_uploaded_at DESC LIMIT 1"
        );
        $payStmt->execute([$enrollmentId]);
        $payment = $payStmt->fetch();

        if ($payment && $payment['paym_status'] === 'verified') {
            return 4; // Confirmation — fully enrolled
        }
        return 3; // Payment — waiting on Treasury
    }

    return 0;
}
?>