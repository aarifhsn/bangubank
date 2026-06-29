<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddRbacTables extends AbstractMigration
{
    public function change(): void
    {
        // ---------------------------------------------------------------
        // Roles table
        // ---------------------------------------------------------------
        $table = $this->table('roles', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('name', 'string', ['limit' => 50, 'null' => false])
              ->addColumn('display_name', 'string', ['limit' => 100, 'null' => false])
              ->addColumn('description', 'text', ['null' => true])
              ->addIndex(['name'], ['unique' => true, 'name' => 'idx_role_name'])
              ->create();

        // ---------------------------------------------------------------
        // Permissions table
        // ---------------------------------------------------------------
        $table = $this->table('permissions', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('name', 'string', ['limit' => 100, 'null' => false])
              ->addColumn('description', 'text', ['null' => true])
              ->addIndex(['name'], ['unique' => true, 'name' => 'idx_permission_name'])
              ->create();

        // ---------------------------------------------------------------
        // Role-Permissions pivot table
        // ---------------------------------------------------------------
        $table = $this->table('role_permissions', ['id' => false, 'primary_key' => ['role_id', 'permission_id']]);
        $table->addColumn('role_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('permission_id', 'integer', ['signed' => false, 'null' => false])
              ->addForeignKey('role_id', 'roles', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->addForeignKey('permission_id', 'permissions', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->create();

        // ---------------------------------------------------------------
        // Seed default roles
        // ---------------------------------------------------------------
        $table = $this->table('roles');
        $rows = [
            ['name' => 'admin',    'display_name' => 'Administrator',     'description' => 'Full system access'],
            ['name' => 'customer', 'display_name' => 'Customer',          'description' => 'Regular bank customer'],
            ['name' => 'teller',   'display_name' => 'Teller',            'description' => 'View-only access to customer data'],
            ['name' => 'auditor',  'display_name' => 'Auditor',           'description' => 'Read-only access to logs and analytics'],
        ];
        $table->insert($rows)->save();

        // Seed default permissions
        $table = $this->table('permissions');
        $rows = [
            ['name' => 'view_customers',        'description' => 'View customer list and details'],
            ['name' => 'edit_customers',        'description' => 'Edit customer information'],
            ['name' => 'add_customers',         'description' => 'Add new customers'],
            ['name' => 'toggle_customer_status','description' => 'Activate/deactivate customers'],
            ['name' => 'view_transactions',     'description' => 'View all transactions'],
            ['name' => 'manage_transactions',   'description' => 'Override or adjust transactions'],
            ['name' => 'view_loans',            'description' => 'View loan applications'],
            ['name' => 'approve_loans',         'description' => 'Approve loan applications'],
            ['name' => 'reject_loans',          'description' => 'Reject loan applications'],
            ['name' => 'view_audit_log',        'description' => 'View the audit log'],
            ['name' => 'view_analytics',        'description' => 'View analytics dashboard'],
            ['name' => 'manage_settings',       'description' => 'Manage system settings'],
            ['name' => 'view_accounts',         'description' => 'View customer accounts'],
            ['name' => 'edit_accounts',         'description' => 'Edit account details'],
            ['name' => 'manage_roles',          'description' => 'Manage user roles'],
        ];
        $table->insert($rows)->save();

        // Map permissions to roles via the pivot table
        $this->seedRolePermissions();
    }

    private function seedRolePermissions(): void
    {
        $pdo = $this->getAdapter()->getConnection();

        // Fetch role IDs
        $roles = [];
        $stmt = $pdo->query("SELECT id, name FROM roles");
        while ($row = $stmt->fetch()) {
            $roles[$row['name']] = (int) $row['id'];
        }

        // Fetch permission IDs
        $perms = [];
        $stmt = $pdo->query("SELECT id, name FROM permissions");
        while ($row = $stmt->fetch()) {
            $perms[$row['name']] = (int) $row['id'];
        }

        // Admin — all permissions
        $allPerms = array_values($perms);
        $insert = $pdo->prepare("INSERT INTO role_permissions (role_id, permission_id) VALUES (:rid, :pid)");
        if (isset($roles['admin'])) {
            foreach ($allPerms as $pid) {
                $insert->execute([':rid' => $roles['admin'], ':pid' => $pid]);
            }
        }

        // Teller — view-only customer + transaction + account + loan access
        $tellerPerms = ['view_customers', 'view_transactions', 'view_accounts', 'view_loans'];
        if (isset($roles['teller'])) {
            foreach ($tellerPerms as $p) {
                if (isset($perms[$p])) {
                    $insert->execute([':rid' => $roles['teller'], ':pid' => $perms[$p]]);
                }
            }
        }

        // Auditor — view-only logs + analytics + customers + transactions + accounts
        $auditorPerms = ['view_customers', 'view_transactions', 'view_audit_log', 'view_analytics', 'view_accounts'];
        if (isset($roles['auditor'])) {
            foreach ($auditorPerms as $p) {
                if (isset($perms[$p])) {
                    $insert->execute([':rid' => $roles['auditor'], ':pid' => $perms[$p]]);
                }
            }
        }

        // Customer — no admin permissions (uses separate customer auth)
    }
}
