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
$accounts = $user->getAccounts();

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
          <dt class="text-sm font-medium text-gray-500">Member Since</dt>
          <dd class="mt-1 text-sm text-gray-900"><?php
            if (!empty($loggedInUser['created_at'])) {
                $d = DateTime::createFromFormat('Y-m-d H:i:s', $loggedInUser['created_at']);
                he($d ? $d->format('M d, Y') : $loggedInUser['created_at']);
            } else {
                echo '—';
            }
          ?></dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-gray-500">Status</dt>
          <dd class="mt-1 text-sm">
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo ($loggedInUser['status'] ?? 'active') === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
              <?php he(ucfirst($loggedInUser['status'] ?? 'active')); ?>
            </span>
          </dd>
        </div>
      </dl>

      <!-- Accounts Table -->
      <?php if (!empty($accounts)): ?>
      <div class="mt-4">
        <h4 class="text-sm font-medium text-gray-500 mb-2">Your Accounts</h4>
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200 border border-gray-200 rounded-lg">
            <thead class="bg-gray-50">
              <tr>
                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Account Number</th>
                <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Balance</th>
                <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200">
              <?php foreach ($accounts as $acc): ?>
                <tr class="hover:bg-gray-50">
                  <td class="px-4 py-2 text-sm font-medium text-gray-900">
                    <?php
                    $icons = ['checking' => '🏦', 'savings' => '💰', 'credit' => '💳'];
                    $labels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
                    echo ($icons[$acc['type']] ?? '🏦') . ' ' . ($labels[$acc['type']] ?? ucfirst($acc['type']));
                    ?>
                  </td>
                  <td class="px-4 py-2 text-sm text-gray-700 font-mono"><?php echo htmlspecialchars($acc['account_number'] ?? '—'); ?></td>
                  <td class="px-4 py-2 text-sm text-gray-900 text-right font-medium">$<?php echo number_format((float)$acc['balance'], 2); ?></td>
                  <td class="px-4 py-2 text-center">
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo ($acc['status'] ?? 'active') === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                      <?php he(ucfirst($acc['status'] ?? 'active')); ?>
                    </span>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <?php endif; ?>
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
    <div class="mb-6 pb-6 border-b border-gray-200">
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

    <!-- Two-Factor Authentication -->
    <div>
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Two-Factor Authentication</h3>
      <?php
        $twoFaEnabled = $user->isTwoFactorEnabled($loggedInUser['id']);
      ?>
      <div class="mt-3 flex items-center justify-between p-4 rounded-lg border border-gray-200">
        <div class="flex items-center gap-3">
          <span class="text-2xl"><?php echo $twoFaEnabled ? '🛡️' : '🔓'; ?></span>
          <div>
            <p class="text-sm font-medium text-gray-900">
              <?php echo $twoFaEnabled ? 'Enabled' : 'Disabled'; ?>
            </p>
            <p class="text-xs text-gray-500">
              <?php echo $twoFaEnabled ? 'Your account is protected with an authenticator app.' : 'Add an extra layer of security to your account.'; ?>
            </p>
          </div>
        </div>
        <a href="./two_factor.php"
           class="rounded-md <?php echo $twoFaEnabled ? 'bg-gray-100 text-gray-700 hover:bg-gray-200' : 'bg-emerald-600 text-white hover:bg-emerald-500'; ?> px-4 py-2 text-sm font-semibold shadow-sm transition-colors">
          <?php echo $twoFaEnabled ? 'Manage' : 'Enable'; ?>
        </a>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
