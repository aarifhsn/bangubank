<?php

require __DIR__ . '/../vendor/autoload.php';
$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$accounts = $user->getAccounts();
$typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
$typeIcons = ['checking' => '🏦', 'savings' => '💰', 'credit' => '💳'];
$message = '';
$activeTab = 'external';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $message = $csrfErr;
  } else {
    $formType = $_POST['form_type'] ?? 'external';

    if ($formType === 'external') {
      $activeTab = 'external';
      $receiver_name = $_POST['receiver_name'] ?? '';
      $recipient_email = $_POST['email'] ?? '';
      $amount = $_POST['amount'] ?? 0;

      if (filter_var($recipient_email, FILTER_VALIDATE_EMAIL) && is_numeric($amount) && $amount > 0) {
        $amount = (float) $amount;
        if ($accountManagement->transfer($receiver_name, $recipient_email, $amount)) {
          $newBalance = $balanceManager->getBalance();
          flash_set('receipt', "Transfer of \$$amount to $recipient_email was successful. New balance: \$$newBalance.");
          header('Location: ./dashboard.php');
          exit;
        } else {
          $message = "Failed to transfer. Please check your balance and try again.";
        }
      } else {
        $message = "Please enter a valid email and positive amount.";
      }
    } elseif ($formType === 'internal') {
      $activeTab = 'internal';
      $fromAccountId = (int) ($_POST['from_account_id'] ?? 0);
      $toAccountId = (int) ($_POST['to_account_id'] ?? 0);
      $amount = $_POST['amount'] ?? 0;

      if (!$fromAccountId || !$toAccountId) {
        $message = "Please select both source and destination accounts.";
      } elseif ($fromAccountId === $toAccountId) {
        $message = "Source and destination accounts must be different.";
      } elseif (!is_numeric($amount) || $amount <= 0) {
        $message = "Please enter a positive amount.";
      } else {
        $amount = (float) $amount;
        if ($accountManagement->internalTransfer($fromAccountId, $toAccountId, $amount)) {
          $newBalance = $balanceManager->getBalance();
          flash_set('receipt', "Internal transfer of \$$amount was successful. New balance: \$$newBalance.");
          header('Location: ./dashboard.php');
          exit;
        } else {
          $message = "Failed to transfer. Please check your balance and try again.";
        }
      }
    }
  }
}

// Prepare accounts data for Alpine.js
$accountsJson = json_encode(array_map(function ($a) use ($typeLabels, $typeIcons) {
  return [
    'id' => (int) $a['id'],
    'type' => $a['type'],
    'label' => ($typeLabels[$a['type']] ?? ucfirst($a['type'])),
    'icon' => $typeIcons[$a['type']] ?? '🏦',
    'number' => $a['account_number'] ?? '',
    'shortNum' => '••••' . substr($a['account_number'] ?? '', -4),
    'balance' => (float) $a['balance'],
    'overdraft' => (float) ($a['overdraft_limit'] ?? 0),
  ];
}, $accounts));

