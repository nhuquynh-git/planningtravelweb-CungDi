<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateAccountAchievements extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'user_id'                => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'stars'                  => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'approved_location_count'=> ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'default' => 0],
            'created_at'             => ['type' => 'datetime', 'null' => true],
            'updated_at'             => ['type' => 'datetime', 'null' => true],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('user_achievement_accounts', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id'             => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id'        => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'event_type'     => ['type' => 'varchar', 'constraint' => 32],
            'reference_key'  => ['type' => 'varchar', 'constraint' => 96],
            'stars_delta'    => ['type' => 'int', 'constraint' => 11],
            'metadata'       => ['type' => 'json', 'null' => true],
            'created_at'     => ['type' => 'datetime', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'reference_key'], 'uq_achievement_event');
        $this->forge->addKey(['user_id', 'event_type', 'created_at'], false, false, 'idx_achievement_user_type');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('achievement_events', false, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        $this->forge->dropTable('achievement_events', true);
        $this->forge->dropTable('user_achievement_accounts', true);
    }
}
