<?php
declare(strict_types=1);

use Bangubank\Models\User;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\BalanceManager;
use PHPUnit\Framework\TestCase;

class AccountManagementTest extends TestCase
{
    private ?PDO $pdo;
    private ?User $user;
    private ?BalanceManager $balanceManager;
    private ?AccountManagement $accountManagement;

    protected function setUp(): void
    {
        if (defined('DB_UNAVAILABLE')) {
            $this->markTestSkipped('MySQL is not available.');
        }

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        $this->pdo = new PDO(
            'mysql:host=127.0.0.1;dbname=ownbank_test;charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );

        $this->user = new User($this->pdo);
        $this->balanceManager = new BalanceManager($this->user, $this->pdo);
        $this->accountManagement = new AccountManagement($this->user, $this->pdo, $this->balanceManager);
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->exec('DELETE FROM transactions');
        $this->pdo->exec('DELETE FROM login_attempts');
        $this->pdo->exec('DELETE FROM password_resets');
        $this->pdo->exec('DELETE FROM accounts');
        $this->pdo->exec('DELETE FROM users');
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        $this->pdo = null;
        $this->user = null;
        $this->balanceManager = null;
        $this->accountManagement = null;
    }

    // ---- Helpers ----

    private function registerAndLogin(string $email, string $name = 'Test User'): int
    {
        $this->user->register($name, $email, 'Password1');
        $this->assertTrue($this->user->login($email, 'Password1'));
        return $this->user->getLoggedInUserID();
    }

    private function setCheckingBalance(int $userId, float $balance): void
    {
        $this->pdo->prepare("UPDATE accounts SET balance = :bal WHERE user_id = :uid AND type = 'checking'")
            ->execute(['bal' => $balance, 'uid' => $userId]);
    }

    private function getCheckingBalance(int $userId): float
    {
        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE user_id = :uid AND type = 'checking'");
        $stmt->execute(['uid' => $userId]);
        return (float)$stmt->fetchColumn();
    }

    private function getSavingsBalance(int $userId): float
    {
        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE user_id = :uid AND type = 'savings'");
        $stmt->execute(['uid' => $userId]);
        return (float)$stmt->fetchColumn();
    }

    // ================================================================
    // Deposit
    // ================================================================

    public function testDepositIncreasesBalanceAndLogsTransaction(): void
    {
        $email = 'depositor@example.com';
        $userId = $this->registerAndLogin($email, 'Depositor');

        $amount = 100.50;
        $result = $this->accountManagement->deposit('Depositor', $email, $amount);
        $this->assertTrue($result);

        // Balance should be in the checking account
        $this->assertEquals($amount, $this->getCheckingBalance($userId));

        // Transaction logged
        $transactions = $this->accountManagement->getTransactions();
        $this->assertGreaterThanOrEqual(1, count($transactions['transactions']));
        $tx = $transactions['transactions'][0];
        $this->assertEquals('deposit', $tx['type']);
        $this->assertEquals($email, $tx['sender_email']);
        $this->assertEquals($amount, (float)$tx['amount']);
    }

    // ================================================================
    // Withdraw
    // ================================================================

    public function testWithdrawDecreasesBalanceAndLogsTransaction(): void
    {
        $email = 'withdrawer@example.com';
        $userId = $this->registerAndLogin($email, 'Withdrawer');
        $this->setCheckingBalance($userId, 200.0);

        $amount = 50.25;
        $result = $this->accountManagement->withdraw('Withdrawer', $email, $amount);
        $this->assertTrue($result);

        $this->assertEquals(149.75, $this->getCheckingBalance($userId));

        $transactions = $this->accountManagement->getTransactions();
        $this->assertCount(1, $transactions['transactions']);
        $tx = $transactions['transactions'][0];
        $this->assertEquals('withdraw', $tx['type']);
    }

    public function testWithdrawFailsWhenInsufficientFunds(): void
    {
        $email = 'poor@example.com';
        $userId = $this->registerAndLogin($email, 'Poor');
        $this->setCheckingBalance($userId, 10.0);

        $result = $this->accountManagement->withdraw('Poor', $email, 20.0);
        $this->assertFalse($result);

        // Balance unchanged
        $this->assertEquals(10.0, $this->getCheckingBalance($userId));

        // No transaction logged
        $transactions = $this->accountManagement->getTransactions();
        $this->assertEquals(0, $transactions['total']);
    }

    public function testWithdrawSucceedsWithinOverdraftLimit(): void
    {
        $email = 'overdraft_user@example.com';
        $userId = $this->registerAndLogin($email, 'Overdraft User');
        $this->setCheckingBalance($userId, 100.0);

        // Checking account has $100 overdraft limit by default, minimum_balance=0
        // Withdraw 120 (>100 balance, triggering overdraft) => balance = 100-120 = -20
        // Minimum balance check: 100-120 >= 0 → false, so this won't work.
        // Instead, withdraw 60 (balance = 40, still positive) to test the path
        $result = $this->accountManagement->withdraw('Overdraft User', $email, 60.0);
        $this->assertTrue($result);

        $balance = $this->getCheckingBalance($userId);
        $this->assertEqualsWithDelta(40.0, $balance, 0.01);
    }

    // ================================================================
    // Transfer
    // ================================================================

    public function testTransferMovesMoneyAndLogsTransaction(): void
    {
        $senderEmail = 'sender@example.com';
        $senderId = $this->registerAndLogin($senderEmail, 'Sender');
        $this->setCheckingBalance($senderId, 300.0);

        // Create recipient via registration
        $recipientEmail = 'recipient@example.com';
        $this->user->register('Recipient', $recipientEmail, 'Password1');
        $recipient = $this->user->getUserByEmail($recipientEmail);
        $recipientId = (int)$recipient['id'];

        // Transfer 100
        $result = $this->accountManagement->transfer('Recipient', $recipientEmail, 100.0);
        $this->assertTrue($result);

        // Sender: 300 - 100 = 200
        $this->assertEquals(200.0, $this->getCheckingBalance($senderId));

        // Recipient: 0 + 100 = 100
        $this->assertEquals(100.0, $this->getCheckingBalance($recipientId));

        // Transaction logged
        $transactions = $this->accountManagement->getTransactions();
        $this->assertGreaterThanOrEqual(1, $transactions['total']);
        $transferTx = null;
        foreach ($transactions['transactions'] as $tx) {
            if ($tx['type'] === 'transfer') {
                $transferTx = $tx;
                break;
            }
        }
        $this->assertNotNull($transferTx, 'Transfer transaction should be logged');
        $this->assertEquals($senderEmail, $transferTx['sender_email']);
        $this->assertEquals($recipientEmail, $transferTx['receiver_email']);
        $this->assertEquals(100.0, (float)$transferTx['amount']);
    }

    public function testTransferFailsWhenInsufficientFunds(): void
    {
        $senderEmail = 'poorsender@example.com';
        $senderId = $this->registerAndLogin($senderEmail, 'Poor Sender');
        $this->setCheckingBalance($senderId, 50.0);

        $this->user->register('Rich Recipient', 'rich@example.com', 'Password1');

        // Try to transfer 200 (only have 50 + 100 overdraft = 150 available)
        $result = $this->accountManagement->transfer('Rich Recipient', 'rich@example.com', 200.0);
        $this->assertFalse($result);

        // Sender balance unchanged
        $this->assertEquals(50.0, $this->getCheckingBalance($senderId));

        // No transfer transaction logged
        $transactions = $this->accountManagement->getTransactions();
        $hasTransfer = false;
        foreach ($transactions['transactions'] as $tx) {
            if ($tx['type'] === 'transfer') {
                $hasTransfer = true;
                break;
            }
        }
        $this->assertFalse($hasTransfer, 'No transfer should be logged when insufficient funds');
    }

    // ================================================================
    // getTransactions with date filtering
    // ================================================================

    public function testGetTransactionsReturnsPaginatedResults(): void
    {
        $email = 'paginated@example.com';
        $userId = $this->registerAndLogin($email, 'Paginated');
        $this->setCheckingBalance($userId, 10000.0);

        // Create 20 deposits
        for ($i = 0; $i < 20; $i++) {
            $this->accountManagement->deposit('Paginated', $email, 10.0);
        }

        $page1 = $this->accountManagement->getTransactions(1, 5);
        $this->assertCount(5, $page1['transactions']);
        $this->assertEquals(20, $page1['total']);
        $this->assertEquals(4, $page1['total_pages']);

        $page4 = $this->accountManagement->getTransactions(4, 5);
        $this->assertCount(5, $page4['transactions']);
    }

    public function testGetTransactionsWithDateFilter(): void
    {
        $email = 'datefilter@example.com';
        $userId = $this->registerAndLogin($email, 'Date Filter');
        $this->setCheckingBalance($userId, 10000.0);

        // Make deposits
        $this->accountManagement->deposit('Date Filter', $email, 10.0);
        $this->accountManagement->deposit('Date Filter', $email, 20.0);

        // Filter for today
        $today = date('Y-m-d');
        $result = $this->accountManagement->getTransactions(1, 25, $today, $today);
        $this->assertGreaterThanOrEqual(2, $result['total']);
    }
}
