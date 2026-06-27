<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\AdminUser;
use Bangubank\Models\User;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$admin_user = new AdminUser($config['filePath'], $pdo, 'database');

if (!$admin_user->adminLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$userId = (int)($_GET['id'] ?? 0);
$customer = $user->getUserById($userId);

if (!$customer || $customer['role'] === 'admin') {
  flash_set('error', 'Customer not found.');
  header('Location: ./customers.php');
  exit;
}

$successMsg = flash_get('success');
$errorMsg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $errorMsg = $csrfErr;
  } else {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_info') {
      $name = trim($_POST['name'] ?? '');
      $email = trim($_POST['email'] ?? '');
      if (empty($name)) {
        $errorMsg = 'Name is required.';
      } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errorMsg = 'Valid email is required.';
      } else {
        if ($user->updateUserByAdmin($userId, $name, $email)) {
          $successMsg = 'Customer information updated.';
          $customer = $user->getUserById($userId);
        } else {
          $errorMsg = 'Failed to update.';
        }
      }
    } elseif ($action === 'toggle_status') {
      $newStatus = $customer['status'] === 'active' ? 'inactive' : 'active';
      if ($user->updateUserStatus($userId, $newStatus)) {
        $successMsg = 'Customer status changed to "' . $newStatus . '".';
        $customer = $user->getUserById($userId);
      } else {
        $errorMsg = 'Failed to update status.';
      }
    }
  }
}

$pageTitle = 'Edit Customer';
$activeNav = 'customers';
$headerTitle = 'Edit: ' . h($customer['name']);
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg">
  <?php if ($successMsg): ?>
    <div class="p-4 mb-4 text-sm text-green-700 bg-green-100 rounded-lg"><?php he($successMsg); ?></div>
  <?php endif; ?>
  <?php if ($errorMsg): ?>
    <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg"><?php he($errorMsg); ?></div>
  <?php endif; ?>

  <div class="px-4 py-6 sm:p-8">
    <div class="mb-8 pb-6 border-b border-gray-200">
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Customer Details</h3>
      <dl class="mt-4 grid grid-cols-1 gap-x-6 gap-y-4 sm:grid-cols-2">
        <div>
          <dt class="text-sm font-medium text-gray-500">Account Number</dt>
          <dd class="mt-1 text-sm text-gray-900"><?php he($customer['account_number'] ?? '—'); ?></dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-gray-500">Balance</dt>
          <dd class="mt-1 text-sm text-gray-900">$<?php echo number_format($customer['balance'] ?? 0, 2); ?></dd>
        </div>
        <div>
          <dt class="text-sm font-medium text-gray-500">Status</dt>
          <dd class="mt-1">
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo ($customer['status'] ?? 'active') === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
              <?php he(ucfirst($customer['status'] ?? 'active')); ?>
            </span>
          </dd>
        </div>
      </dl>
    </div>

    <!-- Update info form -->
    <div class="mb-8 pb-6 border-b border-gray-200">
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Edit Information</h3>
      <form method="POST" class="mt-4 max-w-md space-y-4">
        <?php csrf_field(); ?>
        <input type="hidden" name="action" value="update_info">
        <div>
          <label for="name" class="block text-sm font-medium leading-6 text-gray-900">Full Name</label>
          <input type="text" name="name" id="name" required value="<?php he($customer['name']); ?>"
            class="mt-1 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 p-2 focus:ring-2 focus:ring-inset focus:ring-sky-600 sm:text-sm sm:leading-6" />
        </div>
        <div>
          <label for="email" class="block text-sm font-medium leading-6 text-gray-900">Email</label>
          <input type="email" name="email" id="email" required value="<?php he($customer['email']); ?>"
            class="mt-1 block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 p-2 focus:ring-2 focus:ring-inset focus:ring-sky-600 sm:text-sm sm:leading-6" />
        </div>
        <button type="submit"
          class="rounded-md bg-sky-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-500">
          Update Info
        </button>
      </form>
    </div>

    <!-- Toggle status -->
    <div>
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Account Status</h3>
      <p class="mt-1 text-sm text-gray-500">
        Current status: <strong><?php he(ucfirst($customer['status'] ?? 'active')); ?></strong>
      </p>
      <form method="POST" class="mt-3">
        <?php csrf_field(); ?>
        <input type="hidden" name="action" value="toggle_status">
        <button type="submit"
          class="rounded-md <?php echo ($customer['status'] ?? 'active') === 'active' ? 'bg-red-600 hover:bg-red-500' : 'bg-green-600 hover:bg-green-500'; ?> px-3 py-2 text-sm font-semibold text-white shadow-sm">
          <?php echo ($customer['status'] ?? 'active') === 'active' ? 'Deactivate Account' : 'Activate Account'; ?>
        </button>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/admin_footer.php'; ?>
