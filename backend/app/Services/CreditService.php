<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\Payment\BankQrGateway;
use App\Libraries\Payment\PaymentGatewayInterface;
use Config\CreditPackages;
use Config\Payment;

/**
 * Nghiệp vụ lượt Premium (SPEC §7, §9) + thanh toán chuyển khoản thật
 * (quy-trinh-thanh-toan.md).
 *
 * Nguyên tắc:
 * - Bấm mua KHÔNG cộng lượt. Đơn ở `pending` và chỉ cộng khi có xác nhận
 *   từ nguồn đáng tin cậy: webhook biến động số dư có chữ ký HMAC, hoặc admin
 *   đối soát sao kê và xác nhận thủ công.
 * - Mọi thay đổi `users.premium_credits` đi qua service này và ghi `credit_ledger`
 *   kèm `balance_after`.
 * - Xác nhận idempotent: `UPDATE ... WHERE status='pending'`, chỉ affected=1 mới cộng.
 * - Mọi sự kiện được ghi `credit_payment_logs` để đối soát/khiếu nại.
 */
class CreditService
{
    public const ERROR_NO_CREDITS   = 'NO_CREDITS';
    public const NO_CREDITS_MESSAGE = 'Bạn không đủ lượt Premium. Vui lòng mua thêm lượt.';

    public const STATUS_PENDING  = 'pending';
    public const STATUS_SUCCESS  = 'success';
    public const STATUS_FAILED   = 'failed';
    public const STATUS_REFUNDED = 'refunded';

    private $db;
    private CreditPackages $packages;
    private Payment $paymentConfig;
    private PaymentGatewayInterface $gateway;

    public function __construct(?Payment $paymentConfig = null, ?PaymentGatewayInterface $gateway = null)
    {
        $this->db            = \Config\Database::connect();
        $this->packages      = config('CreditPackages');
        $this->paymentConfig = $paymentConfig ?? config('Payment');
        $this->gateway       = $gateway ?? new BankQrGateway($this->paymentConfig);
    }

    /** Danh sách gói lượt kèm giá mỗi lượt (đọc từ config, không hard-code). */
    public function packages(): array
    {
        $packages = [];
        foreach ($this->packages->packages as $item) {
            $item['price_per_credit'] = intdiv((int) $item['price_vnd'], (int) $item['credits']);
            $packages[] = $item;
        }

        return $packages;
    }

