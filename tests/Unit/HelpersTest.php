<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

// Ensure helpers are loaded
require_once __DIR__ . '/../../app/helpers.php';

class HelpersTest extends TestCase
{
    protected function setUp(): void
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $_SESSION = [];
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        $_POST = [];
    }

    // ================================================================
    // CSRF
    // ================================================================

    public function testCsrfTokenReturnsSessionToken(): void
    {
        $_SESSION['csrf_token'] = 'test_token_abc';
        $this->assertEquals('test_token_abc', csrf_token());
    }

    public function testCsrfTokenReturnsEmptyWhenNotSet(): void
    {
        unset($_SESSION['csrf_token']);
        $this->assertEquals('', csrf_token());
    }

    public function testCsrfTokenIsStableAcrossCalls(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $token1 = csrf_token();
        $token2 = csrf_token();
        $this->assertEquals($token1, $token2, 'CSRF token should be stable across calls');
    }

    public function testCsrfValidatePassesWithCorrectToken(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $token = $_SESSION['csrf_token'];
        $_POST['_csrf_token'] = $token;

        $result = csrf_validate($err);
        $this->assertTrue($result);
        $this->assertNull($err);
    }

    public function testCsrfValidateFailsWithWrongToken(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_POST['_csrf_token'] = 'invalid_token';

        $result = csrf_validate($err);
        $this->assertFalse($result);
        $this->assertNotEmpty($err);
    }

    public function testCsrfValidateFailsWithMissingToken(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        unset($_POST['_csrf_token']);

        $result = csrf_validate($err);
        $this->assertFalse($result);
    }

    public function testCsrfValidateRegeneratesTokenAfterSuccessfulValidation(): void
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $token1 = $_SESSION['csrf_token'];
        $_POST['_csrf_token'] = $token1;
        csrf_validate();

        $newToken = $_SESSION['csrf_token'];
        $this->assertNotEquals($token1, $newToken, 'Token should be regenerated after successful validation');
    }

    // ================================================================
    // Flash messages
    // ================================================================

    public function testFlashSetAndGet(): void
    {
        flash_set('success', 'Operation completed');
        $this->assertTrue(flash_has('success'));

        $message = flash_get('success');
        $this->assertEquals('Operation completed', $message);
    }

    public function testFlashGetRemovesMessage(): void
    {
        flash_set('info', 'Note');
        flash_get('info');
        $this->assertFalse(flash_has('info'));
        // After consuming, flash_get returns empty string
        $this->assertEquals('', flash_get('info'));
    }

    public function testFlashHasReturnsFalseForMissingKey(): void
    {
        $this->assertFalse(flash_has('nonexistent'));
    }
}
