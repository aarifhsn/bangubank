<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\AdminUser;
use Bangubank\Models\User;
use Bangubank\Models\AuditLog;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$auditLog = new AuditLog($pdo);
$admin_user = new AdminUser($config['filePath'], $pdo, 'database');

if (!$admin_user->adminLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

// RBAC permission check
require_permission($pdo, 'view_customers');

// Search support
$searchQuery = trim($_GET['search'] ?? '');
if ($searchQuery) {
  $users = $user->searchCustomers($searchQuery);
} else {
  $users = $user->getAllUsers();
  $users = array_filter($users, function ($usr) {
    return $usr['role'] !== 'admin';
  });
  $users = array_reverse($users);
}

$pageTitle = 'All Customers';
$activeNav = 'customers';
$headerTitle = 'Customers';
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg py-8">
  <div class="px-4 sm:px-6 lg:px-8">
    <div class="sm:flex sm:items-center sm:justify-between">
      <div class="sm:flex-auto">
        <p class="mt-2 text-sm text-gray-600">
          A list of all the customers including their name, email and profile picture.
        </p>
      </div>
      <div class="mt-4 sm:mt-0 sm:flex sm:gap-3 sm:items-center">
        <!-- Search form -->
        <form method="GET" action="" class="flex gap-2">
          <input type="text" name="search" placeholder="Search by name or email..."
            value="<?php he($searchQuery); ?>"
            class="block rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-sky-600 sm:text-sm sm:leading-6 p-2" />
          <button type="submit"
            class="rounded-md bg-sky-600 px-3 py-2 text-sm font-semibold text-white shadow-sm hover:bg-sky-500">
            Search
          </button>
        </form>
        <a href="./add_customer.php" type="button"
          class="block px-3 py-2 text-sm font-semibold text-center text-white rounded-md shadow-sm bg-sky-600 hover:bg-sky-500">
          Add Customer
        </a>
      </div>
    </div>
    <div class="flow-root mt-8">
      <div class="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
        <ul role="list" class="divide-y divide-gray-100">
          <?php if (empty($users)): ?>
            <li class="px-4 py-8 text-center text-gray-500">No customers found.</li>
          <?php endif; ?>
          <?php
          foreach ($users as $customer) {
            $customer_name = !empty($customer['name'])
              ? $customer['name']
              : ($customer['fname'] ?? '') . ' ' . ($customer['lname'] ?? '');
            $customer_email = $customer['email'];
            $customer_status = $customer['status'] ?? 'active';
            if (!empty($customer_name)):
              $colors = ['bg-sky-500','bg-gray-500','bg-red-500','bg-green-500','bg-yellow-500',
                         'bg-blue-500','bg-indigo-500','bg-purple-500','bg-pink-500','bg-orange-500'];
            $custBalance = $user->getTotalBalanceByUserId((int)$customer['id']);
            $suspiciousCount = $auditLog->getSuspiciousActivityCount((int)$customer['id']);
          ?>
            <li class="relative flex justify-between px-4 py-5 gap-x-6 hover:bg-gray-50 sm:px-6 lg:px-8">
              <div class="flex gap-x-4">
                <span class="inline-flex items-center justify-center w-12 h-12 rounded-full <?php echo $colors[array_rand($colors)]; ?>">
                  <span class="text-xl font-medium leading-none text-white">
                    <?php
                      $name_parts = explode(' ', $customer_name);
                      echo h(ucfirst($name_parts[0][0] ?? '') . ucfirst($name_parts[1][0] ?? ''));
                    ?>
                  </span>
                </span>
                <div class="flex-auto min-w-0">
                  <p class="text-sm font-semibold leading-6 text-gray-900">
                    <a href="./customer_transactions.php?email=<?php echo urlencode($customer_email); ?>">
                      <span class="absolute inset-x-0 bottom-0 -top-px"></span>
                      <?php he(ucfirst($customer_name)); ?>
                    </a>
                    <?php if ($customer_status !== 'active'): ?>
                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 ml-2"><?php he($customer_status); ?></span>
                    <?php endif; ?>
                    <?php if ($suspiciousCount > 0): ?>
                      <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-800 ml-2" title="Suspicious activity detected in last 24h">⚠️ <?php echo $suspiciousCount; ?> alert<?php echo $suspiciousCount > 1 ? 's' : ''; ?></span>
                    <?php endif; ?>
                  </p>
                  <p class="flex mt-1 text-xs leading-5 text-gray-500">
                    <a href="./customer_transactions.php?email=<?php echo urlencode($customer_email); ?>"
                       class="relative truncate hover:underline"><?php he(strtolower($customer_email)); ?></a>
                  </p>
                </div>
              </div>
              <div class="flex items-center gap-4">
                <span class="text-sm font-medium <?php echo $custBalance < 0 ? 'text-red-600' : 'text-gray-900'; ?>">
                  $<?php echo number_format($custBalance, 2); ?>
                </span>
                <a href="./edit_customer.php?id=<?php echo (int)$customer['id']; ?>"
                   class="text-xs font-medium text-sky-600 hover:text-sky-500">Edit</a>
              </div>
            </li>
          <?php endif; } ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/admin_footer.php'; ?>
