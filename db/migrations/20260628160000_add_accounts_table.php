<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddAccountsTable extends AbstractMigration
{
    public function change(): void
    {
        // Drop the accounts table if it exists (to ensure a clean state in test environment)
        $this->execute('DROP TABLE IF EXISTS accounts');

        // Create accounts table
        $table = $this->table('accounts', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('type', 'enum', ['values' => ['checking', 'savings', 'credit'], 'null' => false, 'default' => 'checking'])
              ->addColumn('balance', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => false, 'default' => '0.00'])
              ->addColumn('account_number', 'string', ['limit' => 30, 'null' => false])
              ->addColumn('status', 'string', ['limit' => 20, 'null' => false, 'default' => 'active'])
              ->addColumn('created_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('updated_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'])
              ->addIndex(['user_id'], ['name' => 'idx_accounts_user_id'])
              ->addIndex(['account_number'], ['unique' => true, 'name' => 'idx_accounts_account_number'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->create();

        // Ensure all users have a non-null account_number (generate if missing)
        $this->execute("UPDATE users SET account_number = CONCAT('BANK-', SUBSTRING(MD5(RAND()) FROM 1 FOR 3), '-', SUBSTRING(MD5(RAND()) FROM 1 FOR 3), '-', SUBSTRING(MD5(RAND()) FROM 1 FOR 3)) WHERE account_number IS NULL");

        // Migrate data from users to accounts
        // Each user gets one account (checking) with their current balance and account number
        $this->execute(
            "INSERT INTO accounts (user_id, type, balance, account_number, status, created_at, updated_at)
             SELECT id, 'checking', balance, account_number, status, created_at, updated_at
             FROM users"
        );

        // Remove the balance and account_number columns from users table
        $this->table('users')
            ->removeColumn('balance')
            ->removeColumn('account_number')
            ->save();
    }
}