$pageTitle = 'Transfer';
$activeNav = 'transfer';
$headerTitle = 'Transfer Balance';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-2" x-data='{
  tab: "<?php echo $activeTab; ?>",
  accounts: <?php echo $accountsJson; ?>,
  fromId: <?php echo (int) ($accounts[0]['id'] ?? 0); ?>,
  toId: <?php echo (int) ($accounts[1]['id'] ?? 0); ?>,
  get fromAcc() { return this.accounts.find(a => a.id === this.fromId); },
  get toAcc() { return this.accounts.find(a => a.id === this.toId); },
  get toOptions() { return this.accounts.filter(a => a.id !== this.fromId); },
  get fromOptions() { return this.accounts.filter(a => a.id !== this.toId); }
}'>
  <!-- Tab Buttons -->
  <div class="flex border-b border-gray-200 mb-4">
    <button @click="tab = 'external'"
      :class="tab === 'external' ? 'border-emerald-500 text-emerald-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
      class="flex-1 py-3 px-4 text-sm font-medium text-center border-b-2 transition-colors">
      Send to Someone
    </button>
    <button @click="tab = 'internal'"
      :class="tab === 'internal' ? 'border-emerald-500 text-emerald-600' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300'"
      class="flex-1 py-3 px-4 text-sm font-medium text-center border-b-2 transition-colors">
      Between My Accounts
    </button>
  </div>

  <?php if ($message): ?>
    <div class="mb-4 p-3 text-sm text-red-700 bg-red-100 rounded-lg"><?php he($message); ?></div>
  <?php endif; ?>

  <!-- External Transfer Tab -->
  <div x-show="tab === 'external'" x-transition>
    <div class="px-4 py-5 sm:p-6">
      <h3 class="text-lg font-semibold leading-6 text-gray-800 mb-4">Send Money to Someone</h3>
      <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_type" value="external" />
        <input type="text" name="receiver_name" id="receiver_name"
          class="block w-full ring-0 outline-none py-2 text-gray-800 border-b placeholder:text-gray-400 md:text-2xl"
          placeholder="Recipient's Name (optional)" />
        <div class="relative mt-4 md:mt-6">
          <input type="email" name="email" id="email"
            class="block w-full ring-0 outline-none py-2 text-gray-800 border-b placeholder:text-gray-400 md:text-2xl"
            placeholder="Recipient's Email Address" required />
        </div>
        <div class="relative mt-4 md:mt-6">
          <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-0">
            <span class="text-gray-400 md:text-2xl">$</span>
          </div>
          <input type="number" step="0.01" min="0.01" name="amount" id="amount"
            class="block w-full ring-0 outline-none pl-4 py-2 md:pl-8 text-gray-800 border-b border-b-emerald-500 placeholder:text-gray-400 md:text-2xl"
            placeholder="0.00" required />
        </div>
        <div class="mt-5">
          <button type="submit"
            class="w-full px-6 py-3.5 text-base font-medium text-white bg-emerald-600 hover:bg-emerald-800 focus:ring-4 focus:outline-none focus:ring-emerald-300 rounded-lg md:text-lg text-center">
            Send Transfer
          </button>
        </div>
      </form>
    </div>
  </div>

  <!-- Internal Transfer Tab -->
  <div x-show="tab === 'internal'" x-transition>
    <div class="px-4 py-5 sm:p-6">
      <h3 class="text-lg font-semibold leading-6 text-gray-800 mb-4">Transfer Between Your Accounts</h3>
      <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST">
        <?php csrf_field(); ?>
        <input type="hidden" name="form_type" value="internal" />

        <div class="mb-4">
          <label for="from_account_id" class="block text-sm font-medium text-gray-700 mb-1">From</label>
          <select name="from_account_id" id="from_account_id" x-model.number="fromId"
            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
            <template x-for="acc in fromOptions" :key="acc.id">
              <option :value="acc.id"
                x-text="acc.icon + ' ' + acc.label + ' ' + acc.shortNum + ' ($' + acc.balance.toFixed(2) + ')'">
              </option>
            </template>
          </select>
          <p class="text-xs text-gray-500 mt-1" x-show="fromAcc">
            Available: $<span x-text="((fromAcc?.balance || 0) + (fromAcc?.overdraft || 0)).toFixed(2)"></span>
          </p>
        </div>

        <div class="mb-4">
          <label for="to_account_id" class="block text-sm font-medium text-gray-700 mb-1">To</label>
          <select name="to_account_id" id="to_account_id" x-model.number="toId"
            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
            <template x-for="acc in toOptions" :key="acc.id">
              <option :value="acc.id"
                x-text="acc.icon + ' ' + acc.label + ' ' + acc.shortNum + ' ($' + acc.balance.toFixed(2) + ')'">
              </option>
            </template>
          </select>
        </div>

        <div class="relative mt-4">
          <div class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-0">
            <span class="text-gray-400 md:text-2xl">$</span>
          </div>
          <input type="number" step="0.01" min="0.01" name="amount" id="internal_amount"
            class="block w-full ring-0 outline-none pl-4 py-2 md:pl-8 text-gray-800 border-b border-b-emerald-500 placeholder:text-gray-400 md:text-2xl"
            placeholder="0.00" required />
        </div>

        <div class="mt-5">
          <button type="submit"
            class="w-full px-6 py-3.5 text-base font-medium text-white bg-emerald-600 hover:bg-emerald-800 focus:ring-4 focus:outline-none focus:ring-emerald-300 rounded-lg md:text-lg text-center">
            Transfer Funds
          </button>
        </div>
      </form>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>