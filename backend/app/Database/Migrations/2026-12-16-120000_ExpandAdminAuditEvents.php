<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ExpandAdminAuditEvents extends Migration
{
    private const ACTIONS = [
        'create', 'update', 'delete', 'hide', 'restore', 'publish', 'unpublish',
        'suspend', 'reinstate', 'approve', 'reject', 'dismiss', 'resolve',
        'refund', 'confirm', 'grant_role', 'revoke_role', 'moderate', 'cover',
    ];

    private const TARGET_TYPES = [
        'plan', 'expense', 'user', 'location', 'location_submission',
        'location_review', 'report', 'mini_game', 'minigame_post',
        'affiliate_link', 'credit_order',
    ];

    public function up(): void
    {
        if (! $this->db->tableExists('admin_audit_events')) {
            throw new \RuntimeException('Bảng admin_audit_events phải tồn tại trước khi mở rộng nhật ký.');
        }

        foreach (['chk_admin_audit_events_action', 'chk_admin_audit_events_target'] as $constraint) {
            if ($this->constraintExists($constraint)) {
                $this->db->query('ALTER TABLE admin_audit_events DROP CHECK ' . $constraint);
            }
        }

        $this->db->query(
            'ALTER TABLE admin_audit_events
             MODIFY target_type VARCHAR(32) NOT NULL,
             MODIFY target_id BIGINT UNSIGNED NOT NULL'
        );
        $this->db->query(
            'ALTER TABLE admin_audit_events
             ADD CONSTRAINT chk_admin_audit_events_action CHECK (action IN (' . $this->quoted(self::ACTIONS) . ')),
             ADD CONSTRAINT chk_admin_audit_events_target CHECK (target_type IN (' . $this->quoted(self::TARGET_TYPES) . '))'
        );
    }

    public function down(): void
    {
        if (! $this->db->tableExists('admin_audit_events')) {
            return;
        }

        $actions = $this->quoted(['create', 'update', 'delete']);
        $targets = $this->quoted(['plan', 'expense']);
        $expanded = $this->db->query(
            'SELECT COUNT(*) AS count FROM admin_audit_events
             WHERE action NOT IN (' . $actions . ') OR target_type NOT IN (' . $targets . ')'
        )->getRowArray();

        if ((int) ($expanded['count'] ?? 0) > 0) {
            // Giữ schema rộng nếu đã có bản ghi mới để không làm mất nhật ký.
            return;
        }

        foreach (['chk_admin_audit_events_action', 'chk_admin_audit_events_target'] as $constraint) {
            if ($this->constraintExists($constraint)) {
                $this->db->query('ALTER TABLE admin_audit_events DROP CHECK ' . $constraint);
            }
        }
        $this->db->query(
            'ALTER TABLE admin_audit_events
             MODIFY target_type VARCHAR(16) NOT NULL,
             MODIFY target_id INT UNSIGNED NOT NULL,
             ADD CONSTRAINT chk_admin_audit_events_action CHECK (action IN (\'create\', \'update\', \'delete\')),
             ADD CONSTRAINT chk_admin_audit_events_target CHECK (target_type IN (\'plan\', \'expense\'))'
        );
    }

    private function constraintExists(string $name): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = \'admin_audit_events\'
               AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = \'CHECK\'',
            [$name]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }

    /** @param list<string> $values */
    private function quoted(array $values): string
    {
        return implode(', ', array_map(
            static fn (string $value): string => "'" . str_replace("'", "''", $value) . "'",
            $values
        ));
    }
}
