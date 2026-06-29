<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\AdminUser;
use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$admin_user = new AdminUser($config['filePath'], $pdo, 'database');
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);

if (!$admin_user->adminLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

// RBAC permission check
require_permission($pdo, 'add_customers');

$error = [];
$fname = $lname = $email = $password = '';

if ($_SERVER["REQUEST_METHOD"] === "POST") {
  if (!csrf_validate()) {
    $error['general'] = 'Invalid form token. Please try again.';
  } else {
    $fname = empty($_POST['first-name']) ? '' : htmlspecialchars(stripslashes(trim($_POST['first-name'])));
    $lname = empty($_POST['last-name']) ? '' : htmlspecialchars(stripslashes(trim($_POST['last-name'])));
    $email = empty($_POST['email']) ? '' : htmlspecialchars(stripslashes(trim($_POST['email'])));
    $password = empty($_POST['password']) ? '' : stripslashes(trim($_POST['password']));

    if (empty($fname))  $error['first-name'] = "Enter your First name";
    if (empty($lname))  $error['last-name']  = "Enter your Last name";
    if (empty($email))  $error['email']      = "Enter your email";
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error['email'] = "Enter a valid email";
    if (empty($password)) {
      $error['password'] = "Enter your password";
    } else {
      $pwErrors = $user->validatePasswordStrength($password);
      if (!empty($pwErrors)) $error['password'] = implode('; ', $pwErrors);
    }

    if (empty($error)) {
      if ($user->emailExists($email)) {
        $error['email'] = "Email already exists";
      } elseif ($user->registeredByAdmin($fname, $lname, $email, $password)) {
        $msg = urlencode("Account created successfully");
        header("Location: ./customers.php?message=$msg");
        exit();
      } else {
        $error['general'] = "Something went wrong. Please try again.";
      }
    }
  }
}

$pageTitle = 'Add Customer';
$activeNav = 'add_customer';
$headerTitle = 'Add a New Customer';
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg">
  <?php if (!empty($error['general'])): ?>
    <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg"><?php he($error['general']); ?></div>
  <?php endif; ?>
  <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST"
    class="bg-white shadow-sm ring-1 ring-gray-900/5 sm:rounded-xl md:col-span-2">
    <?php csrf_field(); ?>
    <div class="px-4 py-6 sm:p-8">
      <div class="grid grid-cols-1 gap-x-6 gap-y-8 sm:grid-cols-6">
        <div class="sm:col-span-3">
          <label for="first-name" class="block text-sm font-medium leading-6 text-gray-900">First Name</label>
          <input type="text" name="first-name" id="first-name" autocomplete="given-name" required
            class="mt-2 block w-full p-2 text-gray-900 border-0 rounded-md shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-sky-600 sm:text-sm sm:leading-6" />
          <?php if (isset($error['first-name'])): ?><p class="text-red-500 text-sm mt-1"><?php he($error['first-name']); ?></p><?php endif; ?>
        </div>
        <div class="sm:col-span-3">
          <label for="last-name" class="block text-sm font-medium leading-6 text-gray-900">Last Name</label>
          <input type="text" name="last-name" id="last-name" autocomplete="family-name" required
            class="mt-2 block w-full p-2 text-gray-900 border-0 rounded-md shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-sky-600 sm:text-sm sm:leading-6" />
          <?php if (isset($error['last-name'])): ?><p class="text-red-500 text-sm mt-1"><?php he($error['last-name']); ?></p><?php endif; ?>
        </div>
        <div class="sm:col-span-3">
          <label for="email" class="block text-sm font-medium leading-6 text-gray-900">Email Address</label>
          <input type="email" name="email" id="email" autocomplete="email" required
            class="mt-2 block w-full p-2 text-gray-900 border-0 rounded-md shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-sky-600 sm:text-sm sm:leading-6" />
          <?php if (isset($error['email'])): ?><p class="text-red-500 text-sm mt-1"><?php he($error['email']); ?></p><?php endif; ?>
        </div>
        <div class="sm:col-span-3">
          <label for="password" class="block text-sm font-medium leading-6 text-gray-900">Password</label>
          <input type="password" name="password" id="password" autocomplete="new-password" required minlength="8"
            class="mt-2 block w-full p-2 text-gray-900 border-0 rounded-md shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-sky-600 sm:text-sm sm:leading-6" />
          <p class="text-xs text-gray-400 mt-1">Min 8 chars, include uppercase letter and a number.</p>
          <?php if (isset($error['password'])): ?><p class="text-red-500 text-sm mt-1"><?php he($error['password']); ?></p><?php endif; ?>
        </div>
      </div>
    </div>
    <div class="flex items-center justify-end px-4 py-4 border-t gap-x-6 border-gray-900/10 sm:px-8">
      <button type="reset" class="text-sm font-semibold leading-6 text-gray-900">Cancel</button>
      <button type="submit"
        class="px-3 py-2 text-sm font-semibold text-white rounded-md shadow-sm bg-sky-600 hover:bg-sky-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-600">
        Create Customer
      </button>
    </div>
  </form>
</div>

<?php require __DIR__ . '/../app/Views/admin_footer.php'; ?>
