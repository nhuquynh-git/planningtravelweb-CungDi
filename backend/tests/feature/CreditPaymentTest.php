<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\Payment\BankQrGateway;
use App\Services\CreditService;
use Config\Payment;
use Tests\Support\DatabaseTestCase;

/**
 * Luồng mua lượt bằng chuyển khoản (quy-trinh-thanh-toan.md §2–§3):
 * tạo đơn không cộng lượt, webhook idempotent, thiếu tiền, quá hạn,
 * xác nhận thủ công và hoàn tiền.
 */
final class CreditPaymentTest extends DatabaseTestCase
{
    protected $namespace = ['CodeIgniter\Settings', 'CodeIgniter\Shield', 'App'];

    private const SECRET = 'test-webhook-secret';

    protected function setUp(): void
    {
        ob_start();
        try {
            parent::setUp();
        } finally {
            ob_end_clean();
        }
    }

    protected function tearDown(): void
    {
        // Refresh migration không gỡ được enum notifications khi còn dòng mới.
        $this->db->table('notifications')
            ->whereIn('type', ['credit_purchased', 'credit_refunded'])
            ->delete();

        parent::tearDown();
    }

    public function testCreateOrderDoesNotAddCreditsAndReusesPendingOrder(): void
    {
        $userId  = $this->createUser();
        $service = $this->service();

        $order = $service->createOrder($userId, 'credits_1', 'bank');

        $this->assertSame('pending', $order['status']);
        $this->assertSame(10000, $order['amount']);
        $this->assertNotNull($order['expires_at']);
        $this->assertMatchesRegularExpression('/^CD[A-F0-9]{8}$/', $order['transaction_ref']);
        $this->assertNotEmpty($order['transfer']['qr_url']);
        $this->assertSame(0, $service->balance($userId), 'Tạo đơn chưa được cộng lượt');

        $again = $service->createOrder($userId, 'credits_10', 'bank');
        $this->assertTrue($again['reused']);
        $this->assertSame($order['order_id'], $again['order_id'], 'Không tạo thêm đơn khi đang có đơn chờ');
    }

    public function testWebhookConfirmsOnceAndIgnoresDuplicate(): void
    {
        $userId  = $this->createUser();
        $service = $this->service();
        $order   = $service->createOrder($userId, 'credits_10', 'bank');

        $raw = $this->payload($order, 80000, 'BANK-TXN-1');
        $result = $service->handleBankWebhook($raw, hash_hmac('sha256', $raw, self::SECRET));

        $this->assertSame('success', $result['status']);
        $this->assertSame(10, $service->balance($userId));

        $again = $service->handleBankWebhook($raw, hash_hmac('sha256', $raw, self::SECRET));
        $this->assertSame('duplicate', $again['status']);
        $this->assertSame(10, $service->balance($userId), 'Webhook lặp không cộng lượt lần hai');
        $this->assertSame(1, $this->db->table('credit_ledger')
            ->where('order_id', $order['order_id'])->where('type', 'purchase')->countAllResults());
    }

    public function testWebhookRejectsInvalidSignature(): void
    {
        $service = $this->service();
        $order   = $service->createOrder($this->createUser(), 'credits_1', 'bank');
        $raw     = $this->payload($order, 10000, 'BANK-TXN-2');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionCode(401);
        $service->handleBankWebhook($raw, 'sai-chu-ky');
    }

    public function testInsufficientTransferWaitsForTopUpThenConfirms(): void
    {
        $userId  = $this->createUser();
        $service = $this->service();
        $order   = $service->createOrder($userId, 'credits_1', 'bank');

        $raw    = $this->payload($order, 5000, 'BANK-TXN-3');
        $result = $service->handleBankWebhook($raw, hash_hmac('sha256', $raw, self::SECRET));

        $this->assertSame('insufficient', $result['status']);
        $this->assertSame(0, $service->balance($userId));
        $row = $this->db->table('credit_orders')->where('id', $order['order_id'])->get()->getRowArray();
        $this->assertSame('pending', $row['status']);
        $this->assertSame(5000, (int) $row['received_amount']);

        // Chuyển bù phần thiếu bằng giao dịch khác -> cộng dồn đủ thì xác nhận.
        $topUp = $this->payload($order, 5000, 'BANK-TXN-3B');
        $done  = $service->handleBankWebhook($topUp, hash_hmac('sha256', $topUp, self::SECRET));

        $this->assertSame('success', $done['status']);
        $this->assertSame(1, $service->balance($userId));
        $this->assertSame(10000, (int) $this->db->table('credit_orders')
            ->where('id', $order['order_id'])->get()->getRowArray()['received_amount']);
    }

