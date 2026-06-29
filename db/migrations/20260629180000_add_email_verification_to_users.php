<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddEmailVerificationToUsers extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('users');
        $table->addColumn('email_verification_token', 'string', ['limit' => 64, 'null' => true])
              ->addColumn('email_verified_at', 'timestamp', ['null' => true, 'default' => null])
              ->addIndex(['email_verification_token'], ['name' => 'idx_email_verification_token'])
              ->save();
    }
}
