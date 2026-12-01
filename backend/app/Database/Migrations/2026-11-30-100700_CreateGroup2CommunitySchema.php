<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 2 - affiliate_links, mini_games, mini_game_tags, notifications.
 *
 * - affiliate_links: CHECK "đúng một đối tượng" dùng cột sinh VIRTUAL vì MySQL cấm
 *   CHECK trực tiếp trên cột FK (đã xác nhận ở P2).
 * - mini_games.rules: thêm cột compatibility, giữ mini_game_rule_steps (nguồn chuẩn hiện tại).
 * - notifications.type: ENUM 14 giá trị SPEC + premium_expiring (giữ tạm, chờ map AUDIT §8).
 */
class CreateGroup2CommunitySchema extends Migration
{
    public function up(): void
    {
        $this->fixAffiliateLinks();
        $this->addMiniGameRules();
        $this->addMiniGameTagCreatedAt();
        $this->fixNotificationTypes();
    }

    public function down(): void
    {
        if ($this->db->tableExists('affiliate_links')) {
            if ($this->constraintExists('affiliate_links', 'chk_affiliate_links_single_target', 'CHECK')) {
                $this->db->query('ALTER TABLE affiliate_links DROP CHECK chk_affiliate_links_single_target');
            }
            foreach (['target_count', 'active_flag'] as $column) {
                if ($this->db->fieldExists($column, 'affiliate_links')) {
                    $this->db->query('ALTER TABLE affiliate_links DROP COLUMN ' . $column);
                }
            }
        }
        if ($this->db->tableExists('mini_game_tags') && $this->db->fieldExists('created_at', 'mini_game_tags')) {
            $this->db->query('ALTER TABLE mini_game_tags DROP COLUMN created_at');
        }
        if ($this->db->tableExists('mini_games') && $this->db->fieldExists('rules', 'mini_games')) {
            $this->db->query('ALTER TABLE mini_games DROP COLUMN rules');
        }
        if ($this->db->tableExists('notifications')) {
            $this->db->query(
                "ALTER TABLE notifications MODIFY type VARCHAR(32) NOT NULL"
            );
            if (! $this->constraintExists('notifications', 'chk_notifications_type', 'CHECK')) {
                $this->db->query(
                    "ALTER TABLE notifications ADD CONSTRAINT chk_notifications_type CHECK (type IN (
                        'plan_like','plan_comment','comment_reply','join_request','join_accepted',
                        'join_rejected','member_removed','member_left','cost_updated',
                        'saved_plan_unavailable','premium_expiring'
                    ))"
                );
            }
        }
    }

    private function fixAffiliateLinks(): void
    {
        if (! $this->db->tableExists('affiliate_links')) {
            return;
        }

        // Dữ liệu cũ có thể có 0 hoặc 2 target; dừng rõ ràng thay để CHECK báo lỗi mơ hồ.
        $bad = $this->db->query(
            'SELECT COUNT(*) AS bad FROM affiliate_links
             WHERE (location_id IS NOT NULL) + (mini_game_id IS NOT NULL) <> 1'
        )->getRowArray();
        if ((int) ($bad['bad'] ?? 0) > 0) {
            throw new \RuntimeException('Có ' . $bad['bad'] . ' dòng affiliate_links không đúng một đối tượng; cần xử lý tay.');
        }

        $adds = [];
        if (! $this->db->fieldExists('target_count', 'affiliate_links')) {
            $adds[] = 'ADD COLUMN target_count TINYINT UNSIGNED GENERATED ALWAYS AS (
                (location_id IS NOT NULL) + (mini_game_id IS NOT NULL)
            ) VIRTUAL';
        }
        if ($adds !== []) {
            $this->db->query('ALTER TABLE affiliate_links ' . implode(', ', $adds));
        }
        if (! $this->constraintExists('affiliate_links', 'chk_affiliate_links_single_target', 'CHECK')) {
            $this->db->query(
                'ALTER TABLE affiliate_links ADD CONSTRAINT chk_affiliate_links_single_target CHECK (target_count = 1)'
            );
        }
    }

    private function addMiniGameRules(): void
    {
        if (! $this->db->tableExists('mini_games')) {
            return;
        }
        if (! $this->db->fieldExists('rules', 'mini_games')) {
            $this->forge->addColumn('mini_games', [
                'rules' => ['type' => 'text', 'null' => true],
            ]);
        }
        if ($this->db->tableExists('mini_game_rule_steps')) {
            $this->db->query(
                'UPDATE mini_games mg
                 SET mg.rules = (
                     SELECT GROUP_CONCAT(CONCAT(s.title, \'\\n\', s.content)
                                         ORDER BY s.order_index SEPARATOR \'\\n\')
                     FROM mini_game_rule_steps s
                     WHERE s.mini_game_id = mg.id
                 )
                 WHERE mg.rules IS NULL
                   AND EXISTS (SELECT 1 FROM mini_game_rule_steps s WHERE s.mini_game_id = mg.id)'
            );
        }
        // Giữ mini_game_rule_steps làm nguồn chuẩn; rules chỉ để tương thích SPEC.
    }

    private function addMiniGameTagCreatedAt(): void
    {
        if (! $this->db->tableExists('mini_game_tags') || $this->db->fieldExists('created_at', 'mini_game_tags')) {
            return;
        }
        $this->forge->addColumn('mini_game_tags', [
            'created_at' => ['type' => 'datetime', 'null' => true],
        ]);
        $this->db->query(
            'UPDATE mini_game_tags t
             INNER JOIN mini_games g ON g.id = t.mini_game_id
             SET t.created_at = g.created_at
             WHERE t.created_at IS NULL'
        );
    }

    private function fixNotificationTypes(): void
    {
        if (! $this->db->tableExists('notifications')) {
            return;
        }

        $allowed = [
            'plan_like', 'plan_comment', 'comment_reply', 'join_request', 'join_accepted',
            'join_rejected', 'member_removed', 'member_left', 'cost_updated',
            'saved_plan_unavailable', 'plan_upgraded', 'plan_deleted', 'credit_refunded',
            'plan_updated', 'premium_expiring', // legacy, giữ tạm
        ];
        $quoted = implode(', ', array_map(static fn (string $v): string => "'" . $v . "'", $allowed));
        $in = implode(', ', array_map(static fn (string $v): string => "'" . $v . "'", $allowed));

        $bad = $this->db->query(
            'SELECT GROUP_CONCAT(DISTINCT type) AS vals FROM notifications WHERE type NOT IN (' . $in . ')'
        )->getRowArray();
        if (! empty($bad['vals'])) {
            throw new \RuntimeException('notifications.type có giá trị ngoài danh sách cho phép: ' . $bad['vals']);
        }

        if ($this->constraintExists('notifications', 'chk_notifications_type', 'CHECK')) {
            $this->db->query('ALTER TABLE notifications DROP CHECK chk_notifications_type');
        }
        $this->db->query('ALTER TABLE notifications MODIFY type ENUM(' . $quoted . ') NOT NULL');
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
