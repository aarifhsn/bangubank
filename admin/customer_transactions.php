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
$admin_user = new AdminUser($config['filePath']);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);

if (!$admin_user->adminLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

// RBAC permission check
require_permission($pdo, 'view_transactions');

$filteredEmail = isset($_GET['email']) ? $_GET['email'] : null;
$customer = $filteredEmail ? $user->getUserByEmail($filteredEmail) : null;
$customer_name = '';
if ($customer) {
  $customer_name = !empty($customer['name'])
    ? $customer['name']
    : ($customer['fname'] ?? '') . ' ' . ($customer['lname'] ?? '');
}

if (!$filteredEmail) {
  echo "No email provided.";
  exit;
}

$page = max(1, (int)($_GET['page'] ?? 1));
$result = $accountManagement->getUserTransactionsByEmail($filteredEmail, $page, 25);
$customer_transactions = $result['transactions'];
$pagination = $result;

$pageTitle = 'Transactions of ' . $customer_name;
$activeNav = 'customer_transactions';
$headerTitle = 'Transactions of ' . h($customer_name);
$baseUrl = './customer_transactions.php?email=' . urlencode($filteredEmail);
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg py-8">
  <div class="px-4 sm:px-6 lg:px-8">
    <div class="sm:flex sm:items-center">
      <div class="sm:flex-auto">
        <p class="mt-2 text-sm text-gray-700">
          List of transactions made by <?php he($customer_name); ?> (<?php he($filteredEmail); ?>)
        </p>
      </div>
    </div>
    <div class="mt-8 flow-root">
      <div class="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
        <div class="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
          <table class="min-w-full divide-y divide-gray-300">
            <thead>
              <tr>
                <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">Type</th>
                <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">Receiver/Email</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Amount</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Date</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white">
              <?php if (!empty($customer_transactions)):
                foreach ($customer_transactions as $transaction): ?>
                  <tr>
                    <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm sm:pl-0">
                      <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                        <?php echo $transaction['type'] == 'deposit' ? 'bg-green-100 text-green-800' : ($transaction['type'] == 'withdraw' ? 'bg-red-100 text-red-800' : 'bg-blue-100 text-blue-800'); ?>">
                        <?php he(ucfirst($transaction['type'])); ?>
                      </span>
                    </td>
                    <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm text-gray-800 sm:pl-0">
                      <?php he($transaction['receiver_name']); ?>
                      <span class="block text-xs text-gray-500"><?php he($transaction['receiver_email']); ?></span>
                    </td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm font-medium <?php echo $transaction['type'] == 'deposit' ? 'text-emerald-600' : 'text-red-600'; ?>">
                      <span><?php echo ($transaction['type'] == 'deposit' ? '+' : '-') . ' $' . number_format(abs($transaction['amount']), 2); ?></span>
                    </td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm text-gray-500"><?php he($transaction['date']); ?></td>
                  </tr>
                <?php endforeach;
              else: ?>
                <tr><td colspan="4" class="whitespace-nowrap py-4 text-center text-sm text-gray-500">No transactions found for this user.</td></tr>
              <?php endif; ?>
            </tbody>
          </table>
          <?php require __DIR__ . '/../app/Views/pagination.php'; ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/admin_footer.php'; ?>
