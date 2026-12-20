<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

class AiUsageQuotaService
{
    private const SMART_PLAN_DAILY_LIMIT = 5;
    private const PLAN_ASSISTANT_DAILY_LIMIT = 15;
    private const PLAN_ASSISTANT_TOTAL_LIMIT = 40;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? \Config\Database::connect();
    }

    public function consumeSmartPlan(int $userId, bool $isAdmin): void
    {
        if ($isAdmin) {
            return;
        }

        $this->consumeDaily($userId, null, 'draft', self::SMART_PLAN_DAILY_LIMIT);
    }

    public function consumePlanAssistant(int $userId, int $planId): void
    {
        $this->consumeDaily($userId, $planId, 'assistant', self::PLAN_ASSISTANT_DAILY_LIMIT);

        $this->db->query(
            'UPDATE plans SET ai_messages_used = ai_messages_used + 1
             WHERE id = ? AND ai_messages_used < ?',
            [$planId, self::PLAN_ASSISTANT_TOTAL_LIMIT]
        );
        if ($this->db->affectedRows() < 1) {
            throw new AiServiceException(
                'Plan này đã dùng hết 40 tin nhắn AI.',
                429
            );
        }
    }

    private function consumeDaily(int $userId, ?int $planId, string $kind, int $limit): void
    {
        $usageDate = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Ho_Chi_Minh')))
            ->format('Y-m-d');

        $this->db->query(
            'INSERT INTO ai_usage_daily (user_id, plan_id, usage_date, kind, count, created_at)
             VALUES (?, ?, ?, ?, 1, NOW())
             ON DUPLICATE KEY UPDATE count = IF(count < ?, count + 1, count)',
            [$userId, $planId, $usageDate, $kind, $limit]
        );

        if ($this->db->affectedRows() < 1) {
            throw new AiServiceException(
                $kind === 'draft'
                    ? 'Bạn đã dùng hết 5 lần Smart Plan trong ngày.'
                    : 'Plan này đã dùng hết 15 tin AI trong ngày.',
                429
            );
        }
    }
}
