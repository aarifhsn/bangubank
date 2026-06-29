<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\AdminUser;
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
$admin_user = new AdminUser($config['filePath'], $pdo, 'database');

if (!$admin_user->adminLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

// RBAC permission check
require_permission($pdo, 'view_loans');

$loanId = (int)($_GET['id'] ?? 0);
$loan = $loanManager->getLoanById($loanId);

if (!$loan) {
  flash_set('error', 'Loan not found.');
  header('Location: ./loans.php');
  exit;
}

// Handle approve/reject
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (csrf_validate()) {
        $adminId = $user->getLoggedInUserID();
        if ($_POST['action'] === 'approve') {
            require_permission($pdo, 'approve_loans');
            if ($loanManager->approveLoan($loanId, $adminId)) {
                flash_set('success', "Loan #$loanId approved and disbursed.");
            } else {
                flash_set('error', "Failed to approve loan.");
            }
        } elseif ($_POST['action'] === 'reject') {
            require_permission($pdo, 'reject_loans');
            if ($loanManager->rejectLoan($loanId, $adminId)) {
                flash_set('success', "Loan #$loanId rejected.");
            } else {
                flash_set('error', "Failed to reject loan.");
            }
        }
    }
    header('Location: ./loan_detail.php?id=' . $loanId);
    exit;
}

$schedule = $loanManager->getPaymentSchedule($loanId);

$statusColors = [
    'pending' => 'bg-yellow-100 text-yellow-800', 'active' => 'bg-green-100 text-green-800',
    'rejected' => 'bg-red-100 text-red-800', 'paid_off' => 'bg-gray-100 text-gray-600',
];
$statusLabels = [
    'pending' => 'Pending Review', 'active' => 'Active', 'rejected' => 'Rejected', 'paid_off' => 'Paid Off',
];

$paidCount = 0;
foreach ($schedule as $p) { if ($p['status'] === 'paid') $paidCount++; }
$totalPayments = count($schedule);
$progressPct = $totalPayments > 0 ? round(($paidCount / $totalPayments) * 100) : 0;

$successMsg = flash_get('success');
$errorMsg = flash_get('error');

