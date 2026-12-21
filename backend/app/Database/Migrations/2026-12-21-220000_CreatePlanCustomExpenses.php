<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class CreatePlanCustomExpenses extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('plan_custom_expenses')) {
            $this->forge->addField([
                'id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'plan_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
                'name' => ['type' => 'varchar', 'constraint' => 150],
                'actual_cost' => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'created_by' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
                'created_at' => ['type' => 'datetime', 'null' => true],
                'updated_at' => ['type' => 'datetime', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addKey(['plan_id', 'id'], false, false, 'idx_plan_custom_expenses_plan');
            $this->forge->createTable('plan_custom_expenses', false, ['ENGINE' => 'InnoDB']);
        }

        if (! $this->db->tableExists('plan_custom_expense_shares')) {
            $this->forge->addField([
                'id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
                'plan_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
                'custom_expense_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
                'plan_member_id' => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
                'amount_owed' => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'null' => true],
                'amount_paid' => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true, 'default' => 0],
                'status' => ['type' => 'varchar', 'constraint' => 20, 'default' => 'unpaid'],
                'payment_status' => ['type' => 'varchar', 'constraint' => 20, 'default' => 'unpaid'],
                'is_paid' => ['type' => 'tinyint', 'constraint' => 1, 'default' => 0],
                'paid_at' => ['type' => 'datetime', 'null' => true],
                'created_at' => ['type' => 'datetime', 'null' => true],
                'updated_at' => ['type' => 'datetime', 'null' => true],
            ]);
            $this->forge->addKey('id', true);
            $this->forge->addUniqueKey(['custom_expense_id', 'plan_member_id'], 'uq_custom_expense_member');
            $this->forge->addKey(['plan_id', 'custom_expense_id'], false, false, 'idx_custom_expense_shares_plan');
            $this->forge->createTable('plan_custom_expense_shares', false, ['ENGINE' => 'InnoDB']);
        }
    }

    public function down(): void
    {
        $this->forge->dropTable('plan_custom_expense_shares', true);
        $this->forge->dropTable('plan_custom_expenses', true);
    }
}
