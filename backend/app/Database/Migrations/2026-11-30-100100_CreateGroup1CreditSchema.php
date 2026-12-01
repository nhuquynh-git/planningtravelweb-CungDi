<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 1 - verification_codes, credit_orders, credit_ledger (chưa có trong DB).
 *
 * `id` BIGINT UNSIGNED theo SPEC; cột FK trỏ sang users.id/plans.id dùng INT UNSIGNED
 * để khớp schema hiện tại (deviation đã chấp thuận, tránh đổi ID/đụng đăng nhập).
 * ON DELETE: SET NULL khi cột nullable (giữ audit), RESTRICT khi bắt buộc (không xóa
 * user đang có đơn/sổ cái). Không dùng CASCADE để không mất lịch sử tiền.
 */
class CreateGroup1CreditSchema extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('users')) {
            throw new \RuntimeException('Bảng users (Shield) phải tồn tại trước Nhóm 1.');
        }
        if (! $this->db->tableExists('plans')) {
            throw new \RuntimeException('Bảng plans phải tồn tại trước credit_ledger.');
        }

        $this->createVerificationCodes();
        $this->createCreditOrders();
        $this->createCreditLedger();
    }

    public function down(): void
    {
        // Chỉ drop 3 bảng do migration này tạo.
        $this->forge->dropTable('credit_ledger', true);
        $this->forge->dropTable('credit_orders', true);
        $this->forge->dropTable('verification_codes', true);
    }

    private function createVerificationCodes(): void
    {
        if ($this->db->tableExists('verification_codes')) {
            return;
        }

        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `verification_codes` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NULL,
                `email` VARCHAR(254) NOT NULL,
                `purpose` ENUM(\'reset_password\', \'verify_email\') NOT NULL,
                `code_hash` VARCHAR(255) NOT NULL,
                `expires_at` DATETIME NOT NULL,
                `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
                `used_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                KEY `idx_verification_codes_email_purpose` (`email`, `purpose`, `created_at`),
                KEY `idx_verification_codes_expires` (`expires_at`),
                KEY `idx_verification_codes_user` (`user_id`),
                CONSTRAINT `chk_verification_codes_attempts` CHECK (`attempts` <= 5),
                CONSTRAINT `fk_verification_codes_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // ON DELETE SET NULL: user bị xóa cứng thì bản ghi OTP vẫn còn để audit;
        // user_id nullable nên SET NULL là lựa chọn an toàn, không mất lịch sử.
    }

    private function createCreditOrders(): void
    {
        if ($this->db->tableExists('credit_orders')) {
            return;
        }

        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `credit_orders` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `package` ENUM(\'credits_1\', \'credits_10\', \'credits_20\') NOT NULL,
                `credits` INT NOT NULL,
                `amount_paid` BIGINT NOT NULL,
                `payment_method` ENUM(\'momo\', \'bank\', \'zalopay\') NOT NULL,
                `transaction_ref` VARCHAR(100) NOT NULL,
                `status` ENUM(\'pending\', \'success\', \'failed\', \'refunded\') NOT NULL DEFAULT \'pending\',
                `paid_at` DATETIME NULL,
                `gateway_payload` JSON NULL,
                `expires_at` DATETIME NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_credit_orders_transaction_ref` (`transaction_ref`),
                KEY `idx_credit_orders_user_status` (`user_id`, `status`, `created_at`),
                CONSTRAINT `chk_credit_orders_credits` CHECK (`credits` > 0),
                CONSTRAINT `chk_credit_orders_amount` CHECK (`amount_paid` >= 0),
                CONSTRAINT `fk_credit_orders_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // ON DELETE RESTRICT: không cho xóa user khi còn đơn thanh toán (giữ đối soát tài chính).
    }

    private function createCreditLedger(): void
    {
        if ($this->db->tableExists('credit_ledger')) {
            return;
        }

        $this->db->query(
            'CREATE TABLE IF NOT EXISTS `credit_ledger` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `user_id` INT UNSIGNED NOT NULL,
                `order_id` BIGINT UNSIGNED NULL,
                `plan_id` INT UNSIGNED NULL,
                `type` ENUM(\'purchase\', \'consume_create\', \'consume_upgrade\', \'refund\', \'adjust\') NOT NULL,
                `delta` INT NOT NULL,
                `balance_after` INT NOT NULL,
                `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                `refund_plan_key` BIGINT UNSIGNED GENERATED ALWAYS AS (
                    CAST(IF(`type` = \'refund\', `plan_id`, NULL) AS UNSIGNED)
                ) VIRTUAL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uq_credit_ledger_refund_plan` (`refund_plan_key`),
                KEY `idx_credit_ledger_user_created` (`user_id`, `created_at`),
                KEY `idx_credit_ledger_plan` (`plan_id`),
                CONSTRAINT `chk_credit_ledger_balance` CHECK (`balance_after` >= 0),
                CONSTRAINT `fk_credit_ledger_user` FOREIGN KEY (`user_id`)
                    REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
                CONSTRAINT `fk_credit_ledger_order` FOREIGN KEY (`order_id`)
                    REFERENCES `credit_orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT `fk_credit_ledger_plan` FOREIGN KEY (`plan_id`)
                    REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // Mỗi plan tối đa 1 dòng refund nhờ cột sinh + UNIQUE (MySQL không có partial index).
        // ON DELETE SET NULL cho order/plan: xóa bản ghi gốc không làm mất dòng sổ cái.
    }
}
