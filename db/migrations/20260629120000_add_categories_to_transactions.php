<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddCategoriesToTransactions extends AbstractMigration
{
    public function change(): void
    {
        // Categories lookup table — use execute() with explicit charset to ensure utf8mb4
        $this->execute("CREATE TABLE categories (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            icon VARCHAR(10) DEFAULT NULL,
            color VARCHAR(7) DEFAULT NULL,
            UNIQUE INDEX idx_cat_name (name)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Add category_id to transactions
        $tx = $this->table('transactions');
        $tx->addColumn('category_id', 'integer', ['signed' => false, 'null' => true, 'after' => 'account_id'])
           ->addIndex(['category_id'])
           ->addForeignKey('category_id', 'categories', 'id', [
               'delete' => 'SET_NULL', 'update' => 'NO_ACTION',
           ])
           ->save();

        // Seed default categories
        $this->execute("INSERT INTO categories (name, icon, color) VALUES
            ('Salary',       '💰', '#10B981'),
            ('Food & Dining','🍔', '#F59E0B'),
            ('Shopping',     '🛍️', '#8B5CF6'),
            ('Transport',    '🚗', '#3B82F6'),
            ('Bills',        '📄', '#EF4444'),
            ('Entertainment','🎬', '#EC4899'),
            ('Healthcare',   '🏥', '#14B8A6'),
            ('Education',    '📚', '#6366F1'),
            ('Transfer',     '🔄', '#6B7280'),
            ('Other',        '📌', '#9CA3AF')
        ");
    }
}
