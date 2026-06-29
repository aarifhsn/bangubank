<?php


error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;

require_once __DIR__ . '/../app/bootstrap.php';

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$email = $_SESSION['email'];
$loggedInUser = $user->getLoggedInUser();

// Handle AJAX category update
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_category') {
  if (csrf_validate()) {
    $txId = (int) ($_POST['transaction_id'] ?? 0);
    $catId = (int) ($_POST['category_id'] ?? 0) ?: null;
    $result = $accountManagement->updateTransactionCategory($txId, $catId);
    header('Content-Type: application/json');
    echo json_encode(['success' => $result]);
    exit;
  }
  header('Content-Type: application/json');
  echo json_encode(['success' => false]);
  exit;
}

// Filters
$page = max(1, (int) ($_GET['page'] ?? 1));
$dateFrom = trim($_GET['date_from'] ?? '');
$dateTo = trim($_GET['date_to'] ?? '');
$accountId = (int) ($_GET['account_id'] ?? 0) ?: null;
$categoryId = (int) ($_GET['category_id'] ?? 0) ?: null;

// Get accounts, categories, interest data, and chart data
$accounts = $user->getAccounts();
$categories = $accountManagement->getCategories();
$interestByAccount = $user->getInterestByAccount();
$currentBalance = $balanceManager->getBalance() ?? 0.0;
$userId = $user->getLoggedInUserID();

// Spending charts data
$spendingByCategory = $accountManagement->getSpendingByCategory($userId, $dateFrom ?: date('Y-m-01'), $dateTo ?: date('Y-m-t'), $accountId);
$monthlySpending = $accountManagement->getMonthlySpending($userId, 6);
$spendingTotal = array_sum(array_column($spendingByCategory, 'total'));

// Get transactions (filtered by account/category if selected)
$allTransactions = $accountManagement->getTransactions($page, 15, $dateFrom ?: null, $dateTo ?: null, $accountId, $categoryId);
$transactions = $allTransactions['transactions'];
$pagination = $allTransactions;

// Compute running balance by going backwards through transactions
$userTransactions = [];
$runningBalance = $accountId ? 0.0 : $currentBalance;

// If filtered by account, compute that account's current balance for running balance
if ($accountId) {
  foreach ($accounts as $acc) {
    if ((int) $acc['id'] === $accountId) {
      $runningBalance = (float) $acc['balance'];
      break;
    }
  }
}

foreach ($transactions as $t) {
  $affectsUser = ($t['sender_email'] === $email || $t['receiver_email'] === $email);
  if (!$affectsUser) {
    continue;
  }

  $isOutgoing = ($t['type'] === 'withdraw') ||
    ($t['type'] === 'overdraft_fee') ||
    ($t['type'] === 'transfer' && $t['sender_email'] === $email);
  $isIncoming = ($t['type'] === 'deposit') ||
    ($t['type'] === 'transfer' && $t['receiver_email'] === $email) ||
    ($t['type'] === 'interest' && $t['receiver_email'] === $email);

  $amount = (float) $t['amount'];
  if ($isIncoming) {
    $runningBefore = $runningBalance - $amount;
  } elseif ($isOutgoing) {
    $runningBefore = $runningBalance + $amount;
  } else {
    $runningBefore = $runningBalance;
  }

  $t['running_balance'] = $runningBalance;
  $t['direction'] = $isIncoming ? 'in' : ($isOutgoing ? 'out' : 'unknown');
  $userTransactions[] = $t;

  $runningBalance = $runningBefore;
}

// Find active account (for card highlighting)
$activeAccount = null;
if ($accountId) {
  foreach ($accounts as $acc) {
    if ((int) $acc['id'] === $accountId) {
      $activeAccount = $acc;
      break;
    }
  }
}

// Confirmation receipt from flash message
$receipt = flash_get('receipt');

// Account type icons and labels
$typeIcons = ['checking' => '🏦', 'savings' => '💰', 'credit' => '💳'];
$typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];

$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
$headerTitle = 'Howdy, ' . $user->getName() . ' 👋';
require __DIR__ . '/../app/Views/customer_header.php';
?>

