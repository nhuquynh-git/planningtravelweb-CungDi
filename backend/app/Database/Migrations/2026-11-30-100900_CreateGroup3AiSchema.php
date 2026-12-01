<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 3 - 6 bảng AI (SPEC §4.4 / §10). Chưa có trong DB nên tạo mới.
 *
 * - id = BIGINT UNSIGNED; FK sang users/plans dùng INT UNSIGNED (deviation Nhóm 1),
 *   FK nội bộ ai_* dùng BIGINT UNSIGNED khớp bảng cha.
 * - ai_messages KHÔNG có cột dữ liệu thành viên / bảng đóng tiền (SPEC §10).
 * - ai_usage_daily.plan_key dùng cột sinh VIRTUAL (STORED bị MySQL 8.4 từ chối
 *   khi bảng có FK trên cùng cột - đã xác nhận ở P2/P3).
 * - Index phục vụ hạn mức ngày/tháng: UNIQUE(user_id, plan_key, usage_date, kind)
 *   + (user_id, usage_date) + (usage_date, kind); reset theo Asia/Ho_Chi_Minh ở service.
 * - ON DELETE: CASCADE cho con của hội thoại/tin nhắn; RESTRICT cho user/plan bắt buộc;
 *   SET NULL cho plan nullable (giữ lịch sử nháp/usage khi plan xóa mềm).
 */
class CreateGroup3AiSchema extends Migration
{
    private const TABLES = [
        'ai_usage_daily',
        'ai_budget_daily',
        'ai_drafts',
        'ai_proposals',
        'ai_messages',
        'ai_conversations',
    ];

    public function up(): void
    {
        if (! $this->db->tableExists('users') || ! $this->db->tableExists('plans')) {
            throw new \RuntimeException('Bảng users/plans phải tồn tại trước Nhóm 3.');
        }

        // Thứ tự cha -> con để FK hợp lệ.
        $this->createConversations();
        $this->createMessages();
        $this->createProposals();
        $this->createDrafts();
        $this->createUsageDaily();
        $this->createBudgetDaily();
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if ($this->db->tableExists($table)) {
                $this->forge->dropTable($table, true);
            }
        }
    }

    private function createConversations(): void
    {
        if ($this->db->tableExists('ai_conversations')) {
            return;
        }
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `ai_conversations` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `plan_id` INT UNSIGNED NULL,
                `kind` ENUM(\'draft_plan\', \'plan_assistant\') NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_ai_conversations_user_created` (`user_id`, `created_at`),
                KEY `idx_ai_conversations_plan_kind` (`plan_id`, `kind`, `created_at`),
                KEY `idx_ai_conversations_kind_created` (`kind`, `created_at`),
                CONSTRAINT `fk_ai_conversations_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk_ai_conversations_plan` FOREIGN KEY (`plan_id`)
                    REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    private function createMessages(): void
    {
        if ($this->db->tableExists('ai_messages')) {
            return;
        }
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `ai_messages` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `conversation_id` BIGINT UNSIGNED NOT NULL,
                `role` ENUM(\'user\', \'assistant\', \'tool\') NOT NULL,
                `content` TEXT NOT NULL,
                `model` VARCHAR(100) NOT NULL,
                `input_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
                `output_tokens` INT UNSIGNED NOT NULL DEFAULT 0,
                `status` ENUM(\'ok\', \'error\', \'blocked\') NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_ai_messages_conversation_created` (`conversation_id`, `created_at`),
                CONSTRAINT `fk_ai_messages_conversation` FOREIGN KEY (`conversation_id`)
                    REFERENCES `ai_conversations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // Cố ý KHÔNG có user_id/plan_id/payment/member fields: §10 cấm gửi/lưu dữ liệu đó cho AI.
    }

    private function createProposals(): void
    {
        if ($this->db->tableExists('ai_proposals')) {
            return;
        }
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `ai_proposals` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `message_id` BIGINT UNSIGNED NOT NULL,
                `plan_id` INT UNSIGNED NOT NULL,
                `payload` JSON NOT NULL,
                `status` ENUM(\'pending\', \'applied\', \'dismissed\') NOT NULL DEFAULT \'pending\',
                `applied_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_ai_proposals_status_created` (`status`, `created_at`),
                KEY `idx_ai_proposals_plan` (`plan_id`),
                CONSTRAINT `fk_ai_proposals_message` FOREIGN KEY (`message_id`)
                    REFERENCES `ai_messages` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_ai_proposals_plan` FOREIGN KEY (`plan_id`)
                    REFERENCES `plans` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    private function createDrafts(): void
    {
        if ($this->db->tableExists('ai_drafts')) {
            return;
        }
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `ai_drafts` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `conversation_id` BIGINT UNSIGNED NOT NULL,
                `payload` JSON NOT NULL,
                `status` ENUM(\'draft\', \'saved\', \'discarded\') NOT NULL DEFAULT \'draft\',
                `saved_plan_id` INT UNSIGNED NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_ai_drafts_user_status_created` (`user_id`, `status`, `created_at`),
                KEY `idx_ai_drafts_conversation` (`conversation_id`),
                CONSTRAINT `fk_ai_drafts_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk_ai_drafts_conversation` FOREIGN KEY (`conversation_id`)
                    REFERENCES `ai_conversations` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT `fk_ai_drafts_saved_plan` FOREIGN KEY (`saved_plan_id`)
                    REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    private function createUsageDaily(): void
    {
        if ($this->db->tableExists('ai_usage_daily')) {
            return;
        }
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `ai_usage_daily` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `plan_id` INT UNSIGNED NULL,
                `usage_date` DATE NOT NULL,
                `kind` ENUM(\'draft\', \'assistant\') NOT NULL,
                `count` INT UNSIGNED NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `plan_key` INT UNSIGNED GENERATED ALWAYS AS (IFNULL(`plan_id`, 0)) VIRTUAL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_ai_usage_daily_user_plan_date_kind` (`user_id`, `plan_key`, `usage_date`, `kind`),
                KEY `idx_ai_usage_daily_user_date` (`user_id`, `usage_date`),
                KEY `idx_ai_usage_daily_date_kind` (`usage_date`, `kind`),
                CONSTRAINT `fk_ai_usage_daily_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk_ai_usage_daily_plan` FOREIGN KEY (`plan_id`)
                    REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // plan_key biến NULL thành 0 để UNIQUE vẫn chặn trùng khi plan_id NULL (MySQL cho nhiều NULL).
    }

    private function createBudgetDaily(): void
    {
        if ($this->db->tableExists('ai_budget_daily')) {
            return;
        }
        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `ai_budget_daily` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `usage_date` DATE NOT NULL,
                `total_tokens` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `estimated_cost` BIGINT NOT NULL DEFAULT 0,
                `disabled` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_ai_budget_daily_usage_date` (`usage_date`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // estimated_cost lưu số nguyên VND (AGENTS §1/§4), disabled=0 theo SPEC.
    }
}
