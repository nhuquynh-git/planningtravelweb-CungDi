<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 2 - các FK còn thiếu (thêm sau khi bảng đích đã tồn tại).
 *
 * ON DELETE:
 *  - reports.reported_review_id, routes.anchor_item_id, expense_shares.covered_by_share_id
 *    -> SET NULL (nullable): xóa nội dung gốc không làm mất audit/ô chi phí/chỉ dẫn.
 *  - expense_shares.plan_id -> RESTRICT: plan dùng xóa mềm, không cascade xóa chi phí.
 */
class AddGroup2MissingForeignKeys extends Migration
{
    public function up(): void
    {
        $this->addForeignKey(
            'reports',
            'fk_reports_review',
            'reported_review_id',
            'location_reviews',
            'id',
            'SET NULL'
        );
        $this->addForeignKey(
            'routes',
            'fk_routes_anchor_item',
            'anchor_item_id',
            'location_items',
            'id',
            'SET NULL'
        );
        $this->addForeignKey(
            'expense_shares',
            'fk_expense_shares_covered_by_share',
            'covered_by_share_id',
            'expense_shares',
            'id',
            'SET NULL'
        );
        $this->addForeignKey(
            'expense_shares',
            'fk_expense_shares_plan',
            'plan_id',
            'plans',
            'id',
            'RESTRICT'
        );
    }

    public function down(): void
    {
        foreach ([
            ['expense_shares', 'fk_expense_shares_plan'],
            ['expense_shares', 'fk_expense_shares_covered_by_share'],
            ['routes', 'fk_routes_anchor_item'],
            ['reports', 'fk_reports_review'],
        ] as [$table, $constraint]) {
            if ($this->constraintExists($table, $constraint, 'FOREIGN KEY')) {
                $this->db->query('ALTER TABLE ' . $table . ' DROP FOREIGN KEY ' . $constraint);
            }
        }
    }

    private function addForeignKey(
        string $table,
        string $constraint,
        string $column,
        string $referenceTable,
        string $referenceColumn,
        string $onDelete
    ): void {
        if (! $this->db->tableExists($table) || ! $this->db->tableExists($referenceTable)) {
            throw new \RuntimeException('Thiếu bảng ' . $table . ' hoặc ' . $referenceTable . ' khi thêm ' . $constraint);
        }
        if ($this->constraintExists($table, $constraint, 'FOREIGN KEY')) {
            return;
        }
        if (! $this->indexExists($table, $column) && ! $this->indexExists($table, 'idx_' . $column)) {
            $this->db->query('ALTER TABLE ' . $table . ' ADD KEY (' . $column . ')');
        }
        $this->db->query(
            'ALTER TABLE ' . $table . '
             ADD CONSTRAINT ' . $constraint . ' FOREIGN KEY (' . $column . ')
             REFERENCES ' . $referenceTable . ' (' . $referenceColumn . ')
             ON DELETE ' . $onDelete . ' ON UPDATE CASCADE'
        );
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
