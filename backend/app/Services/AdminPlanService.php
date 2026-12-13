<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Nghiệp vụ kiểm duyệt plan của quản trị viên (SPEC §7.3).
 * Mọi thay đổi số dư lượt khi ẩn plan Premium phải đi qua CreditService.
 */
class AdminPlanService
{
    private $db;
    private CreditService $credits;

    public function __construct(?CreditService $credits = null)
    {
        $this->db      = \Config\Database::connect();
        $this->credits = $credits ?? new CreditService();
    }

    /**
     * Ẩn plan vi phạm (`status = hidden_by_admin`).
     * Nếu là plan Premium và chưa từng hoàn lượt (`credit_refunded_at IS NULL`),
     * hoàn đúng 1 lượt cho chủ plan và gửi thông báo `credit_refunded` trong cùng transaction.
     *
     * @return array{plan_id:int,status:string,refunded:bool,balance:?int}
     */
    public function hidePlan(int $planId, int $adminId, string $reason = ''): array
    {
        $now      = date('Y-m-d H:i:s');
        $refunded = false;
        $balance  = null;

        $this->db->transBegin();
        try {
            $plan = $this->db->query(
                'SELECT id, owner_user_id, owner_id, title, plan_tier, status, credit_refunded_at '
                . 'FROM plans WHERE id = ? FOR UPDATE',
                [$planId]
            )->getRowArray();

            if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
                throw new \RuntimeException('Không tìm thấy plan', 404);
            }
            if (($plan['status'] ?? '') === 'hidden_by_admin') {
                throw new \RuntimeException('Plan này đã bị ẩn trước đó', 409);
            }

            if (! $this->db->table('plans')->where('id', $planId)->update([
                'status'     => 'hidden_by_admin',
                'updated_at' => $now,
            ])) {
                throw new \RuntimeException('Không thể ẩn plan', 500);
            }

            if (($plan['plan_tier'] ?? 'standard') === 'premium') {
                $this->db->query(
                    'UPDATE plans SET credit_refunded_at = ? WHERE id = ? AND credit_refunded_at IS NULL',
                    [$now, $planId]
                );
                if ($this->db->affectedRows() === 1) {
                    $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
                    if ($ownerId < 1) {
                        throw new \RuntimeException('Không xác định được chủ plan để hoàn lượt', 500);
                    }

                    $balance = $this->credits->refundForHiddenPlan($ownerId, $planId);
                    $this->notifyCreditRefunded($ownerId, $adminId, $planId, (string) ($plan['title'] ?? ''), $reason, $now);
                    $refunded = true;
                }
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'plan_id'  => $planId,
            'status'   => 'hidden_by_admin',
            'refunded' => $refunded,
            'balance'  => $balance,
        ];
    }

    /**
     * Khôi phục plan đã bị ẩn (`hidden_by_admin` -> `active`).
     * Giữ nguyên `credit_refunded_at` để nếu ẩn lại sau này không hoàn lượt lần hai.
     *
     * @return array{plan_id:int,status:string}
     */
    public function restorePlan(int $planId): array
    {
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $plan = $this->db->query(
                'SELECT id, status FROM plans WHERE id = ? FOR UPDATE',
                [$planId]
            )->getRowArray();

            if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
                throw new \RuntimeException('Không tìm thấy plan', 404);
            }
            if (($plan['status'] ?? '') !== 'hidden_by_admin') {
                throw new \RuntimeException('Plan này hiện không ở trạng thái bị ẩn', 409);
            }

            if (! $this->db->table('plans')->where('id', $planId)->update([
                'status'     => 'active',
                'updated_at' => $now,
            ])) {
                throw new \RuntimeException('Không thể khôi phục plan', 500);
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'plan_id' => $planId,
            'status'  => 'active',
        ];
    }

    private function notifyCreditRefunded(
        int $ownerId,
        int $adminId,
        int $planId,
        string $planTitle,
        string $reason,
        string $now
    ): void {
        $payload = ['plan_title' => $planTitle];
        if ($reason !== '') {
            $payload['reason'] = $reason;
        }

        $this->db->table('notifications')->insert([
            'recipient_id' => $ownerId,
            'actor_id'     => $adminId,
            'type'         => 'credit_refunded',
            'plan_id'      => $planId,
            'data'         => json_encode($payload, JSON_UNESCAPED_UNICODE),
            'group_key'    => 'credit_refunded:' . $planId,
            'count'        => 1,
            'is_read'      => 0,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);
    }
}
