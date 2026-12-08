<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Bổ sung 2 loại thông báo phục vụ màn hình "Thông báo":
 * - plan_hidden      : admin ẩn plan Standard (Premium dùng credit_refunded).
 * - credit_purchased : mua lượt Premium thành công.
 */
class AddNotificationActionTypes extends Migration
{
    private const TYPES = [
        'plan_like', 'plan_comment', 'comment_reply', 'join_request', 'join_accepted',
        'join_rejected', 'member_removed', 'member_left', 'cost_updated',
        'saved_plan_unavailable', 'plan_upgraded', 'plan_deleted', 'credit_refunded',
        'plan_updated', 'premium_expiring', // legacy, giữ tạm
        'plan_hidden', 'credit_purchased',
    ];

    public function up(): void
    {
        if (! $this->db->tableExists('notifications')) {
            return;
        }

        $quoted = implode(', ', array_map(static fn (string $v): string => "'" . $v . "'", self::TYPES));
        $this->db->query('ALTER TABLE notifications MODIFY type ENUM(' . $quoted . ') NOT NULL');
    }

    public function down(): void
    {
        if (! $this->db->tableExists('notifications')) {
            return;
        }

        $used = $this->db->query(
            "SELECT COUNT(*) AS total FROM notifications WHERE type IN ('plan_hidden', 'credit_purchased')"
        )->getRowArray();
        if ((int) ($used['total'] ?? 0) > 0) {
            throw new \RuntimeException('Không thể gỡ loại thông báo mới khi còn dữ liệu đang dùng');
        }

        $old = array_values(array_diff(self::TYPES, ['plan_hidden', 'credit_purchased']));
        $quoted = implode(', ', array_map(static fn (string $v): string => "'" . $v . "'", $old));
        $this->db->query('ALTER TABLE notifications MODIFY type ENUM(' . $quoted . ') NOT NULL');
    }
}
