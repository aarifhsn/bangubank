<?php
/**
 * Monthly Statement PDF Generator
 *
 * Generates a branded PDF bank statement for the selected month.
 * Usage: customer/statement.php?month=2026-06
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

$userId = $user->getLoggedInUserID();
$email = $_SESSION['email'];
$month = $_GET['month'] ?? date('Y-m');

// Validate month format
if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
  $month = date('Y-m');
}

$dateFrom = $month . '-01';
$dateTo = date('Y-m-t', strtotime($dateFrom)); // Last day of month
$monthLabel = date('F Y', strtotime($dateFrom));

// Fetch data
$loggedInUser = $user->getLoggedInUser();
$accounts = $user->getAccounts();
$totalBalance = $balanceManager->getBalance() ?? 0.0;

// Get transactions for the month
$allTransactions = $accountManagement->getTransactions(1, 10000, $dateFrom, $dateTo);
$transactions = $allTransactions['transactions'];

// Get summary
$summary = $accountManagement->getTransactionSummary($userId, $dateFrom, $dateTo);

// Build transaction rows for HTML
$txRows = [];
$runningBalance = $totalBalance;

// Reverse to get chronological order
$transactions = array_reverse($transactions);

foreach ($transactions as $t) {
  $date = DateTime::createFromFormat('Y-m-d H:i:s', $t['date']);
  $dateStr = $date ? $date->format('M d, Y') : $t['date'];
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
        : "Transfer to {$receiver}";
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
  $category = $t['category_name'] ?? '';

  $txRows[] = [
    'date' => $dateStr,
    'description' => $description,
    'category' => $category,
    'amount' => $amount,
    'direction' => $direction,
    'type' => ucfirst(str_replace('_', ' ', $type)),
  ];
}

// Generate month options for the last 12 months
$monthOptions = [];
for ($i = 0; $i < 12; $i++) {
  $m = date('Y-m', strtotime("-{$i} months"));
  $monthOptions[$m] = date('F Y', strtotime($m));
}

// Build HTML for PDF
$typeLabels = ['checking' => 'Checking', 'savings' => 'Savings', 'credit' => 'Credit'];

$accountsHtml = '';
foreach ($accounts as $acc) {
  $label = $typeLabels[$acc['type']] ?? ucfirst($acc['type']);
  $num = $acc['account_number'] ?? '—';
  $bal = number_format((float)$acc['balance'], 2);
  $accountsHtml .= "<tr><td>{$label}</td><td style='font-family:monospace;'>{$num}</td><td style='text-align:right;'>\${$bal}</td></tr>";
}

$transactionsHtml = '';
foreach ($txRows as $row) {
  $amountFormatted = number_format($row['amount'], 2);
  $amountClass = $row['direction'] === 'in' ? 'color:#16a34a;' : 'color:#dc2626;';
  $amountPrefix = $row['direction'] === 'in' ? '+' : '-';
  $cat = htmlspecialchars($row['category'] ?: '—');
  $desc = htmlspecialchars($row['description']);
  $transactionsHtml .= "<tr>
    <td>{$row['date']}</td>
    <td>{$desc}</td>
    <td>{$cat}</td>
    <td style='{$amountClass} text-align:right; font-weight:600;'>{$amountPrefix}\${$amountFormatted}</td>
  </tr>";
}

$summaryHtml = "
  <tr><td>Total Deposits</td><td style='text-align:right; color:#16a34a;'>+\$" . number_format($summary['deposits'], 2) . "</td></tr>
  <tr><td>Total Withdrawals</td><td style='text-align:right; color:#dc2626;'>-\$" . number_format($summary['withdrawals'], 2) . "</td></tr>
  <tr><td>Total Transfers</td><td style='text-align:right;'>\$" . number_format($summary['transfers'], 2) . "</td></tr>
  <tr><td>Interest Earned</td><td style='text-align:right; color:#16a34a;'>+\$" . number_format($summary['interest'], 2) . "</td></tr>
  <tr><td>Overdraft Fees</td><td style='text-align:right; color:#dc2626;'>-\$" . number_format($summary['overdraft_fees'], 2) . "</td></tr>
  <tr><td>Loan Payments</td><td style='text-align:right; color:#dc2626;'>-\$" . number_format($summary['loan_payments'], 2) . "</td></tr>
  <tr style='font-weight:bold; border-top:2px solid #333;'><td>Total Transactions</td><td style='text-align:right;'>" . $summary['count'] . "</td></tr>
";

$html = <<<HTML
<!DOCTYPE html>
<html>
<head>
<meta charset="UTF-8">
<style>
  * { margin: 0; padding: 0; box-sizing: border-box; }
  body { font-family: 'Helvetica Neue', Arial, sans-serif; font-size: 11px; color: #333; line-height: 1.5; }
  .container { max-width: 700px; margin: 0 auto; padding: 30px; }
  .header { text-align: center; margin-bottom: 30px; padding-bottom: 20px; border-bottom: 3px solid #059669; }
  .header h1 { font-size: 28px; color: #059669; margin-bottom: 5px; }
  .header h2 { font-size: 16px; color: #666; font-weight: normal; }
  .info-grid { display: flex; justify-content: space-between; margin-bottom: 25px; }
  .info-grid .col { width: 48%; }
  .info-grid .label { font-size: 10px; color: #888; text-transform: uppercase; letter-spacing: 1px; }
  .info-grid .value { font-size: 13px; color: #333; margin-bottom: 8px; }
  .section-title { font-size: 14px; font-weight: 700; color: #059669; margin: 20px 0 10px 0; padding-bottom: 5px; border-bottom: 1px solid #e5e7eb; }
  table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
  th { background: #f9fafb; font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: #666; padding: 8px 6px; text-align: left; border-bottom: 2px solid #e5e7eb; }
  td { padding: 6px; border-bottom: 1px solid #f3f4f6; font-size: 11px; }
  .summary-table td { padding: 5px 10px; }
  .total-row td { font-weight: bold; border-top: 2px solid #333; padding-top: 8px; }
  .footer { margin-top: 30px; padding-top: 15px; border-top: 1px solid #e5e7eb; text-align: center; font-size: 9px; color: #999; }
</style>
</head>
<body>
<div class="container">
  <div class="header">
    <h1>🏦 BanguBank</h1>
    <h2>Monthly Statement</h2>
  </div>

  <div class="info-grid">
    <div class="col">
      <div class="label">Account Holder</div>
      <div class="value">{$loggedInUser['name']}</div>
      <div class="label">Email</div>
      <div class="value">{$email}</div>
    </div>
    <div class="col" style="text-align:right;">
      <div class="label">Statement Period</div>
      <div class="value">{$monthLabel}</div>
      <div class="label">Generated</div>
      <div class="value">{$monthLabel}</div>
    </div>
  </div>

  <div class="section-title">Account Summary</div>
  <table>
    <thead>
      <tr><th>Type</th><th>Account Number</th><th style="text-align:right;">Balance</th></tr>
    </thead>
    <tbody>
      {$accountsHtml}
      <tr style="font-weight:bold; border-top:2px solid #333;">
        <td colspan="2">Total Balance</td>
        <td style="text-align:right;">\${$totalBalance}</td>
      </tr>
    </tbody>
  </table>

  <div class="section-title">Transactions</div>
HTML;

if (empty($txRows)) {
  $html .= '<p style="color:#888; text-align:center; padding:20px 0;">No transactions for this period.</p>';
} else {
  $html .= <<<HTML
  <table>
    <thead>
      <tr><th>Date</th><th>Description</th><th>Category</th><th style="text-align:right;">Amount</th></tr>
    </thead>
    <tbody>
      {$transactionsHtml}
    </tbody>
  </table>
HTML;
}

$html .= <<<HTML
  <div class="section-title">Summary</div>
  <table class="summary-table">
    <tbody>
      {$summaryHtml}
    </tbody>
  </table>

  <div class="footer">
    <p>BanguBank — Portfolio Banking Application</p>
    <p>This is a demo statement. Not for real financial use.</p>
  </div>
</div>
</body>
</html>
HTML;

// Generate PDF with Dompdf
$dompdf = new \Dompdf\Dompdf();
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Add footer text
$canvas = $dompdf->getCanvas();
$canvas->page_text(250, 820, "Page {PAGE_NUM} of {PAGE_COUNT}", null, 8, [0.5, 0.5, 0.5]);

// Output PDF
$filename = "BanguBank_Statement_{$month}.pdf";
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: private, max-age=0, must-revalidate');
echo $dompdf->output();
exit;
