<?php

require_once __DIR__ . '/vendor/autoload.php';

use Bangubank\Models\AdminUser;
use Bangubank\Models\User;

// load configuration (includes helpers.php)
$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];

// Bootstrap session (security cookies, timeout, CSRF token)
require_once __DIR__ . '/app/bootstrap.php';

// Initialize User and AdminUser objects
$user = new User($pdo);
$admin_user = new AdminUser($config['filePath'], $pdo, 'database');

if ($user->isLoggedIn()) {
  header('Location: ' . ($_SESSION['role'] === 'admin' ? 'admin/customers.php' : 'customer/dashboard.php'));
  exit;
}

$loginError = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
  // CSRF check
  if (!csrf_validate($loginError)) {
    // loginError is set by csrf_validate
  } else {
    $email = $_POST['email'];
    $password = $_POST['password'];

    // 1.2: Check if throttled
    if ($user->isLoginThrottled($email)) {
      $loginError = 'Too many login attempts. Please try again in 15 minutes.';
    } else {
      $userLogin = $user->login($email, $password);

      if ($userLogin) {
        // Check if 2FA is enabled for this user
        $userId = $user->getLoggedInUserID();
        if ($user->isTwoFactorEnabled($userId)) {
          // Store pending login info and redirect to 2FA verification
          $_SESSION['2fa_pending'] = [
            'user_id' => $userId,
            'email' => $email,
            'role' => $_SESSION['role'],
            'name' => $_SESSION['name'],
          ];
          // Clear the login session (will be restored after 2FA verification)
          unset($_SESSION['logged_in'], $_SESSION['role'], $_SESSION['email'], $_SESSION['name'], $_SESSION['user_id']);
          header('Location: verify_2fa.php');
          exit;
        }

        // Check if email is verified (skip in development/testing environment)
        $appEnv = $_ENV['APP_ENV'] ?? 'development';
        if ($appEnv === 'production' && !$user->isEmailVerified($userId)) {
          // Email not verified in production — show error, clear session
          session_destroy();
          $loginError = 'Please verify your email address before logging in. Check your inbox for a verification link.';
        } else {
          // Email verified — proceed with login
          session_regenerate_id(true);
          header('Location: ' . ($_SESSION['role'] === 'admin' ? 'admin/customers.php' : 'customer/dashboard.php'));
          exit;
        }
      } else {
        $loginError = 'Invalid email or password. Please try again.';
      }
    }
  }
}
?>

<!DOCTYPE html>
<html class="h-full bg-white" lang="en">

<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <script src="https://cdn.tailwindcss.com"></script>

  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link
    href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap"
    rel="stylesheet" />

  <style>
    * {
      font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont,
        'Segoe UI', Roboto, Oxygen, Ubuntu, Cantarell, 'Open Sans',
        'Helvetica Neue', sans-serif;
    }
  </style>

  <title>Sign-In To Your Account</title>
</head>

<body class="h-full bg-slate-100">
  <div class="flex flex-col justify-center min-h-full py-12 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
      <div class="my-8">
        <?php
        if (isset($_GET['message'])) { ?>
          <div class="redirect_message text-center py-6 text-green-600 font-bold">
            <?php
            $message = urldecode($_GET['message']);
            echo $message; // contains safe pre-rendered HTML from our code
            ?>
          </div>
        <?php } ?>
        <?php require __DIR__ . '/app/Views/flash_messages.php'; ?>
      </div>
      <h2 class="mt-6 text-2xl font-bold leading-9 tracking-tight text-center text-gray-900">
        Sign In To Your Account
      </h2>
    </div>

    <div class="mt-10 sm:mx-auto sm:w-full sm:max-w-[480px]">
      <div class="px-6 py-12 bg-white shadow sm:rounded-lg sm:px-12">
        <form class="space-y-6" action="#" method="POST">
          <?php csrf_field(); ?>
          <?php if ($loginError) { ?>
            <div class="redirect_message text-center text-red-600 font-bold">
              <?php he($loginError); ?>
            </div>
          <?php } ?>
          <div>
            <label for="email" class="block text-sm font-medium leading-6 text-gray-900">Email address</label>
            <div class="mt-2">
              <input id="email" name="email" type="email" autocomplete="email" required
                class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 p-2 sm:text-sm sm:leading-6" />
            </div>
          </div>

          <div>
            <label for="password" class="block text-sm font-medium leading-6 text-gray-900">Password</label>
            <div class="mt-2">
              <input id="password" name="password" type="password" autocomplete="current-password" required
                class="block w-full p-2 text-gray-900 border-0 rounded-md shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 sm:text-sm sm:leading-6" />
            </div>
            <div class="mt-1 text-right">
              <a href="./forgot_password.php" class="text-xs font-medium text-emerald-600 hover:text-emerald-500">Forgot
                password?</a>
            </div>
          </div>

          <div>
            <button type="submit"
              class="flex w-full justify-center rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-semibold leading-6 text-white shadow-sm hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
              Sign in
            </button>
          </div>
        </form>
      </div>

      <p class="mt-10 text-sm text-center text-gray-500">
        Don't have an account?
        <a href="./register.php" class="font-semibold leading-6 text-emerald-600 hover:text-emerald-500">Register</a>
      </p>
    </div>
  </div>
  <?php require __DIR__ . '/app/Views/dev_error_bar.php'; ?>
</body>

</html>