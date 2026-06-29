<?php
declare(strict_types=1);

use Bangubank\Models\User;
use PHPUnit\Framework\TestCase;

class UserTest extends TestCase
{
    private ?PDO $pdo;
    private ?User $user;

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
    }

    // ================================================================
    // Password Strength Validation
    // ================================================================

    public function testPasswordTooShort(): void
    {
        $errors = $this->user->validatePasswordStrength('Ab1');
        $this->assertContains('Password must be at least 8 characters', $errors);
    }

    public function testPasswordMissingUppercase(): void
    {
        $errors = $this->user->validatePasswordStrength('password1');
        $this->assertContains('Password must contain at least one uppercase letter', $errors);
    }

    public function testPasswordMissingNumber(): void
    {
        $errors = $this->user->validatePasswordStrength('PasswordNo');
        $this->assertContains('Password must contain at least one number', $errors);
    }

    public function testStrongPasswordPasses(): void
    {
        $errors = $this->user->validatePasswordStrength('SecurePass1');
        $this->assertEmpty($errors);
    }

    // ================================================================
    // Account Number Generation
    // ================================================================

    public function testGenerateAccountNumberFormat(): void
    {
        $number = $this->user->generateAccountNumber();
        $this->assertNotNull($number);
        $this->assertMatchesRegularExpression('/^BANK-[A-F0-9]{6}-[A-F0-9]{6}-[A-F0-9]{6}$/', $number);
    }

    public function testGenerateAccountNumberIsUnique(): void
    {
        $numbers = [];
        for ($i = 0; $i < 10; $i++) {
            $numbers[] = $this->user->generateAccountNumber();
        }
        $this->assertCount(10, array_unique($numbers), 'All generated account numbers should be unique');
    }

    // ================================================================
    // Registration
    // ================================================================

    public function testRegisterCreatesCheckingAndSavingsAccounts(): void
    {
        $email = 'newuser@example.com';
        $result = $this->user->register('New User', $email, 'Password1');
        $this->assertTrue($result);

        $user = $this->user->getUserByEmail($email);
        $this->assertNotNull($user);

        // Should have checking and savings accounts
        $accounts = $this->pdo->prepare("SELECT * FROM accounts WHERE user_id = :uid");
        $accounts->execute(['uid' => $user['id']]);
        $rows = $accounts->fetchAll();

        $types = array_column($rows, 'type');
        $this->assertContains('checking', $types);
        $this->assertContains('savings', $types);
        $this->assertCount(2, $rows);
    }

    public function testRegisterPreventsDuplicateEmail(): void
    {
        $email = 'duplicate@example.com';

        $this->assertTrue($this->user->register('First User', $email, 'Password1'));
        $this->assertFalse($this->user->register('Second User', $email, 'Password1'));

        // Only one user should exist
        $user = $this->user->getUserByEmail($email);
        $this->assertEquals('First User', $user['name']);
    }

    // ================================================================
    // Login
    // ================================================================

    public function testLoginSetsSession(): void
    {
        $email = 'logintest@example.com';
        $this->user->register('Login Test', $email, 'Password1');

        $result = $this->user->login($email, 'Password1');
        $this->assertTrue($result);
        $this->assertTrue($this->user->isLoggedIn());
        $this->assertEquals($email, $this->user->getEmail());
    }

    public function testLoginFailsWithWrongPassword(): void
    {
        $email = 'wrongpw@example.com';
        $this->user->register('Wrong PW', $email, 'Password1');

        $result = $this->user->login($email, 'WrongPassword99');
        $this->assertFalse($result);
    }

    public function testLoginFailsForNonExistentUser(): void
    {
        $result = $this->user->login('ghost@example.com', 'Password1');
        $this->assertFalse($result);
    }

    // ================================================================
    // Interest Accrual
    // ================================================================

    public function testAccrueInterestOnSavingsAccount(): void
    {
        $email = 'interest@example.com';
        $this->user->register('Interest User', $email, 'Password1');
        $user = $this->user->getUserByEmail($email);
        $userId = $user['id'];

        // Set savings balance to 1000
        $this->pdo->prepare("UPDATE accounts SET balance = 1000 WHERE user_id = :uid AND type = 'savings'")
            ->execute(['uid' => $userId]);

        // Savings has 0.01% interest rate (set during registration)
        // Update to a more visible rate for testing
        $this->pdo->prepare("UPDATE accounts SET interest_rate = 5.0 WHERE user_id = :uid AND type = 'savings'")
            ->execute(['uid' => $userId]);

        $totalInterest = $this->user->accrueInterest();
        $this->assertIsFloat($totalInterest);
        $this->assertGreaterThan(0, $totalInterest);

        // Check savings balance increased
        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE user_id = :uid AND type = 'savings'");
        $stmt->execute(['uid' => $userId]);
        $newBalance = (float)$stmt->fetchColumn();
        // 1000 + (1000 * 5/100) = 1050
        $this->assertEqualsWithDelta(1050.0, $newBalance, 0.01);

        // Check an interest transaction was logged
        $stmt = $this->pdo->prepare("SELECT * FROM transactions WHERE user_id = :uid AND type = 'interest'");
        $stmt->execute(['uid' => $userId]);
        $tx = $stmt->fetch();
        $this->assertNotNull($tx, 'Interest transaction should be logged');
        $this->assertEquals('interest', $tx['type']);
        $this->assertEquals($email, $tx['sender_email']);
        $this->assertEquals($email, $tx['receiver_email']);
    }

    public function testAccrueInterestSkipsZeroRateAccounts(): void
    {
        $email = 'nointerest@example.com';
        $this->user->register('No Interest', $email, 'Password1');
        $user = $this->user->getUserByEmail($email);
        $userId = $user['id'];

        // Set checking balance to 500 (checking has 0% interest rate)
        $this->pdo->prepare("UPDATE accounts SET balance = 500 WHERE user_id = :uid AND type = 'checking'")
            ->execute(['uid' => $userId]);

        // Savings has 0.01% rate, so it will accrue something small
        // Set savings to 0 to avoid it
        $this->pdo->prepare("UPDATE accounts SET balance = 0 WHERE user_id = :uid AND type = 'savings'")
            ->execute(['uid' => $userId]);

        $totalInterest = $this->user->accrueInterest();

        // Checking at 0% = $0 interest, savings at 0.01% of $0 = $0
        $this->assertEqualsWithDelta(0.0, $totalInterest, 0.01);

        // Checking balance should be unchanged
        $stmt = $this->pdo->prepare("SELECT balance FROM accounts WHERE user_id = :uid AND type = 'checking'");
        $stmt->execute(['uid' => $userId]);
        $this->assertEquals(500.0, (float)$stmt->fetchColumn());
    }

    // ================================================================
    // Profile Update
    // ================================================================

    public function testUpdateProfileChangesNameAndEmail(): void
    {
        $email = 'profile@example.com';
        $this->user->register('Profile User', $email, 'Password1');
        $user = $this->user->getUserByEmail($email);

        $result = $this->user->updateProfile($user['id'], 'Updated Name', 'updated@example.com');
        $this->assertTrue($result);

        $updated = $this->user->getUserById($user['id']);
        $this->assertEquals('Updated Name', $updated['name']);
        $this->assertEquals('updated@example.com', $updated['email']);
    }
}
