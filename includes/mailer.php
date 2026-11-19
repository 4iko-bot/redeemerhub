<?php
// includes/mailer.php — one place the system sends email from.
// Every message is also written to `email_log`, so staff can see what was sent and
// the portal can show the same text even if the mail server isn't set up yet.
// To switch to real SMTP later (PHPMailer, Gmail, etc.), only send_system_email() has to change.

// Email sending is OFF until an SMTP service is set up. While off, messages are only saved to `email_log`
// (parents still see the same details in the portal). Set to true once real sending is configured.
const MAIL_ENABLED = false;

const MAIL_FROM_ADDRESS = 'no-reply@redeemerhub.local';
const MAIL_FROM_NAME    = 'HRSK RedeemerHub';

// Returns true when the mail server accepted the message. A false does NOT mean the
// action failed — callers should still treat the portal notice as the source of truth.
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

// "Monday, November 23, 2026" / "8:00 AM – 11:00 AM"
function format_interview_when(array $w): string {
    return date('l, F j, Y', strtotime($w['iw_date'])) . ', '
         . date('g:i A', strtotime($w['iw_start'])) . ' – ' . date('g:i A', strtotime($w['iw_end']));
}

// The message parents get when their child is given an interview slot.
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
