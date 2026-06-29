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

$accounts = $user->getAccounts();
$totalBalance = $balanceManager->getBalance() ?? 0.0;
$typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
$typeIcons = ['checking' => '🏦', 'savings' => '💰', 'credit' => '💳'];

$pageTitle = 'My Accounts';
$activeNav = 'accounts';
$headerTitle = 'My Accounts';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-4">
  <!-- Total Balance -->
  <div class="mb-6 pb-4 border-b border-gray-200">
    <p class="text-sm text-gray-500">Total Balance</p>
    <p class="text-3xl font-bold <?php echo $totalBalance < 0 ? 'text-red-600' : 'text-gray-900'; ?>">
      $<?php echo number_format($totalBalance, 2); ?>
    </p>
  </div>

  <!-- Account Cards -->
  <?php if (empty($accounts)): ?>
    <p class="text-center text-gray-500 py-8">No accounts found.</p>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($accounts as $acc): ?>
        <?php
        $bal = (float)$acc['balance'];
        $icon = $typeIcons[$acc['type']] ?? '🏦';
        $label = $typeLabels[$acc['type']] ?? ucfirst($acc['type']);
        $rate = (float)($acc['interest_rate'] ?? 0);
        $overdraft = (float)($acc['overdraft_limit'] ?? 0);
        $minBalance = (float)($acc['minimum_balance'] ?? 0);
        ?>
        <div class="rounded-xl border border-gray-200 p-5 hover:shadow-md transition-shadow">
          <div class="flex items-center justify-between mb-3">
            <div class="flex items-center gap-3">
              <span class="text-3xl"><?php echo $icon; ?></span>
              <div>
                <h3 class="text-lg font-semibold text-gray-900"><?php echo $label; ?></h3>
                <p class="text-sm text-gray-500 font-mono"><?php echo htmlspecialchars($acc['account_number'] ?? '—'); ?></p>
              </div>
            </div>
            <div class="text-right">
              <p class="text-2xl font-bold <?php echo $bal < 0 ? 'text-red-600' : 'text-gray-900'; ?>">
                $<?php echo number_format($bal, 2); ?>
              </p>
              <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo ($acc['status'] ?? 'active') === 'active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'; ?>">
                <?php he(ucfirst($acc['status'] ?? 'active')); ?>
              </span>
            </div>
          </div>

          <!-- Account details -->
          <div class="flex flex-wrap gap-x-6 gap-y-1 text-xs text-gray-500 mb-3">
            <?php if ($rate > 0): ?>
              <span class="text-emerald-600">📈 <?php echo number_format($rate, 2); ?>% APY</span>
            <?php endif; ?>
            <?php if ($overdraft > 0): ?>
              <span class="text-blue-600">Overdraft limit: $<?php echo number_format($overdraft, 2); ?></span>
            <?php endif; ?>
            <?php if ($minBalance > 0): ?>
              <span class="text-amber-600">Min. balance: $<?php echo number_format($minBalance, 2); ?></span>
            <?php endif; ?>
            <?php if ($bal < 0): ?>
              <span class="text-red-600">⚠️ Overdrawn</span>
            <?php endif; ?>
          </div>

          <!-- Quick Actions -->
          <div class="flex flex-wrap gap-2 mt-3">
            <a href="./dashboard.php?account_id=<?php echo (int)$acc['id']; ?>"
               class="inline-flex items-center px-3 py-1.5 rounded-md text-xs font-medium text-emerald-700 bg-emerald-50 hover:bg-emerald-100 transition-colors">
              View Transactions
            </a>
            <a href="./transfer.php"
               class="inline-flex items-center px-3 py-1.5 rounded-md text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 transition-colors">
              Transfer
            </a>
            <?php if ($acc['type'] === 'checking'): ?>
              <a href="./deposit.php"
                 class="inline-flex items-center px-3 py-1.5 rounded-md text-xs font-medium text-purple-700 bg-purple-50 hover:bg-purple-100 transition-colors">
                Deposit
              </a>
            <?php endif; ?>
            <?php if ($acc['type'] === 'checking'): ?>
              <a href="./withdraw.php"
                 class="inline-flex items-center px-3 py-1.5 rounded-md text-xs font-medium text-amber-700 bg-amber-50 hover:bg-amber-100 transition-colors">
                Withdraw
              </a>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
