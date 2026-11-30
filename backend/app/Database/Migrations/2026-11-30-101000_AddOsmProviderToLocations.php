<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Chuyển nguồn địa điểm sang OpenStreetMap Nominatim.
 * Chỉ THÊM giá trị 'osm' vào ENUM (giữ nguyên google/goong và dữ liệu cũ),
 * không drop cột/bảng. Default cũng chuyển sang osm cho bản ghi mới.
 */
class AddOsmProviderToLocations extends Migration
{
    private const CHECK = 'chk_locations_provider_enum';

    public function up(): void
    {
        if (! $this->db->tableExists('locations')) {
            return;
        }
        if (str_contains($this->columnType(), "'osm'")) {
            return;
        }

        $this->db->query(
            "ALTER TABLE locations MODIFY provider ENUM('google', 'goong', 'osm') NOT NULL DEFAULT 'osm'"
        );
        $this->addCheck();
    }

    public function down(): void
    {
        if (! $this->db->tableExists('locations')) {
            return;
        }

        // Không hạ cấp nếu đã có dữ liệu OSM (tránh mất/ghi sai nguồn).
        $used = $this->db->table('locations')->where('provider', 'osm')->countAllResults();
        if ($used > 0) {
            throw new \RuntimeException('Không thể gỡ provider osm khi vẫn có ' . $used . ' địa điểm dùng Nominatim');
        }
        if ($this->constraintExists(self::CHECK)) {
            $this->db->query('ALTER TABLE locations DROP CHECK ' . self::CHECK);
        }
        $this->db->query(
            "ALTER TABLE locations MODIFY provider ENUM('google', 'goong') NOT NULL DEFAULT 'google'"
        );
    }

    private function columnType(): string
    {
        $row = $this->db->query(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['locations', 'provider']
        )->getRowArray();

        return strtolower((string) ($row['COLUMN_TYPE'] ?? ''));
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

    private function addCheck(): void
    {
        if ($this->constraintExists(self::CHECK)) {
            return;
        }
        // ENUM đã chặn giá trị; CHECK này chỉ để schema rõ ràng khi đối chiếu SPEC.
        $this->db->query(
            "ALTER TABLE locations ADD CONSTRAINT " . self::CHECK . "
             CHECK (provider IN ('google', 'goong', 'osm'))"
        );
    }
}
