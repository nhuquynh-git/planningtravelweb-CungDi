<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Luồng mua lượt bằng chuyển khoản thật (quy-trinh-thanh-toan.md §1–§3).
 *
 * - credit_orders bổ sung số tiền thực nhận, người xác nhận thủ công, ghi chú,
 *   updated_at và index (status, expires_at) để tìm đơn hết hạn.
 * - credit_payment_logs lưu mọi sự kiện: tạo đơn, webhook, xác nhận tay, hủy,
 *   hết hạn, hoàn tiền… phục vụ đối soát/khiếu nại.
 * Không sửa migration cũ; mọi bước đều kiểm tra tồn tại để chạy lại an toàn.
 */
class AddBankTransferPaymentFlow extends Migration
{
    private const LOG_TABLE = 'credit_payment_logs';

    public function up(): void
    {
        if (! $this->db->tableExists('credit_orders')) {
            throw new \RuntimeException('Bảng credit_orders phải tồn tại trước khi thêm luồng chuyển khoản');
        }

        $missing = [];
        $columns = [
            'received_amount' => ['type' => 'bigint', 'null' => true],
            'confirmed_by'    => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => true],
            'confirmed_at'    => ['type' => 'datetime', 'null' => true],
            'admin_note'      => ['type' => 'varchar', 'constraint' => 255, 'null' => true],
            'updated_at'      => ['type' => 'datetime', 'null' => true],
        ];
        foreach ($columns as $name => $definition) {
            if (! $this->db->fieldExists($name, 'credit_orders')) {
                $missing[$name] = $definition;
            }
        }
        if ($missing !== []) {
            $this->forge->addColumn('credit_orders', $missing);
        }

        if (! $this->indexExists('credit_orders', 'idx_credit_orders_status_expires')) {
            $this->db->query('ALTER TABLE credit_orders ADD KEY idx_credit_orders_status_expires (status, expires_at)');
        }

        if (! $this->constraintExists('credit_orders', 'fk_credit_orders_confirmed_by')) {
            $this->db->query(
                'ALTER TABLE credit_orders ADD CONSTRAINT fk_credit_orders_confirmed_by
                 FOREIGN KEY (confirmed_by) REFERENCES users (id)
                 ON DELETE SET NULL ON UPDATE CASCADE'
            );
        }

        if (! $this->db->tableExists(self::LOG_TABLE)) {
            $this->db->query(
                'CREATE TABLE IF NOT EXISTS `credit_payment_logs` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `order_id` BIGINT UNSIGNED NULL,
                    `provider` VARCHAR(32) NOT NULL DEFAULT \'bank\',
                    `event` VARCHAR(40) NOT NULL,
                    `status` VARCHAR(40) NOT NULL,
                    `transaction_ref` VARCHAR(100) NULL,
                    `payment_code` VARCHAR(120) NULL,
                    `amount` BIGINT NULL,
                    `message` VARCHAR(255) NULL,
                    `context` JSON NULL,
                    `ip` VARCHAR(45) NULL,
                    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_credit_payment_logs_order` (`order_id`, `created_at`),
                    KEY `idx_credit_payment_logs_txn` (`transaction_ref`),
                    CONSTRAINT `fk_credit_payment_logs_order` FOREIGN KEY (`order_id`)
                        REFERENCES `credit_orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists(self::LOG_TABLE)) {
            $this->forge->dropTable(self::LOG_TABLE, true);
        }

        if (! $this->db->tableExists('credit_orders')) {
            return;
        }

        if ($this->constraintExists('credit_orders', 'fk_credit_orders_confirmed_by')) {
            $this->db->query('ALTER TABLE credit_orders DROP FOREIGN KEY fk_credit_orders_confirmed_by');
        }
        if ($this->indexExists('credit_orders', 'idx_credit_orders_status_expires')) {
            $this->db->query('ALTER TABLE credit_orders DROP INDEX idx_credit_orders_status_expires');
        }

        foreach (['received_amount', 'confirmed_by', 'confirmed_at', 'admin_note', 'updated_at'] as $column) {
            if ($this->db->fieldExists($column, 'credit_orders')) {
                $this->db->query('ALTER TABLE credit_orders DROP COLUMN ' . $column);
            }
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

    private function constraintExists(string $table, string $name): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
            [$table, $name]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
