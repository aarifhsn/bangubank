<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddLoansTables extends AbstractMigration
{
    public function change(): void
    {
        // Loan applications
        $loans = $this->table('loans', ['id' => false, 'primary_key' => ['id']]);
        $loans->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('account_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('principal', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
              ->addColumn('interest_rate', 'decimal', ['precision' => 5, 'scale' => 2, 'null' => false])
              ->addColumn('term_months', 'integer', ['null' => false])
              ->addColumn('monthly_payment', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
              ->addColumn('outstanding_balance', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
              ->addColumn('status', 'enum', [
                  'values' => ['pending','approved','rejected','active','paid_off','defaulted'],
                  'null' => false, 'default' => 'pending'
              ])
              ->addColumn('purpose', 'string', ['limit' => 255, 'null' => true])
              ->addColumn('applied_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addColumn('approved_at', 'timestamp', ['null' => true])
              ->addColumn('approved_by', 'integer', ['signed' => false, 'null' => true])
              ->addIndex(['user_id'])
              ->addIndex(['status'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->addForeignKey('account_id', 'accounts', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->create();

        // Loan repayment schedule
        $schedule = $this->table('loan_payments', ['id' => false, 'primary_key' => ['id']]);
        $schedule->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
                 ->addColumn('loan_id', 'integer', ['signed' => false, 'null' => false])
                 ->addColumn('payment_number', 'integer', ['null' => false])
                 ->addColumn('due_date', 'date', ['null' => false])
                 ->addColumn('principal_amount', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
                 ->addColumn('interest_amount', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
                 ->addColumn('total_amount', 'decimal', ['precision' => 12, 'scale' => 2, 'null' => false])
                 ->addColumn('status', 'enum', [
                     'values' => ['upcoming','paid','late','missed'],
                     'null' => false, 'default' => 'upcoming'
                 ])
                 ->addColumn('paid_at', 'timestamp', ['null' => true])
                 ->addIndex(['loan_id'])
                 ->addIndex(['due_date'])
                 ->addIndex(['status'])
                 ->addForeignKey('loan_id', 'loans', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
                 ->create();
    }
}
