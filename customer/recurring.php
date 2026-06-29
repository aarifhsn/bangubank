<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\BalanceManager;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\RecurringTransfer;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);
$recurringTransfer = new RecurringTransfer($pdo, $user, $accountManagement);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$userId = $user->getLoggedInUserID();
$accounts = $user->getAccounts();
$typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
$typeIcons = ['checking' => '🏦', 'savings' => '💰', 'credit' => '💳'];
$message = '';
$isError = false;

// Handle POST actions (create, cancel, pause, resume)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $message = $csrfErr;
    $isError = true;
  } else {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
      $fromAccountId = (int) ($_POST['from_account_id'] ?? 0);
      $toAccountId = (int) ($_POST['to_account_id'] ?? 0);
      $amount = (float) ($_POST['amount'] ?? 0);
      $frequency = $_POST['frequency'] ?? 'monthly';

      if (!$fromAccountId || !$toAccountId || $fromAccountId === $toAccountId) {
        $message = 'Please select different source and destination accounts.';
        $isError = true;
      } elseif ($amount <= 0) {
        $message = 'Please enter a positive amount.';
        $isError = true;
      } elseif (!in_array($frequency, ['weekly', 'biweekly', 'monthly'])) {
        $message = 'Invalid frequency selected.';
        $isError = true;
      } else {
        // Verify both accounts belong to user
        $from = $user->getAccountById($fromAccountId);
        $to = $user->getAccountById($toAccountId);
        if (!$from || !$to) {
          $message = 'Invalid account selected.';
          $isError = true;
        } else {
          $id = $recurringTransfer->create($userId, $fromAccountId, $toAccountId, $amount, $frequency);
          if ($id) {
            flash_set('receipt', "Recurring transfer #$id created successfully.");
            header('Location: ./recurring.php');
            exit;
          } else {
            $message = 'Failed to create recurring transfer.';
            $isError = true;
          }
        }
      }
    } elseif ($action === 'cancel') {
      $id = (int) ($_POST['id'] ?? 0);
      if ($recurringTransfer->cancel($id, $userId)) {
        flash_set('receipt', 'Recurring transfer cancelled.');
      } else {
        flash_set('error', 'Failed to cancel recurring transfer.');
      }
      header('Location: ./recurring.php');
      exit;
    } elseif ($action === 'pause') {
      $id = (int) ($_POST['id'] ?? 0);
      if ($recurringTransfer->pause($id, $userId)) {
        flash_set('receipt', 'Recurring transfer paused.');
      } else {
        flash_set('error', 'Failed to pause recurring transfer.');
      }
      header('Location: ./recurring.php');
      exit;
    } elseif ($action === 'resume') {
      $id = (int) ($_POST['id'] ?? 0);
      if ($recurringTransfer->resume($id, $userId)) {
        flash_set('receipt', 'Recurring transfer resumed.');
      } else {
        flash_set('error', 'Failed to resume recurring transfer.');
      }
      header('Location: ./recurring.php');
      exit;
    }
  }
}

$transfers = $recurringTransfer->getByUser($userId);
$receipt = flash_get('receipt');
$error = flash_get('error');

$statusColors = [
  'active' => 'bg-green-100 text-green-800',
  'paused' => 'bg-yellow-100 text-yellow-800',
  'cancelled' => 'bg-gray-100 text-gray-600',
];
$statusLabels = [
  'active' => 'Active',
  'paused' => 'Paused',
  'cancelled' => 'Cancelled',
];
$frequencyLabels = [
  'weekly' => 'Weekly',
  'biweekly' => 'Biweekly',
  'monthly' => 'Monthly',
];

// Prepare accounts for Alpine.js
$accountsJson = json_encode(array_map(function ($a) use ($typeLabels, $typeIcons) {
  return [
    'id' => (int) $a['id'],
    'label' => ($typeLabels[$a['type']] ?? ucfirst($a['type'])) . ' — ••••' . substr($a['account_number'] ?? '', -4),
    'icon' => $typeIcons[$a['type']] ?? '🏦',
    'balance' => (float) $a['balance'],
  ];
}, $accounts));

