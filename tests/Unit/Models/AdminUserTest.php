<?php
declare(strict_types=1);

use Bangubank\Models\AdminUser;
use Bangubank\Models\User;
use PHPUnit\Framework\TestCase;

class AdminUserTest extends TestCase
{
    private ?PDO $pdo;
    private ?User $user;
    private ?AdminUser $adminUser;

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
        $this->adminUser = new AdminUser(__DIR__ . '/../../../storage/users.json', $this->pdo, 'database');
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
        $this->adminUser = null;
    }

    // ================================================================
    // Create Admin
    // ================================================================

    public function testCreateAdmin(): void
    {
        // Capture output from createAdmin
        ob_start();
        $result = $this->adminUser->createAdmin('Test Admin', 'admin@test.com', 'AdminPass1');
        ob_end_clean();

        $this->assertTrue($result);

        $admin = $this->adminUser->getAdminUser('admin@test.com');
        $this->assertNotNull($admin);
        $this->assertEquals('admin', $admin['role']);
        $this->assertEquals('Test Admin', $admin['name']);
    }

    // ================================================================
    // Get Admin User
    // ================================================================

    public function testGetAdminUserReturnsNullForNonAdmin(): void
    {
        // Insert a regular customer
        ob_start();
        $this->user->register('Customer User', 'customer@test.com', 'Password1');
        ob_end_clean();

        $result = $this->adminUser->getAdminUser('customer@test.com');
        $this->assertFalse($result); // fetch() returns false when no rows match
    }

    public function testGetAdminUserReturnsAdmin(): void
    {
        ob_start();
        $this->adminUser->createAdmin('Admin User', 'admin2@test.com', 'AdminPass1');
        ob_end_clean();

        $result = $this->adminUser->getAdminUser('admin2@test.com');
        $this->assertNotNull($result);
        $this->assertEquals('admin', $result['role']);
    }

    // ================================================================
    // Admin Login
    // ================================================================

    public function testAdminLogin(): void
    {
        ob_start();
        $this->adminUser->createAdmin('Login Admin', 'admin_login@test.com', 'AdminPass1');
        ob_end_clean();

        ob_start();
        $result = $this->adminUser->adminLogin('admin_login@test.com', 'AdminPass1');
        ob_end_clean();

        $this->assertTrue($result);
        $this->assertEquals('admin_login@test.com', $_SESSION['email']);
    }

    public function testAdminLoginFailsWithWrongPassword(): void
    {
        ob_start();
        $this->adminUser->createAdmin('Fail Admin', 'fail@test.com', 'AdminPass1');
        ob_end_clean();

        ob_start();
        $result = $this->adminUser->adminLogin('fail@test.com', 'WrongPassword');
        ob_end_clean();

        $this->assertFalse($result);
    }

    // ================================================================
    // Admin Logout
    // ================================================================

    public function testAdminLogout(): void
    {
        ob_start();
        $this->adminUser->createAdmin('Logout Admin', 'logout@test.com', 'AdminPass1');
        ob_end_clean();

        ob_start();
        $this->adminUser->adminLogin('logout@test.com', 'AdminPass1');
        ob_end_clean();

        $this->assertTrue(isset($_SESSION['email']));

        $this->adminUser->adminLogout();
        $this->assertEmpty($_SESSION);
    }

    // ================================================================
    // Admin Logged In
    // ================================================================

    public function testAdminLoggedInReturnsFalseWhenNotLoggedIn(): void
    {
        unset($_SESSION['email']);
        $this->assertFalse($this->adminUser->adminLoggedIn());
    }

    public function testAdminLoggedInWhenSessionHasAdmin(): void
    {
        ob_start();
        $this->adminUser->createAdmin('LoggedIn Admin', 'li@test.com', 'AdminPass1');
        ob_end_clean();

        ob_start();
        $this->adminUser->adminLogin('li@test.com', 'AdminPass1');
        ob_end_clean();

        $this->assertTrue($this->adminUser->adminLoggedIn());
    }
}
