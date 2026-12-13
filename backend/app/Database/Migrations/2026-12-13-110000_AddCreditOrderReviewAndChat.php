<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddCreditOrderReviewAndChat extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('credit_orders')) {
            throw new \RuntimeException('Bảng credit_orders phải tồn tại trước khi thêm đối soát đơn');
        }

        $columns = [
            'review_status'       => ['type' => 'varchar', 'constraint' => 16, 'null' => true],
            'review_requested_at' => ['type' => 'datetime', 'null' => true],
            'review_resolved_at'  => ['type' => 'datetime', 'null' => true],
            'reviewed_by'         => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => true],
        ];
        $missing = [];
        foreach ($columns as $name => $definition) {
            if (! $this->db->fieldExists($name, 'credit_orders')) {
                $missing[$name] = $definition;
            }
        }
        if ($missing !== []) {
            $this->forge->addColumn('credit_orders', $missing);
        }

        if (! $this->db->tableExists('credit_order_messages')) {
            $this->db->query(
                'CREATE TABLE `credit_order_messages` (
                    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                    `order_id` BIGINT UNSIGNED NOT NULL,
                    `sender_id` INT UNSIGNED NOT NULL,
                    `message` TEXT NOT NULL,
                    `created_at` DATETIME NOT NULL,
                    PRIMARY KEY (`id`),
                    KEY `idx_credit_order_messages_order` (`order_id`, `created_at`),
                    CONSTRAINT `fk_credit_order_messages_order`
                        FOREIGN KEY (`order_id`) REFERENCES `credit_orders` (`id`)
                        ON DELETE CASCADE ON UPDATE CASCADE,
                    CONSTRAINT `fk_credit_order_messages_sender`
                        FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`)
                        ON DELETE CASCADE ON UPDATE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
        }

        if (! $this->db->fieldExists('reviewed_by', 'credit_orders')) {
            return;
        }
        if (! $this->constraintExists('credit_orders', 'fk_credit_orders_reviewed_by')) {
            $this->db->query(
                'ALTER TABLE credit_orders
                 ADD CONSTRAINT fk_credit_orders_reviewed_by
                 FOREIGN KEY (reviewed_by) REFERENCES users (id)
                 ON DELETE SET NULL ON UPDATE CASCADE'
            );
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('credit_order_messages')) {
            $this->forge->dropTable('credit_order_messages', true);
        }
        if (! $this->db->tableExists('credit_orders')) {
            return;
        }
        if ($this->constraintExists('credit_orders', 'fk_credit_orders_reviewed_by')) {
            $this->db->query('ALTER TABLE credit_orders DROP FOREIGN KEY fk_credit_orders_reviewed_by');
        }
        foreach (['review_status', 'review_requested_at', 'review_resolved_at', 'reviewed_by'] as $column) {
            if ($this->db->fieldExists($column, 'credit_orders')) {
                $this->db->query('ALTER TABLE credit_orders DROP COLUMN ' . $column);
            }
        }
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
