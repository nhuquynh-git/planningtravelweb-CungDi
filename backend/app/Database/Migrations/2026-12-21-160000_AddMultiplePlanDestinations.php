<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddMultiplePlanDestinations extends Migration
{
    public function up(): void
    {
        if (! $this->db->fieldExists('admin1_geoname_id', 'cities')) {
            $this->forge->addColumn('cities', [
                'admin1_geoname_id' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            ]);
        }
        if (! $this->indexExists('cities', 'idx_cities_admin1')) {
            $this->db->query('ALTER TABLE cities ADD KEY idx_cities_admin1 (admin1_geoname_id)');
        }

        if (! $this->db->fieldExists('city_geoname_id', 'locations')) {
            $this->forge->addColumn('locations', [
                'city_geoname_id' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            ]);
        }
        if (! $this->indexExists('locations', 'idx_locations_city')) {
            $this->db->query('ALTER TABLE locations ADD KEY idx_locations_city (city_geoname_id)');
        }
        if (! $this->foreignKeyExists('locations', 'fk_locations_city')) {
            $this->db->query(
                'ALTER TABLE locations ADD CONSTRAINT fk_locations_city
                 FOREIGN KEY (city_geoname_id) REFERENCES cities (geoname_id)
                 ON DELETE RESTRICT ON UPDATE CASCADE'
            );
        }

        if (! $this->db->tableExists('plan_destinations')) {
            $this->forge->addField([
                'id'              => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'auto_increment' => true],
                'plan_id'         => ['type' => 'int', 'constraint' => 10, 'unsigned' => true],
                'city_geoname_id' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true],
                'created_at'      => ['type' => 'datetime', 'null' => false],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['plan_id', 'city_geoname_id'], 'uq_plan_destinations_city');
            $this->forge->addKey('city_geoname_id', false, false, 'idx_plan_destinations_city');
            $this->forge->addForeignKey('plan_id', 'plans', 'id', 'CASCADE', 'CASCADE');
            $this->forge->addForeignKey('city_geoname_id', 'cities', 'geoname_id', 'RESTRICT', 'CASCADE');
            $this->forge->createTable('plan_destinations', false, ['ENGINE' => 'InnoDB']);
        }

        $this->db->query(
            'INSERT IGNORE INTO plan_destinations (plan_id, city_geoname_id, created_at)
             SELECT id, destination_city_id, UTC_TIMESTAMP()
             FROM plans WHERE destination_city_id IS NOT NULL'
        );
    }

    public function down(): void
    {
        if ($this->db->tableExists('plan_destinations')) {
            if ((int) $this->db->table('plan_destinations')->countAllResults() > 0) {
                throw new \RuntimeException('Không thể rollback khi plan còn điểm đến đã lưu.');
            }
            $this->forge->dropTable('plan_destinations');
        }

        foreach ([
            ['locations', 'city_geoname_id', 'idx_locations_city'],
            ['cities', 'admin1_geoname_id', 'idx_cities_admin1'],
        ] as [$table, $column, $index]) {
            if (! $this->db->tableExists($table) || ! $this->db->fieldExists($column, $table)) {
                continue;
            }
            if ((int) $this->db->table($table)->where($column . ' IS NOT NULL', null, false)->countAllResults() > 0) {
                throw new \RuntimeException('Không thể rollback khi dữ liệu thành phố/vùng đang được sử dụng.');
            }
            if ($table === 'locations' && $this->foreignKeyExists($table, 'fk_locations_city')) {
                $this->db->query('ALTER TABLE locations DROP FOREIGN KEY fk_locations_city');
            }
            if ($this->indexExists($table, $index)) {
                $this->db->query('ALTER TABLE ' . $table . ' DROP INDEX ' . $index);
            }
            $this->forge->dropColumn($table, $column);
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

    private function foreignKeyExists(string $table, string $foreignKey): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            [$table, $foreignKey, 'FOREIGN KEY']
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
