<?php
// includes/account_active.php — logs out anyone whose account has been deactivated
// (or deleted) since they signed in. Called by the three auth-check files, so a
// deactivation takes effect on the person's very next page load.

function enforce_account_active(PDO $pdo, string $accountType, int $accountId): void {
    if ($accountType === 'staff') {
        $stmt = $pdo->prepare('SELECT staff_is_active FROM staff WHERE staff_id = ? LIMIT 1');
    } else {
        $stmt = $pdo->prepare('SELECT user_is_active FROM users WHERE user_id = ? LIMIT 1');
    }
    $stmt->execute([$accountId]);
    $flag = $stmt->fetchColumn(); // false if the row no longer exists

    if ($flag === false || (int) $flag !== 1) {
        $_SESSION = [];
        session_destroy();
        header('Location: ../login.php?deactivated=1');
        exit;
    }
}
?>
