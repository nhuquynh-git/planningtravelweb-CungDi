<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 1 - reports.
 *
 * - reported_review_id để cột thường, KHÔNG tạo FK (location_reviews thuộc P3).
 * - CHECK "đúng một đối tượng" dùng cột sinh vì MySQL cấm CHECK trực tiếp trên cột FK.
 * - UNIQUE cũ (mọi trạng thái) thay bằng UNIQUE chỉ khi status='pending' để cho báo cáo lại.
 * - reported_plan_id/comment_id dùng ON DELETE SET NULL: plan xóa mềm, không mất lịch sử kiểm duyệt.
 */
class CreateGroup1ReportsSchema extends Migration
{
    public function up(): void
    {
        $this->db->resetDataCache();
        if (! $this->db->tableExists('reports')) {
            $this->createReports();

            return;
        }

        $this->alterReports();
    }

    public function down(): void
    {
        $this->db->resetDataCache();
        if (! $this->db->tableExists('reports')) {
            return;
        }

        // Các FK này có thể dùng secondary index của bảng; tháo trước khi drop cột sinh/index.
        // Không cần tạo lại: migration 000009 down() sẽ drop hẳn bảng reports.
        foreach (['fk_reports_review', 'fk_reports_plan', 'fk_reports_comment'] as $fk) {
            if ($this->constraintExists('reports', $fk, 'FOREIGN KEY')) {
                try {
                    $this->db->query('ALTER TABLE reports DROP FOREIGN KEY ' . $fk);
                } catch (\Throwable $e) {
                    // Đã bị tháo bởi migration khác.
                }
            }
        }

        if ($this->constraintExists('reports', 'chk_reports_single_target', 'CHECK')) {
            $this->db->query('ALTER TABLE reports DROP CHECK chk_reports_single_target');
        }
        foreach ([
            'uq_reports_reporter_pending_plan',
            'uq_reports_reporter_pending_comment',
            'uq_reports_reporter_pending_review',
        ] as $index) {
            if ($this->indexExists('reports', $index)) {
                try {
                    $this->db->query('ALTER TABLE reports DROP INDEX ' . $index);
                } catch (\Throwable $e) {
                    // Index có thể đã bị drop cùng cột sinh.
                }
            }
        }
        foreach (['pending_plan_key', 'pending_comment_key', 'pending_review_key', 'reported_target_count'] as $column) {
            if ($this->db->fieldExists($column, 'reports')) {
                try {
                    $this->db->query('ALTER TABLE reports DROP COLUMN ' . $column);
                } catch (\Throwable $e) {
                    // Bỏ qua nếu cột đã bị tháo trong lần rollback trước.
                }
            }
        }
    }

