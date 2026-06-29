<?php
declare(strict_types=1);

use Bangubank\Models\User;
use PHPUnit\Framework\TestCase;

class EmailVerificationTest extends TestCase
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
    // generateVerificationToken
    // ================================================================

    public function testGenerateVerificationToken(): void
    {
        $this->user->register('Token User', 'token@example.com', 'Password1');
        $userRecord = $this->user->getUserByEmail('token@example.com');
        $this->assertNotNull($userRecord);

        $token = $this->user->generateVerificationToken((int) $userRecord['id']);
        $this->assertNotNull($token);
        $this->assertEquals(64, strlen($token)); // bin2hex(32) = 64 chars

        // Verify it's stored in DB
        $stmt = $this->pdo->prepare("SELECT email_verification_token FROM users WHERE id = :id");
        $stmt->execute(['id' => $userRecord['id']]);
        $storedToken = $stmt->fetchColumn();
        $this->assertEquals($token, $storedToken);
    }

    // ================================================================
    // verifyEmail
    // ================================================================

    public function testVerifyEmailWithValidToken(): void
    {
        $email = 'verify@example.com';
        $this->user->register('Verify User', $email, 'Password1');
        $userRecord = $this->user->getUserByEmail($email);

        // Generate token
        $token = $this->user->generateVerificationToken((int) $userRecord['id']);

        // Verify
        $result = $this->user->verifyEmail($token);
        $this->assertTrue($result);

        // Check it's marked verified
        $verified = $this->user->isEmailVerified((int) $userRecord['id']);
        $this->assertTrue($verified);
    }

    public function testVerifyEmailWithInvalidToken(): void
    {
        $result = $this->user->verifyEmail('invalid_token_here');
        $this->assertFalse($result);
    }

    // ================================================================
    // isEmailVerified
    // ================================================================

    public function testIsEmailVerifiedReturnsFalseBeforeVerification(): void
    {
        $email = 'unverified@example.com';
        $this->user->register('Unverified', $email, 'Password1');
        $userRecord = $this->user->getUserByEmail($email);

        $verified = $this->user->isEmailVerified((int) $userRecord['id']);
        // In testing env, register() sets status='active' directly, but no email_verified_at
        $this->assertFalse($verified);
    }

    // ================================================================
    // getVerificationToken
    // ================================================================

    public function testGetVerificationToken(): void
    {
        $email = 'gettoken@example.com';
        $this->user->register('Get Token', $email, 'Password1');
        $userRecord = $this->user->getUserByEmail($email);

        $token = $this->user->generateVerificationToken((int) $userRecord['id']);
        $fetchedToken = $this->user->getVerificationToken((int) $userRecord['id']);
        $this->assertEquals($token, $fetchedToken);
    }

    // ================================================================
    // resendVerification
    // ================================================================

    public function testResendVerification(): void
    {
        $email = 'resend@example.com';
        $this->user->register('Resend', $email, 'Password1');
        $userRecord = $this->user->getUserByEmail($email);

        $firstToken = $this->user->generateVerificationToken((int) $userRecord['id']);
        $secondToken = $this->user->resendVerification($email);

        $this->assertNotNull($secondToken);
        // Should be a new token
        $this->assertNotEquals($firstToken, $secondToken);
    }

    public function testResendVerificationReturnsNullForVerifiedUser(): void
    {
        $email = 'already_verified@example.com';
        $this->user->register('Verified', $email, 'Password1');
        $userRecord = $this->user->getUserByEmail($email);

        // Directly mark as verified
        $this->pdo->prepare("UPDATE users SET email_verified_at = NOW() WHERE id = :id")
            ->execute(['id' => $userRecord['id']]);

        $token = $this->user->resendVerification($email);
        $this->assertNull($token);
    }
}
