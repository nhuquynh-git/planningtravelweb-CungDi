<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CreditService;
use App\Services\PlanService;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\DatabaseTestCase;
use Throwable;

/**
 * Kiểm thử US-22 (Task nhỏ 1, 2):
 * - Bảng credit_orders & credit_ledger (schema, ràng buộc CHECK/UNIQUE, ghi sổ qua CreditService).
 * - Giao dịch trừ lượt nguyên tử khi tạo plan Premium (consume_create, rollback khi hết lượt hoặc lỗi giữa chừng).
 * - API POST /api/plans: validate lỗi từng trường (422), kiểm tra hết lượt (409 NO_CREDITS), chống bấm trùng (Idempotency-Key).
 */
final class CreditAndPremiumPlanCreateTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected $namespace = ['CodeIgniter\Settings', 'CodeIgniter\Shield', 'App'];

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
        auth('tokens')->logout();
        // Dọn notifications để rollback migration cũ (chk_notifications_type) giữa các test không bị vướng credit_purchased.
        if (isset($this->db) && $this->db->tableExists('notifications')) {
            $this->db->table('notifications')->emptyTable();
        }
        parent::tearDown();
    }

    public function testCreditOrderAndLedgerPurchaseAndDatabaseConstraints(): void
    {
        $creditService = new CreditService();
        $userId        = $this->createUser('cr_buy_' . bin2hex(random_bytes(3)));

        $result = $creditService->purchase($userId, 'credits_10', 'momo');
        $this->assertSame(10, $result['credits']);
        $this->assertSame(10, $result['balance']);
        $this->assertSame(80000, $result['amount_paid']);

        $order = $this->db->table('credit_orders')->where('id', $result['order_id'])->get()->getRowArray();
        $this->assertNotNull($order);
        $this->assertSame($userId, (int) $order['user_id']);
        $this->assertSame('credits_10', $order['package']);
        $this->assertSame('success', $order['status']);
        $this->assertNotNull($order['paid_at']);

        $ledger = $this->db->table('credit_ledger')->where('order_id', $result['order_id'])->get()->getRowArray();
        $this->assertNotNull($ledger);
        $this->assertSame('purchase', $ledger['type']);
        $this->assertSame(10, (int) $ledger['delta']);
        $this->assertSame(10, (int) $ledger['balance_after']);
        $this->assertSame(10, $creditService->balance($userId));

        // Ràng buộc UNIQUE(transaction_ref) trên credit_orders.
        $this->assertDbRejected(fn () => $this->db->table('credit_orders')->insert([
            'user_id'         => $userId,
            'package'         => 'credits_1',
            'credits'         => 1,
            'amount_paid'     => 10000,
            'payment_method'  => 'momo',
            'transaction_ref' => $order['transaction_ref'],
            'status'          => 'pending',
        ]));

        // Ràng buộc CHECK(credits > 0) và CHECK(amount_paid >= 0).
        $this->assertDbRejected(fn () => $this->db->table('credit_orders')->insert([
            'user_id'         => $userId,
            'package'         => 'credits_1',
            'credits'         => 0,
            'amount_paid'     => 10000,
            'payment_method'  => 'momo',
            'transaction_ref' => 'ZERO-' . bin2hex(random_bytes(4)),
            'status'          => 'pending',
        ]));
        $this->assertDbRejected(fn () => $this->db->table('credit_orders')->insert([
            'user_id'         => $userId,
            'package'         => 'credits_1',
            'credits'         => 1,
            'amount_paid'     => -100,
            'payment_method'  => 'momo',
            'transaction_ref' => 'NEG-' . bin2hex(random_bytes(4)),
            'status'          => 'pending',
        ]));

        // Ràng buộc CHECK(balance_after >= 0) trên credit_ledger.
        $this->assertDbRejected(fn () => $this->db->table('credit_ledger')->insert([
            'user_id'       => $userId,
            'type'          => 'adjust',
            'delta'         => -99,
            'balance_after' => -1,
        ]));
    }

    public function testCreatePremiumPlanConsumesOneCreditAndStandardDoesNot(): void
    {
        $creditService = new CreditService();
        $planService   = new PlanService($creditService);
        $userId        = $this->createUser('cr_create_' . bin2hex(random_bytes(3)));

        $creditService->purchase($userId, 'credits_1', 'bank');
        $creditService->purchase($userId, 'credits_1', 'momo');
        $this->assertSame(2, $creditService->balance($userId));

        // Tạo plan Premium 2 ngày -> trừ đúng 1 lượt, ghi đúng 1 dòng consume_create gắn plan_id.
        $premium = $planService->create($userId, [
            'title'       => 'Hành trình Premium 2 ngày',
            'destination' => 'Đà Lạt',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
            'start_date'  => '2026-12-20',
            'end_date'    => '2026-12-21',
        ]);

        $this->assertSame('premium', $premium['plan_tier']);
        $this->assertCount(2, $premium['routes']);
        $this->assertSame(1, $creditService->balance($userId));

        $consumeRows = $this->db->table('credit_ledger')
            ->where('user_id', $userId)
            ->where('type', 'consume_create')
            ->get()->getResultArray();
        $this->assertCount(1, $consumeRows);
        $this->assertSame((int) $premium['id'], (int) $consumeRows[0]['plan_id']);
        $this->assertSame(-1, (int) $consumeRows[0]['delta']);
        $this->assertSame(1, (int) $consumeRows[0]['balance_after']);

        // Tạo plan Standard -> miễn phí, không trừ lượt, không ghi thêm sổ cái.
        $standard = $planService->create($userId, [
            'title'       => 'Hành trình Standard',
            'destination' => 'Huế',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
        ]);
        $this->assertSame('standard', $standard['plan_tier']);
        $this->assertSame(1, $creditService->balance($userId));
        $this->assertSame(
            1,
            $this->db->table('credit_ledger')->where('user_id', $userId)->where('type', 'consume_create')->countAllResults()
        );
    }

    public function testCreatePremiumPlanWhenOutOfCreditsReturns409AndRollsBackEverything(): void
    {
        $creditService = new CreditService();
        $planService   = new PlanService($creditService);
        $userId        = $this->createUser('cr_empty_' . bin2hex(random_bytes(3)));
        $this->assertSame(0, $creditService->balance($userId));

        $caught = null;
        try {
            $planService->create($userId, [
                'title'       => 'Plan không đủ lượt',
                'destination' => 'Phú Quốc',
                'type'        => 'resort',
                'visibility'  => 'private',
                'plan_tier'   => 'premium',
                'start_date'  => '2026-12-25',
                'end_date'    => '2026-12-27',
            ]);
        } catch (Throwable $e) {
            $caught = $e;
        }

        $this->assertNotNull($caught, 'Phải từ chối tạo plan Premium khi hết lượt');
        $this->assertSame(409, $caught->getCode());
        $this->assertSame(CreditService::NO_CREDITS_MESSAGE, $caught->getMessage());

        // Toàn bộ dữ liệu phải được rollback sạch: 0 plan, 0 member, 0 route, 0 ledger, số dư vẫn 0.
        $this->assertSame(0, $creditService->balance($userId));
        $this->assertSame(0, $this->db->table('plans')->where('owner_id', $userId)->countAllResults());
        $this->assertSame(0, $this->db->table('plan_members')->where('user_id', $userId)->countAllResults());
        $this->assertSame(0, $this->db->table('credit_ledger')->where('user_id', $userId)->countAllResults());
    }

    public function testCreatePremiumPlanRollsBackAllWritesWhenErrorOccursMidTransaction(): void
    {
        $realCredits = new CreditService();
        $userId      = $this->createUser('cr_rollback_' . bin2hex(random_bytes(3)));
        $realCredits->purchase($userId, 'credits_1', 'momo');
        $this->assertSame(1, $realCredits->balance($userId));

        // Giả lập sự cố xảy ra ngay sau khi đã trừ lượt trong cùng transaction.
        $failingCredits = new class () extends CreditService {
            public function consumeForCreate(int $userId, int $planId): int
            {
                parent::consumeForCreate($userId, $planId);
                throw new \RuntimeException('Mô phỏng lỗi giữa giao dịch sau khi trừ lượt', 500);
            }
        };

        $planService = new PlanService($failingCredits);
        $failed      = false;
        try {
            $planService->create($userId, [
                'title'       => 'Plan bị lỗi giữa giao dịch',
                'destination' => 'Đà Nẵng',
                'type'        => 'resort',
                'visibility'  => 'private',
                'plan_tier'   => 'premium',
                'start_date'  => '2026-12-20',
                'end_date'    => '2026-12-22',
            ]);
        } catch (Throwable $e) {
            $failed = $e->getCode() === 500;
        }

        $this->assertTrue($failed);
        // Phải hoàn nguyên hoàn toàn: số dư vẫn còn nguyên 1 lượt, 0 plan rác, 0 member, 0 dòng consume_create.
        $this->assertSame(1, $realCredits->balance($userId));
        $this->assertSame(0, $this->db->table('plans')->where('owner_id', $userId)->countAllResults());
        $this->assertSame(0, $this->db->table('plan_members')->where('user_id', $userId)->countAllResults());
        $this->assertSame(
            0,
            $this->db->table('credit_ledger')->where('user_id', $userId)->where('type', 'consume_create')->countAllResults()
        );
    }

    public function testIdempotencyKeyPreventsDuplicatePlanAndDoubleCreditCharge(): void
    {
        $creditService = new CreditService();
        $planService   = new PlanService($creditService);
        $userId        = $this->createUser('cr_idem_' . bin2hex(random_bytes(3)));
        $otherUserId   = $this->createUser('cr_idem_other_' . bin2hex(random_bytes(3)));

        $creditService->purchase($userId, 'credits_10', 'momo');
        $creditService->purchase($otherUserId, 'credits_1', 'momo');
        $key = 'idem_test_' . bin2hex(random_bytes(6));

        $payload = [
            'title'           => 'Plan chống bấm trùng',
            'destination'     => 'Nha Trang',
            'type'            => 'resort',
            'visibility'      => 'private',
            'plan_tier'       => 'premium',
            'idempotency_key' => $key,
        ];

        $first  = $planService->create($userId, $payload);
        $second = $planService->create($userId, $payload);

        // Bấm lặp cùng idempotency_key: trả về đúng 1 plan, chỉ trừ đúng 1 lượt, chỉ có 1 dòng sổ cái.
        $this->assertSame((int) $first['id'], (int) $second['id']);
        $this->assertSame(9, $creditService->balance($userId));
        $this->assertSame(1, $this->db->table('plans')->where('owner_id', $userId)->countAllResults());
        $this->assertSame(
            1,
            $this->db->table('credit_ledger')->where('user_id', $userId)->where('type', 'consume_create')->countAllResults()
        );

        // User khác dùng cùng idempotency_key vẫn tạo được plan riêng (UNIQUE theo owner_id + key).
        $otherPlan = $planService->create($otherUserId, $payload);
        $this->assertNotSame((int) $first['id'], (int) $otherPlan['id']);
        $this->assertSame(0, $creditService->balance($otherUserId));

        // DB chặn insert trùng trực tiếp cùng (owner_id, create_idempotency_key).
        $this->assertDbRejected(fn () => $this->db->table('plans')->insert([
            'owner_user_id'           => $userId,
            'owner_id'                => $userId,
            'invite_code'             => 'CD-' . strtoupper(bin2hex(random_bytes(4))),
            'title'                   => 'Trùng khóa DB',
            'destination_source_kind' => 'manual',
            'destination_name'        => 'Nha Trang',
            'destination'             => 'Nha Trang',
            'type'                    => 'resort',
            'plan_tier'               => 'premium',
            'status'                  => 'active',
            'visibility'              => 'private',
            'create_idempotency_key'  => $key,
        ]));

        // Reject plan_tier rác và idempotency_key sai định dạng.
        $this->assertThrowsCode(fn () => $planService->create($userId, [
            'title' => 'Sai tier', 'destination' => 'Huế', 'type' => 'resort', 'plan_tier' => 'vip',
        ]), 422);
        $this->assertThrowsCode(fn () => $planService->create($userId, [
            'title' => 'Sai key', 'destination' => 'Huế', 'type' => 'resort', 'idempotency_key' => 'x',
        ]), 422);
    }

    public function testCreatePlanApiValidationAndFieldErrorsDoNotConsumeCredits(): void
    {
        // Chưa đăng nhập -> 401.
        $guestRes = $this->withBodyFormat('json')->post('/api/plans', [
            'title'       => 'Chưa đăng nhập',
            'destination' => 'Đà Lạt',
            'type'        => 'resort',
        ]);
        $guestRes->assertStatus(401);

        $auth          = $this->createAuthenticatedUser('api_val_' . bin2hex(random_bytes(3)));
        $creditService = new CreditService();
        $creditService->purchase($auth['id'], 'credits_1', 'momo');
        $this->assertSame(1, $creditService->balance($auth['id']));

        // Thiếu title, destination và ngày kết thúc trước ngày bắt đầu -> 422 kèm lỗi từng trường, không trừ lượt.
        $invalidRes = $this->withHeaders([
            'Authorization' => 'Bearer ' . $auth['token'],
        ])->withBodyFormat('json')->post('/api/plans', [
            'title'       => '   ',
            'destination' => '',
            'type'        => 'resort',
            'plan_tier'   => 'premium',
            'start_date'  => '2026-12-25',
            'end_date'    => '2026-12-20',
        ]);
        $invalidRes->assertStatus(422);
        $invalidPayload = json_decode($invalidRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('error', $invalidPayload['status']);
        $this->assertArrayHasKey('title', $invalidPayload['errors']);
        $this->assertArrayHasKey('destination', $invalidPayload['errors']);
        $this->assertArrayHasKey('end_date', $invalidPayload['errors']);
        $this->assertSame(1, $creditService->balance($auth['id']));
        $this->assertSame(0, $this->db->table('plans')->where('owner_id', $auth['id'])->countAllResults());

        // Ngày không tồn tại lịch (2026-02-31) -> 422 lỗi trường start_date.
        $badDateRes = $this->withHeaders([
            'Authorization' => 'Bearer ' . $auth['token'],
        ])->withBodyFormat('json')->post('/api/plans', [
            'title'       => 'Plan ngày sai',
            'destination' => 'Đà Nẵng',
            'type'        => 'resort',
            'plan_tier'   => 'premium',
            'start_date'  => '2026-02-31',
        ]);
        $badDateRes->assertStatus(422);
        $badDatePayload = json_decode($badDateRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayHasKey('start_date', $badDatePayload['errors']);
        $this->assertSame(1, $creditService->balance($auth['id']));
    }

    public function testCreatePlanApiOutOfCreditsIdempotencyHeaderAndTwoTabLimit(): void
    {
        $auth          = $this->createAuthenticatedUser('api_prem_' . bin2hex(random_bytes(3)));
        $creditService = new CreditService();
        $this->assertSame(0, $creditService->balance($auth['id']));

        // 1) Hết lượt (0 lượt) gửi tạo plan Premium -> 409 kèm errors.code = NO_CREDITS, không tạo plan.
        $noCreditRes = $this->withHeaders([
            'Authorization' => 'Bearer ' . $auth['token'],
        ])->withBodyFormat('json')->post('/api/plans', [
            'title'       => 'Plan Premium hết lượt',
            'destination' => 'Phú Quốc',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ]);
        $noCreditRes->assertStatus(409);
        $noCreditPayload = json_decode($noCreditRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('error', $noCreditPayload['status']);
        $this->assertSame(CreditService::ERROR_NO_CREDITS, $noCreditPayload['errors']['code'] ?? null);
        $this->assertSame(0, $creditService->balance($auth['id']));
        $this->assertSame(0, $this->db->table('plans')->where('owner_id', $auth['id'])->countAllResults());

        // 2) Khi hết lượt vẫn tạo được nhiều plan Standard miễn phí (AC-QP-01, BR-31).
        foreach (['Chuyến Standard 1', 'Chuyến Standard 2'] as $stdTitle) {
            $stdRes = $this->withHeaders([
                'Authorization' => 'Bearer ' . $auth['token'],
            ])->withBodyFormat('json')->post('/api/plans', [
                'title'       => $stdTitle,
                'destination' => 'Đà Lạt',
                'type'        => 'resort',
                'visibility'  => 'private',
                'plan_tier'   => 'standard',
            ]);
            $stdRes->assertStatus(201);
        }
        $this->assertSame(0, $creditService->balance($auth['id']));
        $this->assertSame(2, $this->db->table('plans')->where('owner_id', $auth['id'])->where('plan_tier', 'standard')->countAllResults());

        // 3) Mua 1 lượt -> gửi tạo Premium với header Idempotency-Key -> 201, trừ đúng 1 lượt.
        $creditService->purchase($auth['id'], 'credits_1', 'momo');
        $this->assertSame(1, $creditService->balance($auth['id']));

        $idemKey = 'hdr_idem_' . bin2hex(random_bytes(6));
        $premBody = [
            'title'       => 'Chuyến Premium 1 lượt',
            'destination' => 'Nha Trang',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ];

        $firstRes = $this->withHeaders([
            'Authorization'   => 'Bearer ' . $auth['token'],
            'Idempotency-Key' => $idemKey,
        ])->withBodyFormat('json')->post('/api/plans', $premBody);
        $firstRes->assertStatus(201);
        $firstData = json_decode($firstRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR)['data'];
        $this->assertSame('premium', $firstData['plan_tier']);
        $this->assertSame(0, $creditService->balance($auth['id']));

        // 4) Bấm lặp gửi lại cùng header Idempotency-Key -> trả lại đúng plan cũ, không tạo plan mới, không lỗi, không trừ thêm lượt.
        $replayRes = $this->withHeaders([
            'Authorization'   => 'Bearer ' . $auth['token'],
            'Idempotency-Key' => $idemKey,
        ])->withBodyFormat('json')->post('/api/plans', $premBody);
        $replayRes->assertStatus(201);
        $replayData = json_decode($replayRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR)['data'];
        $this->assertSame((int) $firstData['id'], (int) $replayData['id']);
        $this->assertSame(0, $creditService->balance($auth['id']));
        $this->assertSame(1, $this->db->table('plans')->where('owner_id', $auth['id'])->where('plan_tier', 'premium')->countAllResults());
        $this->assertSame(
            1,
            $this->db->table('credit_ledger')->where('user_id', $auth['id'])->where('type', 'consume_create')->countAllResults()
        );

        // 5) Tab thứ hai gửi yêu cầu tạo Premium với khóa khác khi số dư đã về 0 -> 409 NO_CREDITS, số dư giữ 0 không âm.
        $secondTabRes = $this->withHeaders([
            'Authorization'   => 'Bearer ' . $auth['token'],
            'Idempotency-Key' => 'hdr_tab2_' . bin2hex(random_bytes(6)),
        ])->withBodyFormat('json')->post('/api/plans', [
            'title'       => 'Tab 2 vượt số dư',
            'destination' => 'Hội An',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ]);
        $secondTabRes->assertStatus(409);
        $secondTabPayload = json_decode($secondTabRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(CreditService::ERROR_NO_CREDITS, $secondTabPayload['errors']['code'] ?? null);
        $this->assertSame(0, $creditService->balance($auth['id']));
        $this->assertSame(1, $this->db->table('plans')->where('owner_id', $auth['id'])->where('plan_tier', 'premium')->countAllResults());
    }

    private function assertDbRejected(callable $fn): void
    {
        $rejected = false;
        try {
            $result = $fn();
            if ($result === false) {
                $rejected = true;
            }
        } catch (Throwable $e) {
            $rejected = true;
        }
        $this->assertTrue($rejected, 'Ràng buộc DB phải chặn dữ liệu không hợp lệ');
    }

    private function assertThrowsCode(callable $fn, int $expectedCode): void
    {
        $code = null;
        try {
            $fn();
        } catch (Throwable $e) {
            $code = $e->getCode();
        }
        $this->assertSame($expectedCode, $code);
    }

    private function createUser(string $username): int
    {
        $this->db->table('users')->insert([
            'username'   => $username,
            'name'       => $username,
            'role'       => 'user',
            'active'     => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }

    /** @return array{id:int,token:string} */
    private function createAuthenticatedUser(string $username): array
    {
        $userId     = $this->createUser($username);
        $userModel  = model(\CodeIgniter\Shield\Models\UserModel::class);
        $shieldUser = $userModel->findById($userId);
        $rawToken   = $shieldUser->generateAccessToken('api-token')->raw_token;

        return ['id' => $userId, 'token' => $rawToken];
    }
}
