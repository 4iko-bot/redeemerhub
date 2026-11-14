<?php
// includes/review_reasons.php — preset reasons staff can pick when reviewing,
// plus an optional typed note. Stored as a code (reason) + free text (note).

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

// Human-readable text for a stored reason code (falls back to the code itself).
function review_reason_label(?string $code, array $reasons): string {
    if ($code === null || $code === '') return '';
    return $reasons[$code] ?? $code;
}

// Validates a reject decision. Returns an error string, or '' when OK.
// A reason is required; "other" also requires a typed note.
function validate_reject_review(?string $code, string $note, array $reasons): string {
    if ($code === null || !array_key_exists($code, $reasons)) {
        return 'Please choose a reason for rejecting.';
    }
    if ($code === 'other' && trim($note) === '') {
        return 'Please type out the reason when choosing "Other".';
    }
    return '';
}

// Combined "Reason — note" text for display.
function review_text(?string $code, ?string $note, array $reasons): string {
    $parts = [];
    $label = review_reason_label($code, $reasons);
    if ($label !== '' && $code !== 'other') $parts[] = $label;
    if ($note !== null && trim($note) !== '') $parts[] = trim($note);
    return implode(' — ', $parts);
}
