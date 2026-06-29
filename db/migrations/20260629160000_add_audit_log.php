<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddAuditLog extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('audit_log', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('user_id', 'integer', ['signed' => false, 'null' => true])
              ->addColumn('action', 'string', ['limit' => 100, 'null' => false])
              ->addColumn('description', 'text', ['null' => true])
              ->addColumn('ip_address', 'string', ['limit' => 45, 'null' => true])
              ->addColumn('user_agent', 'string', ['limit' => 500, 'null' => true])
              ->addColumn('metadata', 'text', ['null' => true])
              ->addColumn('created_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['user_id'])
              ->addIndex(['action'])
              ->addIndex(['created_at'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'SET_NULL', 'update' => 'NO_ACTION'])
              ->create();
    }
}
