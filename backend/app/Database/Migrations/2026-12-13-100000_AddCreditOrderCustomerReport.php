<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Ghi nhận việc khách báo "đã chuyển khoản" khi webhook chưa về
 * (quy-trinh-thanh-toan.md §3 "Chậm nhận thông báo biến động số dư").
 *
 * customer_reported_at    : lần gần nhất khách bấm nút kiểm tra/báo đã chuyển
 * customer_reported_count : số lần báo, để admin biết khách đang chờ
 * Không cộng lượt, không đổi status — chỉ phục vụ đối soát thủ công.
 */
class AddCreditOrderCustomerReport extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('credit_orders')) {
            throw new \RuntimeException('Bảng credit_orders phải tồn tại trước khi thêm cột báo chuyển khoản');
        }

        $columns = [
            'customer_reported_at'    => ['type' => 'datetime', 'null' => true],
            'customer_reported_count' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => false, 'default' => 0],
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
    }

    public function down(): void
    {
        if (! $this->db->tableExists('credit_orders')) {
            return;
        }

        foreach (['customer_reported_at', 'customer_reported_count'] as $column) {
            if ($this->db->fieldExists($column, 'credit_orders')) {
                $this->db->query('ALTER TABLE credit_orders DROP COLUMN ' . $column);
            }
        }
    }
}
