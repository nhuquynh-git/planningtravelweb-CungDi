<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 2 - expense_shares.
 *
 * Giữ payment_status / covered_by_plan_member_id / is_paid để không mất dữ liệu;
 * thêm status, covered_by_share_id, plan_id theo SPEC và backfill.
 * Giá trị legacy partial|pays_for_all|free được GIỮ TẠM trong ENUM status (chờ map, AUDIT §8)
 * để không gán sai nghĩa tiền. FK self thêm ở 100800.
 */
class CreateGroup2ExpenseSchema extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('expense_shares')) {
            return;
        }

        $this->addPlanId();
        $this->addStatusColumn();
        $this->addCoveredByShare();
        $this->fixAmountColumns();
        $this->addUniqueMemberItem();
    }

    public function down(): void
    {
        if (! $this->db->tableExists('expense_shares')) {
            return;
        }

        if ($this->indexExists('expense_shares', 'uq_expense_shares_member_item')) {
            $this->db->query('ALTER TABLE expense_shares DROP INDEX uq_expense_shares_member_item');
        }
        $this->db->query('UPDATE expense_shares SET amount_owed = 0 WHERE amount_owed IS NULL');
        $this->db->query(
            'ALTER TABLE expense_shares
             MODIFY amount_paid BIGINT UNSIGNED NOT NULL DEFAULT 0,
             MODIFY amount_owed BIGINT UNSIGNED NOT NULL DEFAULT 0'
        );
        foreach (['idx_expense_shares_covered_by', 'idx_expense_shares_plan', 'covered_by_share_id', 'status', 'plan_id'] as $object) {
            if ($this->indexExists('expense_shares', $object)) {
                $this->db->query('ALTER TABLE expense_shares DROP INDEX ' . $object);
            }
        }
        foreach (['covered_by_share_id', 'status', 'plan_id'] as $column) {
            if ($this->db->fieldExists($column, 'expense_shares')) {
                $this->db->query('ALTER TABLE expense_shares DROP COLUMN ' . $column);
            }
        }
    }

    private function addPlanId(): void
    {
        if (! $this->db->fieldExists('plan_id', 'expense_shares')) {
            // INT UNSIGNED để khớp plans.id (deviation Nhóm 1).
            $this->forge->addColumn('expense_shares', [
                'plan_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
        }
        // Backfill qua location_items -> routes -> plans.
        $this->db->query(
            'UPDATE expense_shares es
             INNER JOIN location_items li ON li.id = es.location_item_id
             INNER JOIN routes r ON r.id = li.route_id
             SET es.plan_id = r.plan_id
             WHERE es.plan_id IS NULL'
        );
        if (! $this->indexExists('expense_shares', 'idx_expense_shares_plan')) {
            $this->db->query('ALTER TABLE expense_shares ADD KEY idx_expense_shares_plan (plan_id)');
        }
    }

    private function addStatusColumn(): void
    {
        if ($this->db->fieldExists('status', 'expense_shares')) {
            return;
        }

        // 7 giá trị SPEC + 3 giá trị legacy (giữ tạm theo quyết định P2).
        $this->db->query(
            "ALTER TABLE expense_shares ADD COLUMN status ENUM(
                'unpaid', 'paid', 'covers_other', 'covered', 'advanced', 'short', 'waived',
                'partial', 'pays_for_all', 'free'
            ) NOT NULL DEFAULT 'unpaid'"
        );
        // Sao chép nguyên giá trị cũ, KHÔNG tự map partial/pays_for_all/free.
        $this->db->query('UPDATE expense_shares SET status = payment_status');
    }

    private function addCoveredByShare(): void
    {
        if (! $this->db->fieldExists('covered_by_share_id', 'expense_shares')) {
            $this->forge->addColumn('expense_shares', [
                'covered_by_share_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            ]);
        }
        $this->db->query(
            'UPDATE expense_shares child
             INNER JOIN expense_shares parent
                ON parent.location_item_id = child.location_item_id
               AND parent.plan_member_id = child.covered_by_plan_member_id
             SET child.covered_by_share_id = parent.id
             WHERE child.covered_by_plan_member_id IS NOT NULL
               AND child.covered_by_share_id IS NULL'
        );
        if (! $this->indexExists('expense_shares', 'idx_expense_shares_covered_by')) {
            $this->db->query('ALTER TABLE expense_shares ADD KEY idx_expense_shares_covered_by (covered_by_share_id)');
        }
        // FK tự tham chiếu ON DELETE SET NULL thêm ở 100800.
    }

    private function fixAmountColumns(): void
    {
        $this->db->query(
            'ALTER TABLE expense_shares
             MODIFY amount_owed BIGINT NULL,
             MODIFY amount_paid BIGINT NOT NULL DEFAULT 0'
        );
        // Không đổi 0 -> NULL: cần xác nhận nghiệp vụ (AUDIT §8 Q12).
    }

    private function addUniqueMemberItem(): void
    {
        if (! $this->indexExists('expense_shares', 'uq_expense_shares_member_item')) {
            // UNIQUE(plan_member_id, location_item_id) theo SPEC; unique cũ (item, member) vẫn giữ.
            $this->db->query(
                'ALTER TABLE expense_shares
                 ADD UNIQUE KEY uq_expense_shares_member_item (plan_member_id, location_item_id)'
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
}
