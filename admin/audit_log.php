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
require_permission($pdo, 'view_audit_log');

$auditLog = new AuditLog($pdo);

// Filters
$page = max(1, (int)($_GET['page'] ?? 1));
$actionFilter = trim($_GET['action'] ?? '') ?: null;
$dateFrom = trim($_GET['date_from'] ?? '') ?: null;
$dateTo = trim($_GET['date_to'] ?? '') ?: null;

$filters = [];
if ($actionFilter) $filters['action'] = $actionFilter;
if ($dateFrom) $filters['date_from'] = $dateFrom;
if ($dateTo) $filters['date_to'] = $dateTo;

$result = $auditLog->getLogs($filters, $page, 50);
$logs = $result['logs'];
$pagination = $result;

$actionTypes = $auditLog->getActionTypes();

// Action badge colors
$actionColors = [
    'login'                 => 'bg-green-100 text-green-800',
    'login_failed'          => 'bg-red-100 text-red-800',
    'password_change'       => 'bg-yellow-100 text-yellow-800',
    'deposit'               => 'bg-emerald-100 text-emerald-800',
    'withdraw'              => 'bg-orange-100 text-orange-800',
    'transfer'              => 'bg-blue-100 text-blue-800',
    'internal_transfer'     => 'bg-indigo-100 text-indigo-800',
    'loan_approve'          => 'bg-green-100 text-green-800',
    'loan_reject'           => 'bg-red-100 text-red-800',
    'loan_payment'          => 'bg-teal-100 text-teal-800',
    'recurring_create'      => 'bg-purple-100 text-purple-800',
    'customer_update'       => 'bg-sky-100 text-sky-800',
    'customer_status_change'=> 'bg-amber-100 text-amber-800',
    'suspicious_activity'   => 'bg-red-100 text-red-800',
    'overdraft_fee'         => 'bg-red-50 text-red-700',
];

$pageTitle = 'Audit Log';
$activeNav = 'audit_log';
$headerTitle = 'Audit Log';
require __DIR__ . '/../app/Views/admin_header.php';
?>

<div class="bg-white rounded-lg py-8">
  <div class="px-4 sm:px-6 lg:px-8">
    <!-- Filters -->
    <form method="GET" class="mb-6 flex flex-wrap items-end gap-3">
      <div>
        <label for="action" class="block text-xs font-medium text-gray-500 mb-1">Action</label>
        <select name="action" id="action"
          class="rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500">
          <option value="">All actions</option>
          <?php foreach ($actionTypes as $at): ?>
            <option value="<?php echo htmlspecialchars($at); ?>" <?php echo $actionFilter === $at ? 'selected' : ''; ?>>
              <?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $at))); ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label for="date_from" class="block text-xs font-medium text-gray-500 mb-1">From</label>
        <input type="date" name="date_from" id="date_from" value="<?php echo htmlspecialchars($dateFrom ?? ''); ?>"
          class="rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500" />
      </div>
      <div>
        <label for="date_to" class="block text-xs font-medium text-gray-500 mb-1">To</label>
        <input type="date" name="date_to" id="date_to" value="<?php echo htmlspecialchars($dateTo ?? ''); ?>"
          class="rounded-md border border-gray-300 px-3 py-1.5 text-sm focus:ring-2 focus:ring-sky-500 focus:border-sky-500" />
      </div>
      <button type="submit"
        class="rounded-md bg-sky-600 px-3 py-1.5 text-sm font-semibold text-white shadow-sm hover:bg-sky-500">
        Filter
      </button>
      <?php if ($actionFilter || $dateFrom || $dateTo): ?>
        <a href="./audit_log.php" class="text-sm text-gray-500 hover:text-gray-700 underline">Clear</a>
      <?php endif; ?>
    </form>

    <!-- Log Table -->
    <?php if (empty($logs)): ?>
      <div class="text-center py-12">
        <span class="text-4xl">📋</span>
        <p class="mt-4 text-gray-500">No audit log entries found.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 border border-gray-200 rounded-lg">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Timestamp</th>
              <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">User</th>
              <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Action</th>
              <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">Description</th>
              <th class="px-4 py-3 text-left text-xs font-medium text-gray-500 uppercase">IP</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-200">
            <?php foreach ($logs as $log): ?>
              <?php
                $colorClass = $actionColors[$log['action']] ?? 'bg-gray-100 text-gray-700';
                $actionDate = DateTime::createFromFormat('Y-m-d H:i:s', $log['created_at']);
                $actionLabel = ucfirst(str_replace('_', ' ', $log['action']));
              ?>
              <tr class="hover:bg-gray-50">
                <td class="px-4 py-3 whitespace-nowrap text-xs text-gray-500">
                  <?php echo $actionDate ? $actionDate->format('M d, Y h:i:s A') : $log['created_at']; ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap text-sm">
                  <?php if ($log['user_name']): ?>
                    <span class="font-medium text-gray-900"><?php he($log['user_name']); ?></span>
                    <span class="text-gray-400 text-xs"><?php he($log['user_email']); ?></span>
                  <?php else: ?>
                    <span class="text-gray-400">System</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium <?php echo $colorClass; ?>">
                    <?php echo $actionLabel; ?>
                  </span>
                </td>
                <td class="px-4 py-3 text-sm text-gray-700 max-w-md truncate">
                  <?php he($log['description'] ?? ''); ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap text-xs text-gray-400 font-mono">
                  <?php he($log['ip_address'] ?? '—'); ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div class="mt-4 flex justify-between items-center">
        <span class="text-sm text-gray-500">
          Showing <?php echo count($logs); ?> of <?php echo $pagination['total']; ?> entries
        </span>
        <div>
          <?php
          $qp = '';
          if ($actionFilter) $qp .= '&action=' . urlencode($actionFilter);
          if ($dateFrom) $qp .= '&date_from=' . urlencode($dateFrom);
          if ($dateTo) $qp .= '&date_to=' . urlencode($dateTo);
          ?>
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
