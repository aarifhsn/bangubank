<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddTwoFactorToUsers extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('users');
        $table->addColumn('two_factor_secret', 'string', ['limit' => 255, 'null' => true])
              ->addColumn('two_factor_enabled', 'integer', ['signed' => false, 'null' => false, 'default' => 0])
              ->addColumn('two_factor_backup_codes', 'text', ['null' => true])
              ->save();
    }
}
