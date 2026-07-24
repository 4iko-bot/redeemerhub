<?php
// includes/enrollment_progress.php
// ONE shared source of truth for "what step is this student really on."
// Used by enrollment.php, requirements.php, payments.php, etc. so the
// tracker always agrees no matter which page you're viewing.
//
// Required document types — keep this in sync with $docConfig's
// 'required' entries in student/requirements.php.
const ENROLLMENT_REQUIRED_DOC_TYPES = ['birth-cert', 'report-card', 'good-moral', 'esc-form', 'form-137'];

function get_enrollment_current_step(PDO $pdo, int $userId): int {
    $stmt = $pdo->prepare('SELECT enrec_status FROM enrollment_records WHERE enrec_user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $enrec = $stmt->fetch();

    // No record yet, still a draft, or was rejected — back to square one.
    if (!$enrec || in_array($enrec['enrec_status'], ['draft', 'rejected'], true)) {
        return 0; // Registration Form
    }

    // Check whether every REQUIRED document has actually been uploaded.
    $docStmt = $pdo->prepare('SELECT doc_type, doc_status FROM documents WHERE doc_user_id = ?');
    $docStmt->execute([$userId]);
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

    if ($enrec['enrec_status'] === 'submitted') {
        return $allRequiredUploaded ? 2 : 1; // 2 = Assessment (waiting on Admissions), 1 = Document submission
    }

    if ($enrec['enrec_status'] === 'approved') {
        // Admissions approved — now it depends on payment verification.
        $payStmt = $pdo->prepare(
            "SELECT paym_status FROM payments
             WHERE paym_user_id = ? AND paym_fee_type = 'tuition'
             ORDER BY paym_uploaded_at DESC LIMIT 1"
        );
        $payStmt->execute([$userId]);
        $payment = $payStmt->fetch();

        if ($payment && $payment['paym_status'] === 'verified') {
            return 4; // Confirmation — fully enrolled
        }
        return 3; // Payment — waiting on Treasury
    }

    return 0;
}
?>