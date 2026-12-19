<?php

declare(strict_types=1);

namespace App\Services;

class AdminAuditService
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

    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    public function record(int $actorId, string $action, string $targetType, int $targetId, array $metadata = []): void
    {
        if (! in_array($action, self::ACTIONS, true) || ! in_array($targetType, self::TARGET_TYPES, true) || $targetId < 1) {
            throw new \InvalidArgumentException('Dữ liệu nhật ký quản trị không hợp lệ');
        }

        $encoded = $metadata === []
            ? null
            : json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        $this->db->table('admin_audit_events')->insert([
            'actor_admin_user_id' => $actorId,
            'action'              => $action,
            'target_type'         => $targetType,
            'target_id'           => $targetId,
            'occurred_at'         => date('Y-m-d H:i:s'),
            'metadata'            => $encoded,
        ]);
    }
}
