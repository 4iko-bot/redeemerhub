<?php
// includes/mailer.php - system email




// EMAIL SWITCH

const MAIL_ENABLED = false;

const MAIL_FROM_ADDRESS = 'no-reply@redeemerhub.local';
const MAIL_FROM_NAME    = 'HRSK RedeemerHub';

// SEND EMAIL

function send_system_email(PDO $pdo, string $to, string $subject, string $body, ?int $enrollmentId = null): bool {
    $sent = false;
    if (MAIL_ENABLED && filter_var($to, FILTER_VALIDATE_EMAIL)) {
        $headers = [
            'From: ' . MAIL_FROM_NAME . ' <' . MAIL_FROM_ADDRESS . '>',
            'Content-Type: text/plain; charset=UTF-8',
        ];
        $sent = (bool) @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, implode("\r\n", $headers));
    }
    try {
        $pdo->prepare('INSERT INTO email_log (email_to, email_subject, email_body, email_enrollment_id, email_sent) VALUES (?, ?, ?, ?, ?)')
            ->execute([$to, $subject, $body, $enrollmentId, $sent ? 1 : 0]);
    } catch (PDOException $e) {
        error_log('email_log insert failed: ' . $e->getMessage());
    }
    return $sent;
}

// DATE/TIME FORMAT
function format_interview_when(array $w): string {
    return date('l, F j, Y', strtotime($w['iw_date'])) . ', '
         . date('g:i A', strtotime($w['iw_start'])) . ' – ' . date('g:i A', strtotime($w['iw_end']));
}

// INTERVIEW EMAIL BODY
function build_interview_email(array $student, array $window): array {
    $name = trim($student['student_first_name'] . ' ' . $student['student_last_name']);
    $subject = 'Senior High interview schedule for ' . $name;
    $lines = [
        'Good day!',
        '',
        'As part of the Senior High enrollment of ' . $name . ', a short career interview is required before payment can proceed.',
        'Please visit the school on:',
        '',
        '  When:  ' . format_interview_when($window),
        '  Where: ' . ($window['iw_venue'] !== '' ? $window['iw_venue'] : 'School campus'),
    ];
    if (!empty($window['iw_note'])) {
        $lines[] = '  Note:  ' . $window['iw_note'];
    }
    $lines = array_merge($lines, [
        '',
        'Please bring the student together with a parent or guardian.',
        'You can also see this schedule anytime under "Assessment" in your RedeemerHub account.',
        'If you cannot make it, please contact the school so a new slot can be arranged.',
        '',
        'HRSK RedeemerHub',
    ]);
    return [$subject, implode("\n", $lines)];
}
