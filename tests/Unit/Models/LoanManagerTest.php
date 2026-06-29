<?php
declare(strict_types=1);

use Bangubank\Models\User;
use Bangubank\Models\BalanceManager;
use Bangubank\Models\AccountManagement;
use Bangubank\Models\LoanManager;
use PHPUnit\Framework\TestCase;

class LoanManagerTest extends TestCase
{
    private ?PDO $pdo;
    private ?User $user;
    private ?BalanceManager $balanceManager;
    private ?AccountManagement $accountManagement;
    private ?LoanManager $loanManager;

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
        $this->loanManager = new LoanManager($this->pdo, $this->user, $this->balanceManager, $this->accountManagement);
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->exec('DELETE FROM loan_payments');
        $this->pdo->exec('DELETE FROM loans');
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
        $this->loanManager = null;
    }

    private function registerAndLogin(string $email, string $name = 'Test User'): int
    {
        $this->user->register($name, $email, 'Password1');
        $this->assertTrue($this->user->login($email, 'Password1'));
        return $this->user->getLoggedInUserID();
    }

    private function getCheckingAccountId(int $userId): int
    {
        $stmt = $this->pdo->prepare("SELECT id FROM accounts WHERE user_id = :uid AND type = 'checking' LIMIT 1");
        $stmt->execute(['uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    // ================================================================
    // Apply
    // ================================================================

    public function testApplyForLoan(): void
    {
        $userId = $this->registerAndLogin('loan_applicant@example.com', 'Loan Applicant');
        $accountId = $this->getCheckingAccountId($userId);

        $loanId = $this->loanManager->apply($userId, $accountId, 1000.00, 8.5, 12, 'Test loan');
        $this->assertNotFalse($loanId, 'Loan application should succeed');
        $this->assertIsInt($loanId);

        // Verify the loan was created
        $loan = $this->loanManager->getLoanById($loanId);
        $this->assertNotNull($loan);
        $this->assertEquals('pending', $loan['status']);
        $this->assertEquals(1000.00, (float)$loan['principal']);
    }

    // ================================================================
    // Approve
    // ================================================================

    public function testApproveLoan(): void
    {
        $userId = $this->registerAndLogin('loan_approve@example.com', 'Loan Approve');
        $accountId = $this->getCheckingAccountId($userId);

        $loanId = $this->loanManager->apply($userId, $accountId, 500.00, 10.0, 6, 'Approve test');
        $this->assertNotFalse($loanId);

        $result = $this->loanManager->approveLoan($loanId, $userId);
        $this->assertTrue($result);

        $loan = $this->loanManager->getLoanById($loanId);
        $this->assertEquals('active', $loan['status']);

        // Payment schedule should be created
        $schedule = $this->loanManager->getPaymentSchedule($loanId);
        $this->assertCount(6, $schedule);
    }

    // ================================================================
    // Reject
    // ================================================================

    public function testRejectLoan(): void
    {
        $userId = $this->registerAndLogin('loan_reject@example.com', 'Loan Reject');
        $accountId = $this->getCheckingAccountId($userId);

        $loanId = $this->loanManager->apply($userId, $accountId, 200.00, 12.0, 3, 'Reject test');
        $this->assertNotFalse($loanId);

        $result = $this->loanManager->rejectLoan($loanId, $userId);
        $this->assertTrue($result);

        $loan = $this->loanManager->getLoanById($loanId);
        $this->assertEquals('rejected', $loan['status']);
    }

    // ================================================================
    // Make Payment
    // ================================================================

    public function testMakePayment(): void
    {
        $userId = $this->registerAndLogin('loan_pay@example.com', 'Loan Payer');
        $accountId = $this->getCheckingAccountId($userId);

        $loanId = $this->loanManager->apply($userId, $accountId, 600.00, 12.0, 3, 'Payment test');
        $this->assertNotFalse($loanId);
        $this->loanManager->approveLoan($loanId, $userId);

        // Set enough balance
        $this->pdo->prepare("UPDATE accounts SET balance = 1000 WHERE id = :id")
            ->execute(['id' => $accountId]);

        $schedule = $this->loanManager->getPaymentSchedule($loanId);
        $this->assertNotEmpty($schedule);

        // Make first payment
        $result = $this->loanManager->makePayment($loanId, $userId);
        $this->assertTrue($result, 'First payment should succeed');
    }

    // ================================================================
    // Status transitions
    // ================================================================

    public function testLoanStatusTransitions(): void
    {
        $userId = $this->registerAndLogin('loan_status@example.com', 'Status Test');
        $accountId = $this->getCheckingAccountId($userId);

        $loanId = $this->loanManager->apply($userId, $accountId, 300.00, 8.0, 4, 'Status test');
        $this->assertNotFalse($loanId);

        // pending
        $loan = $this->loanManager->getLoanById($loanId);
        $this->assertNotNull($loan);
        $this->assertEquals('pending', $loan['status']);

        // active
        $this->loanManager->approveLoan($loanId, $userId);
        $loan = $this->loanManager->getLoanById($loanId);
        $this->assertEquals('active', $loan['status']);

        // Pay off all payments
        $this->pdo->prepare("UPDATE accounts SET balance = 1000 WHERE id = :id")
            ->execute(['id' => $accountId]);

        $schedule = $this->loanManager->getPaymentSchedule($loanId);
        foreach ($schedule as $payment) {
            $result = $this->loanManager->makePayment($loanId, $userId);
            $this->assertTrue($result, 'Payment ' . $payment['payment_number'] . ' should succeed');
        }

        // paid_off
        $loan = $this->loanManager->getLoanById($loanId);
        $this->assertEquals('paid_off', $loan['status']);
    }
}
