<?php
/**
 * CSV Export Endpoint
 *
 * Downloads transactions as a CSV file with the same filters as the dashboard.
 * Usage: customer/export.php?date_from=2026-01-01&date_to=2026-06-30&account_id=5&category_id=3
 */

require __DIR__ . '/../vendor/autoload.php';
use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;

$config = require __DIR__ . '/../app/config/config.php';
$pdo = $config['pdo'];
require_once __DIR__ . '/../app/bootstrap.php';

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);

if (!$user->isLoggedIn()) {
  header('Location: ../login.php');
  exit;
}

$email = $_SESSION['email'];
$dateFrom = trim($_GET['date_from'] ?? '') ?: null;
$dateTo = trim($_GET['date_to'] ?? '') ?: null;
$accountId = (int)($_GET['account_id'] ?? 0) ?: null;
$categoryId = (int)($_GET['category_id'] ?? 0) ?: null;

// Fetch all matching transactions (large limit)
$allTransactions = $accountManagement->getTransactions(1, 10000, $dateFrom, $dateTo, $accountId, $categoryId);
$transactions = $allTransactions['transactions'];

// Build file name
$filename = 'BanguBank_Transactions';
if ($dateFrom && $dateTo) {
    $filename .= '_' . $dateFrom . '_to_' . $dateTo;
} elseif ($dateFrom) {
    $filename .= '_from_' . $dateFrom;
} elseif ($dateTo) {
    $filename .= '_until_' . $dateTo;
}
$filename .= '_' . date('Y-m-d') . '.csv';

// Set headers for CSV download
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// Open output stream
$output = fopen('php://output', 'w');

// Add BOM for Excel UTF-8 compatibility
fprintf($output, chr(0xEF) . chr(0xBB) . chr(0xBF));

// CSV header row
fputcsv($output, ['Date', 'Type', 'Description', 'Category', 'Amount', 'Account']);

// Transaction rows
foreach ($transactions as $t) {
    $date = DateTime::createFromFormat('Y-m-d H:i:s', $t['date']);
    $dateStr = $date ? $date->format('M d, Y h:i A') : $t['date'];

    // Determine description
    $type = $t['type'];
    $sender = $t['sender_email'];
    $receiver = $t['receiver_name'];
    $receiverEmail = $t['receiver_email'];
    $direction = ($type === 'deposit' || ($type === 'transfer' && $receiverEmail === $email) || ($type === 'interest' && $receiverEmail === $email)) ? 'in' : 'out';

    switch ($type) {
        case 'deposit':
            $description = "Deposit from {$sender}";
            break;
        case 'withdraw':
            $description = "Withdrawal";
            break;
        case 'transfer':
            $description = $direction === 'in'
                ? "Transfer from {$sender}"
                : "Transfer to {$receiver} ({$receiverEmail})";
            break;
        case 'interest':
            $description = "Interest earned";
            break;
        case 'overdraft_fee':
            $description = "Overdraft fee";
            break;
        case 'loan_disbursement':
            $description = "Loan disbursement";
            break;
        case 'loan_payment':
            $description = "Loan payment";
            break;
        default:
            $description = ucfirst(str_replace('_', ' ', $type));
    }

    $amount = (float)$t['amount'];
    $amountStr = $direction === 'in' ? "+\${$amount}" : ($direction === 'out' ? "-\${$amount}" : "\${$amount}");
    $category = $t['category_name'] ?? 'Uncategorized';

    fputcsv($output, [
        $dateStr,
        ucfirst(str_replace('_', ' ', $type)),
        $description,
        $category,
        $amountStr,
        $t['account_number'] ?? '—',
    ]);
}

fclose($output);
exit;
