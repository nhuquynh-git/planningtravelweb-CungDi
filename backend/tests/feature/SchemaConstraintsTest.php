<?php

declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\DatabaseTestCase;
use Throwable;

/**
 * Kiểm tra hai ràng buộc dễ sai nhất của Nhóm 1/3.
 * Mọi dữ liệu tạo ra đều nằm trong transaction và bị rollback.
 */
final class SchemaConstraintsTest extends DatabaseTestCase
{
    /** App migrations reference Shield's users.id and Settings' settings table. */
    protected $namespace = ['CodeIgniter\Settings', 'CodeIgniter\Shield', 'App'];

    protected function setUp(): void
    {
        // SeedDefaultAdmin echoes một dòng; không để PHPUnit đánh giá là risky.
        ob_start();
        try {
            parent::setUp();
        } finally {
            ob_end_clean();
        }
    }

    public function testRefundPlanKeyBlocksSecondRefund(): void
    {
        $db = $this->db;
        $db->transException(true);
        $db->transStart();

        try {
            $userId = $this->firstUserId($db);
            $db->table('plans')->insert($this->planRow($userId));
            $planId = (int) $db->insertID();

            // Refund đầu tiên hợp lệ.
            $db->table('credit_ledger')->insert([
                'user_id'       => $userId,
                'plan_id'       => $planId,
                'type'          => 'refund',
                'delta'         => 1,
                'balance_after' => 1,
            ]);

            $blocked = false;
            try {
                // Refund thứ hai cho CÙNG plan phải bị uq_credit_ledger_refund_plan chặn.
                $db->table('credit_ledger')->insert([
                    'user_id'       => $userId,
                    'plan_id'       => $planId,
                    'type'          => 'refund',
                    'delta'         => 1,
                    'balance_after' => 2,
                ]);
            } catch (Throwable $e) {
                $blocked = true;
            }

            $this->assertTrue($blocked, 'refund_plan_key phải chặn refund thứ hai cho cùng plan');
        } finally {
            $this->safeRollback();
        }
    }

    public function testAiUsageDailyBlocksDuplicateWhenPlanIdNull(): void
    {
        $db = $this->db;
        $db->transException(true);
        $db->transStart();

        try {
            $userId = $this->firstUserId($db);
            $row = [
                'user_id'   => $userId,
                'plan_id'   => null, // plan_key = IFNULL(NULL,0) = 0
                'usage_date'=> '2026-11-30',
                'kind'      => 'draft',
                'count'     => 1,
            ];

            $db->table('ai_usage_daily')->insert($row);

            $blocked = false;
            try {
                // Dù plan_id NULL, UNIQUE(user_id, plan_key=0, usage_date, kind) vẫn phải chặn.
                $db->table('ai_usage_daily')->insert($row);
            } catch (Throwable $e) {
                $blocked = true;
            }

            $this->assertTrue($blocked, 'ai_usage_daily phải chặn trùng khi plan_id NULL');
        } finally {
            $this->safeRollback();
        }
    }

    private function safeRollback(): void
    {
        try {
            $this->db->transRollback();
        } catch (Throwable $e) {
            // transException(true) có thể đã tự rollback.
        }
    }

    private function firstUserId($db): int
    {
        $row = $db->table('users')->select('id')->orderBy('id', 'asc')->get()->getRowArray();
        if ($row !== null) {
            return (int) $row['id'];
        }
        $db->table('users')->insert([
            'username' => 'test_' . bin2hex(random_bytes(5)),
            'role'     => 'user',
            'active'   => 1,
        ]);

        return (int) $db->insertID();
    }

    private function planRow(int $userId): array
    {
        return [
            'owner_user_id'          => $userId,
            'title'                  => 'Constraint test',
            'destination_source_kind'=> 'manual',
            'destination_name'       => 'Constraint test',
            'invite_code'            => 'TST' . strtoupper(bin2hex(random_bytes(4))),
            'type'                   => 'resort',
        ];
    }
}
