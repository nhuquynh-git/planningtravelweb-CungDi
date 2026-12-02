<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddManualLocationProvider extends Migration
{
    private const PROVIDER_CHECK = 'chk_locations_provider_enum';

    public function up(): void
    {
        if (! $this->db->tableExists('locations') || ! $this->db->tableExists('location_submissions')) {
            throw new \RuntimeException('Chạy migration danh bạ địa điểm trước khi thêm vị trí thủ công');
        }

        if (! $this->hasProvider('manual')) {
            $this->db->query(
                "ALTER TABLE locations
                 MODIFY provider ENUM('google', 'goong', 'osm', 'manual') NOT NULL DEFAULT 'osm'"
            );
        }
        $this->replaceProviderCheck(['google', 'goong', 'osm', 'manual']);

        if (! $this->db->fieldExists('proposed_address', 'location_submissions')) {
            $this->forge->addColumn('location_submissions', [
                'proposed_address' => ['type' => 'varchar', 'constraint' => 500, 'null' => true],
            ]);
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('locations') && $this->hasProvider('manual')) {
            $used = $this->db->table('locations')->where('provider', 'manual')->countAllResults();
            if ($used > 0) {
                throw new \RuntimeException('Không thể gỡ provider manual khi còn ' . $used . ' địa điểm dùng tọa độ do người gửi cung cấp');
            }
            $this->replaceProviderCheck(['google', 'goong', 'osm']);
            $this->db->query(
                "ALTER TABLE locations
                 MODIFY provider ENUM('google', 'goong', 'osm') NOT NULL DEFAULT 'osm'"
            );
        }

        if ($this->db->tableExists('location_submissions') && $this->db->fieldExists('proposed_address', 'location_submissions')) {
            $this->db->query('ALTER TABLE location_submissions DROP COLUMN proposed_address');
        }
    }

    private function hasProvider(string $provider): bool
    {
        $row = $this->db->query(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['locations', 'provider']
        )->getRowArray();

        return str_contains(strtolower((string) ($row['COLUMN_TYPE'] ?? '')), "'" . $provider . "'");
    }

    /** @param list<string> $providers */
    private function replaceProviderCheck(array $providers): void
    {
        if ($this->constraintExists(self::PROVIDER_CHECK)) {
            $this->db->query('ALTER TABLE locations DROP CHECK ' . self::PROVIDER_CHECK);
        }

        $values = implode(', ', array_map(
            static fn (string $provider): string => "'" . $provider . "'",
            $providers
        ));
        $this->db->query(
            'ALTER TABLE locations ADD CONSTRAINT ' . self::PROVIDER_CHECK
            . ' CHECK (provider IN (' . $values . '))'
        );
    }

    private function constraintExists(string $name): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            ['locations', $name, 'CHECK']
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
