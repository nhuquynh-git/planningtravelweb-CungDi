<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 1 - plan_likes, plan_saves, plan_comments, plan_shares.
 *
 * Các bảng này đã khớp SPEC §4.2 (AUDIT §4.2). Migration này chỉ ĐẢM BẢO các
 * UNIQUE/CHECK bắt buộc tồn tại (idempotent), không ALTER dữ liệu, không drop gì.
 */
class CreateGroup1PlanSocialSchema extends Migration
{
    public function up(): void
    {
        foreach (['plan_likes', 'plan_saves'] as $table) {
            if (! $this->db->tableExists($table)) {
                throw new \RuntimeException('Bảng ' . $table . ' phải tồn tại trước migration Nhóm 1.');
            }
            $index = 'uq_' . $table . '_user_plan';
            if (! $this->indexExists($table, $index)) {
                // SPEC: UNIQUE(user_id, plan_id) - một user chỉ thích/lưu một plan một lần.
                $this->db->query('ALTER TABLE ' . $table . ' ADD UNIQUE KEY ' . $index . ' (user_id, plan_id)');
            }
        }

        if ($this->db->tableExists('plan_comments')
            && ! $this->constraintExists('plan_comments', 'chk_plan_comments_status', 'CHECK')) {
            $this->db->query(
                'ALTER TABLE plan_comments ADD CONSTRAINT chk_plan_comments_status
                 CHECK (status IN (\'visible\', \'hidden\', \'deleted\'))'
            );
        }

        if ($this->db->tableExists('plan_shares')
            && ! $this->constraintExists('plan_shares', 'chk_plan_shares_channel', 'CHECK')) {
            $this->db->query(
                'ALTER TABLE plan_shares ADD CONSTRAINT chk_plan_shares_channel
                 CHECK (channel IN (\'copy_link\', \'facebook\', \'zalo\', \'other\'))'
            );
        }
    }

    public function down(): void
    {
        // Không tháo gì: các UNIQUE/CHECK ở trên vốn thuộc migration 000004.
        // Nếu bản DB nào đó do migration này tạo, hãy rollback theo 000004 thay vì drop ở đây.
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
