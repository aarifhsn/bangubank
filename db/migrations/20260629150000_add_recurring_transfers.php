<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddRecurringTransfers extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('recurring_transfers', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('from_account_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('to_account_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('amount', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
              ->addColumn('frequency', 'enum', [
                  'values' => ['weekly', 'biweekly', 'monthly'],
                  'null' => false, 'default' => 'monthly'
              ])
              ->addColumn('next_run_date', 'date', ['null' => false])
              ->addColumn('status', 'enum', [
                  'values' => ['active', 'paused', 'cancelled'],
                  'null' => false, 'default' => 'active'
              ])
              ->addColumn('created_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['user_id'])
              ->addIndex(['next_run_date'])
              ->addIndex(['status'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->addForeignKey('from_account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->addForeignKey('to_account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->create();
    }
}
