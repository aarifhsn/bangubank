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
$loans = $loanManager->getLoansByUser($userId);

$statusColors = [
    'pending'   => 'bg-yellow-100 text-yellow-800',
    'approved'  => 'bg-blue-100 text-blue-800',
    'rejected'  => 'bg-red-100 text-red-800',
    'active'    => 'bg-green-100 text-green-800',
    'paid_off'  => 'bg-gray-100 text-gray-600',
    'defaulted' => 'bg-red-100 text-red-800',
];
$statusLabels = [
    'pending'   => 'Pending',
    'approved'  => 'Approved',
    'rejected'  => 'Rejected',
    'active'    => 'Active',
    'paid_off'  => 'Paid Off',
    'defaulted' => 'Defaulted',
];

$receipt = flash_get('receipt');
$error = flash_get('error');

$pageTitle = 'Loans';
$activeNav = 'loans';
$headerTitle = 'My Loans';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-4">
  <?php if ($receipt): ?>
    <div class="p-4 mb-4 text-sm bg-emerald-50 border border-emerald-200 rounded-lg text-emerald-700"><?php he($receipt); ?></div>
  <?php endif; ?>
  <?php if ($error): ?>
    <div class="p-4 mb-4 text-sm bg-red-50 border border-red-200 rounded-lg text-red-700"><?php he($error); ?></div>
  <?php endif; ?>

  <div class="flex items-center justify-between mb-6">
    <h2 class="text-lg font-semibold text-gray-800">Your Loans</h2>
    <a href="./loan_apply.php"
       class="inline-flex items-center gap-2 rounded-md bg-emerald-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500 transition-colors">
      <span>+</span> Apply for a Loan
    </a>
  </div>

  <?php if (empty($loans)): ?>
    <div class="text-center py-12">
      <span class="text-4xl">🏦</span>
      <p class="mt-4 text-gray-500">You haven't applied for any loans yet.</p>
      <a href="./loan_apply.php" class="mt-2 inline-block text-emerald-600 hover:underline text-sm">Apply for your first loan →</a>
    </div>
  <?php else: ?>
    <div class="space-y-4">
      <?php foreach ($loans as $loan): ?>
        <?php
        $status = $loan['status'];
        $colorClass = $statusColors[$status] ?? 'bg-gray-100 text-gray-800';
        $label = $statusLabels[$status] ?? ucfirst($status);
        $paidPayments = 0;
        $totalPayments = (int)$loan['term_months'];
        if ($status === 'active' || $status === 'paid_off') {
            $paidStmt = $pdo->prepare("SELECT COUNT(*) FROM loan_payments WHERE loan_id = :id AND status = 'paid'");
            $paidStmt->execute(['id' => $loan['id']]);
            $paidPayments = (int)$paidStmt->fetchColumn();
        }
        $progressPct = $totalPayments > 0 ? round(($paidPayments / $totalPayments) * 100) : 0;
        ?>
        <a href="./loan_detail.php?id=<?php echo (int)$loan['id']; ?>"
           class="block rounded-xl border border-gray-200 p-5 hover:shadow-md transition-shadow">
          <div class="flex items-center justify-between mb-3">
            <div>
              <span class="text-2xl mr-2">📋</span>
              <span class="text-lg font-semibold text-gray-900">
                $<?php echo number_format((float)$loan['principal'], 2); ?> Loan
              </span>
              <?php if ($loan['purpose']): ?>
                <span class="text-sm text-gray-500 ml-2">— <?php echo htmlspecialchars($loan['purpose']); ?></span>
              <?php endif; ?>
            </div>
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium <?php echo $colorClass; ?>">
              <?php echo $label; ?>
            </span>
          </div>

          <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm mb-3">
            <div>
              <p class="text-gray-500">Interest Rate</p>
              <p class="font-medium text-gray-900"><?php echo number_format((float)$loan['interest_rate'], 2); ?>% APR</p>
            </div>
            <div>
              <p class="text-gray-500">Term</p>
              <p class="font-medium text-gray-900"><?php echo (int)$loan['term_months']; ?> months</p>
            </div>
            <div>
              <p class="text-gray-500">Monthly Payment</p>
              <p class="font-medium text-gray-900">$<?php echo number_format((float)$loan['monthly_payment'], 2); ?></p>
            </div>
            <div>
              <p class="text-gray-500">Outstanding</p>
              <p class="font-medium <?php echo (float)$loan['outstanding_balance'] > 0 ? 'text-gray-900' : 'text-emerald-600'; ?>">
                $<?php echo number_format((float)$loan['outstanding_balance'], 2); ?>
              </p>
            </div>
          </div>

          <?php if ($status === 'active' || $status === 'paid_off'): ?>
            <div class="mt-2">
              <div class="flex items-center justify-between text-xs text-gray-500 mb-1">
                <span><?php echo $paidPayments; ?> of <?php echo $totalPayments; ?> payments</span>
                <span><?php echo $progressPct; ?>%</span>
              </div>
              <div class="w-full bg-gray-200 rounded-full h-2">
                <div class="bg-emerald-500 h-2 rounded-full transition-all" style="width: <?php echo $progressPct; ?>%"></div>
              </div>
            </div>
          <?php endif; ?>

          <p class="text-xs text-gray-400 mt-2">Applied <?php
            $d = DateTime::createFromFormat('Y-m-d H:i:s', $loan['applied_at']);
            echo $d ? $d->format('M d, Y') : $loan['applied_at'];
          ?></p>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>
