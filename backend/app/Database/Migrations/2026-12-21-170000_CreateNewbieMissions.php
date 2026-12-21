<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreateNewbieMissions extends Migration
{
    public function up(): void
    {
        $this->forge->addField([
            'id'               => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'auto_increment' => true],
            'campaign_start_at'=> ['type' => 'datetime', 'null' => false],
            'created_at'       => ['type' => 'datetime', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->createTable('newbie_mission_settings', false, ['ENGINE' => 'InnoDB']);
        $this->db->query(
            'INSERT INTO newbie_mission_settings (id, campaign_start_at, created_at)
             VALUES (1, UTC_TIMESTAMP(), UTC_TIMESTAMP())'
        );

        $this->forge->addField([
            'user_id'             => ['type' => 'int', 'constraint' => 10, 'unsigned' => true],
            'certificate_code'    => ['type' => 'varchar', 'constraint' => 32, 'null' => false],
            'verification_status' => [
                'type' => 'enum',
                'constraint' => ['pending', 'valid', 'invalid', 'rewarded'],
                'default' => 'pending',
            ],
            'completed_at'        => ['type' => 'datetime', 'null' => false],
            'reviewed_at'         => ['type' => 'datetime', 'null' => true],
            'rewarded_at'         => ['type' => 'datetime', 'null' => true],
            'created_at'          => ['type' => 'datetime', 'null' => false],
            'updated_at'          => ['type' => 'datetime', 'null' => false],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->addUniqueKey('certificate_code', 'uq_newbie_certificate_code');
        $this->forge->addKey(['verification_status', 'completed_at'], false, false, 'idx_newbie_status_completed');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('newbie_mission_accounts', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'id'            => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
            'user_id'       => ['type' => 'int', 'constraint' => 10, 'unsigned' => true],
            'event_type'    => ['type' => 'varchar', 'constraint' => 32],
            'reference_key' => ['type' => 'varchar', 'constraint' => 96],
            'created_at'    => ['type' => 'datetime', 'null' => false],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey(['user_id', 'event_type', 'reference_key'], 'uq_newbie_event_reference');
        $this->forge->addKey(['user_id', 'event_type', 'created_at'], false, false, 'idx_newbie_event_user_type');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('newbie_mission_events', false, ['ENGINE' => 'InnoDB']);
    }

    public function down(): void
    {
        if ($this->db->tableExists('newbie_mission_accounts')
            && (int) $this->db->table('newbie_mission_accounts')->countAllResults() > 0) {
            throw new \RuntimeException('Không thể rollback khi đã cấp tiến độ hoặc chứng nhận nhiệm vụ tân thủ.');
        }
        if ($this->db->tableExists('newbie_mission_events')
            && (int) $this->db->table('newbie_mission_events')->countAllResults() > 0) {
            throw new \RuntimeException('Không thể rollback khi đã ghi nhận hoạt động nhiệm vụ tân thủ.');
        }

        $this->forge->dropTable('newbie_mission_events', true);
        $this->forge->dropTable('newbie_mission_accounts', true);
        $this->forge->dropTable('newbie_mission_settings', true);
    }
}
