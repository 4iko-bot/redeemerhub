<?php
// forgot-password.php
session_start();
require_once __DIR__ . '/includes/db.php';

$submitted = false;
$emailValue = '';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailValue = trim($_POST['email'] ?? '');

    if (!filter_var($emailValue, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    } else {
        // Look up the user, but don't reveal to the visitor whether the
        // email exists — always show the same success screen either way.
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $stmt->execute([$emailValue]);
        $user = $stmt->fetch();

        if ($user) {
            $token     = bin2hex(random_bytes(32));
            $expiresAt = (new DateTime('+1 hour'))->format('Y-m-d H:i:s');

            $insert = $pdo->prepare(
                'INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, ?)'
            );
            $insert->execute([$emailValue, $token, $expiresAt]);

            // TODO: send a real email once you have SMTP/PHPMailer configured.
            // The reset link the user would click looks like:
            //   https://yourdomain.com/reset-password.php?token=<token>
            // For now this is just stored in the DB so you can test the flow manually.
            $resetLink = 'reset-password.php?token=' . urlencode($token);
            @mail(
                $emailValue,
                'Reset your enrollero password',
                "Click the link below to reset your password:\n{$resetLink}\n\nThis link expires in 1 hour."
            );
        }

        $submitted = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full antialiased">
<head>
  <title>Forgot Password — enrollero</title>
  <?php include __DIR__ . '/includes/css_assets.php'; ?>
</head>
<body class="min-h-full">

<main class="min-h-screen grid md:grid-cols-2">

  <?php include __DIR__ . '/includes/acc_leftpanel.php'; ?>

  <!-- ===== RIGHT PANEL — FORGOT PASSWORD FORM ===== -->
  <div class="flex flex-col items-center justify-center px-10 md:px-16 py-12 bg-white">
    <div class="w-full max-w-lg">
      <!-- ===== BACK BUTTON ===== -->
      <a
        href="login.php"
        class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-600 hover:text-primary border border-gray-300 hover:border-primary hover:bg-blue-50 px-3 py-1.5 rounded-lg transition-colors mb-6"
      >
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
          <path d="M19 12H5" stroke-linecap="round" stroke-linejoin="round" />
          <path d="m12 19-7-7 7-7" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        Back to Login
      </a>

      <?php if (!$submitted): ?>

        <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">
          Forgot Password?
        </h1>
        <p class="text-gray-500 mb-8">
          Enter the email associated with your enrollero account and we'll send you a link to reset your password
        </p>

        <?php if (!empty($errors)): ?>
          <div class="mb-5 rounded-lg bg-status-red-bg text-status-red-text text-sm px-4 py-3">
            <?php foreach ($errors as $error): ?>
              <p><?= htmlspecialchars($error) ?></p>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form class="space-y-5" method="POST" action="forgot_pw.php" novalidate>
          <!-- ===== EMAIL FIELD ===== -->
          <div>
            <label for="email" class="block text-sm font-medium text-gray-700 mb-1">
              Email Address
            </label>
            <input
              id="email" name="email" type="email" required
              value="<?= htmlspecialchars($emailValue) ?>"
              placeholder="your.email@example.com"
              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"
            >
          </div>

          <!-- ===== SEND RESET LINK BUTTON ===== -->
          <button
            type="submit"
            class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors"
          >
            Send Reset Link
          </button>
        </form>

      <?php else: ?>

        <!-- ===== SUCCESS STATE ===== -->
        <div class="w-14 h-14 rounded-full bg-green-50 flex items-center justify-center mb-5">
          <svg viewBox="0 0 24 24" fill="none" stroke="#16A34A" stroke-width="2" class="w-7 h-7">
            <path d="M4 4h16a1 1 0 0 1 1 1v14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z" stroke-linecap="round" stroke-linejoin="round" />
            <path d="m3 6 9 7 9-7" stroke-linecap="round" stroke-linejoin="round" />
          </svg>
        </div>
        <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">
          Check Your Email
        </h1>
        <p class="text-gray-500 mb-8">
          If an account exists for <span class="font-medium text-gray-700"><?= htmlspecialchars($emailValue) ?></span>, we've sent a password reset link. Please check your inbox and spam folder.
        </p>

        <a
          href="login.php"
          class="block w-full text-center bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors"
        >
          Return to Sign In
        </a>

        <a
          href="forgot_pw.php"
          class="block w-full text-center text-sm text-primary hover:underline mt-4"
        >
          Didn't get the email? Try again
        </a>

      <?php endif; ?>

      <p class="text-center text-sm text-gray-500 mt-8">
        For assistance, contact hrski90@gmail.com
      </p>
    </div>
  </div>

</main>

</body>
</html>