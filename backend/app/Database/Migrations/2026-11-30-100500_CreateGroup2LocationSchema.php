<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 2 - locations, routes, location_items, location_reviews.
 *
 * Chỉ thêm/sửa cột và CHECK/UNIQUE theo SPEC §4.2; không drop cột/bảng.
 * Giữ các cột cũ (distance_from_anchor, duration_from_anchor_minutes, is_anchor, rating_*)
 * để service chưa chuyển vẫn chạy. FK routes.anchor_item_id thêm ở 100800.
 */
class CreateGroup2LocationSchema extends Migration
{
    public function up(): void
    {
        $this->fixLocations();
        $this->addRouteAnchorColumn();
        $this->addLocationItemDistanceColumns();
        $this->ensureLocationReviewConstraints();
    }

    public function down(): void
    {
        if ($this->db->tableExists('location_items')) {
            foreach (['duration_from_anchor_min', 'distance_from_anchor_m'] as $column) {
                if ($this->db->fieldExists($column, 'location_items')) {
                    $this->db->query('ALTER TABLE location_items DROP COLUMN ' . $column);
                }
            }
        }
        if ($this->db->tableExists('routes')) {
            if ($this->indexExists('routes', 'idx_routes_anchor')) {
                $this->db->query('ALTER TABLE routes DROP INDEX idx_routes_anchor');
            }
            if ($this->db->fieldExists('anchor_item_id', 'routes')) {
                $this->db->query('ALTER TABLE routes DROP COLUMN anchor_item_id');
            }
        }
        if ($this->db->tableExists('locations')
            && $this->db->fieldExists('provider', 'locations')) {
            $this->db->query(
                'ALTER TABLE locations MODIFY provider VARCHAR(16) NOT NULL'
            );
        }
    }

    private function fixLocations(): void
    {
        if (! $this->db->tableExists('locations')) {
            return;
        }

        // ENUM chỉ chấp nhận google|goong; dừng rõ ràng nếu dữ liệu cũ có giá trị khác.
        $bad = $this->db->query(
            "SELECT GROUP_CONCAT(DISTINCT provider) AS vals FROM locations
             WHERE provider IS NULL OR provider NOT IN ('google', 'goong')"
        )->getRowArray();
        if (! empty($bad['vals'])) {
            throw new \RuntimeException('locations.provider có giá trị ngoài google|goong: ' . $bad['vals']);
        }

        $this->db->query(
            "ALTER TABLE locations MODIFY provider ENUM('google', 'goong') NOT NULL DEFAULT 'google'"
        );

        if (! $this->indexExists('locations', 'uq_locations_provider_place')) {
            $this->db->query(
                'ALTER TABLE locations ADD UNIQUE KEY uq_locations_provider_place (provider, provider_place_id)'
            );
        }
        if (! $this->db->fieldExists('coords_cached_at', 'locations')) {
            $this->forge->addColumn('locations', [
                'coords_cached_at' => ['type' => 'datetime', 'null' => true],
            ]);
        }
        // rating_avg/rating_count là cột cache ngoài SPEC -> giữ nguyên.
    }

    private function addRouteAnchorColumn(): void
    {
        if (! $this->db->tableExists('routes')) {
            return;
        }
        if (! $this->db->fieldExists('anchor_item_id', 'routes')) {
            // INT UNSIGNED để khớp location_items.id hiện tại (deviation Nhóm 1).
            $this->forge->addColumn('routes', [
                'anchor_item_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
        }
        if (! $this->indexExists('routes', 'idx_routes_anchor')) {
            $this->db->query('ALTER TABLE routes ADD KEY idx_routes_anchor (anchor_item_id)');
        }
        // day_number đã có từ 000006; CHECK chk_routes_day vẫn hợp lệ.
    }

    private function addLocationItemDistanceColumns(): void
    {
        if (! $this->db->tableExists('location_items')) {
            return;
        }

        $adds = [];
        if (! $this->db->fieldExists('distance_from_anchor_m', 'location_items')) {
            $adds[] = 'ADD COLUMN distance_from_anchor_m INT UNSIGNED NULL';
        }
        if (! $this->db->fieldExists('duration_from_anchor_min', 'location_items')) {
            $adds[] = 'ADD COLUMN duration_from_anchor_min INT UNSIGNED NULL';
        }
        if ($adds !== []) {
            $this->db->query('ALTER TABLE location_items ' . implode(', ', $adds));
        }

        // Backfill từ cột km/phút cũ; không xóa cột cũ.
        $this->db->query(
            'UPDATE location_items
             SET distance_from_anchor_m = CAST(ROUND(distance_from_anchor * 1000) AS UNSIGNED)
             WHERE distance_from_anchor IS NOT NULL AND distance_from_anchor_m IS NULL'
        );
        $this->db->query(
            'UPDATE location_items
             SET duration_from_anchor_min = duration_from_anchor_minutes
             WHERE duration_from_anchor_minutes IS NOT NULL AND duration_from_anchor_min IS NULL'
        );

        if (! $this->indexExists('location_items', 'idx_location_items_route_order')) {
            $this->db->query(
                'ALTER TABLE location_items ADD KEY idx_location_items_route_order (route_id, order_index)'
            );
        }
        // estimated_cost/actual_cost BIGINT, travel_mode default motorbike: đã đúng từ 000006.
    }

    private function ensureLocationReviewConstraints(): void
    {
        if (! $this->db->tableExists('location_reviews')) {
            return;
        }
        if (! $this->db->fieldExists('updated_at', 'location_reviews')) {
            $this->forge->addColumn('location_reviews', [
                'updated_at' => ['type' => 'datetime', 'null' => true],
            ]);
        }
        if (! $this->constraintExists('location_reviews', 'chk_location_reviews_rating', 'CHECK')) {
            $this->db->query(
                'ALTER TABLE location_reviews ADD CONSTRAINT chk_location_reviews_rating CHECK (rating BETWEEN 1 AND 5)'
            );
        }
        if (! $this->indexExists('location_reviews', 'uq_location_reviews_user_location')) {
            $this->db->query(
                'ALTER TABLE location_reviews ADD UNIQUE KEY uq_location_reviews_user_location (user_id, location_id)'
            );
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

    private function constraintExists(string $table, string $constraint, string $type): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            [$table, $constraint, $type]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
