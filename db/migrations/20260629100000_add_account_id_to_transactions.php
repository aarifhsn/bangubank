<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddAccountIdToTransactions extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('transactions');
        $table->addColumn('account_id', 'integer', [
                'signed' => false,
                'null' => true,
                'after' => 'user_id',
            ])
            ->addIndex(['account_id'], ['name' => 'idx_transactions_account_id'])
            ->addForeignKey('account_id', 'accounts', 'id', [
                'delete' => 'SET_NULL',
                'update' => 'NO_ACTION',
            ])
            ->save();
    }
}
