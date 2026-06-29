<?php
/**
 * Recurring Transfers Cron Script
 *
 * Run daily to process due recurring transfers.
 * Usage: php recurring_transfers.php
 *
 * Recommended cron schedule: 0 3 * * * (daily at 3am, after loan_payments.php)
 */

require_once __DIR__ . '/vendor/autoload.php';

use Bangubank\Models\User;
use Bangubank\Models\BalanceManager;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\RecurringTransfer;

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];

echo "[" . date('Y-m-d H:i:s') . "] Processing due recurring transfers...\n";

$user = new User($pdo);
$balanceManager = new BalanceManager($user, $pdo);
$accountManagement = new AccountManagement($user, $pdo, $balanceManager);
$recurringTransfer = new RecurringTransfer($pdo, $user, $accountManagement);

$results = $recurringTransfer->processDueTransfers();

if (empty($results)) {
    echo "  No recurring transfers due today.\n";
} else {
    $success = 0;
    $failed = 0;
    foreach ($results as $r) {
        $status = $r['success'] ? '✓' : '✕';
        echo "  {$status} Recurring transfer #{$r['transfer_id']}: {$r['message']}\n";
        if ($r['success']) {
            $success++;
        } else {
            $failed++;
        }
    }
    echo "  Done: {$success} processed, {$failed} failed.\n";
}

echo "[" . date('Y-m-d H:i:s') . "] Complete.\n";
