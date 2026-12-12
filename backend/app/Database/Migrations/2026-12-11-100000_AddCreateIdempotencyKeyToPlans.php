<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Bổ sung create_idempotency_key cho bảng plans để chống tạo trùng / trừ 2 lượt khi
 * người dùng bấm tạo nhiều lần hoặc gửi đồng thời từ hai tab (SPEC §7.1, US-22).
 *
 * Dùng UNIQUE(owner_id, create_idempotency_key): MySQL cho phép nhiều giá trị NULL
 * nên tương thích ngược hoàn toàn với các plan cũ và request không truyền key.
 */
class AddCreateIdempotencyKeyToPlans extends Migration
{
    public function up(): void
    {
        $this->db->resetDataCache();
        if (! $this->db->tableExists('plans')) {
            return;
        }

        if (! $this->db->fieldExists('create_idempotency_key', 'plans')) {
            $this->forge->addColumn('plans', [
                'create_idempotency_key' => [
                    'type'       => 'varchar',
                    'constraint' => 64,
                    'null'       => true,
                ],
            ]);
        }

        if (! $this->indexExists('plans', 'uq_plans_owner_idempotency')) {
            $this->db->query(
                'ALTER TABLE `plans` ADD UNIQUE KEY `uq_plans_owner_idempotency` (`owner_id`, `create_idempotency_key`)'
            );
        }
    }

    public function down(): void
    {
        $this->db->resetDataCache();
        if (! $this->db->tableExists('plans')) {
            return;
        }

        if ($this->indexExists('plans', 'uq_plans_owner_idempotency')) {
            $this->db->query('ALTER TABLE `plans` DROP INDEX `uq_plans_owner_idempotency`');
        }

        if ($this->db->fieldExists('create_idempotency_key', 'plans')) {
            $this->forge->dropColumn('plans', 'create_idempotency_key');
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
}