    private function createReports(): void
    {
        if (! $this->db->tableExists('users') || ! $this->db->tableExists('plans')) {
            throw new \RuntimeException('users/plans phải tồn tại trước khi tạo reports.');
        }

        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `reports` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `reporter_id` INT UNSIGNED NOT NULL,
                `reported_plan_id` INT UNSIGNED NULL,
                `reported_comment_id` INT UNSIGNED NULL,
                `reported_review_id` INT UNSIGNED NULL,
                `reason` ENUM(\'spam\', \'offensive\', \'inappropriate_photo\', \'other\') NOT NULL,
                `description` TEXT NULL,
                `status` ENUM(\'pending\', \'resolved\', \'dismissed\') NOT NULL DEFAULT \'pending\',
                `handled_by` INT UNSIGNED NULL,
                `resolution_note` TEXT NULL,
                `handled_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `updated_at` DATETIME NULL,
                `reported_target_count` TINYINT UNSIGNED GENERATED ALWAYS AS (
                    (`reported_plan_id` IS NOT NULL)
                    + (`reported_comment_id` IS NOT NULL)
                    + (`reported_review_id` IS NOT NULL)
                ) VIRTUAL,
                `pending_plan_key` INT UNSIGNED GENERATED ALWAYS AS (
                    IF(`status` = \'pending\', `reported_plan_id`, NULL)
                ) VIRTUAL,
                `pending_comment_key` INT UNSIGNED GENERATED ALWAYS AS (
                    IF(`status` = \'pending\', `reported_comment_id`, NULL)
                ) VIRTUAL,
                `pending_review_key` INT UNSIGNED GENERATED ALWAYS AS (
                    IF(`status` = \'pending\', `reported_review_id`, NULL)
                ) VIRTUAL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_reports_reporter_pending_plan` (`reporter_id`, `pending_plan_key`),
                UNIQUE KEY `uq_reports_reporter_pending_comment` (`reporter_id`, `pending_comment_key`),
                UNIQUE KEY `uq_reports_reporter_pending_review` (`reporter_id`, `pending_review_key`),
                KEY `idx_reports_queue` (`status`, `created_at`),
                KEY `idx_reports_plan` (`reported_plan_id`),
                KEY `idx_reports_comment` (`reported_comment_id`),
                KEY `idx_reports_review` (`reported_review_id`),
                KEY `idx_reports_handler` (`handled_by`),
                CONSTRAINT `chk_reports_single_target` CHECK (`reported_target_count` = 1),
                CONSTRAINT `chk_reports_handled` CHECK (
                    (`status` = \'pending\' AND `handled_by` IS NULL AND `handled_at` IS NULL)
                    OR (`status` <> \'pending\' AND `handled_by` IS NOT NULL AND `handled_at` IS NOT NULL)
                ),
                CONSTRAINT `fk_reports_reporter` FOREIGN KEY (`reporter_id`)
                    REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk_reports_plan` FOREIGN KEY (`reported_plan_id`)
                    REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk_reports_handler` FOREIGN KEY (`handled_by`)
                    REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // plan_comments FK chỉ thêm khi bảng đó tồn tại (000004 chạy trước 000009).
        if ($this->db->tableExists('plan_comments')) {
            $this->db->query(
                'ALTER TABLE reports ADD CONSTRAINT fk_reports_comment FOREIGN KEY (`reported_comment_id`)
                 REFERENCES `plan_comments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE'
            );
        }
    }

    private function alterReports(): void
    {
        // reported_review_id là cột thường ở P3; bỏ FK nếu migration cũ đã tạo.
        if ($this->constraintExists('reports', 'fk_reports_review', 'FOREIGN KEY')) {
            $this->db->query('ALTER TABLE reports DROP FOREIGN KEY fk_reports_review');
        }

        $adds = [];
        if (! $this->db->fieldExists('reported_target_count', 'reports')) {
            $adds[] = 'ADD COLUMN `reported_target_count` TINYINT UNSIGNED GENERATED ALWAYS AS (
                (`reported_plan_id` IS NOT NULL)
                + (`reported_comment_id` IS NOT NULL)
                + (`reported_review_id` IS NOT NULL)
            ) VIRTUAL';
        }
        foreach ([
            'pending_plan_key'    => 'reported_plan_id',
            'pending_comment_key' => 'reported_comment_id',
            'pending_review_key'  => 'reported_review_id',
        ] as $generated => $source) {
            if (! $this->db->fieldExists($generated, 'reports')) {
                $adds[] = 'ADD COLUMN `' . $generated . '` INT UNSIGNED GENERATED ALWAYS AS (
                    IF(`status` = \'pending\', `' . $source . '`, NULL)
                ) VIRTUAL';
            }
        }
        if ($adds !== []) {
            $this->db->query('ALTER TABLE reports ' . implode(', ', $adds));
        }

        if (! $this->constraintExists('reports', 'chk_reports_single_target', 'CHECK')) {
            // Dữ liệu cũ có thể có report 0 hoặc 2 đối tượng (AUDIT §4.1). Dừng rõ ràng
            // thay để MySQL ném lỗi CHECK mơ hồ và để lại migration chạy dở.
            $bad = $this->db->query(
                'SELECT COUNT(*) AS bad FROM reports
                 WHERE (`reported_plan_id` IS NOT NULL)
                     + (`reported_comment_id` IS NOT NULL)
                     + (`reported_review_id` IS NOT NULL) <> 1'
            )->getRowArray();
            if ((int) ($bad['bad'] ?? 0) > 0) {
                throw new \RuntimeException(
                    'Có ' . $bad['bad'] . ' dòng reports không đúng một đối tượng; cần xử lý tay trước khi migrate.'
                );
            }
            $this->db->query(
                'ALTER TABLE reports ADD CONSTRAINT chk_reports_single_target CHECK (`reported_target_count` = 1)'
            );
        }

        // Thay 3 UNIQUE "mọi trạng thái" bằng UNIQUE chỉ áp dụng khi pending.
        $uniqueMap = [
            'uq_reports_reporter_plan'    => ['uq_reports_reporter_pending_plan', 'pending_plan_key'],
            'uq_reports_reporter_comment' => ['uq_reports_reporter_pending_comment', 'pending_comment_key'],
            'uq_reports_reporter_review'  => ['uq_reports_reporter_pending_review', 'pending_review_key'],
        ];
        foreach ($uniqueMap as $old => [$new, $column]) {
            if ($this->indexExists('reports', $new)) {
                continue;
            }
            if ($this->indexExists('reports', $old)) {
                $this->db->query('ALTER TABLE reports DROP INDEX ' . $old);
            }
            $this->db->query('ALTER TABLE reports ADD UNIQUE KEY ' . $new . ' (`reporter_id`, `' . $column . '`)');
        }

        // Đổi CASCADE -> SET NULL để giữ lịch sử báo cáo khi nội dung bị xóa cứng.
        foreach (['fk_reports_plan', 'fk_reports_comment'] as $fk) {
            if ($this->constraintExists('reports', $fk, 'FOREIGN KEY')) {
                $this->db->query('ALTER TABLE reports DROP FOREIGN KEY ' . $fk);
            }
        }
        $this->db->query(
            'ALTER TABLE reports
             ADD CONSTRAINT fk_reports_plan FOREIGN KEY (`reported_plan_id`)
                 REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE'
        );
        if ($this->db->tableExists('plan_comments')) {
            $this->db->query(
                'ALTER TABLE reports ADD CONSTRAINT fk_reports_comment FOREIGN KEY (`reported_comment_id`)
                 REFERENCES `plan_comments` (`id`) ON DELETE SET NULL ON UPDATE CASCADE'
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
