<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddAdminRegionAliases extends Migration
{
    public function up(): void
    {
        $columns = [];
        if (! $this->db->fieldExists('alternate_names', 'cities')) {
            $columns['alternate_names'] = [
                'type' => 'text',
                'null' => true,
            ];
        }
        if (! $this->db->fieldExists('capital_geoname_id', 'cities')) {
            $columns['capital_geoname_id'] = [
                'type' => 'int',
                'constraint' => 10,
                'unsigned' => true,
                'null' => true,
            ];
        }
        if ($columns !== []) {
            $this->forge->addColumn('cities', $columns);
        }
        $this->forge->modifyColumn('cities', [
            'latitude' => ['type' => 'decimal', 'constraint' => '10,7', 'null' => true],
            'longitude' => ['type' => 'decimal', 'constraint' => '10,7', 'null' => true],
        ]);
        if (! $this->indexExists('idx_cities_capital')) {
            $this->db->query('ALTER TABLE cities ADD KEY idx_cities_capital (capital_geoname_id)');
        }
    }

    public function down(): void
    {
        if (! $this->db->tableExists('cities')) {
            return;
        }
        foreach ([
            ['alternate_names', 'IS NOT NULL'],
            ['capital_geoname_id', 'IS NOT NULL'],
            ['latitude', 'IS NULL'],
            ['longitude', 'IS NULL'],
        ] as [$column, $condition]) {
            if ($this->db->fieldExists($column, 'cities')
                && (int) $this->db->table('cities')
                    ->where($column . ' ' . $condition, null, false)
                    ->countAllResults() > 0) {
                throw new \RuntimeException('Không thể rollback khi danh mục còn alias, vùng hoặc tọa độ thiếu.');
            }
        }
        if ($this->indexExists('idx_cities_capital')) {
            $this->db->query('ALTER TABLE cities DROP INDEX idx_cities_capital');
        }
        foreach (['capital_geoname_id', 'alternate_names'] as $column) {
            if ($this->db->fieldExists($column, 'cities')) {
                $this->forge->dropColumn('cities', $column);
            }
        }
        $this->forge->modifyColumn('cities', [
            'latitude' => ['type' => 'decimal', 'constraint' => '10,7', 'null' => false],
            'longitude' => ['type' => 'decimal', 'constraint' => '10,7', 'null' => false],
        ]);
    }

    private function indexExists(string $index): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            ['cities', $index]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