<div class="bg-white rounded-lg p-4">
  <?php if ($receipt): ?>
    <div class="p-4 mb-4 text-sm bg-emerald-50 border border-emerald-200 rounded-lg">
      <h4 class="font-semibold text-emerald-800 mb-1">✅ Transaction Receipt</h4>
      <p class="text-emerald-700"><?php he($receipt); ?></p>
    </div>
  <?php endif; ?>

  <!-- Account Cards -->
  <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 mb-6">
    <!-- "All Accounts" card -->
    <a href="dashboard.php<?php if ($dateFrom)
      echo '&date_from=' . urlencode($dateFrom);
    if ($dateTo)
      echo '&date_to=' . urlencode($dateTo); ?>"
      class="block rounded-xl border-2 p-4 transition-all hover:shadow-md <?php echo !$accountId ? 'border-emerald-500 bg-emerald-50 shadow-md' : 'border-gray-200 hover:border-gray-300'; ?>">
      <div class="flex items-center justify-between mb-2">
        <span class="text-lg font-semibold text-gray-800">All Accounts</span>
        <span class="text-2xl">📊</span>
      </div>
      <p class="text-2xl font-bold <?php echo $currentBalance < 0 ? 'text-red-600' : 'text-gray-900'; ?>">
        $<?php echo number_format($currentBalance, 2); ?>
      </p>
      <p class="text-xs text-gray-500 mt-1">
        <?php echo count($accounts); ?> account<?php echo count($accounts) !== 1 ? 's' : ''; ?></p>
    </a>

    <?php foreach ($accounts as $acc): ?>
      <?php
      $bal = (float) $acc['balance'];
      $accTypeId = (int) $acc['id'];
      $icon = $typeIcons[$acc['type']] ?? '🏦';
      $label = $typeLabels[$acc['type']] ?? ucfirst($acc['type']);
      $isActive = $accountId === $accTypeId;
      $accNum = $acc['account_number'] ?? '—';
      // Short account number: show last 4 characters
      $shortNum = strlen($accNum) > 4 ? '••••' . substr($accNum, -4) : $accNum;
      ?>
      <a href="dashboard.php?account_id=<?= $accTypeId; ?><?php if ($dateFrom)
          echo '&date_from=' . urlencode($dateFrom);
        if ($dateTo)
          echo '&date_to=' . urlencode($dateTo); ?>"
        class="block rounded-xl border-2 p-4 transition-all hover:shadow-md <?php echo $isActive ? 'border-emerald-500 bg-emerald-50 shadow-md' : 'border-gray-200 hover:border-gray-300'; ?>">
        <div class="flex items-center justify-between mb-2">
          <span class="text-lg font-semibold text-gray-800"><?php echo $label; ?></span>
          <span class="text-2xl"><?php echo $icon; ?></span>
        </div>
        <p class="text-xl font-bold <?php echo $bal < 0 ? 'text-red-600' : 'text-gray-900'; ?>">
          $<?php echo number_format($bal, 2); ?>
        </p>
        <p class="text-xs text-gray-500 mt-1 font-mono"><?php echo htmlspecialchars($shortNum); ?></p>
        <?php if ($acc['type'] === 'savings'): ?>
          <?php $rate = (float) $acc['interest_rate']; ?>
          <?php if ($rate > 0): ?>
            <p class="text-xs text-emerald-600 mt-1">📈 <?php echo number_format($rate, 2); ?>% APY</p>
          <?php endif; ?>
          <?php $earned = (float) ($interestByAccount[$accTypeId] ?? 0); ?>
          <?php if ($earned > 0): ?>
            <p class="text-xs text-emerald-700 mt-0.5">Interest earned: $<?php echo number_format($earned, 2); ?></p>
          <?php endif; ?>
          <?php $minBal = (float) $acc['minimum_balance']; ?>
          <?php if ($minBal > 0): ?>
            <p class="text-xs text-amber-600 mt-0.5">Min. balance: $<?php echo number_format($minBal, 2); ?></p>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($acc['type'] === 'checking'): ?>
          <?php $overdraft = (float) $acc['overdraft_limit']; ?>
          <?php if ($overdraft > 0): ?>
            <p class="text-xs text-blue-600 mt-1">Overdraft up to $<?php echo number_format($overdraft, 2); ?></p>
          <?php endif; ?>
        <?php endif; ?>
        <?php if ($bal < 0): ?>
          <p class="text-xs text-red-600 mt-1">⚠️ Overdrawn</p>
        <?php endif; ?>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if ($currentBalance < 0): ?>
    <div class="p-3 mb-4 text-sm bg-red-50 border border-red-200 rounded-lg text-red-700">
      ⚠️ Your total balance is negative. Overdraft fees may apply.
    </div>
  <?php endif; ?>

  <!-- Transaction Filters -->
  <form method="GET" class="mb-4 flex flex-wrap items-end gap-3">
    <?php if ($accountId): ?>
      <input type="hidden" name="account_id" value="<?php echo $accountId; ?>" />
    <?php endif; ?>
    <div>
      <label for="date_from" class="block text-xs font-medium text-gray-500 mb-1">From</label>
      <input type="date" name="date_from" id="date_from" value="<?php echo htmlspecialchars($dateFrom); ?>"
        class="rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500" />
    </div>
    <div>
      <label for="date_to" class="block text-xs font-medium text-gray-500 mb-1">To</label>
      <input type="date" name="date_to" id="date_to" value="<?php echo htmlspecialchars($dateTo); ?>"
        class="rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500" />
    </div>
    <div>
      <label for="category_id" class="block text-xs font-medium text-gray-500 mb-1">Category</label>
      <select name="category_id" id="category_id"
        class="rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500">
        <option value="">All categories</option>
        <?php foreach ($categories as $cat): ?>
          <option value="<?php echo $cat['id']; ?>" <?php echo $categoryId == $cat['id'] ? 'selected' : ''; ?>>
            <?php echo ($cat['icon'] ?? '') . ' ' . htmlspecialchars($cat['name']); ?>
          </option>
        <?php endforeach; ?>
      </select>
    </div>
    <button type="submit"
      class="rounded-md bg-emerald-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-emerald-500">
      Filter
    </button>
    <?php if ($dateFrom || $dateTo || $categoryId): ?>
      <a href="dashboard.php<?php
      $clearParams = [];
      if ($accountId)
        $clearParams[] = 'account_id=' . $accountId;
      echo $clearParams ? '?' . implode('&', $clearParams) : '';
      ?>" class="text-sm text-gray-500 hover:text-gray-700 underline">Clear filters</a>
    <?php endif; ?>
    <?php if ($accountId): ?>
      <a href="dashboard.php" class="text-sm text-gray-500 hover:text-gray-700 underline">Show all accounts</a>
    <?php endif; ?>
  </form>

  <!-- Export Actions -->
  <div class="flex flex-wrap gap-2 mb-4">
    <?php
    $exportParams = [];
    if ($dateFrom)
      $exportParams[] = 'date_from=' . urlencode($dateFrom);
    if ($dateTo)
      $exportParams[] = 'date_to=' . urlencode($dateTo);
    if ($accountId)
      $exportParams[] = 'account_id=' . $accountId;
    if ($categoryId)
      $exportParams[] = 'category_id=' . $categoryId;
    $exportQuery = $exportParams ? '?' . implode('&', $exportParams) : '';
    ?>
    <a href="./export.php<?php echo $exportQuery; ?>"
      class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200 transition-colors">
      📥 Export CSV
    </a>
    <a href="./statement.php<?php echo $exportQuery ? '?' . implode('&', array_filter($exportParams, fn($p) => !str_starts_with($p, 'category'))) : ''; ?>"
      class="inline-flex items-center gap-1.5 rounded-md bg-gray-100 px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-gray-200 transition-colors">
      📄 Download Statement
    </a>
  </div>

  <!-- Spending Charts -->
  <?php if (!empty($spendingByCategory) && $spendingTotal > 0): ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
      <!-- Doughnut Chart -->
      <div class="rounded-xl border border-gray-200 p-5">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Spending by Category</h3>
        <div class="flex items-center gap-4">
          <div class="w-48 h-48 flex-shrink-0">
            <canvas id="categoryChart"></canvas>
          </div>
          <div class="flex-1 space-y-1.5">
            <?php foreach ($spendingByCategory as $cat): ?>
              <?php $pct = $spendingTotal > 0 ? round(($cat['total'] / $spendingTotal) * 100, 1) : 0; ?>
              <div class="flex items-center justify-between text-xs">
                <div class="flex items-center gap-1.5">
                  <span class="w-2.5 h-2.5 rounded-full flex-shrink-0"
                    style="background-color: <?php echo htmlspecialchars($cat['color']); ?>"></span>
                  <span><?php echo htmlspecialchars($cat['icon'] ?? '') . ' ' . htmlspecialchars($cat['name']); ?></span>
                </div>
                <span class="font-medium text-gray-700">$<?php echo number_format($cat['total'], 2); ?> <span
                    class="text-gray-400">(<?php echo $pct; ?>%)</span></span>
              </div>
            <?php endforeach; ?>
          </div>
        </div>
      </div>

      <!-- Bar Chart: Monthly Trend -->
      <div class="rounded-xl border border-gray-200 p-5">
        <h3 class="text-sm font-semibold text-gray-700 mb-3">Monthly Spending Trend</h3>
        <div class="h-48">
          <canvas id="monthlyChart"></canvas>
        </div>
      </div>
    </div>

    <script>
      (function () {
        // Doughnut chart
        const catCtx = document.getElementById('categoryChart');
        if (catCtx) {
          new Chart(catCtx, {
            type: 'doughnut',
            data: {
              labels: <?php echo json_encode(array_map(fn($c) => ($c['icon'] ?? '') . ' ' . $c['name'], $spendingByCategory)); ?>,
              datasets: [{
                data: <?php echo json_encode(array_map(fn($c) => round($c['total'], 2), $spendingByCategory)); ?>,
                backgroundColor: <?php echo json_encode(array_column($spendingByCategory, 'color')); ?>,
                borderWidth: 2,
                borderColor: '#fff',
              }]
            },
            options: {
              responsive: true,
              maintainAspectRatio: false,
              plugins: {
                legend: { display: false },
                tooltip: {
                  callbacks: {
                    label: function (ctx) {
                      return ctx.label + ': $' + ctx.parsed.toFixed(2);
                    }
                  }
                }
              },
              cutout: '60%',
            }
          });
        }

        // Bar chart
        const barCtx = document.getElementById('monthlyChart');
        if (barCtx) {
          const monthData = <?php echo json_encode($monthlySpending); ?>;
          new Chart(barCtx, {
            type: 'bar',
            data: {
              labels: monthData.map(m => {
                const [y, mo] = m.month.split('-');
                return new Date(y, mo - 1).toLocaleString('default', { month: 'short', year: '2-digit' });
              }),
              datasets: [{
                label: 'Spending',
                data: monthData.map(m => parseFloat(m.total)),
                backgroundColor: '#059669',
                borderRadius: 6,
                maxBarThickness: 40,
              }]
            },
            options: {
              responsive: true,
              maintainAspectRatio: false,
              plugins: {
                legend: { display: false },
                tooltip: {
                  callbacks: {
                    label: function (ctx) { return '$' + ctx.parsed.y.toFixed(2); }
                  }
                }
              },
              scales: {
                y: {
                  beginAtZero: true,
                  ticks: { callback: function (v) { return '$' + v; } },
                  grid: { color: '#f3f4f6' },
                },
                x: { grid: { display: false } },
              }
            }
          });
        }
      })();
    </script>
  <?php endif; ?>

  <!-- Transaction Table -->
  <?php if ($activeAccount): ?>
    <h3 class="text-sm font-semibold text-gray-600 mb-2">
      <?php echo $typeLabels[$activeAccount['type']] ?? ucfirst($activeAccount['type']); ?>
      — <?php echo htmlspecialchars($activeAccount['account_number']); ?>
    </h3>
  <?php endif; ?>

  <?php if (empty($userTransactions)): ?>
    <p class="text-center text-gray-500 py-8">No transactions found.</p>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="min-w-full divide-y divide-gray-200">
        <thead class="bg-gray-50">
          <tr>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Date</th>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Description</th>
            <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase tracking-wider">Category</th>
            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Amount</th>
            <th class="px-4 py-3 text-right text-xs font-medium text-gray-500 uppercase tracking-wider">Balance</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-gray-200">
          <?php
          $reversed = array_reverse($userTransactions);
          // Encode categories for Alpine
          $categoriesJson = json_encode($categories);
          foreach ($reversed as $t):
            $date = DateTime::createFromFormat('Y-m-d H:i:s', $t['date']);
            $dateStr = $date ? $date->format('M d, Y h:i A') : $t['date'];
            $amount = (float) $t['amount'];
            $balance = (float) $t['running_balance'];
            $type = $t['type'];
            $sender = $t['sender_email'];
            $receiver = $t['receiver_name'];
            $receiverEmail = $t['receiver_email'];
            $catName = $t['category_name'] ?? null;
            $catIcon = $t['category_icon'] ?? null;
            $catColor = $t['category_color'] ?? null;
            $catId = $t['category_id'] ?? null;
            ?>
            <tr class="hover:bg-gray-50" x-data="{
              editing: false,
              catId: <?php echo $catId ?: 'null'; ?>,
              saving: false,
              async saveCategory(event) {
                this.saving = true;
                const form = new FormData();
                form.append('action', 'update_category');
                form.append('transaction_id', <?php echo (int) $t['id']; ?>);
                form.append('category_id', this.catId || '');
                form.append('_csrf_token', '<?php echo csrf_token(); ?>');
                try {
                  const res = await fetch('dashboard.php', { method: 'POST', body: form });
                  const data = await res.json();
                  if (data.success) { this.editing = false; }
                } catch(e) { console.error(e); }
                this.saving = false;
              }
            }">
              <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-500"><?php echo htmlspecialchars($dateStr); ?></td>
              <td class="px-4 py-3 whitespace-nowrap text-sm font-medium text-gray-900">
                <?php if ($type === 'deposit'): ?>
                  Deposit from <?= htmlspecialchars($sender) ?>
                <?php elseif ($type === 'withdraw'): ?>
                  Withdrawal to <?= htmlspecialchars($sender) ?>
                <?php elseif ($type === 'transfer'): ?>
                  <?php if ($t['direction'] === 'in'): ?>
                    Transfer from <?= htmlspecialchars($sender) ?>
                  <?php else: ?>
                    Transfer to <?= htmlspecialchars($receiver) ?>
                  <?php endif; ?>
                <?php elseif ($type === 'interest'): ?>
                  Interest earned
                <?php elseif ($type === 'overdraft_fee'): ?>
                  <span class="text-red-600">Overdraft fee</span>
                <?php else: ?>
                  <?= htmlspecialchars($type) ?>
                <?php endif; ?>
              </td>
              <!-- Category cell with inline edit -->
              <td class="px-4 py-3 whitespace-nowrap text-sm">
                <template x-if="!editing">
                  <button @click="editing = true"
                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium hover:opacity-80 transition-opacity"
                    style="background-color: <?php echo $catColor ? $catColor . '20' : '#f3f4f6'; ?>; color: <?php echo $catColor ?: '#6b7280'; ?>;">
                    <?php if ($catIcon): ?>
                      <span><?php echo htmlspecialchars($catIcon); ?></span>
                    <?php endif; ?>
                    <?php echo $catName ? htmlspecialchars($catName) : 'Uncategorized'; ?>
                  </button>
                </template>
                <template x-if="editing">
                  <div class="flex items-center gap-1">
                    <select x-model.number="catId" @change="saveCategory()" :disabled="saving"
                      class="rounded border border-gray-300 px-1 py-0.5 text-xs text-gray-700 focus:ring-1 focus:ring-emerald-500">
                      <option value="">None</option>
                      <?php foreach ($categories as $cat): ?>
                        <option value="<?php echo $cat['id']; ?>">
                          <?php echo ($cat['icon'] ?? '') . ' ' . htmlspecialchars($cat['name']); ?></option>
                      <?php endforeach; ?>
                    </select>
                    <button @click="editing = false" class="text-xs text-gray-400 hover:text-gray-600">✕</button>
                  </div>
                </template>
              </td>
              <td class="px-4 py-3 whitespace-nowrap text-sm text-right">
                <?php if ($t['direction'] === 'in'): ?>
                  <span class="text-green-600 font-medium">+$<?= number_format($amount, 2) ?></span>
                <?php elseif ($t['direction'] === 'out'): ?>
                  <span class="text-red-600 font-medium">-$<?= number_format($amount, 2) ?></span>
                <?php else: ?>
                  $<?= number_format($amount, 2) ?>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3 whitespace-nowrap text-sm text-gray-900 text-right">
                $<?= number_format($balance, 2) ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <div class="mt-4 flex justify-between items-center">
      <span class="text-sm text-gray-500">
        Showing <?= count($userTransactions); ?> of <?= $pagination['total']; ?> transactions
      </span>
      <div>
        <?php
        $queryBase = '';
        if ($dateFrom)
          $queryBase .= '&date_from=' . urlencode($dateFrom);
        if ($dateTo)
          $queryBase .= '&date_to=' . urlencode($dateTo);
        if ($accountId)
          $queryBase .= '&account_id=' . $accountId;
        if ($categoryId)
          $queryBase .= '&category_id=' . $categoryId;
        ?>
        <?php if ($page > 1): ?>
          <a href="?page=<?= $page - 1 . $queryBase; ?>" class="text-sm text-indigo-600 hover:underline">← Previous</a>
        <?php endif; ?>
        <?php if ($page < $pagination['total_pages']): ?>
          <a href="?page=<?= $page + 1 . $queryBase; ?>" class="ml-4 text-sm text-indigo-600 hover:underline">Next →</a>
        <?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php require __DIR__ . '/../app/Views/customer_footer.php'; ?>