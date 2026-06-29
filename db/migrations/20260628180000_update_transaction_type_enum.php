<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class UpdateTransactionTypeEnum extends AbstractMigration
{
    public function change(): void
    {
        // Change the type column in transactions to include 'interest'
        $this->execute("ALTER TABLE transactions MODIFY COLUMN type ENUM('deposit', 'withdraw', 'transfer', 'interest') NOT NULL");
    }
}