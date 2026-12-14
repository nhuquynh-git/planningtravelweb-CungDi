<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCityCatalogToPlans extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('cities')) {
            $this->forge->addField([
                'geoname_id' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true],
                'name' => ['type' => 'varchar', 'constraint' => 200],
                'ascii_name' => ['type' => 'varchar', 'constraint' => 200],
                'country_code' => ['type' => 'char', 'constraint' => 2],
                'latitude' => ['type' => 'decimal', 'constraint' => '10,7'],
                'longitude' => ['type' => 'decimal', 'constraint' => '10,7'],
                'population' => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
            ]);
            $this->forge->addKey('geoname_id', true);
            $this->forge->addKey(['country_code', 'name'], false, false, 'idx_cities_country_name');
            $this->forge->addKey('ascii_name', false, false, 'idx_cities_ascii_name');
            $this->forge->createTable('cities', false, ['ENGINE' => 'InnoDB']);
        }

        if ($this->db->tableExists('plans') && ! $this->db->fieldExists('destination_city_id', 'plans')) {
            $this->forge->addColumn('plans', [
                'destination_city_id' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            ]);
        }
        if ($this->db->tableExists('plans') && ! $this->indexExists('plans', 'idx_plans_destination_city')) {
            $this->db->query('ALTER TABLE plans ADD KEY idx_plans_destination_city (destination_city_id)');
        }
        if ($this->db->tableExists('plans') && ! $this->foreignKeyExists('plans', 'fk_plans_destination_city')) {
            $this->db->query(
                'ALTER TABLE plans ADD CONSTRAINT fk_plans_destination_city
                 FOREIGN KEY (destination_city_id) REFERENCES cities (geoname_id)
                 ON DELETE RESTRICT ON UPDATE CASCADE'
            );
        }

        if ($this->db->tableExists('location_items') && ! $this->db->fieldExists('city_geoname_id', 'location_items')) {
            $this->forge->addColumn('location_items', [
                'city_geoname_id' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            ]);
        }
        if ($this->db->tableExists('location_items') && ! $this->indexExists('location_items', 'idx_location_items_city')) {
            $this->db->query('ALTER TABLE location_items ADD KEY idx_location_items_city (city_geoname_id)');
        }
        if ($this->db->tableExists('location_items') && ! $this->foreignKeyExists('location_items', 'fk_location_items_city')) {
            $this->db->query(
                'ALTER TABLE location_items ADD CONSTRAINT fk_location_items_city
                 FOREIGN KEY (city_geoname_id) REFERENCES cities (geoname_id)
                 ON DELETE RESTRICT ON UPDATE CASCADE'
            );
        }
    }

    public function down(): void
    {
        foreach ([
            ['plans', 'destination_city_id', 'idx_plans_destination_city', 'fk_plans_destination_city'],
            ['location_items', 'city_geoname_id', 'idx_location_items_city', 'fk_location_items_city'],
        ] as [$table, $column, $index, $foreignKey]) {
            if (! $this->db->tableExists($table) || ! $this->db->fieldExists($column, $table)) {
                continue;
            }
            $used = (int) $this->db->table($table)->where($column . ' IS NOT NULL', null, false)->countAllResults();
            if ($used > 0) {
                throw new \RuntimeException('Không thể rollback danh mục thành phố khi còn dữ liệu đang sử dụng.');
            }
            if ($this->foreignKeyExists($table, $foreignKey)) {
                $this->db->query('ALTER TABLE ' . $table . ' DROP FOREIGN KEY ' . $foreignKey);
            }
            if ($this->indexExists($table, $index)) {
                $this->db->query('ALTER TABLE ' . $table . ' DROP INDEX ' . $index);
            }
            $this->forge->dropColumn($table, $column);
        }

        if ($this->db->tableExists('cities')) {
            if ((int) $this->db->table('cities')->countAllResults() > 0) {
                throw new \RuntimeException('Không thể rollback khi danh mục thành phố còn dữ liệu.');
            }
            $this->forge->dropTable('cities');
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
