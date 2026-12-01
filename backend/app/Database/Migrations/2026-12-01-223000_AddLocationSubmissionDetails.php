<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddLocationSubmissionDetails extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('locations') || ! $this->db->tableExists('location_submissions')) {
            throw new \RuntimeException('Chạy migration danh bạ địa điểm trước khi thêm thông tin đề xuất');
        }

        if (! $this->db->fieldExists('initial_photo_url', 'locations')) {
            $this->forge->addColumn('locations', [
                'initial_photo_url' => ['type' => 'varchar', 'constraint' => 255, 'null' => true],
            ]);
        }

        $columns = [];
        if (! $this->db->fieldExists('proposed_name', 'location_submissions')) {
            $columns['proposed_name'] = ['type' => 'varchar', 'constraint' => 255, 'null' => true];
        }
        if (! $this->db->fieldExists('description', 'location_submissions')) {
            $columns['description'] = ['type' => 'text', 'null' => true];
        }
        if (! $this->db->fieldExists('initial_photo_key', 'location_submissions')) {
            $columns['initial_photo_key'] = ['type' => 'varchar', 'constraint' => 40, 'null' => true];
        }
        if ($columns !== []) {
            $this->forge->addColumn('location_submissions', $columns);
        }

        $this->db->query(
            'UPDATE location_submissions ls
             JOIN locations l ON l.id = ls.location_id
             SET ls.proposed_name = l.name
             WHERE ls.proposed_name IS NULL'
        );
        $this->db->query(
            'ALTER TABLE location_submissions
             MODIFY proposed_name VARCHAR(255) NOT NULL'
        );
    }

    public function down(): void
    {
        if ($this->db->tableExists('location_submissions')) {
            foreach (['initial_photo_key', 'description', 'proposed_name'] as $column) {
                if ($this->db->fieldExists($column, 'location_submissions')) {
                    $this->db->query('ALTER TABLE location_submissions DROP COLUMN ' . $column);
                }
            }
        }
        if ($this->db->tableExists('locations') && $this->db->fieldExists('initial_photo_url', 'locations')) {
            $this->db->query('ALTER TABLE locations DROP COLUMN initial_photo_url');
        }
    }
}
