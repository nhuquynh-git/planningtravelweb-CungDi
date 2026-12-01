<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 1 - plans & plan_members.
 *
 * Chỉ thêm/sửa cột và CHECK/UNIQUE. Không drop cột/bảng, không đổi dữ liệu tiền/type.
 * Giá trị enum cũ được giữ tạm trong CHECK theo quyết định P2 để không mất dữ liệu;
 * map thật (8 type -> 5, inactive -> left/removed) làm ở đợt sau.
 * owner_id/destination là cột tương thích SPEC; code cũ vẫn dùng owner_user_id/destination_name.
 */
class CreateGroup1PlanSchema extends Migration
{
    /** 8 giá trị hiện có + 5 giá trị SPEC (giữ tạm, chờ map). */
    private const PLAN_TYPES = [
        'resort', 'eco', 'adventure', 'entertainment', 'food_shopping', 'mice', 'culture', 'sport',
        'nghi_duong', 'sinh_thai', 'kham_pha', 'mao_hiem', 'giai_tri',
    ];

    public function up(): void
    {
        $this->db->resetDataCache(); // fieldExists có cache theo connection giữa các test refresh
        if (! $this->db->tableExists('plans')) {
            throw new \RuntimeException('Bảng plans phải tồn tại trước migration Nhóm 1.');
        }

        $this->addPlanColumns();
        $this->fixPlanChecks();
        $this->fixPlanMembers();
    }

