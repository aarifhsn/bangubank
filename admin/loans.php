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

// Handle approve/reject actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (csrf_validate()) {
        $actionLoanId = (int)($_POST['loan_id'] ?? 0);
        $adminId = $user->getLoggedInUserID();
        if ($_POST['action'] === 'approve') {
            require_permission($pdo, 'approve_loans');
            if ($loanManager->approveLoan($actionLoanId, $adminId)) {
                flash_set('success', "Loan #$actionLoanId approved and disbursed.");
            } else {
                flash_set('error', "Failed to approve loan #$actionLoanId.");
            }
        } elseif ($_POST['action'] === 'reject') {
            require_permission($pdo, 'reject_loans');
            if ($loanManager->rejectLoan($actionLoanId, $adminId)) {
                flash_set('success', "Loan #$actionLoanId rejected.");
            } else {
                flash_set('error', "Failed to reject loan #$actionLoanId.");
            }
        }
    }
    header('Location: ./loans.php' . ($_GET['status'] ? '?status=' . urlencode($_GET['status']) : ''));
    exit;
}

// Filter by status
$filter = trim($_GET['status'] ?? '') ?: null;
$page = max(1, (int)($_GET['page'] ?? 1));
$result = $loanManager->getAllLoans($filter, $page);
$loans = $result['loans'];
$pagination = $result;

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
    'active'    => 'Active',
    'rejected'  => 'Rejected',
    'paid_off'  => 'Paid Off',
];

$successMsg = flash_get('success');
$errorMsg = flash_get('error');

$pageTitle = 'Loan Management';
$activeNav = 'loans';
$headerTitle = 'Loan Management';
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

    <!-- Status Tabs -->
    <div class="flex space-x-1 rounded-lg bg-gray-100 p-1 mb-6">
      <?php $tabs = [null => 'All', 'pending' => 'Pending', 'active' => 'Active', 'paid_off' => 'Paid Off']; ?>
      <?php foreach ($tabs as $tabValue => $tabLabel): ?>
        <a href="./loans.php<?php echo $tabValue ? '?status=' . $tabValue : ''; ?>"
           class="flex-1 rounded-md py-2 px-3 text-sm font-medium text-center transition-colors <?php echo $filter === $tabValue ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-500 hover:text-gray-700'; ?>">
          <?php echo $tabLabel; ?>
          <?php if ($tabValue === 'pending'): ?>
            <?php $pendingCount = $loanManager->getAllLoans('pending')['total']; ?>
            <?php if ($pendingCount > 0): ?>
              <span class="ml-1 inline-flex items-center justify-center w-5 h-5 rounded-full bg-yellow-200 text-yellow-800 text-xs font-bold"><?php echo $pendingCount; ?></span>
            <?php endif; ?>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </div>

    <!-- Loans List -->
    <?php if (empty($loans)): ?>
      <div class="text-center py-12">
        <span class="text-4xl">📋</span>
        <p class="mt-4 text-gray-500">No loans found.</p>
      </div>
    <?php else: ?>
      <div class="space-y-3">
        <?php foreach ($loans as $loan): ?>
          <?php
          $status = $loan['status'];
          $colorClass = $statusColors[$status] ?? 'bg-gray-100 text-gray-800';
          $label = $statusLabels[$status] ?? ucfirst($status);
          ?>
          <div class="rounded-xl border border-gray-200 p-4 hover:shadow-md transition-shadow">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
              <div class="flex-1">
                <div class="flex items-center gap-2 mb-1">
                  <span class="font-semibold text-gray-900"><?php he($loan['user_name'] ?? 'Unknown'); ?></span>
                  <span class="text-xs text-gray-400"><?php he($loan['user_email'] ?? ''); ?></span>
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $colorClass; ?>"><?php echo $label; ?></span>
                </div>
                <div class="flex flex-wrap gap-4 text-sm text-gray-600">
                  <span>$<?php echo number_format((float)$loan['principal'], 2); ?></span>
                  <span><?php echo number_format((float)$loan['interest_rate'], 2); ?>% APR</span>
                  <span><?php echo (int)$loan['term_months']; ?> months</span>
                  <span>$<?php echo number_format((float)$loan['monthly_payment'], 2); ?>/mo</span>
                  <span>Outstanding: $<?php echo number_format((float)$loan['outstanding_balance'], 2); ?></span>
                </div>
                <?php if ($loan['purpose']): ?>
                  <p class="text-xs text-gray-400 mt-1">Purpose: <?php he($loan['purpose']); ?></p>
                <?php endif; ?>
              </div>

              <div class="flex items-center gap-2">
                <a href="./loan_detail.php?id=<?php echo (int)$loan['id']; ?>"
                   class="rounded-md bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200 transition-colors">
                  View
                </a>
                <?php if ($status === 'pending'): ?>
                  <form method="POST" class="inline">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="approve" />
                    <input type="hidden" name="loan_id" value="<?php echo (int)$loan['id']; ?>" />
                    <button type="submit"
                      class="rounded-md bg-green-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-green-500 transition-colors">
                      ✓ Approve
                    </button>
                  </form>
                  <form method="POST" class="inline">
                    <?php csrf_field(); ?>
                    <input type="hidden" name="action" value="reject" />
                    <input type="hidden" name="loan_id" value="<?php echo (int)$loan['id']; ?>" />
                    <button type="submit"
                      class="rounded-md bg-red-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-red-500 transition-colors">
                      ✕ Reject
                    </button>
                  </form>
                <?php endif; ?>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <!-- Pagination -->
      <div class="mt-6 flex justify-between items-center">
        <span class="text-sm text-gray-500">
          Showing <?php echo count($loans); ?> of <?php echo $pagination['total']; ?> loans
        </span>
        <div>
          <?php $qp = $filter ? '&status=' . urlencode($filter) : ''; ?>
          <?php if ($page > 1): ?>
            <a href="?page=<?php echo $page - 1 . $qp; ?>" class="text-sm text-indigo-600 hover:underline">← Previous</a>
          <?php endif; ?>
          <?php if ($page < $pagination['total_pages']): ?>
            <a href="?page=<?php echo $page + 1 . $qp; ?>" class="ml-4 text-sm text-indigo-600 hover:underline">Next →</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/admin_footer.php'; ?>
