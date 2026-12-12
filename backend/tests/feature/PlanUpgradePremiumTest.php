<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CreditService;
use App\Services\PlanService;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\DatabaseTestCase;
use Throwable;

/**
 * Kiểm thử US-23 (Nâng cấp plan Standard lên Premium — AC-UP-01..12):
 * - Nâng cấp thành công: trừ 1 lượt, ghi sổ consume_upgrade, giữ dữ liệu & ai_messages_used, tạo m×n ô chi phí trống.
 * - Tính quãng đường sau commit (gợi ý mốc khi chưa có mốc; lỗi tính quãng đường không hoàn tác nâng cấp).
 * - Gửi thông báo plan_upgraded cho thành viên active.
 * - Hết lượt (409 NO_CREDITS), nâng cấp lặp/2 tab (409 ALREADY_PREMIUM), một chiều không hạ cấp, phân quyền (401/403/404/409).
 * - Rollback nguyên tử khi lỗi giữa transaction và cạnh tranh 1 lượt cuối giữa tạo mới & nâng cấp.
 */
final class PlanUpgradePremiumTest extends DatabaseTestCase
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
        // Đưa plans.status về 'active' và dọn notifications để rollback migration legacy giữa các test không bị vướng CHECK cũ.
        if (isset($this->db) && $this->db->tableExists('plans')) {
            $this->db->table('plans')->where('status !=', 'active')->update(['status' => 'active']);
        }
        if (isset($this->db) && $this->db->tableExists('notifications')) {
            $this->db->table('notifications')->emptyTable();
        }
        parent::tearDown();
    }

    public function testUpgradeSuccessPreservesDataCreatesBlankSharesNotifiesMembersAndCalculatesDistance(): void
    {
        $creditService = new CreditService();
        $planService   = new PlanService($creditService);

        $owner       = $this->createAuthenticatedUser('up_owner_' . bin2hex(random_bytes(3)));
        $activeUser  = $this->createUser('up_active_' . bin2hex(random_bytes(3)));
        $pendingUser = $this->createUser('up_pending_' . bin2hex(random_bytes(3)));
        $leftUser    = $this->createUser('up_left_' . bin2hex(random_bytes(3)));

        $creditService->purchase($owner['id'], 'credits_1', 'momo');
        $creditService->purchase($owner['id'], 'credits_1', 'momo');
        $creditService->purchase($owner['id'], 'credits_1', 'momo');
        $this->assertSame(3, $creditService->balance($owner['id']));

        // Tạo plan Standard 2 ngày + đặt sẵn 3 tin AI đã dùng (kiểm chứng BR-51 / AC-AI-12).
        $plan = $planService->create($owner['id'], [
            'title'       => 'Hành trình chuẩn bị nâng cấp',
            'destination' => 'Đà Lạt',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
            'start_date'  => '2026-12-20',
            'end_date'    => '2026-12-21',
        ]);
        $planId     = (int) $plan['id'];
        $inviteCode = (string) $plan['invite_code'];
        $route1Id   = (int) $plan['routes'][0]['id'];
        $route2Id   = (int) $plan['routes'][1]['id'];
        $this->db->table('plans')->where('id', $planId)->update(['ai_messages_used' => 3]);

        // Thêm thành viên active, pending và left.
        $planService->requestToJoin($inviteCode, $activeUser);
        $activeMember = $this->db->table('plan_members')
            ->where('plan_id', $planId)->where('user_id', $activeUser)->get()->getRowArray();
        $planService->approveMemberRequest($planId, (int) $activeMember['id'], $owner['id']);

        $planService->requestToJoin($inviteCode, $pendingUser);

        $planService->requestToJoin($inviteCode, $leftUser);
        $leftMember = $this->db->table('plan_members')
            ->where('plan_id', $planId)->where('user_id', $leftUser)->get()->getRowArray();
        $planService->approveMemberRequest($planId, (int) $leftMember['id'], $owner['id']);
        $planService->leavePlan($planId, $leftUser);

        // Route 1: có 2 địa điểm và đã chọn điểm mốc.
        $loc1 = $this->createLocation('Hồ Xuân Hương', 11.940419, 108.458313);
        $loc2 = $this->createLocation('Thung Lũng Tình Yêu', 11.976542, 108.448905);
        $item1 = $planService->addItem($route1Id, $owner['id'], [
            'location_id'    => $loc1,
            'estimated_cost' => 100000,
            'is_anchor'      => 1,
            'travel_mode'    => 'motorbike',
        ]);
        $item2 = $planService->addItem($route1Id, $owner['id'], [
            'location_id'    => $loc2,
            'estimated_cost' => 250000,
            'travel_mode'    => 'motorbike',
        ]);

        // Route 2: có 1 địa điểm nhưng CHƯA chọn điểm mốc -> phải gợi ý chọn mốc (AC-UP-04).
        $loc3 = $this->createLocation('Chợ Đêm Đà Lạt', 11.942802, 108.436995);
        $planService->addItem($route2Id, $owner['id'], [
            'location_id'    => $loc3,
            'estimated_cost' => 150000,
        ]);

        // Trước khi nâng cấp chưa có ô chi phí thực tế.
        $this->assertSame(0, $this->db->table('expense_shares')->where('plan_id', $planId)->countAllResults());

        // Nâng cấp qua HTTP API POST /api/plans/{id}/upgrade.
        $res = $this->postJson('/api/plans/' . $planId . '/upgrade', [], $owner['token']);
        $res->assertStatus(200);

        $body = json_decode($res->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('success', $body['status']);
        $data = $body['data'];

        // AC-UP-01: plan thành Premium, có upgraded_at, trừ 1 lượt, có dòng sổ consume_upgrade.
        $this->assertSame('premium', $data['plan']['plan_tier']);
        $this->assertNotEmpty($data['plan']['upgraded_at']);
        $this->assertSame(2, $data['balance']);
        $this->assertSame(2, $creditService->balance($owner['id']));

        $ledger = $this->db->table('credit_ledger')
            ->where('user_id', $owner['id'])
            ->where('plan_id', $planId)
            ->where('type', 'consume_upgrade')
            ->get()->getResultArray();
        $this->assertCount(1, $ledger);
        $this->assertSame(-1, (int) $ledger[0]['delta']);
        $this->assertSame(2, (int) $ledger[0]['balance_after']);

        // AC-UP-02 & BR-51: giữ nguyên ID, mã mời, routes, items và ai_messages_used.
        $this->assertSame($planId, (int) $data['plan']['id']);
        $this->assertSame($inviteCode, $data['plan']['invite_code']);
        $this->assertCount(2, $data['plan']['routes']);
        $this->assertCount(2, $data['plan']['routes'][0]['items']);
        $this->assertCount(1, $data['plan']['routes'][1]['items']);
        $this->assertSame(3, (int) $data['plan']['ai_messages_used']);

        // AC-UP-03: 2 thành viên active × 3 địa điểm = 6 ô chi phí trống (không sinh cho pending/left).
        $this->assertSame(6, (int) $data['created_expense_shares']);
        $shares = $this->db->table('expense_shares')->where('plan_id', $planId)->get()->getResultArray();
        $this->assertCount(6, $shares);
        foreach ($shares as $share) {
            $this->assertSame('unpaid', $share['status']);
            $this->assertNull($share['amount_owed']);
            $this->assertSame(0, (int) $share['amount_paid']);
            $this->assertNotSame((int) $leftMember['id'], (int) $share['plan_member_id']);
        }

        // AC-UP-04: Route 1 đã tính quãng đường từ điểm mốc; Route 2 được gợi ý chọn mốc.
        $item1Row = $this->db->table('location_items')->where('id', $item1['id'])->get()->getRowArray();
        $item2Row = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $route1Row = $this->db->table('routes')->where('id', $route1Id)->get()->getRowArray();
        $this->assertSame((int) $item1['id'], (int) $route1Row['anchor_item_id']);
        $this->assertSame(0, (int) $item1Row['distance_from_anchor_m']);
        $this->assertGreaterThan(0, (int) $item2Row['distance_from_anchor_m']);
        $this->assertGreaterThan(0, (int) $item2Row['duration_from_anchor_min']);
        $this->assertGreaterThan(0.0, (float) $route1Row['total_distance']);

        $this->assertTrue($data['distance_summary']['needs_anchor_prompt']);
        $this->assertFalse($data['distance_summary']['has_error']);
        $this->assertCount(1, $data['distance_summary']['routes_without_anchor']);
        $this->assertSame($route2Id, (int) $data['distance_summary']['routes_without_anchor'][0]['id']);

        // AC-UP-05: chỉ thành viên active (khác TN) nhận thông báo plan_upgraded.
        $notifs = $this->db->table('notifications')
            ->where('plan_id', $planId)
            ->where('type', 'plan_upgraded')
            ->get()->getResultArray();
        $this->assertCount(1, $notifs);
        $this->assertSame($activeUser, (int) $notifs[0]['recipient_id']);
    }

    public function testUpgradeDistanceCalculationFailureDoesNotRollbackUpgrade(): void
    {
        $creditService = new CreditService();
        $failingDistance = static function (): array {
            throw new \RuntimeException('Dịch vụ tính quãng đường tạm thời gián đoạn');
        };
        $planService = new PlanService($creditService, $failingDistance);

        $ownerId = $this->createUser('up_dist_err_' . bin2hex(random_bytes(3)));
        $creditService->purchase($ownerId, 'credits_1', 'bank');

        $plan = $planService->create($ownerId, [
            'title'       => 'Plan lỗi quãng đường vẫn nâng cấp',
            'destination' => 'Vũng Tàu',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
        ]);
        $planId  = (int) $plan['id'];
        $routeId = (int) $plan['routes'][0]['id'];
        $loc1    = $this->createLocation('Điểm mốc A', 10.34599, 107.08426);
        $loc2    = $this->createLocation('Điểm đến B', 10.35512, 107.09541);

        $planService->addItem($routeId, $ownerId, ['location_id' => $loc1, 'is_anchor' => 1]);
        $planService->addItem($routeId, $ownerId, ['location_id' => $loc2]);

        // AC-UP-09: lỗi tính quãng đường sau commit KHÔNG hoàn tác nâng cấp.
        $result = $planService->upgradeToPremium($planId, $ownerId);
        $this->assertSame('premium', $result['plan']['plan_tier']);
        $this->assertNotEmpty($result['plan']['upgraded_at']);
        $this->assertSame(0, $result['balance']);
        $this->assertSame(0, $creditService->balance($ownerId));
        $this->assertSame(2, $this->db->table('expense_shares')->where('plan_id', $planId)->countAllResults());
        $this->assertTrue($result['distance_summary']['has_error']);
        $this->assertSame('failed', $result['distance_summary']['status']);
        $this->assertCount(1, $result['distance_summary']['failed_routes']);
    }

    public function testUpgradeOutOfCreditsAlreadyPremiumAndOneWayNoDowngrade(): void
    {
        $creditService = new CreditService();
        $planService   = new PlanService($creditService);
        $owner         = $this->createAuthenticatedUser('up_rules_' . bin2hex(random_bytes(3)));

        $plan = $planService->create($owner['id'], [
            'title'       => 'Plan kiểm tra hết lượt và một chiều',
            'destination' => 'Nha Trang',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
        ]);
        $planId = (int) $plan['id'];

        // AC-UP-06: số dư = 0 -> 409 NO_CREDITS, plan vẫn Standard, không sinh ô chi phí.
        $outRes = $this->postJson('/api/plans/' . $planId . '/upgrade', [], $owner['token']);
        $outRes->assertStatus(409);
        $outBody = json_decode($outRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(CreditService::ERROR_NO_CREDITS, $outBody['errors']['code'] ?? null);
        $planRow = $this->db->table('plans')->where('id', $planId)->get()->getRowArray();
        $this->assertSame('standard', $planRow['plan_tier']);
        $this->assertNull($planRow['upgraded_at']);
        $this->assertSame(0, $creditService->balance($owner['id']));

        // Mua 2 lượt -> nâng cấp thành công còn 1 lượt.
        $creditService->purchase($owner['id'], 'credits_1', 'momo');
        $creditService->purchase($owner['id'], 'credits_1', 'momo');
        $okRes = $this->postJson('/api/plans/' . $planId . '/upgrade', [], $owner['token']);
        $okRes->assertStatus(200);
        $this->assertSame(1, $creditService->balance($owner['id']));

        // AC-UP-07: bấm nâng cấp lại (hoặc tab thứ 2) -> 409 ALREADY_PREMIUM, không trừ lượt lần hai.
        $dupRes = $this->postJson('/api/plans/' . $planId . '/upgrade', [], $owner['token']);
        $dupRes->assertStatus(409);
        $dupBody = json_decode($dupRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(PlanService::ERROR_ALREADY_PREMIUM, $dupBody['errors']['code'] ?? null);
        $this->assertSame(1, $creditService->balance($owner['id']));
        $this->assertSame(
            1,
            $this->db->table('credit_ledger')->where('plan_id', $planId)->where('type', 'consume_upgrade')->countAllResults()
        );

        // AC-UP-11: gửi PUT /api/plans/{id} cố đổi plan_tier về standard -> bị bỏ qua, không hạ cấp, không hoàn lượt.
        $downgradeRes = $this->putJson('/api/plans/' . $planId, [
            'title'     => 'Plan giữ nguyên Premium',
            'plan_tier' => 'standard',
        ], $owner['token']);
        $downgradeRes->assertStatus(200);
        $afterPut = $this->db->table('plans')->where('id', $planId)->get()->getRowArray();
        $this->assertSame('premium', $afterPut['plan_tier']);
        $this->assertNotNull($afterPut['upgraded_at']);
        $this->assertSame(1, $creditService->balance($owner['id']));
    }

    public function testUpgradePermissionChecksForGuestMemberHiddenAndDeletedPlans(): void
    {
        $creditService = new CreditService();
        $planService   = new PlanService($creditService);

        $owner  = $this->createAuthenticatedUser('up_perm_own_' . bin2hex(random_bytes(3)));
        $member = $this->createAuthenticatedUser('up_perm_mem_' . bin2hex(random_bytes(3)));
        $creditService->purchase($owner['id'], 'credits_10', 'momo');
        $creditService->purchase($member['id'], 'credits_1', 'momo');

        $plan = $planService->create($owner['id'], [
            'title'       => 'Plan kiểm tra quyền nâng cấp',
            'destination' => 'Huế',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
        ]);
        $planId = (int) $plan['id'];

        $planService->requestToJoin($plan['invite_code'], $member['id']);
        $memberRow = $this->db->table('plan_members')
            ->where('plan_id', $planId)->where('user_id', $member['id'])->get()->getRowArray();
        $planService->approveMemberRequest($planId, (int) $memberRow['id'], $owner['id']);

        // Khách chưa đăng nhập -> 401.
        $guestRes = $this->postJson('/api/plans/' . $planId . '/upgrade', [], null);
        $guestRes->assertStatus(401);

        // AC-UP-10: Thành viên thường (dù có lượt) -> 403 FORBIDDEN_NOT_LEADER, không trừ lượt.
        $memberRes = $this->postJson('/api/plans/' . $planId . '/upgrade', [], $member['token']);
        $memberRes->assertStatus(403);
        $memberBody = json_decode($memberRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(PlanService::ERROR_FORBIDDEN_NOT_LEADER, $memberBody['errors']['code'] ?? null);
        $this->assertSame(1, $creditService->balance($member['id']));

        // AC-UP-10: Plan đang bị admin ẩn (hidden_by_admin) -> 409, không trừ lượt.
        $this->db->table('plans')->where('id', $planId)->update(['status' => 'hidden_by_admin']);
        $hiddenRes = $this->postJson('/api/plans/' . $planId . '/upgrade', [], $owner['token']);
        $hiddenRes->assertStatus(409);
        $this->assertSame(10, $creditService->balance($owner['id']));

        // AC-UP-10: Plan đã xóa mềm (deleted) -> 404, không trừ lượt.
        $this->db->table('plans')->where('id', $planId)->update(['status' => 'deleted']);
        $deletedRes = $this->postJson('/api/plans/' . $planId . '/upgrade', [], $owner['token']);
        $deletedRes->assertStatus(404);
        $this->assertSame(10, $creditService->balance($owner['id']));
    }

    public function testUpgradeRollbackOnMidTransactionErrorAndSingleCreditCompetition(): void
    {
        $realCredits = new CreditService();
        $owner       = $this->createAuthenticatedUser('up_atomic_' . bin2hex(random_bytes(3)));
        $realCredits->purchase($owner['id'], 'credits_1', 'momo');

        $baseService = new PlanService($realCredits);
        $plan1 = $baseService->create($owner['id'], [
            'title'       => 'Plan rollback giữa chừng',
            'destination' => 'Quy Nhơn',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
        ]);
        $plan1Id = (int) $plan1['id'];
        $loc1    = $this->createLocation('Eo Gió', 13.8692, 109.2951);
        $baseService->addItem((int) $plan1['routes'][0]['id'], $owner['id'], ['location_id' => $loc1]);

        // AC-UP-08: Lỗi xảy ra ngay sau khi trừ lượt trong transaction -> hoàn tác toàn bộ.
        $failingCredits = new class () extends CreditService {
            public function consumeForUpgrade(int $userId, int $planId): int
            {
                parent::consumeForUpgrade($userId, $planId);
                throw new \RuntimeException('Lỗi mô phỏng giữa giao dịch nâng cấp', 500);
            }
        };
        $failingService = new PlanService($failingCredits);
        $caughtCode     = null;
        try {
            $failingService->upgradeToPremium($plan1Id, $owner['id']);
        } catch (Throwable $e) {
            $caughtCode = $e->getCode();
        }
        $this->assertSame(500, $caughtCode);
        $this->assertSame(1, $realCredits->balance($owner['id']));
        $plan1Row = $this->db->table('plans')->where('id', $plan1Id)->get()->getRowArray();
        $this->assertSame('standard', $plan1Row['plan_tier']);
        $this->assertNull($plan1Row['upgraded_at']);
        $this->assertSame(0, $this->db->table('expense_shares')->where('plan_id', $plan1Id)->countAllResults());
        $this->assertSame(
            0,
            $this->db->table('credit_ledger')->where('plan_id', $plan1Id)->where('type', 'consume_upgrade')->countAllResults()
        );

        // AC-UP-12: Còn đúng 1 lượt, 2 thao tác (nâng cấp + tạo plan Premium mới) -> chỉ 1 thành công, số dư về 0 không âm.
        $upRes = $this->postJson('/api/plans/' . $plan1Id . '/upgrade', [], $owner['token']);
        $upRes->assertStatus(200);
        $this->assertSame(0, $realCredits->balance($owner['id']));

        $createRes = $this->postJson('/api/plans', [
            'title'       => 'Plan Premium bị chặn vì hết lượt',
            'destination' => 'Phú Quốc',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ], $owner['token']);
        $createRes->assertStatus(409);
        $createBody = json_decode($createRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(CreditService::ERROR_NO_CREDITS, $createBody['errors']['code'] ?? null);
        $this->assertSame(0, $realCredits->balance($owner['id']));

        // Kiểm tra chiều ngược lại: còn 1 lượt -> tạo plan Premium trước, sau đó nâng cấp plan Standard khác bị từ chối 409 NO_CREDITS.
        $realCredits->purchase($owner['id'], 'credits_1', 'momo');
        $plan2 = $baseService->create($owner['id'], [
            'title'       => 'Plan Standard chờ nâng cấp',
            'destination' => 'Cần Thơ',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
        ]);
        $createOk = $this->postJson('/api/plans', [
            'title'       => 'Plan Premium dùng lượt cuối',
            'destination' => 'Sa Pa',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ], $owner['token']);
        $createOk->assertStatus(201);
        $this->assertSame(0, $realCredits->balance($owner['id']));

        $upgradeRejected = $this->postJson('/api/plans/' . $plan2['id'] . '/upgrade', [], $owner['token']);
        $upgradeRejected->assertStatus(409);
        $upgradeRejectedBody = json_decode($upgradeRejected->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(CreditService::ERROR_NO_CREDITS, $upgradeRejectedBody['errors']['code'] ?? null);
        $plan2Row = $this->db->table('plans')->where('id', $plan2['id'])->get()->getRowArray();
        $this->assertSame('standard', $plan2Row['plan_tier']);
        $this->assertSame(0, $realCredits->balance($owner['id']));
    }

    /** Gọi POST JSON với trạng thái authenticator sạch như mỗi request HTTP thực tế. */
    private function postJson(string $path, array $body, ?string $token)
    {
        auth('tokens')->logout();
        $headers = $token !== null ? ['Authorization' => 'Bearer ' . $token] : [];

        return $this->withHeaders($headers)->withBodyFormat('json')->post($path, $body);
    }

    /** Gọi PUT JSON với trạng thái authenticator sạch như mỗi request HTTP thực tế. */
    private function putJson(string $path, array $body, ?string $token)
    {
        auth('tokens')->logout();
        $headers = $token !== null ? ['Authorization' => 'Bearer ' . $token] : [];

        return $this->withHeaders($headers)->withBodyFormat('json')->put($path, $body);
    }

    private function createLocation(string $name, float $lat, float $lng): int
    {
        $this->db->table('locations')->insert([
            'provider'          => 'google',
            'provider_place_id' => 'up_loc_' . bin2hex(random_bytes(5)),
            'name'              => $name,
            'address'           => $name,
            'lat'               => $lat,
            'lng'               => $lng,
            'created_at'        => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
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