    public function down(): void
    {
        $this->db->resetDataCache();
        // Rollback cần chịu lỗi: migration 000001/000002 down() sẽ tự tháo phần của chúng.
        if ($this->db->tableExists('plan_members')) {
            foreach (['chk_plan_members_joined_v2', 'chk_plan_members_status_v2'] as $check) {
                if ($this->constraintExists('plan_members', $check, 'CHECK')) {
                    $this->tryQuery('ALTER TABLE plan_members DROP CHECK ' . $check);
                }
            }
            if ($this->indexExists('plan_members', 'uq_plan_members_user_plan')) {
                $this->tryQuery('ALTER TABLE plan_members DROP INDEX uq_plan_members_user_plan');
            }
            // Khôi phục CHECK cũ để 000002 down() chạy được (tryQuery bỏ qua lỗi "duplicate").
            $this->tryQuery(
                'ALTER TABLE plan_members ADD CONSTRAINT chk_plan_members_status
                 CHECK (status IN (\'active\', \'inactive\', \'pending\'))'
            );
            $this->tryQuery(
                'ALTER TABLE plan_members ADD CONSTRAINT chk_plan_members_joined CHECK (
                    (status = \'pending\' AND joined_at IS NULL)
                    OR (status <> \'pending\' AND joined_at IS NOT NULL)
                 )'
            );
            if ($this->db->fieldExists('created_at', 'plan_members')) {
                $this->tryQuery('ALTER TABLE plan_members DROP COLUMN created_at');
            }
        }

        if ($this->db->tableExists('plans')) {
            foreach (['chk_plans_is_official', 'chk_plans_plan_tier', 'chk_plans_status_v2', 'chk_plans_type_v2'] as $check) {
                if ($this->constraintExists('plans', $check, 'CHECK')) {
                    $this->tryQuery('ALTER TABLE plans DROP CHECK ' . $check);
                }
            }
            // Khôi phục CHECK cũ để 000001 down() chạy được (tryQuery bỏ qua lỗi "duplicate").
            $this->tryQuery(
                'ALTER TABLE plans ADD CONSTRAINT chk_plans_status CHECK (status IN (\'active\', \'hidden_by_admin\'))'
            );
            $this->tryQuery(
                'ALTER TABLE plans ADD CONSTRAINT chk_plans_type CHECK (type IN ('
                . $this->quotedList([
                    'resort', 'eco', 'adventure', 'entertainment',
                    'food_shopping', 'mice', 'culture', 'sport',
                ]) . '))'
            );
            if ($this->constraintExists('plans', 'fk_plans_owner_id', 'FOREIGN KEY')) {
                $this->tryQuery('ALTER TABLE plans DROP FOREIGN KEY fk_plans_owner_id');
            }
            foreach (['idx_plans_owner_id', 'idx_plans_explore_destination'] as $index) {
                if ($this->indexExists('plans', $index)) {
                    $this->tryQuery('ALTER TABLE plans DROP INDEX ' . $index);
                }
            }
            foreach (['destination', 'owner_id', 'is_official', 'ai_messages_used', 'credit_refunded_at', 'upgraded_at', 'plan_tier'] as $column) {
                if ($this->db->fieldExists($column, 'plans')) {
                    $this->tryQuery('ALTER TABLE plans DROP COLUMN ' . $column);
                }
            }
        }
    }

    private function tryQuery(string $sql): void
    {
        try {
            $this->db->query($sql);
        } catch (\Throwable $e) {
            // Đối tượng đã bị tháo bởi migration khác trong cùng lần rollback.
        }
    }

    private function addPlanColumns(): void
    {
        $definitions = [
            // FK mới INT UNSIGNED để khớp users.id hiện tại (xem docblock).
            'owner_id'           => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'null' => true],
            'destination'        => ['type' => 'varchar', 'constraint' => 255, 'null' => true],
            'plan_tier'          => ['type' => 'varchar', 'constraint' => 16, 'null' => false, 'default' => 'standard'],
            'upgraded_at'        => ['type' => 'datetime', 'null' => true],
            'credit_refunded_at' => ['type' => 'datetime', 'null' => true],
            'ai_messages_used'   => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => false, 'default' => 0],
            'is_official'        => ['type' => 'tinyint', 'constraint' => 1, 'null' => false, 'default' => 0],
        ];
        $missing = [];
        foreach ($definitions as $name => $definition) {
            if (! $this->db->fieldExists($name, 'plans')) {
                $missing[$name] = $definition;
            }
        }
        if ($missing !== []) {
            $this->forge->addColumn('plans', $missing);
        }

        // Backfill từ cột cũ; giữ nguyên cột cũ để code/service chưa chuyển vẫn chạy.
        $this->db->query('UPDATE plans SET owner_id = owner_user_id WHERE owner_id IS NULL');
        $this->db->query('UPDATE plans SET destination = destination_name WHERE destination IS NULL');

        $addKeys = [];
        if (! $this->indexExists('plans', 'idx_plans_owner_id')) {
            $addKeys[] = 'ADD KEY idx_plans_owner_id (owner_id)';
        }
        if (! $this->indexExists('plans', 'idx_plans_explore_destination')) {
            $addKeys[] = 'ADD KEY idx_plans_explore_destination (visibility, status, destination)';
        }
        if ($addKeys !== []) {
            $this->db->query('ALTER TABLE plans ' . implode(', ', $addKeys));
        }

        if (! $this->constraintExists('plans', 'fk_plans_owner_id', 'FOREIGN KEY')) {
            // ON DELETE RESTRICT: plan là xóa mềm, không cascade xóa khi user bị xóa cứng.
            $this->db->query(
                'ALTER TABLE plans ADD CONSTRAINT fk_plans_owner_id FOREIGN KEY (owner_id)
                 REFERENCES users (id) ON DELETE RESTRICT ON UPDATE CASCADE'
            );
        }
        if (! $this->constraintExists('plans', 'chk_plans_plan_tier', 'CHECK')) {
            $this->db->query(
                'ALTER TABLE plans ADD CONSTRAINT chk_plans_plan_tier
                 CHECK (plan_tier IN (\'standard\', \'premium\'))'
            );
        }
        if (! $this->constraintExists('plans', 'chk_plans_is_official', 'CHECK')) {
            $this->db->query('ALTER TABLE plans ADD CONSTRAINT chk_plans_is_official CHECK (is_official IN (0, 1))');
        }
    }

    private function fixPlanChecks(): void
    {
        if ($this->constraintExists('plans', 'chk_plans_type', 'CHECK')) {
            $this->db->query('ALTER TABLE plans DROP CHECK chk_plans_type');
        }
        if ($this->constraintExists('plans', 'chk_plans_status', 'CHECK')) {
            $this->db->query('ALTER TABLE plans DROP CHECK chk_plans_status');
        }

        $this->db->query(
            'ALTER TABLE plans
             ADD CONSTRAINT chk_plans_type_v2 CHECK (type IN (' . $this->quotedList(self::PLAN_TYPES) . ')),
             ADD CONSTRAINT chk_plans_status_v2 CHECK (status IN (\'active\', \'hidden_by_admin\', \'deleted\'))'
        );
    }

    private function fixPlanMembers(): void
    {
        if (! $this->db->tableExists('plan_members')) {
            return;
        }

        if (! $this->db->fieldExists('created_at', 'plan_members')) {
            $this->forge->addColumn('plan_members', [
                'created_at' => ['type' => 'datetime', 'null' => true],
            ]);
        }
        // Backfill: ưu tiên thời điểm join, rồi thời điểm yêu cầu, cuối cùng NOW().
        $this->db->query(
            'UPDATE plan_members
             SET created_at = COALESCE(joined_at, requested_at, NOW())
             WHERE created_at IS NULL'
        );

        if (! $this->indexExists('plan_members', 'uq_plan_members_user_plan')) {
            // UNIQUE(plan_id,user_id) cũ đã chặn trùng; thêm đúng tên/thứ tự SPEC.
            $this->db->query(
                'ALTER TABLE plan_members ADD UNIQUE KEY uq_plan_members_user_plan (user_id, plan_id)'
            );
        }

        if ($this->constraintExists('plan_members', 'chk_plan_members_status', 'CHECK')) {
            $this->db->query('ALTER TABLE plan_members DROP CHECK chk_plan_members_status');
        }
        if ($this->constraintExists('plan_members', 'chk_plan_members_joined', 'CHECK')) {
            $this->db->query('ALTER TABLE plan_members DROP CHECK chk_plan_members_joined');
        }

        $this->db->query(
            'ALTER TABLE plan_members
             ADD CONSTRAINT chk_plan_members_status_v2 CHECK (status IN (
                 \'active\', \'inactive\', \'pending\', \'left\', \'removed\', \'rejected\', \'cancelled\'
             )),
             ADD CONSTRAINT chk_plan_members_joined_v2 CHECK (
                 (status IN (\'pending\', \'rejected\', \'cancelled\') AND joined_at IS NULL)
                 OR (status IN (\'active\', \'inactive\', \'left\', \'removed\') AND joined_at IS NOT NULL)
             )'
        );
        // inactive được giữ tạm; rejected/cancelled được phép joined_at NULL.
    }

    /** @param list<string> $values */
    private function quotedList(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'" . $v . "'", $values));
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
