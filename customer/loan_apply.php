<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\BalanceManager;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\LoanManager;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);
$loanManager = new LoanManager($pdo, $user, $balanceManager, $accountManagement);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$accounts = $user->getAccounts();
$typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];
$typeIcons = ['checking' => '🏦', 'savings' => '💰', 'credit' => '💳'];
$message = '';
$isError = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!csrf_validate($csrfErr)) {
    $message = $csrfErr;
    $isError = true;
  } else {
    $accountId = (int)($_POST['account_id'] ?? 0);
    $principal = (float)($_POST['principal'] ?? 0);
    $annualRate = (float)($_POST['interest_rate'] ?? 0);
    $termMonths = (int)($_POST['term_months'] ?? 0);
    $purpose = trim($_POST['purpose'] ?? '');

    if (!$accountId || $principal <= 0 || $annualRate < 0 || $termMonths <= 0) {
      $message = 'Please fill in all required fields with valid values.';
      $isError = true;
    } elseif ($principal > 50000) {
      $message = 'Maximum loan amount is $50,000.';
      $isError = true;
    } elseif ($termMonths > 60) {
      $message = 'Maximum loan term is 60 months.';
      $isError = true;
    } else {
      // Verify account belongs to user
      $account = $user->getAccountById($accountId);
      if (!$account) {
        $message = 'Invalid account selected.';
        $isError = true;
      } else {
        $loanId = $loanManager->apply(
          $user->getLoggedInUserID(),
          $accountId,
          $principal,
          $annualRate,
          $termMonths,
          $purpose
        );
        if ($loanId) {
          flash_set('receipt', "Loan application submitted successfully! Application #$loanId is pending review.");
          header('Location: ./loans.php');
          exit;
        } else {
          $message = 'Failed to submit loan application. Please try again.';
          $isError = true;
        }
      }
    }
  }
}

// Prepare accounts for Alpine.js
$accountsJson = json_encode(array_map(function($a) use ($typeLabels) {
  return [
    'id' => (int)$a['id'],
    'label' => ($typeLabels[$a['type']] ?? ucfirst($a['type'])) . ' — ••••' . substr($a['account_number'] ?? '', -4),
    'balance' => (float)$a['balance'],
  ];
}, $accounts));

$termsJson = json_encode([
  ['value' => 6,  'label' => '6 months'],
  ['value' => 12, 'label' => '12 months'],
  ['value' => 18, 'label' => '18 months'],
  ['value' => 24, 'label' => '24 months'],
  ['value' => 36, 'label' => '36 months'],
  ['value' => 48, 'label' => '48 months'],
  ['value' => 60, 'label' => '60 months'],
]);

