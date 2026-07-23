<?php
session_start();
require_once __DIR__ . '/includes/db.php';

$token = $_GET['token'] ?? '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Reset Password — enrollero</title>
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="min-h-screen bg-slate-50 flex items-center justify-center px-6">
  <div class="w-full max-w-xl rounded-2xl bg-white p-8 shadow-sm border border-slate-200">
    <h1 class="text-2xl font-bold text-slate-900">Reset your password</h1>
    <p class="mt-3 text-slate-600">The password reset token was received. Connect this page to your real password update flow when you are ready.</p>
    <div class="mt-6 rounded-lg bg-slate-100 p-4 text-sm text-slate-700">
      <p><strong>Token:</strong> <?= htmlspecialchars($token) ?></p>
    </div>
    <a href="login.php" class="inline-block mt-6 rounded-lg bg-primary px-4 py-2 text-white">Back to Sign In</a>
  </div>
</body>
</html>
