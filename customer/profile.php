<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\BalanceManager;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$loggedInUser = $user->getLoggedInUser();
$successMsg = '';
$errorMsg = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
  if (!csrf_validate($csrfErr)) {
    $errorMsg = $csrfErr;
  } elseif ($_POST['action'] === 'profile') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    if (empty($name)) {
      $errorMsg = 'Name is required.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
      $errorMsg = 'Valid email is required.';
    } else {
      if ($user->updateProfile($loggedInUser['id'], $name, $email)) {
        $_SESSION['name'] = $name;
        $_SESSION['email'] = $email;
        $successMsg = 'Profile updated successfully.';
        $loggedInUser = $user->getLoggedInUser(); // refresh
      } else {
        $errorMsg = 'Failed to update profile.';
      }
    }
  } elseif ($_POST['action'] === 'password') {
    $old = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    $result = $user->changePassword($loggedInUser['id'], $old, $new);
    if ($result === true) {
      $successMsg = 'Password changed successfully.';
    } else {
      $errorMsg = $result;
    }
  }
}

$pageTitle = 'My Profile';
$activeNav = 'profile';
$headerTitle = 'My Profile';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-2">
  <?php if ($successMsg): ?>
    <div class="p-4 mb-4 text-sm text-green-700 bg-green-100 rounded-lg"><?php he($successMsg); ?></div>
  <?php endif; ?>
  <?php if ($errorMsg): ?>
    <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg"><?php he($errorMsg); ?></div>
  <?php endif; ?>

  <div class="px-4 py-6 sm:px-6">
    <div class="mb-6 pb-6 border-b border-gray-200">
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Account Information</h3>
      <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
        <div>
          <dt class="text-sm font-medium text-gray-500">Account Number</dt>
          <dd class="mt-1 text-sm text-gray-900"><?php he($loggedInUser['account_number'] ?? '—'); ?></dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-gray-500">Member Since</dt>
          <dd class="mt-1 text-sm text-gray-900"><?php he($loggedInUser['id'] ? 'Registered' : '—'); ?></dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-gray-500">Account Status</dt>
          <dd class="mt-1 text-sm">
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo ($loggedInUser['status'] ?? 'active') === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
              <?php he(ucfirst($loggedInUser['status'] ?? 'active')); ?>
            </span>
          </dd>
        </div>
      </dl>
    </div>

    <!-- Update Profile Form -->
    <div class="mb-6 pb-6 border-b border-gray-200">
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Edit Profile</h3>
      <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST" class="mt-4 max-w-md space-y-4">
        <?php csrf_field(); ?>
        <input type="hidden" name="action" value="profile">
        <div>
          <label for="name" class="block text-sm font-medium leading-6 text-gray-900">Full Name</label>
          <input type="text" name="name" id="name" required value="<?php he($loggedInUser['name'] ?? ''); ?>"
            class="mt-1 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 sm:text-sm sm:leading-6 p-2" />
        </div>
        <div>
          <label for="email" class="block text-sm font-medium leading-6 text-gray-900">Email</label>
          <input type="email" name="email" id="email" required value="<?php he($loggedInUser['email'] ?? ''); ?>"
            class="mt-1 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 sm:text-sm sm:leading-6 p-2" />
        </div>
        <button type="submit"
          class="rounded-md bg-emerald-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
          Update Profile
        </button>
      </form>
    </div>

    <!-- Change Password Form -->
    <div>
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Change Password</h3>
      <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST" class="mt-4 max-w-md space-y-4">
        <?php csrf_field(); ?>
        <input type="hidden" name="action" value="password">
        <div>
          <label for="current_password" class="block text-sm font-medium leading-6 text-gray-900">Current Password</label>
          <input type="password" name="current_password" id="current_password" required
            class="mt-1 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 sm:text-sm sm:leading-6 p-2" />
        </div>
        <div>
          <label for="new_password" class="block text-sm font-medium leading-6 text-gray-900">New Password</label>
          <input type="password" name="new_password" id="new_password" required minlength="8"
            class="mt-1 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-emerald-600 sm:text-sm sm:leading-6 p-2" />
          <p class="text-xs text-gray-400 mt-1">Min 8 chars, include uppercase letter and a number.</p>
        </div>
        <button type="submit"
          class="rounded-md bg-emerald-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-emerald-600">
          Change Password
        </button>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
