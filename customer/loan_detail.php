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

$userId = $user->getLoggedInUserID();
$loanId = (int)($_GET['id'] ?? 0);
$loan = $loanManager->getLoanById($loanId, $userId);

if (!$loan) {
  flash_set('error', 'Loan not found.');
  header('Location: ./loans.php');
  exit;
}

// Handle payment
$paymentMessage = '';
$paymentError = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'make_payment') {
    if (!csrf_validate($csrfErr)) {
        $paymentMessage = $csrfErr;
        $paymentError = true;
    } else {
        $result = $loanManager->makePayment($loanId, $userId);
        if ($result === true) {
            $paymentMessage = 'Payment processed successfully!';
            // Refresh loan data
            $loan = $loanManager->getLoanById($loanId, $userId);
        } else {
            $paymentMessage = $result;
            $paymentError = true;
        }
    }
}

$schedule = $loanManager->getPaymentSchedule($loanId);

$statusColors = [
    'pending'   => 'bg-yellow-100 text-yellow-800',
    'active'    => 'bg-green-100 text-green-800',
    'rejected'  => 'bg-red-100 text-red-800',
    'paid_off'  => 'bg-gray-100 text-gray-600',
];
$statusLabels = [
    'pending'   => 'Pending Review',
    'active'    => 'Active',
    'rejected'  => 'Rejected',
    'paid_off'  => 'Paid Off',
];

$paidCount = 0;
foreach ($schedule as $p) {
    if ($p['status'] === 'paid') $paidCount++;
}
$totalPayments = count($schedule);
$progressPct = $totalPayments > 0 ? round(($paidCount / $totalPayments) * 100) : 0;