$pageTitle = 'Apply for a Loan';
$activeNav = 'loans';
$headerTitle = 'Apply for a Loan';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-4" x-data="{
  accounts: <?php echo $accountsJson; ?>,
  terms: <?php echo $termsJson; ?>,
  accountId: <?php echo (int)($accounts[0]['id'] ?? 0); ?>,
  principal: 5000,
  annualRate: 8.5,
  termMonths: 24,
  purpose: '',
  get monthlyPayment() {
    let p = this.principal, r = (this.annualRate / 100) / 12, n = this.termMonths;
    if (r === 0 || n === 0) return p / (n || 1);
    return p * (r * Math.pow(1 + r, n)) / (Math.pow(1 + r, n) - 1);
  },
  get totalPaid() { return this.monthlyPayment * this.termMonths; },
  get totalInterest() { return this.totalPaid - this.principal; },
  fmt(n) { return n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ','); }
}">
  <h2 class="text-lg font-semibold text-gray-800 mb-6">Loan Application</h2>

  <?php if ($message): ?>
    <div class="mb-4 p-3 text-sm <?php echo $isError ? 'text-red-700 bg-red-100' : 'text-emerald-700 bg-emerald-100'; ?> rounded-lg">
      <?php he($message); ?>
    </div>
  <?php endif; ?>

  <form action="<?php echo h($_SERVER['PHP_SELF']); ?>" method="POST">
    <?php csrf_field(); ?>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
      <!-- Disbursement Account -->
      <div>
        <label for="account_id" class="block text-sm font-medium text-gray-700 mb-1">Disburse to Account</label>
        <select name="account_id" id="account_id" x-model.number="accountId"
          class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
          <template x-for="acc in accounts" :key="acc.id">
            <option :value="acc.id" x-text="acc.label"></option>
          </template>
        </select>
        <p class="text-xs text-gray-400 mt-1">Loan funds will be deposited here upon approval</p>
      </div>

      <!-- Loan Amount -->
      <div>
        <label for="principal" class="block text-sm font-medium text-gray-700 mb-1">Loan Amount</label>
        <div class="relative">
          <span class="absolute left-3 top-2 text-gray-400">$</span>
          <input type="number" name="principal" id="principal" step="100" min="100" max="50000"
            x-model.number="principal"
            class="w-full rounded-md border border-gray-300 pl-7 pr-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
            required />
        </div>
        <p class="text-xs text-gray-400 mt-1">Min $100, Max $50,000</p>
      </div>

      <!-- Interest Rate -->
      <div>
        <label for="interest_rate" class="block text-sm font-medium text-gray-700 mb-1">Annual Interest Rate</label>
        <div class="relative">
          <input type="number" name="interest_rate" id="interest_rate" step="0.5" min="0" max="36"
            x-model.number="annualRate"
            class="w-full rounded-md border border-gray-300 pl-3 pr-7 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
            required />
          <span class="absolute right-3 top-2 text-gray-400">%</span>
        </div>
        <p class="text-xs text-gray-400 mt-1">Typical range: 5% – 15%</p>
      </div>

      <!-- Term -->
      <div>
        <label for="term_months" class="block text-sm font-medium text-gray-700 mb-1">Loan Term</label>
        <select name="term_months" id="term_months" x-model.number="termMonths"
          class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
          <template x-for="t in terms" :key="t.value">
            <option :value="t.value" x-text="t.label"></option>
          </template>
        </select>
      </div>

      <!-- Purpose -->
      <div class="md:col-span-2">
        <label for="purpose" class="block text-sm font-medium text-gray-700 mb-1">Purpose (optional)</label>
        <input type="text" name="purpose" id="purpose" maxlength="255" placeholder="e.g., Home renovation, car purchase, education..."
          x-model="purpose"
          class="w-full rounded-md border border-gray-300 px-3 py-2 text-sm text-gray-900 focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500" />
      </div>
    </div>

    <!-- Live Preview Card -->
    <div class="rounded-xl bg-gradient-to-br from-emerald-50 to-teal-50 border border-emerald-200 p-6 mb-6">
      <h3 class="text-sm font-semibold text-emerald-800 mb-4">📊 Loan Summary</h3>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        <div>
          <p class="text-xs text-gray-500">Monthly Payment</p>
          <p class="text-xl font-bold text-emerald-700">$<span x-text="fmt(monthlyPayment)"></span></p>
        </div>
        <div>
          <p class="text-xs text-gray-500">Total Repayment</p>
          <p class="text-xl font-bold text-gray-800">$<span x-text="fmt(totalPaid)"></span></p>
        </div>
        <div>
          <p class="text-xs text-gray-500">Total Interest</p>
          <p class="text-xl font-bold text-amber-600">$<span x-text="fmt(totalInterest)"></span></p>
        </div>
        <div>
          <p class="text-xs text-gray-500">Cost of Borrowing</p>
          <p class="text-xl font-bold text-gray-600">
            <span x-text="principal > 0 ? ((totalInterest / principal) * 100).toFixed(1) : '0'"></span>%
          </p>
        </div>
      </div>
    </div>

    <div class="flex items-center justify-between">
      <a href="./loans.php" class="text-sm text-gray-500 hover:text-gray-700">← Back to Loans</a>
      <button type="submit"
        class="rounded-md bg-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition-colors">
        Submit Application
      </button>
    </div>
  </form>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
