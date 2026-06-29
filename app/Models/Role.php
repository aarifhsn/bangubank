<?php

declare(strict_types=1);

namespace Bangubank\Models;

use PDO;

/**
 * Role-based access control (RBAC) model.
 *
 * Provides permission checking against the roles, permissions, and
 * role_permissions tables. The existing `users.role` VARCHAR column
 * stores the role name; this model reads from the normalized tables
 * to resolve granular permissions.
 */
class Role
{
    private PDO $pdo;
    private array $cache = [];

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * Get all permission names for a given role.
     */
    public function getPermissions(string $roleName): array
    {
        $key = "perms_{$roleName}";
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }

        $stmt = $this->pdo->prepare(
            "SELECT p.name
             FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             JOIN roles r ON r.id = rp.role_id
             WHERE r.name = :role
             ORDER BY p.name"
        );
        $stmt->execute([':role' => $roleName]);
        $result = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $this->cache[$key] = $result;
        return $result;
    }

    /**
     * Check if a role has a specific permission.
     */
    public function hasPermission(string $roleName, string $permission): bool
    {
        $perms = $this->getPermissions($roleName);
        return in_array($permission, $perms, true);
    }

    /**
     * Get all roles.
     */
    public function getAllRoles(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM roles ORDER BY display_name");
        return $stmt->fetchAll();
    }

    /**
     * Get a role by name.
     */
    public function getRoleByName(string $name): ?array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM roles WHERE name = :name");
        $stmt->execute([':name' => $name]);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Get all permissions (for admin UI).
     */
    public function getAllPermissions(): array
    {
        $stmt = $this->pdo->query("SELECT * FROM permissions ORDER BY name");
        return $stmt->fetchAll();
    }

    /**
     * Assign a role to a user by updating the users.role column.
     */
    public function assignRole(int $userId, string $roleName): bool
    {
        // Verify the role exists in the roles table
        $role = $this->getRoleByName($roleName);
        if (!$role) {
            return false;
        }

        $stmt = $this->pdo->prepare("UPDATE users SET role = :role WHERE id = :id");
        return $stmt->execute([':role' => $roleName, ':id' => $userId]);
    }

    /**
     * Get the permission names for the currently logged-in user's role.
     */
    public function getCurrentUserPermissions(): array
    {
        $role = $_SESSION['role'] ?? 'customer';
        return $this->getPermissions($role);
    }

    /**
     * Check if the currently logged-in user has a specific permission.
     */
    public function currentUserHasPermission(string $permission): bool
    {
        if (!isset($_SESSION['email'])) {
            return false;
        }
        $role = $_SESSION['role'] ?? 'customer';
        return $this->hasPermission($role, $permission);
    }
}
