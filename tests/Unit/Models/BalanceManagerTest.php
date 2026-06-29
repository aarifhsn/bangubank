<?php
declare(strict_types=1);

use Bangubank\Models\User;
use Bangubank\Models\BalanceManager;
use PHPUnit\Framework\TestCase;

class BalanceManagerTest extends TestCase
{
    private ?PDO $pdo;
    private ?User $user;
    private ?BalanceManager $balanceManager;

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
    }

    // ---- Helper: register user, log in, return userId ----
    private function createAndLogin(string $email, string $name = 'Test User'): int
    {
        $this->user->register($name, $email, 'Password1');
        $this->assertTrue($this->user->login($email, 'Password1'));
        return $this->user->getLoggedInUserID();
    }

    // ---- Helper: set checking account balance directly ----
    private function setCheckingBalance(int $userId, float $balance): void
    {
        $this->pdo->prepare("UPDATE accounts SET balance = :bal WHERE user_id = :uid AND type = 'checking'")
            ->execute(['bal' => $balance, 'uid' => $userId]);
    }

    // ---- Helper: get checking account row ----
    private function getCheckingAccount(int $userId): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM accounts WHERE user_id = :uid AND type = 'checking'");
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetch();
    }

    // ================================================================
    // getBalance
    // ================================================================

    public function testGetBalanceReturnsZeroForNewUser(): void
    {
        $this->createAndLogin('balance_new@example.com');

        $balance = $this->balanceManager->getBalance();
        $this->assertEquals(0.0, $balance);
    }

    public function testGetBalanceSumsAllAccounts(): void
    {
        $userId = $this->createAndLogin('balance_sum@example.com', 'Balance Sum');

        $this->setCheckingBalance($userId, 100.0);
        $this->pdo->prepare("UPDATE accounts SET balance = 200 WHERE user_id = :uid AND type = 'savings'")
            ->execute(['uid' => $userId]);

        $balance = $this->balanceManager->getBalance();
        $this->assertEquals(300.0, $balance);
    }

    // ================================================================
    // updateBalance
    // ================================================================

    public function testUpdateBalanceIncreasesAccountBalance(): void
    {
        $userId = $this->createAndLogin('bal_update@example.com', 'Bal Update');
        $this->setCheckingBalance($userId, 50.0);

        $result = $this->balanceManager->updateBalance('Bal Update', 'bal_update@example.com', 25.50);
        $this->assertTrue($result);

        $account = $this->getCheckingAccount($userId);
        $this->assertEquals(75.50, (float)$account['balance']);
    }

    public function testUpdateBalanceDecreasesBalanceWhenNegativeAmount(): void
    {
        $userId = $this->createAndLogin('bal_neg@example.com', 'Bal Neg');
        $this->setCheckingBalance($userId, 100.0);

        $result = $this->balanceManager->updateBalance('Bal Neg', 'bal_neg@example.com', -20.0);
        $this->assertTrue($result);

        $account = $this->getCheckingAccount($userId);
        $this->assertEquals(80.0, (float)$account['balance']);
    }

    public function testUpdateBalanceReturnsFalseForNonExistentUser(): void
    {
        $result = $this->balanceManager->updateBalance('Ghost', 'ghost@example.com', 100);
        $this->assertFalse($result);
    }

    // ================================================================
    // updateAccountBalance
    // ================================================================

    public function testUpdateAccountBalanceModifiesSpecificAccount(): void
    {
        $userId = $this->createAndLogin('bal_specific@example.com', 'Bal Specific');

        $stmt = $this->pdo->prepare("SELECT id FROM accounts WHERE user_id = :uid AND type = 'savings'");
        $stmt->execute(['uid' => $userId]);
        $savingsId = (int)$stmt->fetchColumn();

        $this->balanceManager->updateAccountBalance($savingsId, 100.0);

        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE id = :id");
        $stmt->execute(['id' => $savingsId]);
        $this->assertEquals(100.0, (float)$stmt->fetchColumn());
    }

    // ================================================================
    // applyOverdraftFee
    // ================================================================

    public function testOverdraftFeeAppliedWhenBalanceGoesNegative(): void
    {
        $userId = $this->createAndLogin('overdraft@example.com', 'Overdraft User');
        $this->setCheckingBalance($userId, 10.0);

        $account = $this->getCheckingAccount($userId);

        // Simulate a withdrawal that makes balance negative
        $this->balanceManager->updateAccountBalance($account['id'], -50.0); // balance = -40

        $fee = $this->balanceManager->applyOverdraftFee($account['id']);
        $this->assertEquals(BalanceManager::OVERDRAFT_FEE, $fee);

        // Balance should now be -40 - 35 = -75
        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE id = :id");
        $stmt->execute(['id' => $account['id']]);
        $this->assertEquals(-75.0, (float)$stmt->fetchColumn());
    }

    public function testOverdraftFeeNotAppliedWhenBalanceIsZero(): void
    {
        $userId = $this->createAndLogin('nooverdraft@example.com', 'No Overdraft');
        $this->setCheckingBalance($userId, 0.0);

        $account = $this->getCheckingAccount($userId);

        $fee = $this->balanceManager->applyOverdraftFee($account['id']);
        $this->assertEquals(0.0, $fee);
    }

    public function testOverdraftFeeNotAppliedWhenBalanceIsPositive(): void
    {
        $userId = $this->createAndLogin('positive@example.com', 'Positive User');
        $this->setCheckingBalance($userId, 100.0);

        $account = $this->getCheckingAccount($userId);

        $fee = $this->balanceManager->applyOverdraftFee($account['id']);
        $this->assertEquals(0.0, $fee);
    }
}
