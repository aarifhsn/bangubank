<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddNotificationsTable extends AbstractMigration
{
    public function change(): void
    {
        $table = $this->table('notifications', ['id' => false, 'primary_key' => ['id']]);
        $table->addColumn('id', 'integer', ['signed' => false, 'identity' => true])
              ->addColumn('user_id', 'integer', ['signed' => false, 'null' => false])
              ->addColumn('type', 'string', ['limit' => 50, 'null' => false, 'default' => 'info'])
              ->addColumn('message', 'string', ['limit' => 255, 'null' => false])
              ->addColumn('link', 'string', ['limit' => 255, 'null' => true])
              ->addColumn('is_read', 'boolean', ['null' => false, 'default' => false])
              ->addColumn('created_at', 'timestamp', ['null' => false, 'default' => 'CURRENT_TIMESTAMP'])
              ->addIndex(['user_id'], ['name' => 'idx_notif_user'])
              ->addIndex(['user_id', 'is_read'], ['name' => 'idx_notif_user_read'])
              ->addForeignKey('user_id', 'users', 'id', ['delete' => 'CASCADE', 'update' => 'NO_ACTION'])
              ->create();
    }
}
