<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddOverdraftAndMinBalanceToAccounts extends AbstractMigration
{
    public function change(): void
    {
        // Add overdraft_limit and minimum_balance columns to accounts table
        $table = $this->table('accounts');
        $table->addColumn('overdraft_limit', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => false, 'default' => '0.00'])
              ->addColumn('minimum_balance', 'decimal', ['precision' => 10, 'scale' => 2, 'null' => false, 'default' => '0.00'])
              ->save();
    }
}