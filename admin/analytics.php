<?php

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\AdminUser;
use Bangubank\Models\User;
use Bangubank\Models\AuditLog;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$admin_user = new AdminUser($config['filePath'], $pdo, 'database');

if (!$admin_user->adminLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

// RBAC permission check
require_permission($pdo, 'view_analytics');

$auditLog = new AuditLog($pdo);

// Fetch analytics data
$currentMonth = date('Y-m');
$monthLabel = date('F Y');
$stats = $auditLog->getMonthlyStats($currentMonth);
$trend = $auditLog->getMonthlyTrend(6);
$topTransactions = $auditLog->getTopTransactions(10, $currentMonth);
$topCustomers = $auditLog->getTopCustomers(10, $currentMonth);
$accountDist = $auditLog->getAccountTypeDistribution();

$typeLabels = ['deposit' => 'Deposit', 'withdraw' => 'Withdraw', 'transfer' => 'Transfer', 'interest' => 'Interest', 'overdraft_fee' => 'Overdraft Fee', 'loan_disbursement' => 'Loan Disbursement', 'loan_payment' => 'Loan Payment'];
$typeColors = ['deposit' => 'text-green-600', 'withdraw' => 'text-red-600', 'transfer' => 'text-blue-600', 'interest' => 'text-emerald-600', 'overdraft_fee' => 'text-red-600', 'loan_disbursement' => 'text-purple-600', 'loan_payment' => 'text-teal-600'];

$pageTitle = 'Analytics';
$activeNav = 'analytics';
$headerTitle = 'Analytics Dashboard';
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg py-8">
  <div class="px-4 sm:px-6 lg:px-8">
    <!-- Key Metrics -->
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Deposits This Month</p>
        <p class="mt-1 text-2xl font-bold text-green-600">$<?php echo number_format($stats['deposits'], 2); ?></p>
      </div>
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Withdrawals</p>
        <p class="mt-1 text-2xl font-bold text-red-600">$<?php echo number_format($stats['withdrawals'], 2); ?></p>
      </div>
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Transfers</p>
        <p class="mt-1 text-2xl font-bold text-blue-600">$<?php echo number_format($stats['transfers'], 2); ?></p>
      </div>
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Active Customers</p>
        <p class="mt-1 text-2xl font-bold text-sky-600"><?php echo $stats['active_customers']; ?></p>
      </div>
      <div class="rounded-xl border border-gray-200 p-4">
        <p class="text-xs font-medium text-gray-500 uppercase">Total Transactions</p>
        <p class="mt-1 text-2xl font-bold text-gray-800"><?php echo $stats['total_transactions']; ?></p>
      </div>
    </div>

    <!-- Charts Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-8">
      <!-- Monthly Trend Bar Chart -->
      <div class="rounded-xl border border-gray-200 p-5">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Monthly Activity (Last 6 Months)</h3>
        <div class="h-64">
          <canvas id="trendChart"></canvas>
        </div>
      </div>

      <!-- Account Type Distribution -->
      <div class="rounded-xl border border-gray-200 p-5">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Account Type Distribution</h3>
        <div class="flex items-center gap-6">
          <div class="w-48 h-48 flex-shrink-0">
            <canvas id="accountChart"></canvas>
          </div>
          <div class="space-y-2">
            <?php
            $distColors = ['checking' => '#3B82F6', 'savings' => '#10B981', 'credit' => '#8B5CF6'];
            $distLabels = ['checking' => '🏦 Checking', 'savings' => '💰 Savings', 'credit' => '💳 Credit'];
            $totalAccounts = array_sum(array_column($accountDist, 'count'));
            ?>
            <?php foreach ($accountDist as $acc): ?>
              <div class="flex items-center gap-2 text-sm">
                <span class="w-3 h-3 rounded-full" style="background-color: <?php echo $distColors[$acc['type']] ?? '#9CA3AF'; ?>"></span>
                <span class="text-gray-700"><?php echo $distLabels[$acc['type']] ?? ucfirst($acc['type']); ?></span>
                <span class="font-medium text-gray-500"><?php echo $acc['count']; ?> accounts</span>
                <span class="text-gray-400">($<?php echo number_format($acc['total_balance'], 2); ?>)</span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>
    </div>

    <script>
    (function() {
      // Monthly trend chart
      const trendData = <?php echo json_encode($trend); ?>;
      const trendCtx = document.getElementById('trendChart');
      if (trendCtx && trendData.length > 0) {
        new Chart(trendCtx, {
          type: 'bar',
          data: {
            labels: trendData.map(m => {
              const [y, mo] = m.month.split('-');
              return new Date(y, mo - 1).toLocaleString('default', { month: 'short', year: '2-digit' });
            }),
            datasets: [
              {
                label: 'Deposits',
                data: trendData.map(m => parseFloat(m.deposits)),
                backgroundColor: '#10B981',
                borderRadius: 4,
                maxBarThickness: 30,
              },
              {
                label: 'Withdrawals',
                data: trendData.map(m => parseFloat(m.withdrawals)),
                backgroundColor: '#EF4444',
                borderRadius: 4,
                maxBarThickness: 30,
              },
              {
                label: 'Transfers',
                data: trendData.map(m => parseFloat(m.transfers)),
                backgroundColor: '#3B82F6',
                borderRadius: 4,
                maxBarThickness: 30,
              }
            ]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
              tooltip: { callbacks: { label: function(ctx) { return ctx.dataset.label + ': $' + ctx.parsed.y.toFixed(2); } } }
            },
            scales: {
              y: { beginAtZero: true, ticks: { callback: v => '$' + v }, grid: { color: '#f3f4f6' } },
              x: { grid: { display: false } }
            }
          }
        });
      }

      // Account type distribution
      const distData = <?php echo json_encode(array_map(fn($a) => ['type' => $a['type'], 'count' => (int)$a['count']], $accountDist)); ?>;
      const distCtx = document.getElementById('accountChart');
      if (distCtx && distData.length > 0) {
        const colors = distData.map(d => ({ 'checking': '#3B82F6', 'savings': '#10B981', 'credit': '#8B5CF6' }[d.type] || '#9CA3AF'));
        new Chart(distCtx, {
          type: 'doughnut',
          data: {
            labels: distData.map(d => d.type.charAt(0).toUpperCase() + d.type.slice(1)),
            datasets: [{ data: distData.map(d => d.count), backgroundColor: colors, borderWidth: 2, borderColor: '#fff' }]
          },
          options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            cutout: '60%',
          }
        });
      }
    })();
    </script>

    <!-- Tables Row -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <!-- Top Transactions -->
      <div class="rounded-xl border border-gray-200 p-5">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Largest Transactions This Month</h3>
        <?php if (empty($topTransactions)): ?>
          <p class="text-sm text-gray-400 py-4 text-center">No transactions this month.</p>
        <?php else: ?>
          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
              <thead><tr>
                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Amount</th>
              </tr></thead>
              <tbody class="divide-y divide-gray-100">
                <?php foreach ($topTransactions as $tx): ?>
                  <tr class="hover:bg-gray-50">
                    <td class="px-3 py-2 text-sm text-gray-900"><?php he($tx['user_name'] ?? 'Unknown'); ?></td>
                    <td class="px-3 py-2 text-xs">
                      <span class="<?php echo $typeColors[$tx['type']] ?? 'text-gray-600'; ?> font-medium">
                        <?php echo $typeLabels[$tx['type']] ?? ucfirst(str_replace('_', ' ', $tx['type'])); ?>
                      </span>
                    </td>
                    <td class="px-3 py-2 text-sm text-right font-medium text-gray-900">$<?php echo number_format((float)$tx['amount'], 2); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <!-- Top Customers -->
      <div class="rounded-xl border border-gray-200 p-5">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Most Active Customers This Month</h3>
        <?php if (empty($topCustomers)): ?>
          <p class="text-sm text-gray-400 py-4 text-center">No activity this month.</p>
        <?php else: ?>
          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
              <thead><tr>
                <th class="px-3 py-2 text-left text-xs font-medium text-gray-500 uppercase">Customer</th>
                <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Transactions</th>
                <th class="px-3 py-2 text-right text-xs font-medium text-gray-500 uppercase">Total Volume</th>
              </tr></thead>
              <tbody class="divide-y divide-gray-100">
                <?php foreach ($topCustomers as $c): ?>
                  <tr class="hover:bg-gray-50">
                    <td class="px-3 py-2">
                      <span class="text-sm font-medium text-gray-900"><?php he($c['name']); ?></span>
                      <span class="text-xs text-gray-400 ml-1"><?php he($c['email']); ?></span>
                    </td>
                    <td class="px-3 py-2 text-sm text-right text-gray-700"><?php echo (int)$c['tx_count']; ?></td>
                    <td class="px-3 py-2 text-sm text-right font-medium text-gray-900">$<?php echo number_format((float)$c['total_amount'], 2); ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</div>

<?php require __DIR__ . '/../app/Views/admin_footer.php'; ?>
