<?php

require_once __DIR__ . '/vendor/autoload.php';
use Bangubank\Models\User;

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/app/bootstrap.php';

$user = new User($pdo);
$token = trim($_GET['token'] ?? '');
$message = '';
$error = '';

if ($token === '') {
    $error = 'Invalid verification link.';
} else {
    // Find user by verification token
    $stmt = $pdo->prepare("SELECT id, email, name, email_verified_at FROM users WHERE email_verification_token = :token");
    $stmt->execute([':token' => $token]);
    $userData = $stmt->fetch();

    if (!$userData) {
        $error = 'Invalid or expired verification token.';
    } elseif ($userData['email_verified_at'] !== null) {
        $message = 'Your email has already been verified. You can now log in.';
        $encodedMessage = urlencode($message);
        header("Location: login.php?message=$encodedMessage");
        exit();
    } else {
        // Verify the email
        $updateStmt = $pdo->prepare("UPDATE users SET email_verified_at = NOW(), email_verification_token = NULL WHERE id = :id");
        $result = $updateStmt->execute([':id' => $userData['id']]);

        if ($result) {
            $message = 'Email verified successfully! You can now log in.';
            $encodedMessage = urlencode($message);
            header("Location: login.php?message=$encodedMessage");
            exit();
        } else {
            $error = 'Something went wrong. Please try again or request a new verification email.';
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
  <title>Email Verification</title>
</head>
<body class="h-full bg-slate-100">
  <div class="flex flex-col justify-center min-h-full py-12 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
      <h2 class="mt-6 text-2xl font-bold leading-9 tracking-tight text-center text-gray-900">
        Verify Your Email
      </h2>
    </div>

    <div class="mt-10 sm:mx-auto sm:w-full sm:max-w-[480px]">
      <div class="px-6 py-12 bg-white shadow sm:rounded-lg sm:px-12">
        <?php if (!empty($error)): ?>
          <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg" role="alert">
            <?= he($error) ?>
          </div>
        <?php endif; ?>
        <?php if (!empty($message)): ?>
          <div class="p-4 mb-4 text-sm text-green-700 bg-green-100 rounded-lg" role="alert">
            <?= he($message) ?>
          </div>
        <?php endif; ?>
        <?php if ($token && !$error): ?>
          <p class="text-center text-sm text-gray-600">
            If you're not redirected automatically, <a href="login.php" class="font-medium text-emerald-600 hover:text-emerald-500">click here to go to login</a>.
          </p>
          <div class="text-center mt-4">
            <div class="animate-spin rounded-full h-8 w-8 border-b-2 border-emerald-600"></div>
          </div>
          <p class="mt-2 text-sm text-gray-500">Verifying your email...</p>
        <?php endif; ?>
      </div>

      <p class="mt-10 text-sm text-center text-gray-500">
        Need a new verification link? <a href="login.php" class="font-semibold leading-6 text-emerald-600 hover:text-emerald-500">Go back to login</a>.
      </p>
    </div>
  </div>
</body>
</html>