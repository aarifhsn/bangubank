<?php

require_once __DIR__ . '/vendor/autoload.php';
use Bangubank\Models\User;

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/app/bootstrap.php';

$user = new User($pdo);
$token = $_GET['token'] ?? '';
$error = '';
$success = '';

// Validate token upfront
$email = $user->validateResetToken($token);
if (!$token || !$email) {
  $error = 'Invalid or expired reset link.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $email) {
  $token = $_POST['token'] ?? '';
  $password = $_POST['password'] ?? '';
  $confirm  = $_POST['confirm_password'] ?? '';

  if (!csrf_validate($csrfErr)) {
    $error = $csrfErr;
  } elseif ($password !== $confirm) {
    $error = 'Passwords do not match.';
  } else {
    $result = $user->updatePasswordWithToken($token, $password);
    if ($result === true) {
      $success = 'Password reset successfully. You can now <a href="./login.php" class="underline">sign in</a>.';
      $email = null; // prevent form submission
    } else {
      $error = $result;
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
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet" />
  <style>* { font-family: 'Inter', system-ui, sans-serif; }</style>
  <title>Reset Password</title>
</head>
<body class="h-full bg-slate-100">
  <div class="flex flex-col justify-center min-h-full py-12 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
      <h2 class="text-2xl font-bold leading-9 tracking-tight text-center text-gray-900">Reset Password</h2>
    </div>
    <div class="mt-10 sm:mx-auto sm:w-full sm:max-w-[480px]">
      <div class="px-6 py-12 bg-white shadow sm:rounded-lg sm:px-12">
        <?php if ($error): ?>
          <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg"><?php he($error); ?></div>
        <?php endif; ?>
        <?php if ($success): ?>
          <div class="p-4 mb-4 text-sm text-green-700 bg-green-100 rounded-lg"><?php echo $success; ?></div>
        <?php endif; ?>
        <?php if ($email): ?>
        <form class="space-y-6" method="POST">
          <?php csrf_field(); ?>
          <input type="hidden" name="token" value="<?php he($token); ?>">
          <div>
            <label for="password" class="block text-sm font-medium leading-6 text-gray-900">New Password</label>
            <input id="password" name="password" type="password" required minlength="8"
              class="mt-2 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 p-2 sm:text-sm sm:leading-6" />
            <p class="text-xs text-gray-400 mt-1">Min 8 chars, include uppercase letter and a number.</p>
          </div>
          <div>
            <label for="confirm_password" class="block text-sm font-medium leading-6 text-gray-900">Confirm Password</label>
            <input id="confirm_password" name="confirm_password" type="password" required minlength="8"
              class="mt-2 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 p-2 sm:text-sm sm:leading-6" />
          </div>
          <button type="submit"
            class="flex w-full justify-center rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-semibold leading-6 text-white shadow-sm hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
            Reset Password
          </button>
        </form>
        <?php endif; ?>
        <p class="mt-6 text-sm text-center text-gray-500">
          <a href="./login.php" class="font-semibold text-emerald-600 hover:text-emerald-500">Back to login</a>
        </p>
      </div>
    </div>
  </div>
</body>
</html>
