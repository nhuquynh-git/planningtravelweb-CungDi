<?php

declare(strict_types=1);

namespace App\Services;

use Config\CreditPackages;

/**
 * Nghiệp vụ lượt Premium (SPEC §7, §9).
 *
 * Hiện tại cổng thanh toán chưa nối: mua lượt là mock thành công ngay
 * (tạo đơn success + cộng lượt + ghi sổ trong một transaction).
 * Khi nối cổng thật chỉ cần thay phần xác nhận thanh toán, giữ nguyên
 * phần cộng lượt/ghi sổ ở đây để không phá tính idempotent của webhook.
 */
class CreditService
{
    private $db;
    private CreditPackages $config;

    public function __construct()
    {
        $this->db     = \Config\Database::connect();
        $this->config = config('CreditPackages');
    }

    /** Danh sách gói lượt kèm giá mỗi lượt (đọc từ config, không hard-code). */
    public function packages(): array
    {
        $packages = [];
        foreach ($this->config->packages as $item) {
            $item['price_per_credit'] = intdiv((int) $item['price_vnd'], (int) $item['credits']);
            $packages[] = $item;
        }

        return $packages;
    }

    /** Số lượt còn lại của người dùng. */
    public function balance(int $userId): int
    {
        $row = $this->db->table('users')->select('premium_credits')
            ->where('id', $userId)->get()->getRowArray();

        if ($row === null) {
            throw new \RuntimeException('Không tìm thấy người dùng', 404);
        }

        return (int) $row['premium_credits'];
    }

    /**
     * Mua lượt (mock thanh toán thành công ngay).
     *
     * @return array{order_id:int,credits:int,balance:int,package:string,amount_paid:int,payment_method:string}
     */
    public function purchase(int $userId, string $package, string $paymentMethod): array
    {
        $selected = $this->config->find($package);
        if ($selected === null) {
            throw new \RuntimeException('Gói lượt không hợp lệ', 422);
        }
        if (! in_array($paymentMethod, ['momo', 'bank', 'zalopay'], true)) {
            throw new \RuntimeException('Phương thức thanh toán không hợp lệ', 422);
        }

        $credits = (int) $selected['credits'];
        $amount  = (int) $selected['price_vnd'];
        $now     = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $this->db->table('credit_orders')->insert([
                'user_id'         => $userId,
                'package'         => $package,
                'credits'         => $credits,
                'amount_paid'     => $amount,
                'payment_method'  => $paymentMethod,
                'transaction_ref' => 'MOCK-' . $userId . '-' . strtoupper(bin2hex(random_bytes(8))),
                'status'          => 'success',
                'paid_at'         => $now,
                'gateway_payload' => json_encode(['mock' => true, 'method' => $paymentMethod]),
                'created_at'      => $now,
            ]);
            $orderId = (int) $this->db->insertID();

            $this->db->query(
                'UPDATE users SET premium_credits = premium_credits + ? WHERE id = ?',
                [$credits, $userId]
            );
            $balance = $this->balance($userId);

            $this->db->table('credit_ledger')->insert([
                'user_id'       => $userId,
                'order_id'      => $orderId,
                'type'          => 'purchase',
                'delta'         => $credits,
                'balance_after' => $balance,
                'created_at'    => $now,
            ]);

            (new NotificationService())->notifyCreditPurchased(
                $userId, $orderId, $credits, $balance, $amount, $package
            );

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return [
            'order_id'       => $orderId,
            'package'        => $package,
            'credits'        => $credits,
            'amount_paid'    => $amount,
            'payment_method' => $paymentMethod,
            'balance'        => $balance,
        ];
    }

    /**
     * Trừ 1 lượt khi tạo plan Premium.
     * BẮT BUỘC gọi bên trong transaction của người gọi (PlanService::create)
     * để tạo plan + trừ lượt + ghi sổ cùng thành công hoặc cùng rollback.
     */
    public function consumeForCreate(int $userId, int $planId): int
    {
        return $this->consume($userId, $planId, 'consume_create');
    }

    /**
     * Trừ 1 lượt khi nâng cấp plan Standard lên Premium.
     * Cũng phải chạy trong transaction của PlanService::upgradeToPremium.
     */
    public function consumeForUpgrade(int $userId, int $planId): int
    {
        return $this->consume($userId, $planId, 'consume_upgrade');
    }

    /**
     * Hoàn 1 lượt khi admin ẩn plan Premium (SPEC §7.3).
     * BẮT BUỘC gọi bên trong transaction của người gọi (PlanService::adminHide).
     */
    public function refundForHiddenPlan(int $userId, int $planId): int
    {
        $this->db->query(
            'UPDATE users SET premium_credits = premium_credits + 1 WHERE id = ?',
            [$userId]
        );

        $balance = $this->balance($userId);

        $this->db->table('credit_ledger')->insert([
            'user_id'       => $userId,
            'plan_id'       => $planId,
            'type'          => 'refund',
            'delta'         => 1,
            'balance_after' => $balance,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return $balance;
    }

    /**
     * Trừ 1 lượt có guard `premium_credits >= 1` và ghi sổ cái.
     * Không tự mở transaction: người gọi quản lý transaction bao ngoài.
     */
    private function consume(int $userId, int $planId, string $type): int
    {
        $this->db->query(
            'UPDATE users SET premium_credits = premium_credits - 1 WHERE id = ? AND premium_credits >= 1',
            [$userId]
        );
        if ($this->db->affectedRows() < 1) {
            throw new \RuntimeException('Bạn không đủ lượt Premium. Vui lòng mua thêm lượt.', 409);
        }

        $balance = $this->balance($userId);

        $this->db->table('credit_ledger')->insert([
            'user_id'       => $userId,
            'plan_id'       => $planId,
            'type'          => $type,
            'delta'         => -1,
            'balance_after' => $balance,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);

        return $balance;
    }
}
