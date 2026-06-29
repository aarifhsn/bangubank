<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddLoanTransactionTypes extends AbstractMigration
{
    public function change(): void
    {
        $this->execute("ALTER TABLE transactions MODIFY COLUMN type
            ENUM('deposit', 'withdraw', 'transfer', 'interest', 'overdraft_fee',
                 'loan_disbursement', 'loan_payment')
            NOT NULL");
    }
}
