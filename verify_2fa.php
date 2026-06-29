<?php

require_once __DIR__ . '/vendor/autoload.php';

use Bangubank\Models\User;

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/app/bootstrap.php';

$user = new User($pdo);

// Must have a pending 2FA session
if (empty($_SESSION['2fa_pending'])) {
  header('Location: login.php');
  exit;
}

$pending = $_SESSION['2fa_pending'];
$userId = $pending['user_id'];
$loginError = '';
$showBackup = isset($_GET['backup']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($loginError)) {
    // CSRF error
  } else {
    if (isset($_POST['backup_code']) && !empty($_POST['backup_code'])) {
      // Verify backup code
      $code = strtoupper(trim($_POST['backup_code']));
      if ($user->verifyBackupCode($userId, $code)) {
        // Complete login
        $_SESSION['logged_in'] = true;
        $_SESSION['role'] = $pending['role'];
        $_SESSION['email'] = $pending['email'];
        $_SESSION['name'] = $pending['name'];
        $_SESSION['user_id'] = $userId;
        unset($_SESSION['2fa_pending']);
        session_regenerate_id(true);
        header('Location: ' . ($pending['role'] === 'admin' ? 'admin/customers.php' : 'customer/dashboard.php'));
        exit;
      } else {
        $loginError = 'Invalid or already used backup code.';
      }
    } else {
      // Verify TOTP code
      $code = trim($_POST['totp_code'] ?? '');
      if (strlen($code) !== 6 || !ctype_digit($code)) {
        $loginError = 'Please enter a valid 6-digit code.';
      } elseif ($user->verifyTwoFactor($userId, $code)) {
        // Complete login
        $_SESSION['logged_in'] = true;
        $_SESSION['role'] = $pending['role'];
        $_SESSION['email'] = $pending['email'];
        $_SESSION['name'] = $pending['name'];
        $_SESSION['user_id'] = $userId;
        unset($_SESSION['2fa_pending']);
        session_regenerate_id(true);

        // Audit
        $audit = new \Bangubank\Models\AuditLog($pdo);
        $audit->log('login', 'User logged in with 2FA', $userId);

        header('Location: ' . ($pending['role'] === 'admin' ? 'admin/customers.php' : 'customer/dashboard.php'));
        exit;
      } else {
        $loginError = 'Invalid verification code. Please try again.';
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
  <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet" />
  <style>
    * { font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; }
  </style>
  <title>Two-Factor Verification</title>
</head>
<body class="h-full bg-slate-100">
  <div class="flex flex-col justify-center min-h-full py-12 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
      <div class="text-center">
        <span class="text-5xl">🔐</span>
      </div>
      <h2 class="mt-6 text-2xl font-bold leading-9 tracking-tight text-center text-gray-900">
        Two-Factor Verification
      </h2>
      <p class="mt-2 text-sm text-center text-gray-500">
        Enter the 6-digit code from your authenticator app
      </p>
    </div>

    <div class="mt-10 sm:mx-auto sm:w-full sm:max-w-[480px]" x-data="{ showBackup: <?php echo $showBackup ? 'true' : 'false'; ?> }">
      <div class="px-6 py-12 bg-white shadow sm:rounded-lg sm:px-12">
        <?php if ($loginError): ?>
          <div class="mb-4 text-center text-red-600 font-bold text-sm">
            <?php he($loginError); ?>
          </div>
        <?php endif; ?>

        <!-- TOTP Code Form -->
        <div x-show="!showBackup">
          <form method="POST" class="space-y-6">
            <?php csrf_field(); ?>
            <div>
              <label for="totp_code" class="block text-sm font-medium text-gray-900">Verification Code</label>
              <div class="mt-2">
                <input id="totp_code" name="totp_code" type="text" inputmode="numeric" pattern="[0-9]{6}" maxlength="6"
                  autocomplete="one-time-code" required autofocus placeholder="000000"
                  class="block w-full rounded-md border-0 py-3 text-center text-2xl tracking-[0.5em] text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 sm:text-2xl" />
              </div>
              <p class="mt-2 text-xs text-gray-400 text-center">Open your authenticator app to get the code</p>
            </div>
            <div>
              <button type="submit"
                class="flex w-full justify-center rounded-md bg-emerald-600 px-3 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                Verify
              </button>
            </div>
          </form>
          <div class="mt-4 text-center">
            <button @click="showBackup = true" class="text-sm text-emerald-600 hover:text-emerald-500 font-medium">
              Use a backup code instead
            </button>
          </div>
        </div>

        <!-- Backup Code Form -->
        <div x-show="showBackup" x-cloak>
          <form method="POST" class="space-y-6">
            <?php csrf_field(); ?>
            <div>
              <label for="backup_code" class="block text-sm font-medium text-gray-900">Backup Code</label>
              <div class="mt-2">
                <input id="backup_code" name="backup_code" type="text" maxlength="8"
                  autocomplete="off" required placeholder="XXXXXXXX"
                  class="block w-full rounded-md border-0 py-2.5 text-center text-lg tracking-[0.3em] text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 uppercase" />
              </div>
              <p class="mt-2 text-xs text-gray-400 text-center">Enter one of your 8-character backup codes</p>
            </div>
            <div>
              <button type="submit"
                class="flex w-full justify-center rounded-md bg-emerald-600 px-3 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
                Verify Backup Code
              </button>
            </div>
          </form>
          <div class="mt-4 text-center">
            <button @click="showBackup = false" class="text-sm text-emerald-600 hover:text-emerald-500 font-medium">
              ← Back to authenticator code
            </button>
          </div>
        </div>
      </div>

      <p class="mt-6 text-sm text-center text-gray-500">
        <a href="login.php" class="font-medium text-emerald-600 hover:text-emerald-500">← Back to login</a>
      </p>
    </div>
  </div>
</body>
</html>