$pageTitle = 'Loan Details';
$activeNav = 'loans';
$headerTitle = 'Loan Details';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-4">
  <?php if ($paymentMessage): ?>
    <div class="p-4 mb-4 text-sm <?php echo $paymentError ? 'text-red-700 bg-red-100' : 'text-emerald-700 bg-emerald-100'; ?> rounded-lg">
      <?php he($paymentMessage); ?>
    </div>
  <?php endif; ?>

  <!-- Loan Summary Card -->
  <div class="rounded-xl border border-gray-200 p-6 mb-6">
    <div class="flex items-center justify-between mb-4">
      <div>
        <h2 class="text-xl font-bold text-gray-900">$<?php echo number_format((float)$loan['principal'], 2); ?> Loan</h2>
        <?php if ($loan['purpose']): ?>
          <p class="text-sm text-gray-500 mt-1">Purpose: <?php echo htmlspecialchars($loan['purpose']); ?></p>
        <?php endif; ?>
      </div>
      <?php $sc = $statusColors[$loan['status']] ?? 'bg-gray-100'; $sl = $statusLabels[$loan['status']] ?? $loan['status']; ?>
      <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $sc; ?>"><?php echo $sl; ?></span>
    </div>

    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-4">
      <div>
        <p class="text-xs text-gray-500">Interest Rate</p>
        <p class="text-lg font-semibold text-gray-900"><?php echo number_format((float)$loan['interest_rate'], 2); ?>% APR</p>
      </div>
      <div>
        <p class="text-xs text-gray-500">Term</p>
        <p class="text-lg font-semibold text-gray-900"><?php echo (int)$loan['term_months']; ?> months</p>
      </div>
      <div>
        <p class="text-xs text-gray-500">Monthly Payment</p>
        <p class="text-lg font-semibold text-gray-900">$<?php echo number_format((float)$loan['monthly_payment'], 2); ?></p>
      </div>
      <div>
        <p class="text-xs text-gray-500">Outstanding Balance</p>
        <p class="text-lg font-semibold <?php echo (float)$loan['outstanding_balance'] > 0 ? 'text-gray-900' : 'text-emerald-600'; ?>">
          $<?php echo number_format((float)$loan['outstanding_balance'], 2); ?>
        </p>
      </div>
    </div>

    <!-- Progress Bar -->
    <?php if ($loan['status'] === 'active' || $loan['status'] === 'paid_off'): ?>
    <div class="mt-2">
      <div class="flex items-center justify-between text-xs text-gray-500 mb-1">
        <span><?php echo $paidCount; ?> of <?php echo $totalPayments; ?> payments completed</span>
        <span><?php echo $progressPct; ?>%</span>
      </div>
      <div class="w-full bg-gray-200 rounded-full h-3">
        <div class="bg-emerald-500 h-3 rounded-full transition-all" style="width: <?php echo $progressPct; ?>%"></div>
      </div>
    </div>
    <?php endif; ?>

    <?php if ($loan['account_number']): ?>
      <p class="text-xs text-gray-400 mt-3">Linked account: <?php echo htmlspecialchars($loan['account_number']); ?></p>
    <?php endif; ?>
    <p class="text-xs text-gray-400 mt-1">Applied: <?php
        $d = DateTime::createFromFormat('Y-m-d H:i:s', $loan['applied_at']);
        echo $d ? $d->format('M d, Y') : $loan['applied_at'];
    ?></p>
  </div>

  <!-- Make Payment Button -->
  <?php if ($loan['status'] === 'active'): ?>
  <div class="mb-6">
    <form method="POST" action="">
      <?php csrf_field(); ?>
      <input type="hidden" name="action" value="make_payment" />
      <button type="submit"
        class="rounded-md bg-emerald-600 px-6 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition-colors">
        💳 Make Next Payment ($<?php echo number_format((float)$loan['monthly_payment'], 2); ?>)
      </button>
    </form>
  </div>
  <?php endif; ?>

  <!-- Repayment Schedule -->
  <?php if (!empty($schedule)): ?>
  <h3 class="text-lg font-semibold text-gray-800 mb-4">Repayment Schedule</h3>
  <div class="overflow-x-auto">
    <table class="min-w-full divide-y divide-gray-200 border border-gray-200 rounded-lg">
      <thead class="bg-gray-50">
        <tr>
          <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">#</th>
          <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Due Date</th>
          <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Principal</th>
          <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Interest</th>
          <th class="px-4 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total</th>
          <th class="px-4 py-2 text-center text-xs font-medium text-gray-500 uppercase">Status</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-gray-200">
        <?php foreach ($schedule as $payment): ?>
          <?php
          $pStatus = $payment['status'];
          $pStatusColors = [
              'upcoming' => 'bg-blue-50 text-blue-700',
              'paid'     => 'bg-green-50 text-green-700',
              'late'     => 'bg-red-50 text-red-700',
              'missed'   => 'bg-red-50 text-red-700',
          ];
          $pStatusLabels = [
              'upcoming' => 'Upcoming',
              'paid'     => '✓ Paid',
              'late'     => 'Late',
              'missed'   => 'Missed',
          ];
          ?>
          <tr class="<?php echo $pStatus === 'paid' ? 'bg-gray-50' : 'hover:bg-gray-50'; ?>">
            <td class="px-4 py-2 text-sm text-gray-500"><?php echo (int)$payment['payment_number']; ?></td>
            <td class="px-4 py-2 text-sm text-gray-700"><?php
                $d = DateTime::createFromFormat('Y-m-d', $payment['due_date']);
                echo $d ? $d->format('M d, Y') : $payment['due_date'];
            ?></td>
            <td class="px-4 py-2 text-sm text-gray-900 text-right">$<?php echo number_format((float)$payment['principal_amount'], 2); ?></td>
            <td class="px-4 py-2 text-sm text-gray-600 text-right">$<?php echo number_format((float)$payment['interest_amount'], 2); ?></td>
            <td class="px-4 py-2 text-sm font-medium text-gray-900 text-right">$<?php echo number_format((float)$payment['total_amount'], 2); ?></td>
            <td class="px-4 py-2 text-center">
              <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $pStatusColors[$pStatus] ?? 'bg-gray-100 text-gray-700'; ?>">
                <?php echo $pStatusLabels[$pStatus] ?? ucfirst($pStatus); ?>
              </span>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <div class="mt-6">
    <a href="./loans.php" class="text-sm text-gray-500 hover:text-gray-700">← Back to Loans</a>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
