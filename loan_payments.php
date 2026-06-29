<?php
/**
 * Loan Payments Cron Script
 *
 * Run daily to process due loan payments automatically.
 * Usage: php loan_payments.php
 *
 * Recommended cron schedule: 0 2 * * * (daily at 2am)
 */

require_once __DIR__ . '/vendor/autoload.php';

use Bangubank\Models\User;
use Bangubank\Models\BalanceManager;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\LoanManager;

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];

echo "[" . date('Y-m-d H:i:s') . "] Processing due loan payments...\n";

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);
$loanManager = new LoanManager($pdo, $user, $balanceManager, $accountManagement);

$results = $loanManager->processDuePayments();

if (empty($results)) {
    echo "  No payments due today.\n";
} else {
    $success = 0;
    $failed = 0;
    foreach ($results as $r) {
        $status = $r['success'] ? '✓' : '✕';
        echo "  {$status} Loan #{$r['loan_id']} payment #{$r['payment_number']}: {$r['message']}\n";
        if ($r['success']) {
            $success++;
        } else {
            $failed++;
        }
    }
    echo "  Done: {$success} paid, {$failed} failed.\n";
}

echo "[" . date('Y-m-d H:i:s') . "] Complete.\n";