$pageTitle = 'Loan #' . $loanId;
$activeNav = 'loans';
$headerTitle = 'Loan #' . $loanId;
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg py-8">
  <div class="px-4 sm:px-6 lg:px-8">
    <?php if ($successMsg): ?>
      <div class="p-4 mb-4 text-sm text-green-700 bg-green-100 rounded-lg"><?php he($successMsg); ?></div>
    <?php endif; ?>
    <?php if ($errorMsg): ?>
      <div class="p-4 mb-4 text-sm text-red-700 bg-red-100 rounded-lg"><?php he($errorMsg); ?></div>
    <?php endif; ?>

    <!-- Loan Summary -->
    <div class="rounded-xl border border-gray-200 p-6 mb-6">
      <div class="flex items-center justify-between mb-4">
        <div>
          <h2 class="text-xl font-bold text-gray-900">$<?php echo number_format((float)$loan['principal'], 2); ?> Loan</h2>
          <p class="text-sm text-gray-500 mt-1">
            Applicant: <strong><?php he($loan['user_name'] ?? 'Unknown'); ?></strong>
            (<?php he($loan['user_email'] ?? ''); ?>)
          </p>
        </div>
        <?php $sc = $statusColors[$loan['status']] ?? 'bg-gray-100'; $sl = $statusLabels[$loan['status']] ?? $loan['status']; ?>
        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium <?php echo $sc; ?>"><?php echo $sl; ?></span>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-5 gap-4 mb-4">
        <div><p class="text-xs text-gray-500">Interest Rate</p><p class="font-semibold"><?php echo number_format((float)$loan['interest_rate'], 2); ?>% APR</p></div>
        <div><p class="text-xs text-gray-500">Term</p><p class="font-semibold"><?php echo (int)$loan['term_months']; ?> months</p></div>
        <div><p class="text-xs text-gray-500">Monthly Payment</p><p class="font-semibold">$<?php echo number_format((float)$loan['monthly_payment'], 2); ?></p></div>
        <div><p class="text-xs text-gray-500">Outstanding</p><p class="font-semibold">$<?php echo number_format((float)$loan['outstanding_balance'], 2); ?></p></div>
        <div><p class="text-xs text-gray-500">Account</p><p class="font-semibold font-mono text-sm"><?php he($loan['account_number'] ?? '—'); ?></p></div>
      </div>

      <?php if ($loan['purpose']): ?>
        <p class="text-sm text-gray-600 mb-2"><strong>Purpose:</strong> <?php he($loan['purpose']); ?></p>
      <?php endif; ?>

      <?php if ($loan['status'] === 'active' || $loan['status'] === 'paid_off'): ?>
      <div class="mt-3">
        <div class="flex items-center justify-between text-xs text-gray-500 mb-1">
          <span><?php echo $paidCount; ?> of <?php echo $totalPayments; ?> payments</span>
          <span><?php echo $progressPct; ?>%</span>
        </div>
        <div class="w-full bg-gray-200 rounded-full h-3">
          <div class="bg-sky-500 h-3 rounded-full" style="width: <?php echo $progressPct; ?>%"></div>
        </div>
      </div>
      <?php endif; ?>

      <div class="mt-3 text-xs text-gray-400">
        Applied: <?php $d = DateTime::createFromFormat('Y-m-d H:i:s', $loan['applied_at']); echo $d ? $d->format('M d, Y h:i A') : $loan['applied_at']; ?>
        <?php if ($loan['approved_at']): ?>
          | Approved: <?php $d = DateTime::createFromFormat('Y-m-d H:i:s', $loan['approved_at']); echo $d ? $d->format('M d, Y h:i A') : $loan['approved_at']; ?>
        <?php endif; ?>
      </div>
    </div>

    <!-- Action Buttons -->
    <?php if ($loan['status'] === 'pending'): ?>
    <div class="flex gap-3 mb-6">
      <form method="POST" class="inline">
        <?php csrf_field(); ?>
        <input type="hidden" name="action" value="approve" />
        <button type="submit" class="rounded-md bg-green-600 px-5 py-2 text-sm font-semibold text-white hover:bg-green-500">
          ✓ Approve & Disburse
        </button>
      </form>
      <form method="POST" class="inline">
        <?php csrf_field(); ?>
        <input type="hidden" name="action" value="reject" />
        <button type="submit" class="rounded-md bg-red-600 px-5 py-2 text-sm font-semibold text-white hover:bg-red-500">
          ✕ Reject Application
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
            <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Paid At</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
          <?php foreach ($schedule as $payment): ?>
            <?php
            $pStatusColors = ['upcoming' => 'bg-blue-50 text-blue-700', 'paid' => 'bg-green-50 text-green-700', 'late' => 'bg-red-50 text-red-700', 'missed' => 'bg-red-50 text-red-700'];
            $pStatusLabels = ['upcoming' => 'Upcoming', 'paid' => '✓ Paid', 'late' => 'Late', 'missed' => 'Missed'];
            $ps = $payment['status'];
            ?>
            <tr class="<?php echo $ps === 'paid' ? 'bg-gray-50' : 'hover:bg-gray-50'; ?>">
              <td class="px-4 py-2 text-sm text-gray-500"><?php echo (int)$payment['payment_number']; ?></td>
              <td class="px-4 py-2 text-sm text-gray-700"><?php $d = DateTime::createFromFormat('Y-m-d', $payment['due_date']); echo $d ? $d->format('M d, Y') : $payment['due_date']; ?></td>
              <td class="px-4 py-2 text-sm text-gray-900 text-right">$<?php echo number_format((float)$payment['principal_amount'], 2); ?></td>
              <td class="px-4 py-2 text-sm text-gray-600 text-right">$<?php echo number_format((float)$payment['interest_amount'], 2); ?></td>
              <td class="px-4 py-2 text-sm font-medium text-gray-900 text-right">$<?php echo number_format((float)$payment['total_amount'], 2); ?></td>
              <td class="px-4 py-2 text-center">
                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $pStatusColors[$ps] ?? 'bg-gray-100 text-gray-700'; ?>">
                  <?php echo $pStatusLabels[$ps] ?? ucfirst($ps); ?>
                </span>
              </td>
              <td class="px-4 py-2 text-sm text-gray-500"><?php
                if ($payment['paid_at']) {
                    $d = DateTime::createFromFormat('Y-m-d H:i:s', $payment['paid_at']);
                    echo $d ? $d->format('M d, Y') : $payment['paid_at'];
                } else {
                    echo '—';
                }
              ?></td>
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
</div>

<?php require __DIR__ . '/../app/Views/admin_footer.php'; ?>
