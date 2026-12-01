<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddLocationDirectoryWorkflow extends Migration
{
    public function up(): void
    {
        if ($this->db->tableExists('locations')) {
            $columns = [];
            if (! $this->db->fieldExists('provider_class', 'locations')) {
                $columns['provider_class'] = ['type' => 'varchar', 'constraint' => 64, 'null' => true];
            }
            if (! $this->db->fieldExists('provider_type', 'locations')) {
                $columns['provider_type'] = ['type' => 'varchar', 'constraint' => 64, 'null' => true];
            }
            if (! $this->db->fieldExists('cover_review_id', 'locations')) {
                $columns['cover_review_id'] = ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true];
            }
            if ($columns !== []) {
                $this->forge->addColumn('locations', $columns);
            }

            if (! $this->indexExists('locations', 'idx_locations_cover_review')) {
                $this->db->query('ALTER TABLE locations ADD KEY idx_locations_cover_review (cover_review_id)');
            }
            if (! $this->foreignKeyExists('locations', 'fk_locations_cover_review')) {
                $this->db->query(
                    'ALTER TABLE locations
                     ADD CONSTRAINT fk_locations_cover_review
                     FOREIGN KEY (cover_review_id) REFERENCES location_reviews(id)
                     ON DELETE SET NULL ON UPDATE RESTRICT'
                );
            }
        }

        if (! $this->db->tableExists('location_submissions')) {
            $this->forge->addField([
                'id'                  => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'location_id'         => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
                'submitted_by_user_id'=> ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
                'status'              => ['type' => 'varchar', 'constraint' => 16, 'default' => 'pending'],
                'reviewed_by_user_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
                'reviewed_at'         => ['type' => 'datetime', 'null' => true],
                'rejection_reason'    => ['type' => 'text', 'null' => true],
                'created_at'          => ['type' => 'datetime', 'null' => true],
                'updated_at'          => ['type' => 'datetime', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey('location_id', 'uq_location_submissions_location');
            $this->forge->addKey(['status', 'created_at'], false, false, 'idx_location_submissions_queue');
            $this->forge->addKey('submitted_by_user_id');
            $this->forge->addForeignKey('location_id', 'locations', 'id', 'CASCADE', 'RESTRICT', 'fk_location_submissions_location');
            $this->forge->addForeignKey('submitted_by_user_id', 'users', 'id', 'CASCADE', 'RESTRICT', 'fk_location_submissions_submitter');
            $this->forge->addForeignKey('reviewed_by_user_id', 'users', 'id', 'RESTRICT', 'SET NULL', 'fk_location_submissions_reviewer');
            $this->forge->createTable('location_submissions', false, ['ENGINE' => 'InnoDB']);
            $this->db->query(
                "ALTER TABLE location_submissions
                 ADD CONSTRAINT chk_location_submissions_status
                 CHECK (status IN ('pending', 'approved', 'rejected'))"
            );
            $this->db->query(
                'ALTER TABLE location_submissions
                 MODIFY created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                 MODIFY updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP'
            );
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('location_submissions')) {
            $this->forge->dropTable('location_submissions');
        }

        if ($this->db->tableExists('locations')) {
            if ($this->foreignKeyExists('locations', 'fk_locations_cover_review')) {
                $this->db->query('ALTER TABLE locations DROP FOREIGN KEY fk_locations_cover_review');
            }
            if ($this->indexExists('locations', 'idx_locations_cover_review')) {
                $this->db->query('ALTER TABLE locations DROP INDEX idx_locations_cover_review');
            }
            foreach (['cover_review_id', 'provider_class', 'provider_type'] as $column) {
                if ($this->db->fieldExists($column, 'locations')) {
                    $this->db->query('ALTER TABLE locations DROP COLUMN ' . $column);
                }
            }
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }

    private function foreignKeyExists(string $table, string $constraint): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            [$table, $constraint, 'FOREIGN KEY']
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