$pageTitle = 'Recurring Transfers';
$activeNav = 'recurring';
$headerTitle = 'Recurring Transfers';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-4" x-data='{
  accounts: <?php echo $accountsJson; ?>,
  fromId: <?php echo (int) ($accounts[0]['id'] ?? 0); ?>,
  toId: <?php echo (int) ($accounts[1]['id'] ?? ($accounts[0]['id'] ?? 0)); ?>,
  showForm: false,
  get toOptions() { return this.accounts.filter(a => a.id !== this.fromId); },
  get fromOptions() { return this.accounts.filter(a => a.id !== this.toId); }
}'>
  <?php if ($receipt): ?>
    <div class="p-4 mb-4 text-sm bg-emerald-50 border border-emerald-200 rounded-lg text-emerald-700">
      <?php he($receipt); ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="p-4 mb-4 text-sm bg-red-50 border border-red-200 rounded-lg text-red-700"><?php he($error); ?></div>
  <?php endif; ?>
  <?php if ($message): ?>
    <div
      class="p-4 mb-4 text-sm <?php echo $isError ? 'text-red-700 bg-red-100' : 'text-emerald-700 bg-emerald-100'; ?> rounded-lg">
      <?php he($message); ?></div>
  <?php endif; ?>

  <div class="flex items-center justify-between mb-6">
    <h2 class="text-lg font-semibold text-gray-800">Recurring Transfers</h2>
    <button @click="showForm = !showForm"
      class="inline-flex items-center gap-2 rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition-colors">
      <span x-text="showForm ? '−' : '+'"></span> <span x-text="showForm ? 'Cancel' : 'Set Up Transfer'"></span>
    </button>
  </div>

  <!-- Create Form (toggle) -->
  <div x-show="showForm" x-transition class="mb-6 rounded-xl border border-emerald-200 bg-emerald-50 p-5">
    <h3 class="text-sm font-semibold text-emerald-800 mb-4">Set Up Recurring Transfer</h3>
    <form method="POST">
      <?php csrf_field(); ?>
      <input type="hidden" name="action" value="create" />
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 mb-4">
        <div>
          <label class="block text-xs font-medium text-gray-700 mb-1">From</label>
          <select name="from_account_id" x-model.number="fromId"
            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500">
            <template x-for="acc in fromOptions" :key="acc.id">
              <option :value="acc.id" x-text="acc.icon + ' ' + acc.label + ' ($' + acc.balance.toFixed(2) + ')'">
              </option>
            </template>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-700 mb-1">To</label>
          <select name="to_account_id" x-model.number="toId"
            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500">
            <template x-for="acc in toOptions" :key="acc.id">
              <option :value="acc.id" x-text="acc.icon + ' ' + acc.label + ' ($' + acc.balance.toFixed(2) + ')'">
              </option>
            </template>
          </select>
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-700 mb-1">Amount</label>
          <div class="relative">
            <span class="absolute left-3 top-2 text-gray-400">$</span>
            <input type="number" name="amount" step="0.01" min="0.01" required
              class="w-full rounded-md border border-gray-300 pl-7 pr-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500"
              placeholder="0.00" />
          </div>
        </div>
        <div>
          <label class="block text-xs font-medium text-gray-700 mb-1">Frequency</label>
          <select name="frequency"
            class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500">
            <option value="weekly">Weekly</option>
            <option value="biweekly">Biweekly</option>
            <option value="monthly" selected>Monthly</option>
          </select>
        </div>
      </div>
      <button type="submit"
        class="rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition-colors">
        Create Recurring Transfer
      </button>
    </form>
  </div>

  <!-- List of Recurring Transfers -->
  <?php if (empty($transfers)): ?>
    <div class="text-center py-12">
      <span class="text-4xl">🔄</span>
      <p class="mt-4 text-gray-500">No recurring transfers set up yet.</p>
      <p class="text-sm text-gray-400 mt-1">Automate your savings by setting up recurring transfers between your accounts.
      </p>
    </div>
  <?php else: ?>
    <div class="space-y-3">
      <?php foreach ($transfers as $t): ?>
        <?php
        $status = $t['status'];
        $colorClass = $statusColors[$status] ?? 'bg-gray-100 text-gray-800';
        $label = $statusLabels[$status] ?? ucfirst($status);
        $freqLabel = $frequencyLabels[$t['frequency']] ?? ucfirst($t['frequency']);
        $fromIcon = $typeIcons[$t['from_account_type']] ?? '🏦';
        $toIcon = $typeIcons[$t['to_account_type']] ?? '🏦';
        ?>
        <div class="rounded-xl border border-gray-200 p-4 hover:shadow-md transition-shadow">
          <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <div class="flex-1">
              <div class="flex items-center gap-2 mb-2">
                <span class="text-lg font-bold text-gray-900">$<?php echo number_format((float) $t['amount'], 2); ?></span>
                <span class="text-xs text-gray-500"><?php echo $freqLabel; ?></span>
                <span
                  class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $colorClass; ?>"><?php echo $label; ?></span>
              </div>
              <div class="flex items-center gap-2 text-sm text-gray-600">
                <span><?php echo $fromIcon; ?>
                  <?php echo $typeLabels[$t['from_account_type']] ?? ucfirst($t['from_account_type']); ?></span>
                <span class="text-gray-400">→</span>
                <span><?php echo $toIcon; ?>
                  <?php echo $typeLabels[$t['to_account_type']] ?? ucfirst($t['to_account_type']); ?></span>
              </div>
              <p class="text-xs text-gray-400 mt-1">
                Next run: <?php
                $d = DateTime::createFromFormat('Y-m-d', $t['next_run_date']);
                echo $d ? $d->format('M d, Y') : $t['next_run_date'];
                ?>
                · Created <?php
                $d = DateTime::createFromFormat('Y-m-d H:i:s', $t['created_at']);
                echo $d ? $d->format('M d, Y') : $t['created_at'];
                ?>
              </p>
            </div>

            <div class="flex items-center gap-2">
              <?php if ($status === 'active'): ?>
                <form method="POST" class="inline">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="action" value="pause" />
                  <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>" />
                  <button type="submit"
                    class="rounded-md bg-yellow-100 px-3 py-1.5 text-xs font-medium text-yellow-700 hover:bg-yellow-200">⏸
                    Pause</button>
                </form>
                <form method="POST" class="inline">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="action" value="cancel" />
                  <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>" />
                  <button type="submit"
                    class="rounded-md bg-red-100 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-200">✕
                    Cancel</button>
                </form>
              <?php elseif ($status === 'paused'): ?>
                <form method="POST" class="inline">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="action" value="resume" />
                  <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>" />
                  <button type="submit"
                    class="rounded-md bg-green-100 px-3 py-1.5 text-xs font-medium text-green-700 hover:bg-green-200">▶
                    Resume</button>
                </form>
                <form method="POST" class="inline">
                  <?php csrf_field(); ?>
                  <input type="hidden" name="action" value="cancel" />
                  <input type="hidden" name="id" value="<?php echo (int) $t['id']; ?>" />
                  <button type="submit"
                    class="rounded-md bg-red-100 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-200">✕
                    Cancel</button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>