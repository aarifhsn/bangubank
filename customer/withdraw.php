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

$accounts = $user->getAccounts();
$typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $message = $csrfErr;
  } else {
    $amount = $_POST['amount'];
    $accountId = (int) ($_POST['account_id'] ?? 0) ?: null;

    // Validate account belongs to user
    if ($accountId) {
      $selectedAccount = $user->getAccountById($accountId);
      if (!$selectedAccount) {
        $message = "Invalid account selected.";
      }
    }

    if (!$message && is_numeric($amount) && $amount > 0) {
      $amount = (float) $amount;
      if ($accountManagement->withdraw($user->getName(), $user->getEmail(), $amount, $accountId)) {
        $newBalance = $balanceManager->getBalance();
        flash_set('receipt', "Withdrawal of \$$amount was successful. New balance: \$$newBalance.");
        header('Location: ./dashboard.php');
        exit;
      } else {
        $message = "Failed to withdraw. Please check your balance or try again.";
      }
    } else {
      $message = "Invalid amount. Please enter a positive number.";
    }
  }
}

$pageTitle = 'Withdraw';
$activeNav = 'withdraw';
$headerTitle = 'Withdraw Balance';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-2">
  <dl class="mx-auto grid grid-cols-1 gap-px sm:grid-cols-2 lg:grid-cols-4">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-2 bg-white px-4 py-10 sm:px-6 xl:px-8">
      <dt class="text-sm font-medium leading-6 text-gray-500">Total Balance</dt>
      <dd class="w-full flex-none text-3xl font-medium leading-10 tracking-tight text-gray-900">
        $<?php echo number_format((float) $balanceManager->getBalance(), 2); ?></dd>
    </div>
  </dl>
  <hr />
  <div class="sm:rounded-lg">
    <div class="px-4 py-5 sm:p-6">
      <h3 class="text-lg font-semibold leading-6 text-gray-800">Withdraw Money From Your Account</h3>
      <?php if ($message): ?>
        <div class="mt-2 text-sm text-red-500"><?php he($message); ?></div><?php endif; ?>
      <div class="mt-4 text-sm text-gray-500">
        <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST">
          <?php csrf_field(); ?>
          <?php if (count($accounts) > 1): ?>
            <div class="mb-4" x-data='{
            accounts: <?php echo json_encode(array_map(function ($a) use ($typeLabels) {
              return [
                'id' => (int) $a['id'],
                'label' => ($typeLabels[$a['type']] ?? ucfirst($a['type'])) . ' — ••••' . substr($a['account_number'], -4),
                'balance' => (float) $a['balance'],
                'overdraft' => (float) ($a['overdraft_limit'] ?? 0),
                'minimum' => (float) ($a['minimum_balance'] ?? 0),
                'type' => $a['type']
              ];
            }, $accounts)); ?>,
            selected: <?php echo (int) ($accounts[0]['id']); ?>,
            get selectedAccount() { return this.accounts.find(a => a.id === this.selected) || this.accounts[0]; },
            get available() { let a = this.selectedAccount; let avail = a.balance + (a.type === "checking" ? a.overdraft : 0) - a.minimum; return Math.max(0, avail); }
          }'>
              <label for="account_id" class="block text-sm font-medium text-gray-700 mb-1">Withdraw from</label>
              <select name="account_id" id="account_id" x-model.number="selected"
                class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
                <template x-for="acc in accounts" :key="acc.id">
                  <option :value="acc.id" x-text="acc.label + ' ($' + acc.balance.toFixed(2) + ')'"></option>
                </template>
              </select>
              <p class="text-xs text-gray-500 mt-1">
                Available: <span class="font-semibold" x-text="'$' + available.toFixed(2)"></span>
                <template x-if="selectedAccount.minimum > 0">
                  <span> · Min. balance: <span x-text="'$' + selectedAccount.minimum.toFixed(2)"></span></span>
                </template>
                <template x-if="selectedAccount.overdraft > 0">
                  <span> · Overdraft: up to $<span x-text="selectedAccount.overdraft.toFixed(2)"></span></span>
                </template>
              </p>
            </div>
          <?php else: ?>
            <input type="hidden" name="account_id" value="<?php echo $accounts[0]['id'] ?? ''; ?>" />
          <?php endif; ?>
          <div class="relative mt-2 rounded-md">
            <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-0">
              <span class="text-gray-400 sm:text-4xl">$</span>
            </div>
            <input type="number" step="0.01" min="0.01" name="amount" id="amount"
              class="block w-full ring-0 outline-none text-xl pl-4 py-2 sm:pl-8 text-gray-800 border-b border-b-emerald-500 placeholder:text-gray-400 sm:text-4xl"
              placeholder="0.00" required />
          </div>
          <div class="mt-5">
            <button type="submit"
              class="w-full px-6 py-3.5 text-base font-medium text-white bg-emerald-600 hover:bg-emerald-800 focus:ring-4 focus:outline-none focus:ring-emerald-300 rounded-lg sm:text-xl text-center">
              Proceed
            </button>
          </div>
        </form>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>