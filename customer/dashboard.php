<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$email = $_SESSION['email'];
$loggedInUser = $user->getLoggedInUser();

$page = max(1, (int)($_GET['page'] ?? 1));
$allTransactions = $accountManagement->getTransactions($page, 15);
$transactions = $allTransactions['transactions'];
$pagination = $allTransactions;

// Filter and calculate running balance
// Reverse chronological — walk backwards to compute running balance
// Start from the current balance and reverse the operations
$currentBalance = (float)($loggedInUser['balance'] ?? 0);
$userTransactions = [];
$runningBalance = $currentBalance;

foreach ($transactions as $t) {
  if ($t['sender_email'] === $email || $t['receiver_email'] === $email) {
    // Determine direction
    $isOutgoing = ($t['type'] === 'withdraw') ||
                  ($t['type'] === 'transfer' && $t['sender_email'] === $email);
    $isIncoming = ($t['type'] === 'deposit') ||
                  ($t['type'] === 'transfer' && $t['receiver_email'] === $email);

    // Compute what balance was BEFORE this transaction
    // Current view shows transactions in DESC date order
    // So we start from current balance and "undo" each transaction
    if ($isIncoming) {
      $runningBefore = $runningBalance - (float)$t['amount'];
    } elseif ($isOutgoing) {
      $runningBefore = $runningBalance + (float)$t['amount'];
    } else {
      $runningBefore = $runningBalance;
    }

    // Show running balance as what it was after the transaction completed
    // Since we're going backwards, $runningBefore is actually the balance before
    // the current row's transaction happened. Running balance = balance after the tx.
    // For the first row (most recent), the running balance = current balance
    // $runningBalance is already correct for "after this transaction"
    $t['running_balance'] = $runningBalance;
    $t['direction'] = $isIncoming ? 'in' : ($isOutgoing ? 'out' : 'unknown');

    // Now update running for next iteration
    $runningBalance = $runningBefore;
    $userTransactions[] = $t;
  }
}

// Confirmation receipt from flash message
$receipt = flash_get('receipt');

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$headerTitle = 'Howdy, ' . $user->getName() . ' 👋';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-2">
  <?php if ($receipt): ?>
    <div class="p-4 mb-4 text-sm bg-emerald-50 border border-emerald-200 rounded-lg">
      <h4 class="font-semibold text-emerald-800 mb-1">✅ Transaction Receipt</h4>
      <p class="text-emerald-700"><?php he($receipt); ?></p>
    </div>
  <?php endif; ?>

  <dl class="mx-auto grid grid-cols-1 gap-px sm:grid-cols-2 lg:grid-cols-4">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2 bg-white px-4 py-10 sm:px-6 xl:px-8">
      <dt class="text-sm font-medium leading-6 text-gray-500">Current Balance</dt>
      <dd class="w-full flex-none text-3xl font-medium leading-10 tracking-tight text-gray-900">$<?php echo number_format($currentBalance, 2); ?></dd>
    </div>
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2 bg-white px-4 py-10 sm:px-6 xl:px-8">
      <dt class="text-sm font-medium leading-6 text-gray-500">Account Number</dt>
      <dd class="w-full flex-none text-xl font-medium leading-10 tracking-tight text-gray-900"><?php he($loggedInUser['account_number'] ?? '—'); ?></dd>
    </div>
  </dl>

  <div class="px-4 sm:px-6 lg:px-8">
    <div class="sm:flex sm:items-center">
      <div class="sm:flex-auto">
        <p class="mt-2 text-sm text-gray-700">Your recent transactions.</p>
      </div>
    </div>
    <div class="mt-8 flow-root">
      <div class="-mx-4 -my-2 overflow-x-auto sm:-mx-6 lg:-mx-8">
        <div class="inline-block min-w-full py-2 align-middle sm:px-6 lg:px-8">
          <table class="min-w-full divide-y divide-gray-300">
            <thead>
              <tr>
                <th scope="col" class="whitespace-nowrap py-3.5 pl-4 pr-3 text-left text-sm font-semibold text-gray-900 sm:pl-0">Type</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Details</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Amount</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Balance</th>
                <th scope="col" class="whitespace-nowrap px-2 py-3.5 text-left text-sm font-semibold text-gray-900">Date</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-200 bg-white">
              <?php if (!empty($userTransactions)):
                foreach ($userTransactions as $t): ?>
                  <tr>
                    <td class="whitespace-nowrap py-4 pl-4 pr-3 text-sm sm:pl-0">
                      <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                        <?php echo $t['direction'] === 'in' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                        <?php echo $t['direction'] === 'in' ? 'Credit' : 'Debit'; ?>
                      </span>
                    </td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm">
                      <span class="text-gray-800 font-medium"><?php he(ucfirst($t['type'])); ?></span>
                      <?php if ($t['type'] === 'transfer'): ?>
                        <span class="block text-xs text-gray-500">
                          <?php echo $t['direction'] === 'out' ? 'To: ' : 'From: '; ?>
                          <?php he($t['direction'] === 'out' ? $t['receiver_email'] : $t['sender_email']); ?>
                        </span>
                      <?php endif; ?>
                    </td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm font-medium <?php echo $t['direction'] === 'in' ? 'text-emerald-600' : 'text-red-600'; ?>">
                      <?php echo ($t['direction'] === 'in' ? '+' : '-') . ' $' . number_format((float)$t['amount'], 2); ?>
                    </td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm text-gray-500">$<?php echo number_format((float)$t['running_balance'], 2); ?></td>
                    <td class="whitespace-nowrap px-2 py-4 text-sm text-gray-500"><?php he($t['date']); ?></td>
                  </tr>
                <?php endforeach;
              else: ?>
                <tr><td colspan="5" class="whitespace-nowrap py-8 text-center text-sm text-gray-400">No transactions yet. <a href="./deposit.php" class="text-emerald-600 hover:underline">Make your first deposit</a></td></tr>
              <?php endif; ?>
            </tbody>
          </table>
          <?php
            $pagination = $allTransactions;
            $baseUrl = './dashboard.php';
            require __DIR__ . '/../app/Views/pagination.php';
          ?>
        </div>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
