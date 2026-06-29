<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddInterestRateToAccounts extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('accounts');
        $table->addColumn('interest_rate', 'decimal', ['precision' => 5, 'scale' => 4, 'null' => false, 'default' => '0.0000'])
              ->save();
    }
}