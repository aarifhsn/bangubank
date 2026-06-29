<?php
declare(strict_types=1);

use Bangubank\Models\Role;
use PHPUnit\Framework\TestCase;

class RoleTest extends TestCase
{
    private ?PDO $pdo;
    private ?Role $role;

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

        $this->role = new Role($this->pdo);
    }

    protected function tearDown(): void
    {
        // Don't delete roles/permissions — they are baseline seeded data from migrations.
        // Only clean test data that we might have added (none in this test class).

        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        $this->pdo = null;
        $this->role = null;
    }

    // ================================================================
    // getAllRoles
    // ================================================================

    public function testGetAllRolesReturnsSeededRoles(): void
    {
        $roles = $this->role->getAllRoles();
        $this->assertCount(4, $roles);
        $names = array_column($roles, 'name');
        $this->assertContains('admin', $names);
        $this->assertContains('customer', $names);
        $this->assertContains('teller', $names);
        $this->assertContains('auditor', $names);
    }

    // ================================================================
    // getRoleByName
    // ================================================================

    public function testGetRoleByNameReturnsNullForMissing(): void
    {
        $role = $this->role->getRoleByName('nonexistent');
        $this->assertNull($role);
    }

    // ================================================================
    // getAllPermissions
    // ================================================================

    public function testGetAllPermissionsReturnsSeededPermissions(): void
    {
        $perms = $this->role->getAllPermissions();
        $this->assertCount(15, $perms);
        $names = array_column($perms, 'name');
        $this->assertContains('view_customers', $names);
        $this->assertContains('edit_customers', $names);
        $this->assertContains('manage_roles', $names);
    }

    // ================================================================
    // getPermissions
    // ================================================================

    public function testGetPermissionsReturnsEmptyForMissingRole(): void
    {
        $perms = $this->role->getPermissions('ghost_role');
        $this->assertEmpty($perms);
    }

    // ================================================================
    // hasPermission
    // ================================================================

    public function testHasPermissionReturnsFalseForMissingRole(): void
    {
        $this->assertFalse($this->role->hasPermission('ghost_role', 'view_customers'));
    }

    // ================================================================
    // assignRole
    // ================================================================

    public function testAssignRoleFailsForNonExistentRole(): void
    {
        $result = $this->role->assignRole(1, 'nonexistent');
        $this->assertFalse($result);
    }
}
