<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;
use Throwable;

class AiUsageQuotaService
{
    private const SMART_PLAN_LIFETIME_LIMIT = 5;
    private const PLAN_ASSISTANT_DAILY_LIMIT = 15;
    private const PLAN_ASSISTANT_TOTAL_LIMIT = 40;

    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? \Config\Database::connect();
    }

    public function withSmartPlanQuota(int $userId, callable $generate): mixed
    {
        if (! $this->db->transBegin()) {
            throw new \RuntimeException('Không thể bắt đầu ghi nhận lượt Smart Plan.');
        }

        try {
            $user = $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId])->getRowArray();
            if ($user === null) {
                throw new AiServiceException('Không tìm thấy tài khoản sử dụng Smart Plan.', 404);
            }

            $this->db->query(
                'UPDATE users SET smart_plan_uses = smart_plan_uses + 1
                 WHERE id = ? AND smart_plan_uses < ?',
                [$userId, self::SMART_PLAN_LIFETIME_LIMIT]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new AiServiceException('Bạn đã sử dụng hết 5 lượt Smart Plan của tài khoản.', 429, false);
            }

            $this->recordSmartPlanUsage($userId);
            $result = $generate();
            if (! $this->db->transStatus()) {
                throw new \RuntimeException('Không thể ghi nhận lượt Smart Plan.');
            }
            if (! $this->db->transCommit()) {
                throw new \RuntimeException('Không thể xác nhận lượt Smart Plan.');
            }

            return $result;
        } catch (Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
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
                'Plan này đã dùng hết 15 tin AI trong ngày.',
                429
            );
        }
    }

    private function recordSmartPlanUsage(int $userId): void
    {
        $usageDate = (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Ho_Chi_Minh')))
            ->format('Y-m-d');

        $this->db->query(
            'INSERT INTO ai_usage_daily (user_id, plan_id, usage_date, kind, count, created_at)
             VALUES (?, NULL, ?, \'draft\', 1, NOW())
             ON DUPLICATE KEY UPDATE count = count + 1',
            [$userId, $usageDate]
        );
    }
}
