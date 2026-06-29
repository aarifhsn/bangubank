<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class InitSchema extends AbstractMigration
{
    /**
     * Change Method.
     *
     * Write your reversible migrations using this method.
     *
     * More information on writing migrations is available here:
     * https://book.cakephp.org/phinx/0/en/migrations.html#the-change-method
     *
     * Remember to call "create()" or "update()" and NOT "save()" when working
     * with the Table class.
     */
    public function change(): void
    {
        // Drop existing tables if they exist (for idempotency in development)
        $this->execute('DROP TABLE IF EXISTS transactions');
        $this->execute('DROP TABLE IF EXISTS login_attempts');
        $this->execute('DROP TABLE IF EXISTS password_resets');
        $this->execute('DROP TABLE IF EXISTS users');

        // Users table
        $table = $this->table('users', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('name', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('email', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('password', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('role', 'string', ['limit' => 255, 'null' => true, 'default' => 'customer'])
              ->addColumn('balance', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => true, 'default' => '0.00'])
              ->addColumn('account_number', 'string', ['limit' => 30, 'null' => true])
              ->addColumn('status', 'string', ['limit' => 20, 'null' => true, 'default' => 'active'])
              ->addColumn('created_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('updated_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'])
              ->addIndex(['account_number'], ['unique' => true, 'name' => 'idx_account_number'])
              ->addIndex(['email'], ['unique' => true, 'name' => 'idx_email'])
              ->addIndex(['status'], ['name' => 'idx_status'])
              ->addIndex(['role'], ['name' => 'idx_role'])
              ->create();

        // Transactions table
        $table = $this->table('transactions', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('type', 'enum', ['values' => ['deposit', 'withdraw', 'transfer'], 'null' => false])
              ->addColumn('sender_email', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('receiver_name', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('receiver_email', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('amount', 'decimal', ['precision' => 15, 'scale' => 2, 'null' => true])
              ->addColumn('date', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['user_id'], ['name' => 'idx_user_id'])
              ->addIndex(['date'], ['name' => 'idx_date'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->create();

        // Login attempts table
        $table = $this->table('login_attempts', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('email', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => false])
              ->addColumn('attempted_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['email'], ['name' => 'idx_email'])
              ->addIndex(['ip_address'], ['name' => 'idx_ip'])
              ->addIndex(['attempted_at'], ['name' => 'idx_attempted_at'])
              ->create();

        // Password resets table
        $table = $this->table('password_resets', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('email', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('token', 'string', ['limit' => 64, 'null' => false])
              ->addColumn('expires_at', 'datetime', ['null' => false])
              ->addColumn('created_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['email'], ['name' => 'idx_email'])
              ->addIndex(['token'], ['unique' => true, 'name' => 'idx_token'])
              ->create();
    }
}