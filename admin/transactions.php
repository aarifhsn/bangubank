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
require_permission($pdo, 'view_transactions');

$page = max(1, (int)($_GET['page'] ?? 1));
$result = $accountManagement->getTransactions($page, 25);
$transactions = $result['transactions'];
$pagination = $result;

$pageTitle = 'All Transactions';
$activeNav = 'transactions';
$headerTitle = 'Transactions';
$baseUrl = './transactions.php';
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg py-8">
  <div class="px-4 sm:px-6 lg:px-8">
    <div class="sm:flex sm:items-center">
      <div class="sm:flex-auto">
        <p class="mt-2 text-sm text-gray-700">List of transactions made by the customers.</p>
      </div>
    </div>
    <div class="mt-8 flow-root">
      <div class="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
        <div class="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
          <table class="min-w-full divide-y divide-gray-300">
            <thead>
              <tr>
                <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">Customer Name</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Email</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Amount</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Date</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white">
              <?php if (!empty($transactions)):
                foreach ($transactions as $transaction): ?>
                  <tr>
                    <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm text-gray-800 sm:pl-0"><?php he($transaction['receiver_name']); ?></td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm font-medium text-red-600"><?php he($transaction['receiver_email']); ?></td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm font-medium <?php echo $transaction['type'] == 'deposit' ? 'text-emerald-600' : 'text-red-600'; ?>">
                      <span><?php echo ($transaction['type'] == 'deposit' ? '+' : '-') . ' $' . number_format(abs($transaction['amount'])); ?></span>
                    </td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm text-gray-500"><?php he($transaction['date']); ?></td>
                  </tr>
                <?php endforeach;
              else: ?>
                <tr><td colspan="4" class="whitespace-nowrap py-4 pl-4 pr-3 text-sm text-gray-800 sm:pl-0">No transactions found.</td></tr>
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
