<?php
/**
 * Interest accrual script for savings accounts.
 * Run this periodically (e.g., via cron) or trigger it from an admin interface.
 */

require __DIR__ . '/vendor/autoload.php';

// Load environment variables
$dotenv = Dotenv\Dotenv::createImmutable(__DIR__);
$dotenv->load();

$config = require __DIR__ . '/app/config/config.php';
$pdo = $config['pdo'];

// Initialize the User model
use Bangubank\Models\User;
$user = new User($pdo);

// Accrue interest for all accounts with interest_rate > 0
$interest = $user->accrueInterest();

if ($interest === false) {
    echo "Error accruing interest.\n";
    exit;
}

echo "Total interest accrued: $" . number_format($interest, 2) . "\n";
echo "Done.\n";
?>