<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ExpenseService;
use App\Services\PlanService;
use Tests\Support\DatabaseTestCase;
use Throwable;

/**
 * Kiểm thử chi phí thực tế cho plan Premium (US-14..17):
 * - Tự động sinh ô chi phí trống (upgrade, duyệt thành viên, thêm địa điểm) + UNIQUE + plan_id khớp.
 * - Sửa tiền & 7 trạng thái + chia đều + cập nhật paid_at + validate số âm/không phải số.
 * - Phát thông báo cost_updated gộp theo group_key cho thành viên active.
 * - Phân quyền xem/sửa (TN / Thành viên active / Người ngoài / Plan Standard).
 * - Không ảnh hưởng bảng chi phí dự tính (estimated_cost).
 */
final class ExpenseServiceTest extends DatabaseTestCase
{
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
        // Dọn notifications để rollback migration cũ (chk_notifications_type) giữa các test không bị vướng plan_upgraded.
        if (isset($this->db) && $this->db->tableExists('notifications')) {
            $this->db->table('notifications')->emptyTable();
        }
        if (isset($this->db) && $this->db->tableExists('expense_shares')) {
            $this->db->table('expense_shares')->emptyTable();
        }
        parent::tearDown();
    }

    public function testBlankSharesGeneratedOnUpgradeApproveAndAddItemWithoutDuplicates(): void
    {
        $planService    = new PlanService();
        $expenseService = new ExpenseService();

        $ownerId   = $this->createUser('exp_owner_' . bin2hex(random_bytes(3)));
        $member1Id = $this->createUser('exp_m1_' . bin2hex(random_bytes(3)));
        $member2Id = $this->createUser('exp_m2_' . bin2hex(random_bytes(3)));
        $this->db->table('users')->where('id', $ownerId)->update(['premium_credits' => 2]);

        $plan = $planService->create($ownerId, [
            'title'       => 'Chuyến đi kiểm thử sinh ô chi phí',
            'destination' => 'Đà Lạt',
            'type'        => 'resort',
            'visibility'  => 'private',
        ]);
        $planId  = (int) $plan['id'];
        $routeId = (int) $plan['routes'][0]['id'];

        $loc1  = $this->createLocation('Địa điểm 1');
        $item1 = $planService->addItem($routeId, $ownerId, [
            'location_id'    => $loc1,
            'estimated_cost' => 150000,
        ]);

        // Duyệt member1 trước khi nâng cấp Premium -> chưa có ô chi phí vì còn là Standard.
        $planService->requestToJoin($plan['invite_code'], $member1Id);
        $m1Row = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $member1Id)->get()->getRowArray();
        $planService->approveMemberRequest($planId, (int) $m1Row['id'], $ownerId);
        $this->assertSame(0, $this->db->table('expense_shares')->where('plan_id', $planId)->countAllResults());

        // 1) Nâng cấp Standard -> Premium: tự sinh 2 thành viên active × 1 địa điểm = 2 ô trống.
        $planService->upgradeToPremium($planId, $ownerId);
        $sharesAfterUpgrade = $this->db->table('expense_shares')->where('plan_id', $planId)->get()->getResultArray();
        $this->assertCount(2, $sharesAfterUpgrade);
        foreach ($sharesAfterUpgrade as $share) {
            $this->assertSame($planId, (int) $share['plan_id']);
            $this->assertSame('unpaid', $share['status']);
            $this->assertNull($share['amount_owed']);
            $this->assertSame(0, (int) $share['amount_paid']);
            $this->assertNull($share['paid_at']);
        }

        // 2) Duyệt thành viên mới (member2) vào plan Premium -> thêm 1 ô cho member2 ở item1.
        $planService->requestToJoin($plan['invite_code'], $member2Id);
        $m2Row = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $member2Id)->get()->getRowArray();
        $planService->approveMemberRequest($planId, (int) $m2Row['id'], $ownerId);
        $this->assertSame(3, $this->db->table('expense_shares')->where('plan_id', $planId)->countAllResults());

        // 3) Thêm địa điểm mới (item2) vào route của plan Premium -> thêm 3 ô cho 3 thành viên active.
        $loc2  = $this->createLocation('Địa điểm 2');
        $item2 = $planService->addItem($routeId, $ownerId, [
            'location_id'    => $loc2,
            'estimated_cost' => 200000,
        ]);
        $this->assertSame(6, $this->db->table('expense_shares')->where('plan_id', $planId)->countAllResults());
        $item2Shares = $this->db->table('expense_shares')->where('location_item_id', $item2['id'])->get()->getResultArray();
        $this->assertCount(3, $item2Shares);
        foreach ($item2Shares as $share) {
            $this->assertSame($planId, (int) $share['plan_id']);
            $this->assertNull($share['amount_owed']);
            $this->assertSame('unpaid', $share['status']);
        }

        // Gọi lại đảm bảo idempotent, không tạo trùng (plan_member_id, location_item_id).
        $this->assertSame(0, $expenseService->ensureBlankSharesForPlan($planId));
        $this->assertSame(0, $expenseService->ensureBlankSharesForMember($planId, (int) $m2Row['id']));
        $this->assertSame(0, $expenseService->ensureBlankSharesForItem($planId, (int) $item1['id']));
        $this->assertSame(6, $this->db->table('expense_shares')->where('plan_id', $planId)->countAllResults());
    }

    public function testUpdateSharesAllStatusesSplitEvenlyValidationAndGroupedNotifications(): void
    {
        $planService    = new PlanService();
        $expenseService = new ExpenseService();

        $ownerId   = $this->createUser('exp2_owner_' . bin2hex(random_bytes(3)));
        $member1Id = $this->createUser('exp2_m1_' . bin2hex(random_bytes(3)));
        $member2Id = $this->createUser('exp2_m2_' . bin2hex(random_bytes(3)));
        $this->db->table('users')->where('id', $ownerId)->update(['premium_credits' => 1]);

        $plan = $planService->create($ownerId, [
            'title'       => 'Plan Premium chi phí thực tế',
            'destination' => 'Nha Trang',
            'type'        => 'resort',
            'visibility'  => 'public',
            'plan_tier'   => 'premium',
        ]);
        $planId  = (int) $plan['id'];
        $routeId = (int) $plan['routes'][0]['id'];

        foreach ([$member1Id, $member2Id] as $uid) {
            $planService->requestToJoin($plan['invite_code'], $uid);
            $row = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $uid)->get()->getRowArray();
            $planService->approveMemberRequest($planId, (int) $row['id'], $ownerId);
        }

        $loc1  = $this->createLocation('Khách sạn');
        $loc2  = $this->createLocation('Nhà hàng');
        $item1 = $planService->addItem($routeId, $ownerId, ['location_id' => $loc1, 'estimated_cost' => 300000]);
        $item2 = $planService->addItem($routeId, $ownerId, ['location_id' => $loc2, 'estimated_cost' => 120000]);

        // Chia đều 1.000.000đ cho 3 người ở Khách sạn -> 333.334, 333.333, 333.333.
        $afterSplit = $expenseService->splitItemEvenly($planId, (int) $item1['id'], $ownerId, ['actual_cost' => 1000000]);
        $this->assertSame(1000000, $afterSplit['summary']['actual_total_cost']);
        $this->assertSame(1000000, $afterSplit['summary']['total_owed']);
        $this->assertSame(0, $afterSplit['summary']['collected']);
        $this->assertSame(1000000, $afterSplit['summary']['outstanding']);

        $item1Shares = array_values(array_filter(
            $afterSplit['shares'],
            static fn (array $s): bool => $s['location_item_id'] === (int) $item1['id']
        ));
        $this->assertCount(3, $item1Shares);
        $this->assertSame(1000000, array_sum(array_column($item1Shares, 'amount_owed')));

        // Cập nhật item1: share[0] = paid, share[1] = short (paid 100.000), share[2] = advanced (paid 500.000).
        $s0 = $item1Shares[0];
        $s1 = $item1Shares[1];
        $s2 = $item1Shares[2];

        $expenseService->updateShare($planId, $s0['id'], $ownerId, ['status' => 'paid']);
        $expenseService->updateShare($planId, $s1['id'], $ownerId, ['status' => 'short', 'amount_paid' => 100000]);
        $afterItem1 = $expenseService->updateShare($planId, $s2['id'], $ownerId, ['status' => 'advanced', 'amount_paid' => 500000]);

        // Kiểm tra paid_at được cập nhật cho paid/short/advanced.
        foreach ([$s0['id'], $s1['id'], $s2['id']] as $sid) {
            $dbRow = $this->db->table('expense_shares')->where('id', $sid)->get()->getRowArray();
            $this->assertNotNull($dbRow['paid_at']);
        }

        // Kiểm tra tổng hợp item1 theo SPEC §8:
        // collected = 333.334 (paid) + 100.000 (short) + 333.333 (min(500.000, 333.333)) = 766.667
        // outstanding = 333.333 - 100.000 = 233.333
        // refund_due_total = 500.000 - 333.333 = 166.667
        $this->assertSame(766667, $afterItem1['summary']['collected']);
        $this->assertSame(233333, $afterItem1['summary']['outstanding']);
        $this->assertSame(166667, $afterItem1['summary']['refund_due_total']);
        $this->assertSame($afterItem1['summary']['total_owed'], $afterItem1['summary']['collected'] + $afterItem1['summary']['outstanding']);

        // Kiểm tra item2: Chia đều 300.000đ -> 100k/người; share[0] bao share[1], share[2] miễn phí.
        $afterSplit2 = $expenseService->splitItemEvenly($planId, (int) $item2['id'], $ownerId, ['actual_cost' => 300000]);
        $item2Shares = array_values(array_filter(
            $afterSplit2['shares'],
            static fn (array $s): bool => $s['location_item_id'] === (int) $item2['id']
        ));
        $expenseService->updateShare($planId, $item2Shares[0]['id'], $ownerId, [
            'status'            => 'covers_other',
            'covered_share_ids' => [$item2Shares[1]['id']],
        ]);
        $finalData = $expenseService->updateShare($planId, $item2Shares[2]['id'], $ownerId, [
            'status' => 'waived',
        ]);

        // Ô covers_other có amount_paid = 100k + 100k = 200k; ô covered có amount_paid = 0 và covered_by_share_id = covers_other.id.
        $coverRow   = $this->db->table('expense_shares')->where('id', $item2Shares[0]['id'])->get()->getRowArray();
        $coveredRow = $this->db->table('expense_shares')->where('id', $item2Shares[1]['id'])->get()->getRowArray();
        $waivedRow  = $this->db->table('expense_shares')->where('id', $item2Shares[2]['id'])->get()->getRowArray();
        $this->assertSame('covers_other', $coverRow['status']);
        $this->assertSame(200000, (int) $coverRow['amount_paid']);
        $this->assertSame('covered', $coveredRow['status']);
        $this->assertSame(0, (int) $coveredRow['amount_paid']);
        $this->assertSame((int) $item2Shares[0]['id'], (int) $coveredRow['covered_by_share_id']);
        $this->assertSame('waived', $waivedRow['status']);
        $this->assertSame(0, (int) $waivedRow['amount_owed']);

        // Tổng toàn plan: collected + outstanding === total_owed (1.000.000 + 200.000 = 1.200.000).
        $this->assertSame(1200000, $finalData['summary']['total_owed']);
        $this->assertSame(966667, $finalData['summary']['collected']);
        $this->assertSame(233333, $finalData['summary']['outstanding']);

        // Validate chặt: số âm hoặc chuỗi không phải số bị từ chối và GIỮ NGUYÊN dữ liệu cũ.
        foreach ([-1000, 'khong_phai_so', 12.5] as $badValue) {
            $rejected = false;
            try {
                $expenseService->updateShare($planId, $s0['id'], $ownerId, ['amount_owed' => $badValue]);
            } catch (Throwable $e) {
                $rejected = $e->getCode() === 422;
            }
            $this->assertTrue($rejected);
        }
        $unchanged = $this->db->table('expense_shares')->where('id', $s0['id'])->get()->getRowArray();
        $this->assertSame($s0['amount_owed'], (int) $unchanged['amount_owed']);

        // Kiểm tra covers_other không chọn thành viên được bao bị từ chối.
        $blockedEmptyCover = false;
        try {
            $expenseService->updateShare($planId, $s0['id'], $ownerId, ['status' => 'covers_other', 'covered_share_ids' => []]);
        } catch (Throwable $e) {
            $blockedEmptyCover = $e->getCode() === 422;
        }
        $this->assertTrue($blockedEmptyCover);

        // Kiểm tra bảng chi phí dự tính (estimated_cost) hoàn toàn KHÔNG bị thay đổi.
        $costSummary = $planService->costSummary($planId, $ownerId);
        $this->assertSame(420000, $costSummary['estimated_total_cost']);

        // Kiểm tra thông báo cost_updated được gửi cho thành viên active (không gửi cho TN) và gộp theo group_key.
        $ownerNotifs = $this->db->table('notifications')->where('recipient_id', $ownerId)->where('type', 'cost_updated')->countAllResults();
        $this->assertSame(0, $ownerNotifs);
        foreach ([$member1Id, $member2Id] as $uid) {
            $notifs = $this->db->table('notifications')
                ->where('recipient_id', $uid)
                ->where('type', 'cost_updated')
                ->where('plan_id', $planId)
                ->get()->getResultArray();
            $this->assertCount(1, $notifs, 'Thông báo cost_updated phải được gộp theo group_key');
            $this->assertSame('cost_updated:' . $planId . ':' . $uid, $notifs[0]['group_key']);
            $this->assertGreaterThan(1, (int) $notifs[0]['count']);
        }
    }

    public function testPermissionsForLeaderMemberOutsiderAndStandardPlan(): void
    {
        $planService    = new PlanService();
        $expenseService = new ExpenseService();

        $ownerId    = $this->createUser('perm_owner_' . bin2hex(random_bytes(3)));
        $memberId   = $this->createUser('perm_mem_' . bin2hex(random_bytes(3)));
        $outsiderId = $this->createUser('perm_out_' . bin2hex(random_bytes(3)));
        $this->db->table('users')->where('id', $ownerId)->update(['premium_credits' => 1]);

        // Plan Standard: cả TN lẫn thành viên đều không truy cập chi phí thực tế.
        $standardPlan = $planService->create($ownerId, [
            'title'       => 'Plan Standard',
            'destination' => 'Huế',
            'type'        => 'culture',
            'visibility'  => 'public',
            'plan_tier'   => 'standard',
        ]);
        $this->assertDenied(fn () => $expenseService->getActualExpenses((int) $standardPlan['id'], $ownerId), 403);

        // Plan Premium công khai:
        $premiumPlan = $planService->create($ownerId, [
            'title'       => 'Plan Premium phân quyền',
            'destination' => 'Phú Quốc',
            'type'        => 'resort',
            'visibility'  => 'public',
            'plan_tier'   => 'premium',
        ]);
        $planId = (int) $premiumPlan['id'];
        $locId  = $this->createLocation('Bãi Sao');
        $item   = $planService->addItem((int) $premiumPlan['routes'][0]['id'], $ownerId, ['location_id' => $locId, 'estimated_cost' => 50000]);

        $planService->requestToJoin($premiumPlan['invite_code'], $memberId);
        $memberRow = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $memberId)->get()->getRowArray();
        $planService->approveMemberRequest($planId, (int) $memberRow['id'], $ownerId);

        // 1) Người ngoài (dù plan public): bị chặn xem & sửa (403).
        $this->assertDenied(fn () => $expenseService->getActualExpenses($planId, $outsiderId), 403);

        // 2) Thành viên active: được xem bảng của tất cả thành viên (can_edit=false), nhưng bị chặn sửa (403).
        $memberView = $expenseService->getActualExpenses($planId, $memberId);
        $this->assertFalse($memberView['can_edit']);
        $this->assertCount(2, $memberView['members']);
        $shareId = $memberView['shares'][0]['id'];
        $this->assertDenied(fn () => $expenseService->updateShare($planId, $shareId, $memberId, ['amount_owed' => 50000]), 403);
        $this->assertDenied(fn () => $expenseService->updateItemActualCost($planId, (int) $item['id'], $memberId, ['actual_cost' => 100000]), 403);
        $this->assertDenied(fn () => $expenseService->splitItemEvenly($planId, (int) $item['id'], $memberId, ['actual_cost' => 100000]), 403);

        // 3) Trưởng nhóm: xem (can_edit=true) và sửa thành công.
        $ownerView = $expenseService->getActualExpenses($planId, $ownerId);
        $this->assertTrue($ownerView['can_edit']);
        $updated = $expenseService->updateShare($planId, $shareId, $ownerId, ['amount_owed' => 80000, 'status' => 'paid']);
        $this->assertSame(80000, $updated['summary']['collected']);
    }

    private function assertDenied(callable $fn, int $expectedCode): void
    {
        $code = null;
        try {
            $fn();
        } catch (Throwable $e) {
            $code = $e->getCode();
        }
        $this->assertSame($expectedCode, $code);
    }

    private function createLocation(string $name): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('locations')->insert([
            'provider'          => 'google',
            'provider_place_id' => 'exp-test-' . bin2hex(random_bytes(5)),
            'name'              => $name,
            'address'           => 'Việt Nam',
            'created_at'        => $now,
            'updated_at'        => $now,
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
}
