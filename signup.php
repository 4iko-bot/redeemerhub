<?php
// signup.php
session_start();
require_once __DIR__ . '/includes/db.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: student/enrollment.php');
    exit;
}

$errors = [];
$values = [
    'role'      => '',
    'firstName' => '',
    'lastName'  => '',
    'email'     => '',
    'phone'     => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $key => $_) {
        $values[$key] = trim($_POST[$key] ?? '');
    }
    $password        = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';

    if (!in_array($values['role'], ['parent', 'student'], true)) {
        $errors[] = 'Please select whether you are a parent or a student.';
    }
    if ($values['firstName'] === '' || $values['lastName'] === '') {
        $errors[] = 'Please enter your first and last name.';
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $checkStmt = $pdo->prepare('SELECT user_id FROM users WHERE user_email = ? LIMIT 1');
        $checkStmt->execute([$values['email']]);
        if ($checkStmt->fetch()) {
            $errors[] = 'An account with that email already exists.';
        }
    }

    if (empty($errors)) {
        $stmt = $pdo->prepare(
            'INSERT INTO users (user_role, user_first_name, user_last_name, user_email, user_phone, user_password)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $values['role'],
            $values['firstName'],
            $values['lastName'],
            $values['email'],
            $values['phone'] !== '' ? $values['phone'] : null,
            password_hash($password, PASSWORD_DEFAULT),
        ]);

        session_regenerate_id(true);
        $_SESSION['user_type'] = 'user';
        $_SESSION['user_id']   = $pdo->lastInsertId();
        $_SESSION['user_role'] = $values['role'];
        $_SESSION['user_name'] = $values['firstName'];
        $_SESSION['user_last_name'] = $values['lastName'];
        // No child linked yet — enrollment.php detects this and starts the
        // "add a child" flow instead of trying to load an existing record.
        $_SESSION['active_student_id'] = null;

        header('Location: student/enrollment.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full antialiased">
<head>
  <title>Create Account — enrollero</title>
  <?php include __DIR__ . '/includes/css_assets.php'; ?>
</head>
<body class="min-h-full">

<main class="min-h-screen grid md:grid-cols-2">

  <?php include __DIR__ . '/includes/acc_leftpanel.php'; ?>

  <!-- ===== RIGHT PANEL — SIGNUP FORM ===== -->
  <div class="flex flex-col items-center justify-center px-10 md:px-16 py-12 bg-white">
    <div class="w-full max-w-lg">
      <!-- ===== BACK BUTTON ===== -->
      <a
        href="index.php"
        class="inline-flex items-center gap-1.5 text-sm font-medium text-gray-600 hover:text-primary border border-gray-300 hover:border-primary hover:bg-blue-50 px-3 py-1.5 rounded-lg transition-colors mb-6"
      >
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
          <path d="M19 12H5" stroke-linecap="round" stroke-linejoin="round" />
          <path d="m12 19-7-7 7-7" stroke-linecap="round" stroke-linejoin="round" />
        </svg>
        Back
      </a>

      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-6">
        Create Account
      </h1>

      <?php if (!empty($errors)): ?>
        <div class="mb-5 rounded-lg bg-status-red-bg text-status-red-text text-sm px-4 py-3 space-y-1">
          <?php foreach ($errors as $error): ?>
            <p><?= htmlspecialchars($error) ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form class="space-y-5" method="POST" action="signup.php" novalidate>

        <!-- ===== ROLE SELECTOR ===== -->
        <div class="mb-5">
          <label class="block text-sm font-medium text-gray-700 mb-2"> 
            I am a
          </label>
          <input type="hidden" name="role" id="role-input" value="<?= htmlspecialchars($values['role']) ?>">
          <div class="grid grid-cols-2 gap-3">
            <button
              type="button"
              data-role="parent"
              class="role-btn flex items-center justify-center gap-2 py-2.5 rounded-lg border font-medium text-sm transition-colors bg-white text-gray-600 border-gray-300 hover:border-primary hover:text-primary"
            >
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2" stroke-linecap="round" stroke-linejoin="round" />
                <circle cx="12" cy="7" r="4" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              Parent
            </button>
            <button
              type="button"
              data-role="student"
              class="role-btn flex items-center justify-center gap-2 py-2.5 rounded-lg border font-medium text-sm transition-colors bg-white text-gray-600 border-gray-300 hover:border-primary hover:text-primary"
            >
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-4 h-4">
                <path d="M22 10 12 5 2 10l10 5 10-5Z" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M6 12v5c0 1.5 2.5 3 6 3s6-1.5 6-3v-5" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              Student
            </button>
          </div>
        </div>

        <!-- ===== NAME FIELDS ===== -->
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label for="firstName" class="block text-sm font-medium text-gray-700 mb-1">
              First Name
            </label>
            <input
              id="firstName" name="firstName" type="text" required
              value="<?= htmlspecialchars($values['firstName']) ?>"
              placeholder="Juan"
              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"
            >
          </div>
          <div>
            <label for="lastName" class="block text-sm font-medium text-gray-700 mb-1">
              Last Name
            </label>
            <input
              id="lastName" name="lastName" type="text" required
              value="<?= htmlspecialchars($values['lastName']) ?>"
              placeholder="Dela Cruz"
              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"
            >
          </div>
        </div>

        <!-- ===== EMAIL FIELD ===== -->
        <div>
          <label for="email" class="block text-sm font-medium text-gray-700 mb-1">
            Email Address
          </label>
          <input
            id="email" name="email" type="email" required
            value="<?= htmlspecialchars($values['email']) ?>"
            placeholder="your.email@example.com"
            class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"
          >
        </div>

        <!-- ===== PHONE FIELD ===== -->
        <div>
          <label for="phone" class="block text-sm font-medium text-gray-700 mb-1">
            Phone Number
          </label>
          <input
            id="phone" name="phone" type="tel"
            value="<?= htmlspecialchars($values['phone']) ?>"
            placeholder="09XXXXXXXXX"
            class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary"
          >
        </div>

        <!-- ===== PASSWORD FIELD ===== -->
        <div>
          <label for="password" class="block text-sm font-medium text-gray-700 mb-1">
            Password
          </label>
          <div class="relative">
            <input
              id="password" name="password" type="password" required minlength="8"
              placeholder="Enter your password"
              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary pr-10"
            >
            <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600" data-target="password" aria-label="Show password">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 eye-open">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z" stroke-linecap="round" stroke-linejoin="round" />
                <circle cx="12" cy="12" r="3" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 eye-closed hidden">
                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.3 20.3 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a20.32 20.32 0 0 1-3.22 4.44M14.12 14.12a3 3 0 1 1-4.24-4.24" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M1 1l22 22" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </button>
          </div>
        </div>

        <!-- ===== CONFIRM PASSWORD FIELD ===== -->
        <div>
          <label for="confirmPassword" class="block text-sm font-medium text-gray-700 mb-1">
            Confirm Password
          </label>
          <div class="relative">
            <input
              id="confirmPassword" name="confirmPassword" type="password" required minlength="8"
              placeholder="Confirm your password"
              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary pr-10"
            >
            <button type="button" class="toggle-password absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600" data-target="confirmPassword" aria-label="Show password">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 eye-open">
                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8Z" stroke-linecap="round" stroke-linejoin="round" />
                <circle cx="12" cy="12" r="3" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="w-5 h-5 eye-closed hidden">
                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a20.3 20.3 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a20.32 20.32 0 0 1-3.22 4.44M14.12 14.12a3 3 0 1 1-4.24-4.24" stroke-linecap="round" stroke-linejoin="round" />
                <path d="M1 1l22 22" stroke-linecap="round" stroke-linejoin="round" />
              </svg>
            </button>
          </div>
        </div>

        <!-- ===== CREATE ACCOUNT BUTTON ===== -->
        <button
          type="submit"
          class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors"
        >
          Create Account
        </button>
      </form>

      <p class="text-center text-sm text-gray-500 mt-6">
        Already have an account?
        <a href="login.php" class="text-primary hover:underline">Sign in</a>
      </p>

      <p class="text-center text-sm text-gray-500 mt-4">
        For assistance, contact hrski90@gmail.com
      </p>
    </div>
  </div>

</main>

<script>
  // ===== Role selector (replaces useState<"parent" | "student">) =====
  const roleInput = document.getElementById('role-input');
  const roleButtons = document.querySelectorAll('.role-btn');

  function paintRoleButtons() {
    roleButtons.forEach(function (btn) {
      const active = btn.dataset.role === roleInput.value;
      btn.classList.toggle('bg-primary', active);
      btn.classList.toggle('text-white', active);
      btn.classList.toggle('border-primary', active);
      btn.classList.toggle('bg-white', !active);
      btn.classList.toggle('text-gray-600', !active);
      btn.classList.toggle('border-gray-300', !active);
    });
  }

  roleButtons.forEach(function (btn) {
    btn.addEventListener('click', function () {
      roleInput.value = btn.dataset.role;
      paintRoleButtons();
    });
  });

  paintRoleButtons(); // reflect a repopulated value after a validation error

  // ===== Show/hide password toggles (replaces useState(showPassword)) =====
  document.querySelectorAll('.toggle-password').forEach(function (toggleBtn) {
    const input = document.getElementById(toggleBtn.dataset.target);
    const eyeOpen = toggleBtn.querySelector('.eye-open');
    const eyeClosed = toggleBtn.querySelector('.eye-closed');

    toggleBtn.addEventListener('click', function () {
      const isHidden = input.type === 'password';
      input.type = isHidden ? 'text' : 'password';
      eyeOpen.classList.toggle('hidden', isHidden);
      eyeClosed.classList.toggle('hidden', !isHidden);
      toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    });
  });
</script>

</body>
</html>