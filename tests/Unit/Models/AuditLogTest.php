<?php
declare(strict_types=1);

use Bangubank\Models\User;
use Bangubank\Models\AuditLog;
use PHPUnit\Framework\TestCase;

class AuditLogTest extends TestCase
{
    private ?PDO $pdo;
    private ?User $user;
    private ?AuditLog $auditLog;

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
        $this->auditLog = new AuditLog($this->pdo);
    }

    protected function tearDown(): void
    {
        $this->pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        $this->pdo->exec('DELETE FROM audit_log');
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
        $this->auditLog = null;
    }

    // ================================================================
    // Logging
    // ================================================================

    public function testLogCreatesEntry(): void
    {
        $result = $this->auditLog->log('test_action', 'Test description', null);
        $this->assertTrue($result);

        $logs = $this->auditLog->getLogs();
        $this->assertGreaterThanOrEqual(1, count($logs['logs']), 'At least one audit log entry should exist');
        $this->assertEquals('test_action', $logs['logs'][0]['action']);
        $this->assertEquals('Test description', $logs['logs'][0]['description']);
    }

    public function testLogWithMetadata(): void
    {
        $this->auditLog->log('login', 'User logged in', null, ['ip' => '127.0.0.1']);
        $logs = $this->auditLog->getLogs();
        $this->assertGreaterThanOrEqual(1, count($logs['logs']), 'At least one audit log entry should exist');

        $metadata = json_decode($logs['logs'][0]['metadata'] ?? '{}', true);
        $this->assertEquals('127.0.0.1', $metadata['ip']);
    }

    // ================================================================
    // Pagination & Filtering
    // ================================================================

    public function testGetLogsPaginates(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->auditLog->log('test', "Entry $i", null);
        }

        $page1 = $this->auditLog->getLogs([], 1, 3);
        $this->assertCount(3, $page1['logs']);
        $this->assertEquals(10, $page1['total']);

        $page4 = $this->auditLog->getLogs([], 4, 3);
        $this->assertCount(1, $page4['logs']);
    }

    public function testGetLogsFilterByAction(): void
    {
        $this->auditLog->log('login', 'Login test', null);
        $this->auditLog->log('logout', 'Logout test', null);
        $this->auditLog->log('login', 'Another login', null);

        $filtered = $this->auditLog->getLogs(['action' => 'login'], 1, 10);
        $this->assertCount(2, $filtered['logs']);
    }

    // ================================================================
    // Recent Activity
    // ================================================================

    public function testGetRecentActivity(): void
    {
        for ($i = 0; $i < 25; $i++) {
            $this->auditLog->log('test', "Entry $i", null);
        }

        $recent = $this->auditLog->getRecentActivity();
        $this->assertCount(20, $recent);
    }

    // ================================================================
    // Action Types
    // ================================================================

    public function testGetActionTypes(): void
    {
        $this->auditLog->log('login', 'Login', null);
        $this->auditLog->log('logout', 'Logout', null);
        $this->auditLog->log('deposit', 'Deposit', null);

        $types = $this->auditLog->getActionTypes();
        $this->assertContains('login', $types);
        $this->assertContains('logout', $types);
        $this->assertContains('deposit', $types);
    }
}
