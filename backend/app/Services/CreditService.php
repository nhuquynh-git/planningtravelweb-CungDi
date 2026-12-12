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
    public const ERROR_NO_CREDITS   = 'NO_CREDITS';
    public const NO_CREDITS_MESSAGE = 'Bạn không đủ lượt Premium. Vui lòng mua thêm lượt.';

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
            $orderInserted = $this->db->table('credit_orders')->insert([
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
            if (! $orderInserted || $orderId < 1) {
                throw new \RuntimeException('Không thể tạo đơn mua lượt Premium', 500);
            }

            $this->db->query(
                'UPDATE users SET premium_credits = premium_credits + ? WHERE id = ?',
                [$credits, $userId]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new \RuntimeException('Không tìm thấy người dùng', 404);
            }
            $balance = $this->balance($userId);

            $ledgerInserted = $this->db->table('credit_ledger')->insert([
                'user_id'       => $userId,
                'order_id'      => $orderId,
                'type'          => 'purchase',
                'delta'         => $credits,
                'balance_after' => $balance,
                'created_at'    => $now,
            ]);
            if (! $ledgerInserted) {
                throw new \RuntimeException('Không thể ghi sổ lượt Premium', 500);
            }

            (new NotificationService())->notifyCreditPurchased(
                $userId, $orderId, $credits, $balance, $amount, $package
            );

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Giao dịch mua lượt thất bại', 500);
            }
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
     * Lịch sử biến động lượt (credit_ledger) kèm số dư hiện tại của người dùng.
     *
     * @return array{balance:int,items:list<array<string,mixed>>,pagination:array{page:int,per_page:int,total:int,pages:int}}
     */
    public function history(int $userId, int $page = 1, int $perPage = 20): array
    {
        $page    = max(1, $page);
        $perPage = min(50, max(1, $perPage));
        $balance = $this->balance($userId);

        $total = (int) $this->db->table('credit_ledger')
            ->where('user_id', $userId)
            ->countAllResults();
        $pages  = $total === 0 ? 1 : (int) ceil($total / $perPage);
        $offset = ($page - 1) * $perPage;

        $rows = $this->db->table('credit_ledger cl')
            ->select(
                'cl.id, cl.type, cl.delta, cl.balance_after, cl.plan_id, cl.order_id, cl.created_at, '
                . 'p.title AS plan_title, co.package, co.amount_paid, co.payment_method, co.transaction_ref'
            )
            ->join('plans p', 'p.id = cl.plan_id', 'left')
            ->join('credit_orders co', 'co.id = cl.order_id', 'left')
            ->where('cl.user_id', $userId)
            ->orderBy('cl.created_at', 'desc')
            ->orderBy('cl.id', 'desc')
            ->limit($perPage, $offset)
            ->get()
            ->getResultArray();

        $items = array_map(static fn (array $row): array => [
            'id'              => (int) $row['id'],
            'type'            => $row['type'],
            'delta'           => (int) $row['delta'],
            'balance_after'   => (int) $row['balance_after'],
            'plan_id'         => $row['plan_id'] !== null ? (int) $row['plan_id'] : null,
            'plan_title'      => $row['plan_title'],
            'order_id'        => $row['order_id'] !== null ? (int) $row['order_id'] : null,
            'package'         => $row['package'],
            'amount_paid'     => $row['amount_paid'] !== null ? (int) $row['amount_paid'] : null,
            'payment_method'  => $row['payment_method'],
            'transaction_ref' => $row['transaction_ref'],
            'created_at'      => $row['created_at'],
        ], $rows);

        return [
            'balance'    => $balance,
            'items'      => $items,
            'pagination' => [
                'page'     => $page,
                'per_page' => $perPage,
                'total'    => $total,
                'pages'    => $pages,
            ],
        ];
    }

    /**
     * Hoàn 1 lượt khi quản trị viên ẩn plan Premium (SPEC §7.3).
     * BẮT BUỘC gọi bên trong transaction của AdminPlanService::hidePlan sau khi
     * đã cập nhật `plans.credit_refunded_at` thành công (mỗi plan tối đa 1 lần).
     */
    public function refundForHiddenPlan(int $userId, int $planId): int
    {
        $this->db->query(
            'UPDATE users SET premium_credits = premium_credits + 1 WHERE id = ?',
            [$userId]
        );
        if ($this->db->affectedRows() < 1) {
            throw new \RuntimeException('Không tìm thấy chủ plan để hoàn lượt', 404);
        }

        $balance = $this->balance($userId);

        if (! $this->db->table('credit_ledger')->insert([
            'user_id'       => $userId,
            'plan_id'       => $planId,
            'type'          => 'refund',
            'delta'         => 1,
            'balance_after' => $balance,
            'created_at'    => date('Y-m-d H:i:s'),
        ])) {
            throw new \RuntimeException('Không thể ghi sổ hoàn lượt', 500);
        }

        return $balance;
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
        if ($this->db->affectedRows() !== 1) {
            throw new \RuntimeException('Không tìm thấy người dùng để hoàn lượt', 404);
        }

        $balance = $this->balance($userId);

        $ledgerInserted = $this->db->table('credit_ledger')->insert([
            'user_id'       => $userId,
            'plan_id'       => $planId,
            'type'          => 'refund',
            'delta'         => 1,
            'balance_after' => $balance,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
        if (! $ledgerInserted) {
            throw new \RuntimeException('Không thể ghi sổ hoàn lượt Premium', 500);
        }

        return $balance;
    }

    /**
     * Trừ 1 lượt có guard `premium_credits >= 1` và ghi sổ cái.
     * Không tự mở transaction: người gọi quản lý transaction bao ngoài.
     */
    private function consume(int $userId, int $planId, string $type): int
    {
        if ($planId < 1) {
            throw new \RuntimeException('Thiếu mã plan khi trừ lượt Premium', 422);
        }
        if (! in_array($type, ['consume_create', 'consume_upgrade'], true)) {
            throw new \RuntimeException('Loại giao dịch trừ lượt không hợp lệ', 422);
        }

        // Bảo vệ không trừ lượt lần 2 cho cùng một plan và cùng loại thao tác.
        $alreadyConsumed = $this->db->table('credit_ledger')
            ->where('plan_id', $planId)
            ->where('type', $type)
            ->countAllResults();
        if ($alreadyConsumed > 0) {
            throw new \RuntimeException('Plan này đã được trừ lượt trước đó', 409);
        }

        $this->db->query(
            'UPDATE users SET premium_credits = premium_credits - 1 WHERE id = ? AND premium_credits >= 1',
            [$userId]
        );
        if ($this->db->affectedRows() < 1) {
            throw new \RuntimeException(self::NO_CREDITS_MESSAGE, 409);
        }

        $balance = $this->balance($userId);
        if ($balance < 0) {
            throw new \RuntimeException('Số dư lượt Premium không hợp lệ', 500);
        }

        $ledgerInserted = $this->db->table('credit_ledger')->insert([
            'user_id'       => $userId,
            'plan_id'       => $planId,
            'type'          => $type,
            'delta'         => -1,
            'balance_after' => $balance,
            'created_at'    => date('Y-m-d H:i:s'),
        ]);
        if (! $ledgerInserted) {
            throw new \RuntimeException('Không thể ghi sổ lượt Premium', 500);
        }

        return $balance;
    }
}
