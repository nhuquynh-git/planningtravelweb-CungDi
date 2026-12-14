<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Đổi cách tính quãng đường (US-18, chốt 14/12/2026): tính giữa hai địa điểm liền kề
 * (điểm 1 → điểm 2 → điểm 3) thay vì từ điểm mốc tới từng điểm.
 *
 * distance_from_prev_m    : mét, quãng đường từ địa điểm liền trước; NULL ở địa điểm đầu route
 * duration_from_prev_min  : phút, thời gian di chuyển từ địa điểm liền trước; NULL ở địa điểm đầu route
 *
 * Giữ nguyên cột *_from_anchor_* cũ (không drop, không ghi đè dữ liệu theo AGENTS §9).
 * Không backfill từ dữ liệu mốc vì ý nghĩa hai cột khác nhau; plan Premium sẽ tính lại khi
 * thêm/xóa/đổi thứ tự hoặc bấm "Tính lại".
 */
class AddLocationItemSegmentDistance extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('location_items')) {
            throw new \RuntimeException('Bảng location_items phải tồn tại trước khi thêm cột chặng liền kề');
        }

        $adds = [];
        if (! $this->db->fieldExists('distance_from_prev_m', 'location_items')) {
            $adds[] = 'ADD COLUMN distance_from_prev_m INT UNSIGNED NULL';
        }
        if (! $this->db->fieldExists('duration_from_prev_min', 'location_items')) {
            $adds[] = 'ADD COLUMN duration_from_prev_min INT UNSIGNED NULL';
        }
        if ($adds !== []) {
            $this->db->query('ALTER TABLE location_items ' . implode(', ', $adds));
        }
    }

    public function down(): void
    {
        if (! $this->db->tableExists('location_items')) {
            return;
        }

        $drops = [];
        if ($this->db->fieldExists('distance_from_prev_m', 'location_items')) {
            $drops[] = 'DROP COLUMN distance_from_prev_m';
        }
        if ($this->db->fieldExists('duration_from_prev_min', 'location_items')) {
            $drops[] = 'DROP COLUMN duration_from_prev_min';
        }
        if ($drops !== []) {
            $this->db->query('ALTER TABLE location_items ' . implode(', ', $drops));
        }
    }
}