    /** @return list<string> Phương thức thanh toán đang mở. */
    public function enabledPaymentMethods(): array
    {
        return array_values(array_filter(
            $this->paymentConfig->enabledMethods(),
            fn (string $method): bool => $method === $this->gateway->method() && $this->gateway->isEnabled()
        ));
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
     * Đổi 10 sao thành tựu lấy 1 lượt Premium.
     * Cập nhật sao và lượt đều trong một transaction, idempotent theo event key riêng.
     *
     * @return array{stars:int,credits:int,balance:int}
     */
    public function redeemAchievementStars(int $userId): array
    {
        if (! $this->db->tableExists('user_achievement_accounts')
            || ! $this->db->tableExists('achievement_events')) {
            throw new \RuntimeException('Chức năng thành tựu chưa được kích hoạt. Vui lòng chạy migration App.', 409);
        }
        $this->db->transBegin();
        try {
            $account = $this->db->query(
                'SELECT stars FROM user_achievement_accounts WHERE user_id = ? FOR UPDATE',
                [$userId]
            )->getRowArray();
            $stars = (int) ($account['stars'] ?? 0);
            if ($stars < 10) {
                throw new \RuntimeException('Bạn cần tối thiểu 10 sao để đổi 1 lượt Premium', 409);
            }

            $updated = $this->db->query(
                'UPDATE user_achievement_accounts
                 SET stars = stars - 10, updated_at = ?
                 WHERE user_id = ? AND stars >= 10',
                [date('Y-m-d H:i:s'), $userId]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new \RuntimeException('Số sao đã thay đổi, vui lòng tải lại', 409);
            }

            $this->db->query(
                'UPDATE users SET premium_credits = premium_credits + 1 WHERE id = ?',
                [$userId]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new \RuntimeException('Không tìm thấy người dùng', 404);
            }

            $balance = $this->balance($userId);
            $ledgerInserted = $this->db->table('credit_ledger')->insert([
                'user_id'       => $userId,
                'order_id'      => null,
                'type'          => 'adjust',
                'delta'         => 1,
                'balance_after' => $balance,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
            if (! $ledgerInserted) {
                throw new \RuntimeException('Không thể ghi sổ lượt Premium', 500);
            }

            $referenceKey = 'star_redemption:' . bin2hex(random_bytes(16));
            $this->db->table('achievement_events')->insert([
                'user_id'       => $userId,
                'event_type'    => 'star_redemption',
                'reference_key' => $referenceKey,
                'stars_delta'   => -10,
                'metadata'      => json_encode(['premium_credit_delta' => 1], JSON_UNESCAPED_UNICODE),
                'created_at'    => date('Y-m-d H:i:s'),
            ]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $remaining = (int) $this->db->table('user_achievement_accounts')
            ->select('stars')->where('user_id', $userId)->get()->getRowArray()['stars'];
        return ['stars' => $remaining, 'credits' => 1, 'balance' => $balance];
    }

    /**
     * Tạo đơn mua lượt (chưa cộng lượt). Nếu người dùng đang có đơn chờ thanh toán
     * còn hiệu lực thì trả lại đơn đó để tránh chuyển tiền hai lần cho hai đơn.
     *
     * @return array<string,mixed>
     */
    public function createOrder(int $userId, string $package, string $method, bool $enforceEnabledMethods = true): array
    {
        $selected = $this->packages->find($package);
        if ($selected === null) {
            throw new \RuntimeException('Gói lượt không hợp lệ', 422);
        }
        if (! in_array($method, ['bank', 'momo', 'zalopay'], true)) {
            throw new \RuntimeException('Phương thức thanh toán không hợp lệ', 422);
        }
        if ($enforceEnabledMethods
            && (! $this->paymentConfig->isEnabled($method) || $method !== $this->gateway->method())) {
            throw new \RuntimeException('Phương thức thanh toán này chưa được mở. Vui lòng chọn chuyển khoản ngân hàng.', 422);
        }

        $this->expireStaleOrders($userId);

        $pending = $this->db->table('credit_orders')
            ->where('user_id', $userId)
            ->where('status', self::STATUS_PENDING)
            ->orderBy('id', 'DESC')
            ->get(1)->getRowArray();
        if ($pending !== null) {
            return $this->payload($pending, true) + ['reused' => true];
        }

        $credits = (int) $selected['credits'];
        $amount  = (int) $selected['price_vnd'];
        $now     = date('Y-m-d H:i:s');
        $expires = date('Y-m-d H:i:s', time() + $this->paymentConfig->ttlSeconds());
        $ref     = $this->newTransactionRef();

        $this->db->transBegin();
        try {
            $orderInserted = $this->db->table('credit_orders')->insert([
                'user_id'         => $userId,
                'package'         => $package,
                'credits'         => $credits,
                'amount_paid'     => $amount,
                'payment_method'  => $method,
                'transaction_ref' => $ref,
                'status'          => self::STATUS_PENDING,
                'gateway_payload' => json_encode([
                    'method' => $method,
                    'bank'   => $this->paymentConfig->bankCode,
                    'ttl'    => $this->paymentConfig->ttlSeconds(),
                ], JSON_UNESCAPED_UNICODE),
                'expires_at'      => $expires,
                'created_at'      => $now,
                'updated_at'      => $now,
            ]);
            $orderId = (int) $this->db->insertID();
            if (! $orderInserted || $orderId < 1) {
                throw new \RuntimeException('Không thể tạo đơn mua lượt Premium', 500);
            }

            $this->logPayment(
                $orderId,
                'order_created',
                'pending',
                null,
                $ref,
                $amount,
                'Tạo đơn chờ chuyển khoản'
            );

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return $this->payload($this->findOrder($orderId), true) + ['reused' => false];
    }

    /**
     * Nạp lượt trực tiếp cho seeder/test nội bộ: tạo đơn rồi xác nhận ngay.
     *
     * KHÔNG dùng cho API thanh toán — khách chỉ được cộng lượt sau webhook ngân
     * hàng hoặc admin đối soát sao kê. Luồng này vẫn đi qua đơn hàng + ledger
     * như xác nhận thủ công để giữ nguyên bất biến số dư.
     *
     * @internal dùng cho DatabaseSeeder và PHPUnit
     *
     * @return array<string,mixed>
     */
    public function purchase(int $userId, string $package, string $method): array
    {
        $order  = $this->createOrder($userId, $package, $method, false);
        $result = $this->adminConfirm(
            (int) $order['order_id'],
            $userId,
            (int) $order['amount'],
            'Nạp lượt nội bộ (seeder/test)'
        );

        return $result + [
            'order_id'    => (int) $order['order_id'],
            'credits'     => (int) $order['credits'],
            'amount_paid' => (int) $order['amount'],
        ];
    }

    /**
     * Trạng thái một đơn (dùng cho polling sau khi khách chuyển khoản).
     *
     * @return array<string,mixed>
     */
    public function getOrder(int $orderId, int $userId, bool $isAdmin = false): array
    {
        $order = $this->findOrder($orderId);
        if (! $isAdmin && (int) $order['user_id'] !== $userId) {
            throw new \RuntimeException('Bạn không có quyền xem đơn này', 403);
        }

        $order = $this->expireIfNeeded($order);

        return $this->payload($order, true);
    }

    /** Đơn đang chờ thanh toán mới nhất để khôi phục mã QR sau khi reload/out web. */
    public function activeOrder(int $userId): ?array
    {
        $this->expireStaleOrders($userId);
        $order = $this->db->table('credit_orders')
            ->where('user_id', $userId)
            ->where('status', self::STATUS_PENDING)
            ->orderBy('id', 'DESC')
            ->get(1)->getRowArray();

        return $order === null ? null : $this->payload($order, true);
    }

    /** Lịch sử đơn mua của khách, kèm trạng thái hiển thị chờ duyệt/hủy/thanh toán. */
    public function orderHistory(int $userId, int $page = 1, int $perPage = 20): array
    {
        $this->expireStaleOrders($userId);
        $page = max(1, $page);
        $perPage = min(50, max(1, $perPage));
        $total = (int) $this->db->table('credit_orders')->where('user_id', $userId)->countAllResults();
        $rows = $this->db->table('credit_orders')
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();

        return [
            'orders' => array_map(fn (array $row): array => $this->payload($row, true), $rows),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => $total === 0 ? 0 : (int) ceil($total / $perPage),
            ],
        ];
    }

    /**
     * Hủy đơn đang chờ. Đơn đã thanh toán không được hủy (tránh lệch sổ).
     *
     * @return array<string,mixed>
     */
    public function cancelOrder(int $orderId, int $userId): array
    {
        $order = $this->expireIfNeeded($this->findOrder($orderId));
        if ((int) $order['user_id'] !== $userId) {
            throw new \RuntimeException('Bạn không có quyền hủy đơn này', 403);
        }
        if ($order['status'] === self::STATUS_SUCCESS) {
            throw new \RuntimeException('Đơn đã thanh toán, không thể hủy. Vui lòng liên hệ hỗ trợ nếu cần hoàn tiền.', 409);
        }
        if ($order['status'] === self::STATUS_REFUNDED) {
            throw new \RuntimeException('Đơn đã được hoàn tiền.', 409);
        }
        if ($order['status'] === self::STATUS_FAILED) {
            return $this->payload($order, true);
        }

        $this->db->table('credit_orders')
            ->where('id', $orderId)->where('status', self::STATUS_PENDING)
            ->update(['status' => self::STATUS_FAILED, 'updated_at' => date('Y-m-d H:i:s')]);

        if ($this->db->affectedRows() > 0) {
            $this->logPayment($orderId, 'order_cancelled', 'failed', null, (string) $order['transaction_ref'], (int) $order['amount_paid'], 'Khách hủy đơn');
        }

        return $this->payload($this->findOrder($orderId), true);
    }

    /**
     * Khách bấm "Tôi đã thanh toán": xác nhận đơn và cộng lượt ngay.
     * Đơn đã hết hạn/đã trả thì trả 409; bấm lại đơn đã success cũng trả 409.
     *
     * @return array<string,mixed>
     */
    public function reportTransferClaim(int $orderId, int $userId): array
    {
        $order = $this->findOrder($orderId);
        if ((int) $order['user_id'] !== $userId) {
            throw new \RuntimeException('Bạn không có quyền thao tác trên đơn này', 403);
        }

        $order = $this->expireIfNeeded($order);

        if ($order['status'] === self::STATUS_SUCCESS) {
            throw new \RuntimeException('Đơn đã được xác nhận thanh toán, lượt đã được cộng.', 409);
        }
        if ($order['status'] !== self::STATUS_PENDING) {
            throw new \RuntimeException(
                'Đơn đã hết hạn thanh toán. Nếu bạn đã chuyển tiền, đội ngũ sẽ đối soát sao kê và phản hồi trong 24 giờ.',
                409
            );
        }

        $count = (int) ($order['customer_reported_count'] ?? 0) + 1;
        $this->db->table('credit_orders')
            ->where('id', $orderId)
            ->where('status', self::STATUS_PENDING)
            ->update([
                'customer_reported_at'    => date('Y-m-d H:i:s'),
                'customer_reported_count' => $count,
                'updated_at'              => date('Y-m-d H:i:s'),
            ]);

        if ($this->db->affectedRows() > 0) {
            $this->logPayment(
                $orderId,
                'customer_claimed',
                'pending',
                null,
                (string) $order['transaction_ref'],
                (int) $order['amount_paid'],
                'Khách báo đã chuyển khoản, chờ đối soát',
                ['claim_count' => $count]
            );
        }

        return $this->adminConfirm(
            $orderId,
            $userId,
            (int) $order['amount_paid'],
            'Khách xác nhận đã thanh toán'
        );
    }

    /** Khách báo đơn đã thanh toán nhưng chưa cộng lượt; chuyển đơn sang chờ duyệt. */
    public function reportPaidOrderIssue(int $orderId, int $userId, string $description = ''): array
    {
        $order = $this->findOrder($orderId);
        if ((int) $order['user_id'] !== $userId) {
            throw new \RuntimeException('Bạn không có quyền báo lỗi đơn này', 403);
        }
        if ($order['status'] !== self::STATUS_SUCCESS) {
            throw new \RuntimeException('Chỉ đơn đã thanh toán mới có thể báo lỗi', 409);
        }
        if (($order['review_status'] ?? null) === 'pending') {
            return $this->payload($order, true);
        }

        $description = trim($description);
        $now = date('Y-m-d H:i:s');
        $this->db->table('credit_orders')->where('id', $orderId)->where('status', self::STATUS_SUCCESS)
            ->update([
                'review_status'       => 'pending',
                'review_requested_at' => $now,
                'updated_at'          => $now,
            ]);
        if ($this->db->affectedRows() !== 1) {
            throw new \RuntimeException('Đơn đã thay đổi trạng thái, vui lòng tải lại', 409);
        }

        $message = $description !== ''
            ? mb_substr($description, 0, 2000)
            : 'Khách báo đơn đã thanh toán nhưng chưa nhận đủ lượt.';
        $this->db->table('credit_order_messages')->insert([
            'order_id'  => $orderId,
            'sender_id' => $userId,
            'message'   => $message,
            'created_at'=> $now,
        ]);
        $this->logPayment($orderId, 'customer_report', 'pending_review', null, (string) $order['transaction_ref'], (int) $order['amount_paid'], $message);

        (new NotificationService())->notifyCreditOrderReview($orderId, $userId);
        return $this->payload($this->findOrder($orderId), true);
    }

    /** Tin nhắn trong khung chat của đơn; khách và admin đều có quyền. */
    public function sendOrderMessage(int $orderId, int $senderId, string $message, bool $isAdmin = false): array
    {
        $order = $this->findOrder($orderId);
        if (! $isAdmin && (int) $order['user_id'] !== $senderId) {
            throw new \RuntimeException('Bạn không có quyền chat trong đơn này', 403);
        }
        $message = trim($message);
        if ($message === '' || mb_strlen($message) > 2000) {
            throw new \RuntimeException('Nội dung chat phải từ 1 đến 2000 ký tự', 422);
        }

        $this->db->table('credit_order_messages')->insert([
            'order_id'  => $orderId,
            'sender_id' => $senderId,
            'message'   => $message,
            'created_at'=> date('Y-m-d H:i:s'),
        ]);

        return ['messages' => $this->orderMessages($orderId, $senderId, $isAdmin)];
    }

    public function orderMessages(int $orderId, int $userId, bool $isAdmin = false): array
    {
        $order = $this->findOrder($orderId);
        if (! $isAdmin && (int) $order['user_id'] !== $userId) {
            throw new \RuntimeException('Bạn không có quyền xem chat đơn này', 403);
        }

        $rows = $this->db->table('credit_order_messages m')
            ->select('m.id, m.order_id, m.sender_id, m.message, m.created_at, u.username, u.name, u.role')
            ->join('users u', 'u.id = m.sender_id', 'left')
            ->where('m.order_id', $orderId)
            ->orderBy('m.id', 'ASC')
            ->get()->getResultArray();

        return array_map(static fn (array $row): array => [
            'id'        => (int) $row['id'],
            'sender_id' => (int) $row['sender_id'],
            'sender'    => trim((string) ($row['name'] ?: $row['username'])) ?: 'Người dùng',
            'message'   => $row['message'],
            'created_at'=> $row['created_at'],
            'is_admin'  => ($row['role'] ?? 'user') === 'admin',
        ], $rows);
    }

    // ------------------------------------------------------------ webhook ngân hàng

    /**
     * Xử lý webhook biến động số dư. Chỉ cộng lượt khi:
     * đơn còn hiệu lực + số tiền >= giá trị đơn + chưa ai xác nhận trước đó.
     *
     * @return array<string,mixed>
     */
    public function handleBankWebhook(
        string $rawBody,
        string $signature,
        string $ip = '',
        string $timestamp = ''
    ): array
    {
        if (! $this->gateway->webhookConfigured()) {
            throw new \RuntimeException('Webhook thanh toán chưa được cấu hình bí mật', 503);
        }
        if (! $this->gateway->verifySignature($rawBody, $signature, $timestamp)) {
            $this->logPayment(null, 'webhook', 'invalid_signature', null, null, null, 'Chữ ký webhook không hợp lệ', null, $ip);
            throw new \RuntimeException('Chữ ký webhook không hợp lệ', 401);
        }

        $event      = $this->gateway->parseCallback($rawBody);
        $gatewayTxn = $event['gateway_transaction_id'];
        $content    = $event['content'];
        $amount     = (int) $event['amount'];

        // Callback bị gửi trùng: chỉ xử lý lần đầu.
        if ($gatewayTxn !== '' && $this->webhookEventSeen($gatewayTxn)) {
            return [
                'matched' => true,
                'status'  => 'duplicate',
                'message' => 'Giao dịch đã được ghi nhận trước đó',
            ];
        }

        $order = $this->findOrderByContent($content);
        if ($order === null) {
            $this->logPayment(
                null, 'webhook', 'unmatched', $gatewayTxn, $content, $amount,
                'Không khớp mã đơn nào; chuyển đối soát thủ công', $event['raw'], $ip
            );

            return [
                'matched' => false,
                'status'  => 'unmatched',
                'message' => 'Không khớp mã đơn. Vui lòng đối soát sao kê theo số tiền, thời điểm và tên người chuyển.',
            ];
        }

        $orderId = (int) $order['id'];
        $due     = (int) $order['amount_paid'];
        // Cộng dồn các lần chuyển trước (trường hợp chuyển thiếu rồi chuyển bù).
        $alreadyReceived = (int) ($order['received_amount'] ?? 0);
        $totalReceived   = $alreadyReceived + $amount;

        if ($order['status'] === self::STATUS_SUCCESS) {
            $this->logPayment($orderId, 'webhook', 'duplicate', $gatewayTxn, $content, $amount, 'Đơn đã thanh toán trước đó', $event['raw'], $ip);

            return [
                'matched'  => true,
                'status'   => 'duplicate',
                'order_id' => $orderId,
                'message'  => 'Đơn đã được xác nhận thanh toán trước đó',
            ];
        }
        if ($order['status'] === self::STATUS_REFUNDED) {
            $this->logPayment($orderId, 'webhook', 'refunded', $gatewayTxn, $content, $amount, 'Tiền về đơn đã hoàn tiền', $event['raw'], $ip);

            return [
                'matched'  => false,
                'status'   => 'refunded',
                'order_id' => $orderId,
                'message'  => 'Đơn đã hoàn tiền; cần đối soát thủ công.',
            ];
        }

        // Đơn đã hết hạn/hủy: tiền về muộn, không tự cộng lượt.
        if ($order['status'] === self::STATUS_FAILED || $this->isExpired($order)) {
            if ($order['status'] === self::STATUS_PENDING) {
                $this->db->table('credit_orders')->where('id', $orderId)->where('status', self::STATUS_PENDING)
                    ->update([
                        'status'          => self::STATUS_FAILED,
                        'received_amount' => $totalReceived,
                        'updated_at'      => date('Y-m-d H:i:s'),
                    ]);
            }
            $this->logPayment($orderId, 'webhook', 'late', $gatewayTxn, $content, $amount, 'Tiền về sau khi đơn hết hạn/hủy', $event['raw'], $ip);

            return [
                'matched'  => false,
                'status'   => 'late',
                'order_id' => $orderId,
                'message'  => 'Đơn đã hết hạn hoặc bị hủy. Tiền đã ghi nhận để đối soát; khách cần liên hệ để tạo lại đơn hoặc hoàn tiền.',
            ];
        }

        // Chuyển thiếu: giữ đơn chờ, cộng dồn số đã nhận để khách chuyển bù.
        if ($totalReceived < $due) {
            $this->db->table('credit_orders')->where('id', $orderId)->where('status', self::STATUS_PENDING)
                ->update(['received_amount' => $totalReceived, 'updated_at' => date('Y-m-d H:i:s')]);
            $this->logPayment($orderId, 'webhook', 'insufficient', $gatewayTxn, $content, $amount, 'Chuyển thiếu tiền', $event['raw'], $ip);

            return [
                'matched'  => true,
                'status'   => 'insufficient',
                'order_id' => $orderId,
                'expected' => $due,
                'received' => $totalReceived,
                'message'  => 'Số tiền nhận được nhỏ hơn giá trị đơn. Đơn vẫn chờ; cần chuyển bù hoặc hoàn tiền.',
            ];
        }

        $overpaid = $totalReceived - $due;
        $balance  = 0;

        $this->db->transBegin();
        try {
            $this->db->table('credit_orders')
                ->where('id', $orderId)->where('status', self::STATUS_PENDING)
                ->update([
                    'status'          => self::STATUS_SUCCESS,
                    'paid_at'         => date('Y-m-d H:i:s'),
                    'received_amount' => $totalReceived,
                    'updated_at'      => date('Y-m-d H:i:s'),
                ]);

            if ($this->db->affectedRows() !== 1) {
                $this->db->transRollback();

                return [
                    'matched'  => true,
                    'status'   => 'duplicate',
                    'order_id' => $orderId,
                    'message'  => 'Đơn vừa được xác nhận ở một yêu cầu khác',
                ];
            }

            $credits = (int) $order['credits'];
            $this->db->query(
                'UPDATE users SET premium_credits = premium_credits + ? WHERE id = ?',
                [$credits, (int) $order['user_id']]
            );
            if ($this->db->affectedRows() !== 1) {
                throw new \RuntimeException('Không tìm thấy người dùng', 404);
            }
            $balance = $this->balance((int) $order['user_id']);

            $ledgerInserted = $this->db->table('credit_ledger')->insert([
                'user_id'       => (int) $order['user_id'],
                'order_id'      => $orderId,
                'type'          => 'purchase',
                'delta'         => $credits,
                'balance_after' => $balance,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);
            if (! $ledgerInserted) {
                throw new \RuntimeException('Không thể ghi sổ lượt Premium', 500);
            }

            (new AchievementService())->recordCreditPurchaseInTransaction(
                $orderId,
                (int) $order['user_id'],
                $credits
            );

            (new NotificationService())->notifyCreditPurchased(
                (int) $order['user_id'],
                $orderId,
                $credits,
                $balance,
                $due,
                (string) $order['package']
            );

            $this->logPayment(
                $orderId,
                'webhook',
                $overpaid > 0 ? 'overpaid' : 'confirmed',
                $gatewayTxn,
                $content,
                $amount,
                $overpaid > 0 ? 'Chuyển thừa tiền; đã xác nhận đơn và cần hoàn phần thừa' : 'Xác nhận thanh toán tự động',
                $event['raw'],
                $ip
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
            'matched'   => true,
            'status'    => 'success',
            'order_id'  => $orderId,
            'credits'   => (int) $order['credits'],
            'balance'   => $balance,
            'overpaid'  => $overpaid,
            'message'   => $overpaid > 0
                ? 'Đã xác nhận thanh toán. Khách chuyển thừa ' . number_format($overpaid, 0, ',', '.') . 'đ; cần hoàn lại theo quy trình.'
                : 'Đã xác nhận thanh toán và cộng lượt',
        ];
    }

    // ------------------------------------------------------------ admin đối soát

    /** @param array<string,mixed> $filters @return array<string,mixed> */
    public function adminOrders(array $filters): array
    {
        $status = (string) ($filters['status'] ?? '');
        if ($status !== '' && ! in_array($status, [self::STATUS_PENDING, self::STATUS_SUCCESS, self::STATUS_FAILED, self::STATUS_REFUNDED, 'pending_review'], true)) {
            throw new \RuntimeException('Trạng thái đơn không hợp lệ', 422);
        }

        $q        = trim((string) ($filters['q'] ?? ''));
        $page     = max(1, (int) ($filters['page'] ?? 1));
        $perPage  = max(1, min(50, (int) ($filters['per_page'] ?? 20)));

        $builder = $this->adminOrderQuery($status, $q);
        $total = (int) $builder->countAllResults(false);

        $rows = $this->adminOrderQuery($status, $q)
            ->orderBy('o.id', 'DESC')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();

        return [
            'orders' => array_map(fn (array $row): array => $this->payload($row) + [
                'user' => [
                    'id'       => (int) $row['user_id'],
                    'email'    => $row['email'] ?? null,
                    'username' => $row['username'] ?? null,
                    'name'     => $row['name'] ?? null,
                ],
            ], $rows),
            'pagination' => [
                'page'        => $page,
                'per_page'    => $perPage,
                'total'       => $total,
                'total_pages' => $total === 0 ? 0 : (int) ceil($total / $perPage),
            ],
        ];
    }

    /** Chi tiết đơn + nhật ký để đối soát. @return array<string,mixed> */
    public function adminOrder(int $orderId): array
    {
        $order = $this->findOrder($orderId);
        $row   = $this->adminOrderQuery('', '')->where('o.id', $orderId)->get()->getRowArray();

        $logs = $this->db->table('credit_payment_logs')
            ->where('order_id', $orderId)
            ->orderBy('id', 'ASC')
            ->get()->getResultArray();

        return $this->payload($order) + [
            'user' => [
                'id'       => (int) ($row['user_id'] ?? $order['user_id']),
                'email'    => $row['email'] ?? null,
                'username' => $row['username'] ?? null,
                'name'     => $row['name'] ?? null,
            ],
            'logs' => array_map(static fn (array $log): array => [
                'id'              => (int) $log['id'],
                'event'           => $log['event'],
                'status'          => $log['status'],
                'transaction_ref' => $log['transaction_ref'],
                'payment_code'    => $log['payment_code'],
                'amount'          => $log['amount'] !== null ? (int) $log['amount'] : null,
                'message'         => $log['message'],
                'created_at'      => $log['created_at'],
            ], $logs),
        ];
    }

    /** Admin duyệt báo lỗi đã thanh toán: cộng lượt đúng một lần, đơn chuyển Đã thanh toán. */
    public function adminApproveReview(int $orderId, int $adminId, int $receivedAmount, string $note = ''): array
    {
        $order = $this->findOrder($orderId);
        if (($order['review_status'] ?? null) !== 'pending') {
            throw new \RuntimeException('Đơn không ở trạng thái chờ duyệt', 409);
        }
        if ($receivedAmount < (int) $order['amount_paid']) {
            throw new \RuntimeException('Số tiền nhận được nhỏ hơn giá trị đơn', 422);
        }

        $note = trim($note);
        $note = $note === '' ? 'Admin duyệt báo lỗi thanh toán' : mb_substr($note, 0, 255);
        $now = date('Y-m-d H:i:s');
        $balance = 0;

        $this->db->transBegin();
        try {
            $this->db->table('credit_orders')->where('id', $orderId)
                ->where('status', self::STATUS_SUCCESS)->where('review_status', 'pending')
                ->update([
                    'review_status'      => 'approved',
                    'review_resolved_at' => $now,
                    'reviewed_by'        => $adminId,
                    'received_amount'    => $receivedAmount,
                    'confirmed_by'       => $adminId,
                    'confirmed_at'       => $now,
                    'admin_note'         => $note,
                    'updated_at'         => $now,
                ]);
            if ($this->db->affectedRows() !== 1) {
                $this->db->transRollback();
                throw new \RuntimeException('Đơn đã được duyệt ở một yêu cầu khác', 409);
            }

            $credits = (int) $order['credits'];
            $alreadyCredited = $this->db->table('credit_ledger')
                ->where('order_id', $orderId)->where('type', 'purchase')->countAllResults();
            if ($alreadyCredited === 0) {
                $this->db->query(
                    'UPDATE users SET premium_credits = premium_credits + ? WHERE id = ?',
                    [$credits, (int) $order['user_id']]
                );
                $balance = $this->balance((int) $order['user_id']);
                $ledgerInserted = $this->db->table('credit_ledger')->insert([
                    'user_id'       => (int) $order['user_id'],
                    'order_id'      => $orderId,
                    'type'          => 'purchase',
                    'delta'         => $credits,
                    'balance_after' => $balance,
                    'created_at'    => $now,
                ]);
                if (! $ledgerInserted) {
                    throw new \RuntimeException('Không thể ghi sổ lượt Premium', 500);
                }
            } else {
                $balance = $this->balance((int) $order['user_id']);
            }

            (new NotificationService())->notifyCreditPurchased(
                (int) $order['user_id'], $orderId, $credits, $balance,
                (int) $order['amount_paid'], (string) $order['package']
            );
            $this->logPayment($orderId, 'review_approved', 'success', null, (string) $order['transaction_ref'], $receivedAmount, $note, ['admin_id' => $adminId]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return $this->payload($this->findOrder($orderId), true) + ['balance' => $balance];
    }

    /** Admin không duyệt báo lỗi: đơn chuyển Hủy và không cộng lượt. */
    public function adminRejectReview(int $orderId, int $adminId, string $note = ''): array
    {
        $order = $this->findOrder($orderId);
        if (($order['review_status'] ?? null) !== 'pending') {
            throw new \RuntimeException('Đơn không ở trạng thái chờ duyệt', 409);
        }
        $note = trim($note);
        $note = $note === '' ? 'Admin từ chối báo lỗi thanh toán' : mb_substr($note, 0, 255);
        $now = date('Y-m-d H:i:s');

        $this->db->table('credit_orders')->where('id', $orderId)
            ->where('status', self::STATUS_SUCCESS)->where('review_status', 'pending')
            ->update([
                'status'             => self::STATUS_FAILED,
                'review_status'      => 'rejected',
                'review_resolved_at' => $now,
                'reviewed_by'        => $adminId,
                'admin_note'         => $note,
                'updated_at'         => $now,
            ]);
        if ($this->db->affectedRows() !== 1) {
            throw new \RuntimeException('Đơn đã thay đổi trạng thái, vui lòng tải lại', 409);
        }

        $this->logPayment($orderId, 'review_rejected', 'failed', null, (string) $order['transaction_ref'], (int) $order['amount_paid'], $note, ['admin_id' => $adminId]);
        return $this->payload($this->findOrder($orderId), true);
    }

    /** Admin tự cộng lượt cho chính mình, không cần tạo/chuyển khoản. */
    public function grantAdminSelf(int $adminId, string $package, string $note = ''): array
    {
        $selected = $this->packages->find($package);
        if ($selected === null) {
            throw new \RuntimeException('Gói lượt không hợp lệ', 422);
        }

        return $this->adjustUserCredits($adminId, (int) $selected['credits'], $note);
    }

    /** Admin cộng lượt theo gói cho một tài khoản. */
    public function grantUserCredits(int $userId, string $package, string $note = ''): array
    {
        $selected = $this->packages->find($package);
        if ($selected === null) {
            throw new \RuntimeException('Gói lượt không hợp lệ', 422);
        }

        return $this->adjustUserCredits($userId, (int) $selected['credits'], $note);
    }

    /** @return array{credits:int,balance:int,note:string} */
    private function adjustUserCredits(int $userId, int $credits, string $note): array
    {
        if ($userId < 1 || $credits < 1 || mb_strlen($note) > 1000) {
            throw new \RuntimeException('Thông tin cộng lượt không hợp lệ', 422);
        }

        $now = date('Y-m-d H:i:s');
        $balance = 0;
        $this->db->transBegin();
        try {
            $user = $this->db->query(
                'SELECT premium_credits FROM users WHERE id = ? FOR UPDATE',
                [$userId]
            )->getRowArray();
            if ($user === null) {
                throw new \RuntimeException('Không tìm thấy người dùng', 404);
            }
            if ((int) $user['premium_credits'] > 4294967295 - $credits) {
                throw new \RuntimeException('Số lượt vượt giới hạn tài khoản', 422);
            }

            $this->db->query('UPDATE users SET premium_credits = premium_credits + ? WHERE id = ?', [$credits, $userId]);
            $balance = $this->balance($userId);
            $ledgerInserted = $this->db->table('credit_ledger')->insert([
                'user_id'       => $userId,
                'order_id'      => null,
                'type'          => 'adjust',
                'delta'         => $credits,
                'balance_after' => $balance,
                'created_at'    => $now,
            ]);
            if (! $ledgerInserted) {
                throw new \RuntimeException('Không thể ghi sổ lượt Premium', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return ['credits' => $credits, 'balance' => $balance, 'note' => trim($note)];
    }

    /**
     * Admin xác nhận thủ công sau khi kiểm tra sao kê (webhook chậm/mất, nội dung sai).
     * Chỉ chấp nhận khi số tiền nhận >= giá trị đơn.
     *
     * @return array<string,mixed>
     */
    public function adminConfirm(int $orderId, int $adminId, int $receivedAmount, string $note = ''): array
    {
        $order = $this->findOrder($orderId);

        if ($receivedAmount <= 0) {
            throw new \RuntimeException('Số tiền nhận được phải lớn hơn 0', 422);
        }
        if ($order['status'] === self::STATUS_SUCCESS) {
            throw new \RuntimeException('Đơn đã được xác nhận thanh toán trước đó', 409);
        }
        if ($order['status'] === self::STATUS_REFUNDED) {
            throw new \RuntimeException('Đơn đã hoàn tiền, không thể xác nhận', 409);
        }
        if ($receivedAmount < (int) $order['amount_paid']) {
            throw new \RuntimeException('Số tiền nhận được nhỏ hơn giá trị đơn. Giữ đơn chờ và liên hệ khách chuyển bù.', 422);
        }

        $note     = trim($note);
        $note     = $note === '' ? 'Xác nhận thủ công theo sao kê' : mb_substr($note, 0, 255);
        $balance  = 0;

        $this->db->transBegin();
        try {
            $this->db->table('credit_orders')
                ->where('id', $orderId)
                ->whereIn('status', [self::STATUS_PENDING, self::STATUS_FAILED])
                ->update([
                    'status'          => self::STATUS_SUCCESS,
                    'paid_at'         => date('Y-m-d H:i:s'),
                    'received_amount' => $receivedAmount,
                    'confirmed_by'    => $adminId,
                    'confirmed_at'    => date('Y-m-d H:i:s'),
                    'admin_note'      => $note,
                    'updated_at'      => date('Y-m-d H:i:s'),
                ]);

            if ($this->db->affectedRows() !== 1) {
                $this->db->transRollback();
                throw new \RuntimeException('Đơn đã thay đổi trạng thái, vui lòng tải lại', 409);
            }

            $credits = (int) $order['credits'];
            $this->db->query(
                'UPDATE users SET premium_credits = premium_credits + ? WHERE id = ?',
                [$credits, (int) $order['user_id']]
            );
            $balance = $this->balance((int) $order['user_id']);

            $this->db->table('credit_ledger')->insert([
                'user_id'       => (int) $order['user_id'],
                'order_id'      => $orderId,
                'type'          => 'purchase',
                'delta'         => $credits,
                'balance_after' => $balance,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);

            (new AchievementService())->recordCreditPurchaseInTransaction(
                $orderId,
                (int) $order['user_id'],
                $credits
            );

            (new NotificationService())->notifyCreditPurchased(
                (int) $order['user_id'],
                $orderId,
                $credits,
                $balance,
                (int) $order['amount_paid'],
                (string) $order['package']
            );

            $this->logPayment(
                $orderId,
                'manual_confirm',
                'confirmed',
                null,
                (string) $order['transaction_ref'],
                $receivedAmount,
                $note,
                ['admin_id' => $adminId]
            );

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return $this->payload($this->findOrder($orderId), true) + ['balance' => $balance];
    }

    /**
     * Admin hoàn tiền một đơn đã thanh toán: thu hồi lượt đã cộng (không cho âm),
     * ghi sổ `adjust`, đổi đơn sang `refunded`.
     *
     * @return array<string,mixed>
     */
    public function adminRefund(int $orderId, int $adminId, string $note = ''): array
    {
        $order = $this->findOrder($orderId);
        if ($order['status'] !== self::STATUS_SUCCESS) {
            throw new \RuntimeException('Chỉ hoàn tiền đơn đã thanh toán', 409);
        }

        $credits = (int) $order['credits'];
        $note    = trim($note);
        $note    = $note === '' ? 'Hoàn tiền theo yêu cầu' : mb_substr($note, 0, 255);
        $balance = 0;

        $this->db->transBegin();
        try {
            $this->db->query(
                'UPDATE users SET premium_credits = premium_credits - ? WHERE id = ? AND premium_credits >= ?',
                [$credits, (int) $order['user_id'], $credits]
            );
            if ($this->db->affectedRows() < 1) {
                $this->db->transRollback();
                throw new \RuntimeException('Người dùng không còn đủ lượt để thu hồi (đã dùng lượt). Xử lý hoàn tiền thủ công.', 409);
            }
            $balance = $this->balance((int) $order['user_id']);

            $this->db->table('credit_ledger')->insert([
                'user_id'       => (int) $order['user_id'],
                'order_id'      => $orderId,
                'type'          => 'adjust',
                'delta'         => -$credits,
                'balance_after' => $balance,
                'created_at'    => date('Y-m-d H:i:s'),
            ]);

            $this->db->table('credit_orders')->where('id', $orderId)->where('status', self::STATUS_SUCCESS)
                ->update([
                    'status'       => self::STATUS_REFUNDED,
                    'confirmed_by' => $adminId,
                    'confirmed_at' => date('Y-m-d H:i:s'),
                    'admin_note'   => $note,
                    'updated_at'   => date('Y-m-d H:i:s'),
                ]);

            if ($this->db->affectedRows() !== 1) {
                $this->db->transRollback();
                throw new \RuntimeException('Đơn đã thay đổi trạng thái, vui lòng tải lại', 409);
            }

            (new NotificationService())->notifyCreditOrderRefunded(
                (int) $order['user_id'],
                $orderId,
                $credits,
                (int) $order['amount_paid'],
                $note
            );

            $this->logPayment(
                $orderId,
                'refund',
                'refunded',
                null,
                (string) $order['transaction_ref'],
                (int) $order['amount_paid'],
                $note,
                ['admin_id' => $adminId]
            );

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return $this->payload($this->findOrder($orderId), true) + ['balance' => $balance];
    }

    // ------------------------------------------------------------ dùng lượt (giữ nguyên)

    /**
     * Lịch sử biến động lượt (credit_ledger) kèm số dư hiện tại của người dùng.
     *
     * @return array{balance:int,items:list<array<string,mixed>>,pagination:array{page:int,per_page:int,total:int,pages:int}}
     */
    public function history(int $userId, int $page = 1, int $perPage = 20): array
    {
        $this->expireStaleOrders($userId);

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

    // ------------------------------------------------------------ helpers

    /** Cron/khách mở trang: đánh dấu đơn pending quá hạn thành failed. */
    public function expireStaleOrders(?int $userId = null): int
    {
        $builder = $this->db->table('credit_orders')
            ->select('id, transaction_ref, amount_paid')
            ->where('status', self::STATUS_PENDING)
            ->where('expires_at IS NOT NULL', null, false)
            ->where('expires_at <=', date('Y-m-d H:i:s'));
        if ($userId !== null) {
            $builder->where('user_id', $userId);
        }

        $rows  = $builder->get()->getResultArray();
        $count = 0;
        foreach ($rows as $row) {
            $this->db->table('credit_orders')->where('id', (int) $row['id'])->where('status', self::STATUS_PENDING)
                ->update(['status' => self::STATUS_FAILED, 'updated_at' => date('Y-m-d H:i:s')]);
            if ($this->db->affectedRows() > 0) {
                $this->logPayment(
                    (int) $row['id'],
                    'order_expired',
                    'failed',
                    null,
                    (string) $row['transaction_ref'],
                    (int) $row['amount_paid'],
                    'Đơn quá hạn thanh toán'
                );
                $count++;
            }
        }

        return $count;
    }

    /** @return array<string,mixed> */
    private function findOrder(int $orderId): array
    {
        $order = $this->db->table('credit_orders')->where('id', $orderId)->get()->getRowArray();
        if ($order === null) {
            throw new \RuntimeException('Không tìm thấy đơn mua lượt', 404);
        }

        return $order;
    }

    /** @return array<string,mixed>|null */
    private function findOrderByContent(string $content): ?array
    {
        $prefix = preg_quote($this->paymentConfig->contentPrefix, '/');
        if (! preg_match('/' . $prefix . '([A-Z0-9]{6,12})/i', strtoupper($content), $matches)) {
            return null;
        }

        $ref = strtoupper($this->paymentConfig->contentPrefix . $matches[1]);

        return $this->db->table('credit_orders')->where('transaction_ref', $ref)->get()->getRowArray();
    }

    /** @param array<string,mixed> $order @return array<string,mixed> */
    private function expireIfNeeded(array $order): array
    {
        if ($order['status'] === self::STATUS_PENDING && $this->isExpired($order)) {
            $this->db->table('credit_orders')->where('id', (int) $order['id'])->where('status', self::STATUS_PENDING)
                ->update(['status' => self::STATUS_FAILED, 'updated_at' => date('Y-m-d H:i:s')]);
            if ($this->db->affectedRows() > 0) {
                $this->logPayment(
                    (int) $order['id'],
                    'order_expired',
                    'failed',
                    null,
                    (string) $order['transaction_ref'],
                    (int) $order['amount_paid'],
                    'Đơn quá hạn thanh toán'
                );
            }

            return $this->findOrder((int) $order['id']);
        }

        return $order;
    }

    /** @param array<string,mixed> $order */
    private function isExpired(array $order): bool
    {
        return $order['expires_at'] !== null && strtotime((string) $order['expires_at']) <= time();
    }

    private function newTransactionRef(): string
    {
        $prefix = $this->paymentConfig->contentPrefix;
        do {
            $ref    = strtoupper($prefix . bin2hex(random_bytes(4)));
            $exists = $this->db->table('credit_orders')->where('transaction_ref', $ref)->countAllResults() > 0;
        } while ($exists);

        return $ref;
    }

    private function webhookEventSeen(string $gatewayTxn): bool
    {
        return $this->db->table('credit_payment_logs')
            ->where('provider', 'bank')
            ->where('transaction_ref', $gatewayTxn)
            ->whereIn('status', ['confirmed', 'overpaid', 'insufficient', 'late', 'unmatched'])
            ->countAllResults() > 0;
    }

    private function adminOrderQuery(string $status, string $q)
    {
        $builder = $this->db->table('credit_orders o')
            ->select('o.*, u.email, u.username, u.name')
            ->join('users u', 'u.id = o.user_id', 'left');

        if ($status === 'pending_review') {
            $builder->where('o.status', self::STATUS_SUCCESS)->where('o.review_status', 'pending');
        } elseif ($status !== '') {
            $builder->where('o.status', $status);
        }
        if ($q !== '') {
            $builder->groupStart()
                ->like('o.transaction_ref', $q)
                ->orLike('u.email', $q)
                ->orLike('u.username', $q)
                ->groupEnd();
        }

        return $builder;
    }

    /**
     * Payload trả về FE. `status` hiển thị thêm `expired` khi pending đã quá hạn
     * (DB vẫn là pending cho tới khi cron/khách thao tác đánh dấu failed).
     *
     * @param array<string,mixed> $order
     *
     * @return array<string,mixed>
     */
    private function payload(array $order, bool $withBalance = false): array
    {
        $status      = (string) $order['status'];
        $reviewStatus = (string) ($order['review_status'] ?? '');
        if ($reviewStatus === 'pending') {
            $status = 'pending_review';
        } elseif ($reviewStatus === 'rejected') {
            $status = 'failed';
        }
        $secondsLeft = $order['expires_at'] !== null ? strtotime((string) $order['expires_at']) - time() : null;
        if ($status === self::STATUS_PENDING && $secondsLeft !== null && $secondsLeft <= 0) {
            $status = 'expired';
        }

        $data = [
            'order_id'        => (int) $order['id'],
            'package'         => $order['package'],
            'credits'         => (int) $order['credits'],
            'amount'          => (int) $order['amount_paid'],
            'payment_method'  => $order['payment_method'],
            'status'          => $status,
            'transaction_ref' => $order['transaction_ref'],
            'received_amount' => $order['received_amount'] !== null ? (int) $order['received_amount'] : null,
            'created_at'      => $order['created_at'],
            'expires_at'      => $order['expires_at'],
            'seconds_left'    => $status === self::STATUS_PENDING ? max(0, (int) $secondsLeft) : 0,
            'paid_at'         => $order['paid_at'],
            'admin_note'      => $order['admin_note'] ?? null,
            'customer_reported_at'    => $order['customer_reported_at'] ?? null,
            'customer_reported_count' => (int) ($order['customer_reported_count'] ?? 0),
            'review_status'   => $reviewStatus !== '' ? $reviewStatus : null,
            'review_requested_at' => $order['review_requested_at'] ?? null,
            'review_resolved_at'  => $order['review_resolved_at'] ?? null,
            'transfer'        => $order['payment_method'] === 'bank' ? $this->gateway->instruction($order) : null,
        ];

        if ($withBalance) {
            $data['balance'] = $this->balance((int) $order['user_id']);
        }

        return $data;
    }

    private function logPayment(
        ?int $orderId,
        string $event,
        string $status,
        ?string $gatewayTxn,
        ?string $content,
        ?int $amount,
        ?string $message,
        ?array $context = null,
        string $ip = ''
    ): void {
        $this->db->table('credit_payment_logs')->insert([
            'order_id'        => $orderId,
            'provider'        => 'bank',
            'event'           => $event,
            'status'          => $status,
            'transaction_ref' => $gatewayTxn !== null && $gatewayTxn !== '' ? mb_substr($gatewayTxn, 0, 100) : null,
            'payment_code'    => $content !== null ? mb_substr($content, 0, 120) : null,
            'amount'          => $amount,
            'message'         => $message !== null ? mb_substr($message, 0, 255) : null,
            'context'         => $context !== null ? json_encode($context, JSON_UNESCAPED_UNICODE) : null,
            'ip'              => $ip !== '' ? mb_substr($ip, 0, 45) : null,
            'created_at'      => date('Y-m-d H:i:s'),
        ]);
    }
}
