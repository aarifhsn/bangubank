<?php

require_once __DIR__ . '/vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Mail\Mailer;

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/app/bootstrap.php';

$user = new User($pdo);
$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $error = $csrfErr;
  } else {
    $email = trim($_POST['email'] ?? '');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $error = 'Enter a valid email address.';
    } else {
      $token = $user->generateResetToken($email);
      if ($token) {
        // Send password reset via Mailer (dev mode shows link on-screen)
        $recipient = $user->getUserByEmail($email);
        $name = $recipient ? $recipient['name'] : 'User';
        $result = Mailer::sendPasswordReset($email, $token, $name);
        if ($result['sent']) {
          $message = 'A password reset link has been sent to your email.';
        } else {
          $message = 'A password reset link has been generated. ';
          $message .= '<a href="' . h($result['link']) . '" class="underline">Click here to reset</a> (dev mode).';
        }
      } else {
        // Don't reveal whether the email exists — security best practice
        $message = 'If that email is registered, a reset link has been generated.';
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
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&display=swap" rel="stylesheet" />
  <style>* { font-family: 'Inter', system-ui, sans-serif; }</style>
  <title>Forgot Password</title>
</head>
<body class="h-full bg-slate-100">
  <div class="flex flex-col justify-center min-h-full py-12 sm:px-6 lg:px-8">
    <div class="sm:mx-auto sm:w-full sm:max-w-md">
      <h2 class="text-2xl font-bold leading-9 tracking-tight text-center text-gray-900">Forgot Password</h2>
    </div>
    <div class="mt-10 sm:mx-auto sm:w-full sm:max-w-[480px]">
      <div class="px-6 py-12 bg-white shadow sm:rounded-lg sm:px-12">
        <?php if ($error): ?>
          <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg"><?php he($error); ?></div>
        <?php endif; ?>
        <?php if ($message): ?>
          <div class="p-4 mb-4 text-sm text-green-700 bg-green-100 rounded-lg"><?php echo $message; ?></div>
        <?php endif; ?>
        <form class="space-y-6" method="POST">
          <?php csrf_field(); ?>
          <div>
            <label for="email" class="block text-sm font-medium leading-6 text-gray-900">Email address</label>
            <input id="email" name="email" type="email" required
              class="mt-2 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 p-2 sm:text-sm sm:leading-6" />
          </div>
          <button type="submit"
            class="flex w-full justify-center rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-semibold leading-6 text-white shadow-sm hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
            Send Reset Link
          </button>
        </form>
        <p class="mt-6 text-sm text-center text-gray-500">
          <a href="./login.php" class="font-semibold text-emerald-600 hover:text-emerald-500">Back to login</a>
        </p>
      </div>
    </div>
  </div>
</body>
</html>