    public function testLateTransferIsNotCreditedButAdminCanConfirmAndRefund(): void
    {
        $userId  = $this->createUser();
        $service = $this->service();
        $order   = $service->createOrder($userId, 'credits_1', 'bank');

        $this->db->table('credit_orders')->where('id', $order['order_id'])
            ->update(['expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        $raw    = $this->payload($order, 10000, 'BANK-TXN-4');
        $result = $service->handleBankWebhook($raw, hash_hmac('sha256', $raw, self::SECRET));

        $this->assertSame('late', $result['status']);
        $this->assertSame(0, $service->balance($userId), 'Tiền về muộn không tự cộng lượt');
        $this->assertSame('failed', $this->db->table('credit_orders')
            ->where('id', $order['order_id'])->get()->getRowArray()['status']);

        $confirmed = $service->adminConfirm($order['order_id'], $userId, 10000, 'Đối soát sao kê');
        $this->assertSame('success', $confirmed['status']);
        $this->assertSame(1, $service->balance($userId));

        $refunded = $service->adminRefund($order['order_id'], $userId, 'Hoàn tiền theo yêu cầu');
        $this->assertSame('refunded', $refunded['status']);
        $this->assertSame(0, $service->balance($userId));
    }

    public function testCustomerClaimIsRecordedWithoutCrediting(): void
    {
        $userId  = $this->createUser();
        $service = $this->service();
        $order   = $service->createOrder($userId, 'credits_1', 'bank');

        $result = $service->reportTransferClaim($order['order_id'], $userId);

        $this->assertSame('pending', $result['status'], 'Báo chuyển khoản không tự cộng lượt');
        $this->assertSame(0, $service->balance($userId));
        $this->assertNotNull($result['customer_reported_at']);
        $this->assertSame(1, $result['customer_reported_count']);

        $second = $service->reportTransferClaim($order['order_id'], $userId);
        $this->assertSame(2, $second['customer_reported_count']);
        $this->assertSame(2, $this->db->table('credit_payment_logs')
            ->where('order_id', $order['order_id'])
            ->where('event', 'customer_claimed')
            ->countAllResults());
    }

    public function testCustomerClaimRejectsOtherOwnerAndExpiredOrder(): void
    {
        $userId  = $this->createUser();
        $service = $this->service();
        $order   = $service->createOrder($userId, 'credits_1', 'bank');

        try {
            $service->reportTransferClaim($order['order_id'], $this->createUser());
            $this->fail('Người khác không được báo chuyển khoản hộ');
        } catch (\RuntimeException $e) {
            $this->assertSame(403, $e->getCode());
        }

        $this->db->table('credit_orders')->where('id', $order['order_id'])
            ->update(['expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        try {
            $service->reportTransferClaim($order['order_id'], $userId);
            $this->fail('Đơn quá hạn phải trả 409 thay vì im lặng');
        } catch (\RuntimeException $e) {
            $this->assertSame(409, $e->getCode());
        }

        $this->assertSame(0, $service->balance($userId));
    }

    public function testPaidIssueReviewApproveRejectAndAdminGrant(): void
    {
        $userId = $this->createUser();
        $service = $this->service();
        $order = $service->createOrder($userId, 'credits_1', 'bank');

        $this->db->table('credit_orders')->where('id', $order['order_id'])->update([
            'status' => 'success',
            'paid_at' => date('Y-m-d H:i:s'),
            'received_amount' => 10000,
        ]);

        $review = $service->reportPaidOrderIssue($order['order_id'], $userId, 'Đã chuyển nhưng chưa cộng lượt');
        $this->assertSame('pending_review', $review['status']);

        $approved = $service->adminApproveReview($order['order_id'], $userId, 10000, 'Đã đối soát');
        $this->assertSame('success', $approved['status']);
        $this->assertSame(1, $service->balance($userId));

        $secondOrder = $service->createOrder($userId, 'credits_1', 'bank');
        $this->db->table('credit_orders')->where('id', $secondOrder['order_id'])->update([
            'status' => 'success',
            'paid_at' => date('Y-m-d H:i:s'),
            'received_amount' => 10000,
        ]);
        $service->reportPaidOrderIssue($secondOrder['order_id'], $userId, 'Báo lỗi lần hai');
        $rejected = $service->adminRejectReview($secondOrder['order_id'], $userId, 'Không đủ căn cứ');
        $this->assertSame('failed', $rejected['status']);
        $this->assertSame(1, $service->balance($userId));

        $granted = $service->grantAdminSelf($userId, 'credits_10', 'Cộng lượt nội bộ cho admin');
        $this->assertSame(10, $granted['credits']);
        $this->assertSame(11, $granted['balance']);
    }

    private function service(): CreditService
    {
        $config = config(Payment::class);
        $config->enabledMethods = 'bank';
        $config->webhookSecret  = self::SECRET;

        return new CreditService($config, new BankQrGateway($config));
    }

    /** @param array<string,mixed> $order */
    private function payload(array $order, int $amount, string $bankTransactionId): string
    {
        return json_encode([
            'content'        => 'CK ' . $order['transaction_ref'],
            'transferAmount' => $amount,
            'referenceCode'  => $bankTransactionId,
        ], JSON_UNESCAPED_UNICODE);
    }

    private function createUser(): int
    {
        $this->db->table('users')->insert([
            'username'  => 'payer_' . bin2hex(random_bytes(4)),
            'role'      => 'user',
            'active'    => 1,
            'created_at'=> date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }
}
