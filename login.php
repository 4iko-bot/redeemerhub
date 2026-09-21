<?php
// login.php
session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/student_context.php';

function role_redirect_path(string $role): string {
    switch ($role) {
        case 'admissions':
            return 'staff/admissions.php';
        case 'treasury':
            return 'staff/payment_verification.php';
        case 'registrar':
            return 'staff/enrolled_students.php';
        case 'faculty':
        case 'principal':
        case 'ict_head':
            return 'staff/admissions.php';
        default:
            return 'student/enrollment.php';
    }
}

if (!empty($_SESSION['user_id'])) {
    header('Location: ' . role_redirect_path($_SESSION['user_role']));
    exit;
}

$errors = [];
$emailValue = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $emailValue = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($emailValue === '' || $password === '') {
        $errors[] = 'Please enter both your email and password.';
    } else {
        // Staff and parent/student accounts now live in separate tables —
        // try the parent/student table first, then staff.
        $stmt = $pdo->prepare('SELECT user_id, user_first_name, user_last_name, user_role, user_password FROM users WHERE user_email = ? LIMIT 1');
        $stmt->execute([$emailValue]);
        $account = $stmt->fetch();
        $accountType = 'user';

        if (!$account) {
            $staffStmt = $pdo->prepare('SELECT staff_id, staff_first_name, staff_last_name, staff_role, staff_password FROM staff WHERE staff_email = ? LIMIT 1');
            $staffStmt->execute([$emailValue]);
            $staffRow = $staffStmt->fetch();
            if ($staffRow) {
                $account = [
                    'user_id'        => $staffRow['staff_id'],
                    'user_first_name'=> $staffRow['staff_first_name'],
                    'user_last_name' => $staffRow['staff_last_name'],
                    'user_role'      => $staffRow['staff_role'],
                    'user_password'  => $staffRow['staff_password'],
                ];
                $accountType = 'staff';
            }
        }

        if ($account && password_verify($password, $account['user_password'])) {
            session_regenerate_id(true);
            $_SESSION['user_type']      = $accountType;
            $_SESSION['user_id']        = $account['user_id'];
            $_SESSION['user_role']      = $account['user_role'];
            $_SESSION['user_name']      = $account['user_first_name'];
            $_SESSION['user_last_name'] = $account['user_last_name'];

            if ($accountType === 'user') {
                // Resolve which child this account should land on. If there's
                // exactly one, pick it automatically; if there are zero or
                // several, leave it unset so enrollment.php prompts the
                // switcher/"add a child" flow instead of guessing.
                $linked = get_linked_students($pdo, (int) $account['user_id']);
                $_SESSION['active_student_id'] = count($linked) === 1 ? (int) $linked[0]['student_id'] : null;
            }

            header('Location: ' . role_redirect_path($account['user_role']));
            exit;
        } else {
            $errors[] = 'Invalid email or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" class="h-full antialiased">
<head>
  <title>Sign In — enrollero</title>
  <?php include __DIR__ . '/includes/css_assets.php'; ?>
</head>
<body class="min-h-full">

<main class="min-h-screen grid md:grid-cols-2">

  <?php include __DIR__ . '/includes/acc_leftpanel.php'; ?>

  <!-- ===== RIGHT PANEL — LOGIN FORM ===== -->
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

      <h1 class="text-2xl md:text-3xl font-bold text-gray-900 mb-2">
        Welcome Back
      </h1>
      <p class="text-gray-500 mb-8">
        Sign in to your enrollero account to continue
      </p>

      <?php if (!empty($errors)): ?>
        <div class="mb-5 rounded-lg bg-status-red-bg text-status-red-text text-sm px-4 py-3">
          <?php foreach ($errors as $error): ?>
            <p><?= htmlspecialchars($error) ?></p>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form class="space-y-5" method="POST" action="login.php" novalidate>
        <!-- ===== EMAIL FIELD ===== -->
        <div>
          <label for="email" class="block text-sm font-medium text-gray-700 mb-1">
            Email Address
          </label>
          <input
            id="email"
            name="email"
            type="email"
            required
            value="<?= htmlspecialchars($emailValue) ?>"
            placeholder="your.email@example.com"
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
              id="password"
              name="password"
              type="password"
              required
              placeholder="Enter your password"
              class="w-full border border-gray-300 rounded-lg px-4 py-2.5 text-gray-900 focus:outline-none focus:ring-2 focus:ring-primary focus:border-primary pr-10"
            >
            <button
              type="button"
              id="toggle-password"
              class="absolute right-3 top-1/2 -translate-y-1/2 text-gray-400 hover:text-gray-600"
              aria-label="Show password"
            >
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

        <!-- ===== FORGOT PASSWORD LINK ===== -->
        <div class="text-right">
          <a href="forgot_password.php" class="text-sm text-primary hover:underline">
            Forgot Password?
          </a>
        </div>

        <!-- ===== SIGN IN BUTTON ===== -->
        <button
          type="submit"
          class="w-full bg-primary hover:bg-primary-hover text-white font-medium py-2.5 rounded-lg transition-colors"
        >
          Sign In
        </button>
      </form>

      <!-- ===== DIVIDER ===== -->
      <div class="flex items-center gap-3 my-6">
        <div class="flex-1 h-px bg-gray-200"></div>
        <span class="text-sm text-gray-400">or</span>
        <div class="flex-1 h-px bg-gray-200"></div>
      </div>

      <!-- ===== CREATE ACCOUNT BUTTON ===== -->
      <a href="signup.php" class="block w-full text-center border border-primary text-primary hover:bg-blue-50 font-medium py-2.5 rounded-lg transition-colors">
        Create New Account
      </a>

      <p class="text-center text-sm text-gray-500 mt-8">
        For assistance, contact hrski90@gmail.com
      </p>
    </div>
  </div>

</main>

<script>
  // Replaces the React useState(showPassword) toggle.
  const toggleBtn = document.getElementById('toggle-password');
  const passwordInput = document.getElementById('password');
  const eyeOpen = toggleBtn.querySelector('.eye-open');
  const eyeClosed = toggleBtn.querySelector('.eye-closed');

  toggleBtn.addEventListener('click', function () {
    const isHidden = passwordInput.type === 'password';
    passwordInput.type = isHidden ? 'text' : 'password';
    eyeOpen.classList.toggle('hidden', isHidden);
    eyeClosed.classList.toggle('hidden', !isHidden);
    toggleBtn.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
  });
</script>

</body>
</html>