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
        $initialExpenses = $expenseService->getActualExpenses($planId, $ownerId);
        $item2Initial = array_values(array_filter(
            $initialExpenses['items'],
            static fn (array $item): bool => (int) $item['id'] === (int) $item2['id']
        ))[0];
        // Thêm địa điểm mới không truyền actual_cost -> giữ NULL, ô trống unpaid (không trộn estimated_cost và không thành waived).
        $this->assertNull($item1['actual_cost']);
        $this->assertNull($item2['actual_cost']);
        $this->assertSame(0, $item2Initial['total_owed']);
        $this->assertSame(3, $item2Initial['unentered_count']);
        foreach ($initialExpenses['shares'] as $blankShare) {
            $this->assertSame('unpaid', $blankShare['status']);
            $this->assertNull($blankShare['amount_owed']);
        }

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

        // Từ chối advanced với số tiền ứng < số tiền phải đóng.
        $this->assertDenied(
            fn () => $expenseService->updateShare($planId, $s2['id'], $ownerId, ['status' => 'advanced', 'amount_paid' => 100000]),
            422
        );

        $expenseService->updateShare($planId, $s0['id'], $ownerId, ['status' => 'paid']);
        $afterPaid = $expenseService->getActualExpenses($planId, $ownerId);
        $item1AfterPaid = array_values(array_filter(
            $afterPaid['items'],
            static fn (array $item): bool => (int) $item['id'] === (int) $item1['id']
        ))[0];
        $this->assertSame(1000000, $item1AfterPaid['actual_cost']);
        $expenseService->updateShare($planId, $s1['id'], $ownerId, ['status' => 'short', 'amount_paid' => 100000]);
        $afterItem1 = $expenseService->updateShare($planId, $s2['id'], $ownerId, ['status' => 'advanced', 'amount_paid' => 500000]);

        // Kiểm tra paid_at và trạng thái advanced được giữ nguyên sau getActualExpenses().
        foreach ([$s0['id'], $s1['id'], $s2['id']] as $sid) {
            $dbRow = $this->db->table('expense_shares')->where('id', $sid)->get()->getRowArray();
            $this->assertNotNull($dbRow['paid_at']);
        }
        $s2Response = array_values(array_filter(
            $afterItem1['shares'],
            static fn (array $s): bool => $s['id'] === $s2['id']
        ))[0];
        $this->assertSame('advanced', $s2Response['status']);
        $this->assertSame(166667, $s2Response['refund_due']);
        $this->assertNotNull($s2Response['paid_at']);

        // Theo SPEC §8:
        // Item1 collected = 333.334 (paid) + 100.000 (short) + 333.333 (min của advanced) = 766.667;
        // Item1 outstanding = 233.333 (phần thiếu của s1);
        // Item1 refund_due = 500.000 - 333.333 = 166.667;
        // Item1 total_paid_raw = 333.334 + 100.000 + 500.000 = 933.334 = collected + refund_due.
        $this->assertSame(766667, $afterItem1['summary']['collected']);
        $this->assertSame(233333, $afterItem1['summary']['outstanding']);
        $this->assertSame(166667, $afterItem1['summary']['refund_due_total']);
        $this->assertSame(933334, $afterItem1['summary']['total_paid_raw']);
        $this->assertSame($afterItem1['summary']['total_owed'], $afterItem1['summary']['collected'] + $afterItem1['summary']['outstanding']);
        $this->assertSame($afterItem1['summary']['total_paid_raw'], $afterItem1['summary']['collected'] + $afterItem1['summary']['refund_due_total']);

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

        // Ô covers_other có amount_owed = 100k (phần riêng), amount_paid = 200k (100k + 100k);
        // ô covered giữ nguyên amount_owed = 100k, amount_paid = 0, và trả về đúng trạng thái qua API!
        $coverRow   = $this->db->table('expense_shares')->where('id', $item2Shares[0]['id'])->get()->getRowArray();
        $coveredRow = $this->db->table('expense_shares')->where('id', $item2Shares[1]['id'])->get()->getRowArray();
        $waivedRow  = $this->db->table('expense_shares')->where('id', $item2Shares[2]['id'])->get()->getRowArray();
        $this->assertSame('covers_other', $coverRow['status']);
        $this->assertSame(100000, (int) $coverRow['amount_owed']);
        $this->assertSame(200000, (int) $coverRow['amount_paid']);
        $this->assertSame('covered', $coveredRow['status']);
        $this->assertSame(100000, (int) $coveredRow['amount_owed']);
        $this->assertSame(0, (int) $coveredRow['amount_paid']);
        $this->assertSame((int) $item2Shares[0]['id'], (int) $coveredRow['covered_by_share_id']);
        $this->assertSame('waived', $waivedRow['status']);
        $this->assertSame(0, (int) $waivedRow['amount_owed']);

        // Đảm bảo getActualExpenses() bảo toàn covers_other, covered, covered_share_ids và covered_by_share_id.
        $coverRes = array_values(array_filter(
            $finalData['shares'],
            static fn (array $s): bool => $s['id'] === $item2Shares[0]['id']
        ))[0];
        $coveredRes = array_values(array_filter(
            $finalData['shares'],
            static fn (array $s): bool => $s['id'] === $item2Shares[1]['id']
        ))[0];
        $this->assertSame('covers_other', $coverRes['status']);
        $this->assertSame([$item2Shares[1]['id']], $coverRes['covered_share_ids']);
        $this->assertSame(200000, $coverRes['amount_paid']);
        $this->assertSame('covered', $coveredRes['status']);
        $this->assertSame($item2Shares[0]['id'], $coveredRes['covered_by_share_id']);
        $this->assertSame(100000, $coveredRes['amount_owed']);

        // Tổng toàn plan: Item1 (1.000.000) + Item2 (200.000 sau khi share[2] miễn phí) = 1.200.000.
        // collected = 766.667 + 200.000 = 966.667; outstanding = 233.333; refund_due = 166.667.
        $this->assertSame(1200000, $finalData['summary']['actual_total_cost']);
        $this->assertSame(1200000, $finalData['summary']['total_owed']);
        $this->assertSame(966667, $finalData['summary']['collected']);
        $this->assertSame(233333, $finalData['summary']['outstanding']);
        $this->assertSame(166667, $finalData['summary']['refund_due_total']);
        $this->assertSame(1133334, $finalData['summary']['total_paid_raw']);
        $this->assertSame($finalData['summary']['total_owed'], $finalData['summary']['collected'] + $finalData['summary']['outstanding']);
        $this->assertSame($finalData['summary']['total_paid_raw'], $finalData['summary']['collected'] + $finalData['summary']['refund_due_total']);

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

        // Bao/Được bao bắt buộc cả người bao và người được bao đã có amount_owed (không tự gán 0 hay nhân 2).
        $this->db->table('expense_shares')->where('id', $s0['id'])->update(['amount_owed' => null]);
        $this->assertDenied(
            fn () => $expenseService->updateShare($planId, $s0['id'], $ownerId, [
                'status'            => 'covers_other',
                'covered_share_ids' => [$s1['id']],
            ]),
            422
        );

        $this->db->table('expense_shares')->where('id', $s0['id'])->update(['amount_owed' => 333334]);
        $this->db->table('expense_shares')->where('id', $s1['id'])->update([
            'amount_owed'         => null,
            'status'              => 'unpaid',
            'covered_by_share_id' => null,
        ]);
        $this->assertDenied(
            fn () => $expenseService->updateShare($planId, $s0['id'], $ownerId, [
                'status'            => 'covers_other',
                'covered_share_ids' => [$s1['id']],
            ]),
            422
        );

        // Khi cả hai có số tiền: chuyển s1 sang covered (qua chiều ngược) -> giữ nguyên owed của s1 và cộng vào amount_paid của s0.
        $this->db->table('expense_shares')->where('id', $s0['id'])->update(['amount_owed' => 100000, 'status' => 'paid', 'amount_paid' => 100000]);
        $expenseService->updateShare($planId, $s1['id'], $ownerId, [
            'amount_owed'         => 150000,
            'status'              => 'covered',
            'covered_by_share_id' => $s0['id'],
        ]);
        $coveredAfter = $this->db->table('expense_shares')->where('id', $s1['id'])->get()->getRowArray();
        $payerAfter   = $this->db->table('expense_shares')->where('id', $s0['id'])->get()->getRowArray();
        $this->assertSame('covered', $coveredAfter['status']);
        $this->assertSame(150000, (int) $coveredAfter['amount_owed']);
        $this->assertSame(0, (int) $coveredAfter['amount_paid']);
        $this->assertSame('covers_other', $payerAfter['status']);
        $this->assertSame(100000, (int) $payerAfter['amount_owed']);
        $this->assertSame(250000, (int) $payerAfter['amount_paid']);

        // Khi gỡ bao (chuyển s0 về paid): s1 quay về unpaid và VẪN GIỮ nguyên amount_owed = 150.000đ.
        $expenseService->updateShare($planId, $s0['id'], $ownerId, ['status' => 'paid']);
        $releasedChild = $this->db->table('expense_shares')->where('id', $s1['id'])->get()->getRowArray();
        $this->assertSame('unpaid', $releasedChild['status']);
        $this->assertSame(150000, (int) $releasedChild['amount_owed']);
        $this->assertNull($releasedChild['covered_by_share_id']);

        // Chia tiền 0đ: đặt các thành viên active thành waived, còn lưu tổng 0đ không ép sửa ô trái ý TN.
        $zeroLocation = $this->createLocation('Địa điểm miễn phí');
        $zeroItem = $planService->addItem($routeId, $ownerId, [
            'location_id'    => $zeroLocation,
            'estimated_cost' => 0,
        ]);
        $afterZeroSplit = $expenseService->splitItemEvenly($planId, (int) $zeroItem['id'], $ownerId, ['actual_cost' => 0]);
        $zeroShares = array_values(array_filter(
            $afterZeroSplit['shares'],
            static fn (array $share): bool => (int) $share['location_item_id'] === (int) $zeroItem['id']
        ));
        $this->assertCount(3, $zeroShares);
        foreach ($zeroShares as $share) {
            $this->assertSame('waived', $share['status']);
            $this->assertSame(0, (int) $share['amount_owed']);
        }

        // Địa điểm trùng location_id ở 2 điểm dừng vẫn được giữ độc lập 2 cột trên bảng chi phí thực tế.
        $dupItem = $planService->addItem($routeId, $ownerId, [
            'location_id'    => $loc2,
            'estimated_cost' => 80000,
        ]);
        $afterDup = $expenseService->getActualExpenses($planId, $ownerId);
        $loc2Items = array_values(array_filter(
            $afterDup['items'],
            static fn (array $item): bool => (int) $item['location_id'] === (int) $loc2
        ));
        $this->assertCount(2, $loc2Items);
        $this->assertNotSame($loc2Items[0]['id'], $loc2Items[1]['id']);
        $this->assertSame((int) $dupItem['id'], (int) $loc2Items[1]['id']);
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

    public function testMyMembershipAndUnsettledCostWarningsInDetailMembersAndMine(): void
    {
        $planService    = new PlanService();
        $expenseService = new ExpenseService();

        $ownerId    = $this->createUser('br20_owner_' . bin2hex(random_bytes(3)));
        $memberId   = $this->createUser('br20_mem_' . bin2hex(random_bytes(3)));
        $outsiderId = $this->createUser('br20_out_' . bin2hex(random_bytes(3)));
        $this->db->table('users')->where('id', $ownerId)->update(['premium_credits' => 1]);

        $plan = $planService->create($ownerId, [
            'title'       => 'Plan Premium cảnh báo tất toán',
            'destination' => 'Quy Nhơn',
            'type'        => 'resort',
            'visibility'  => 'public',
            'plan_tier'   => 'premium',
        ]);
        $planId = (int) $plan['id'];
        $locId  = $this->createLocation('Điểm dừng 1');
        $planService->addItem((int) $plan['routes'][0]['id'], $ownerId, ['location_id' => $locId, 'estimated_cost' => 100000]);

        $planService->requestToJoin($plan['invite_code'], $memberId);
        $memberRow = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $memberId)->get()->getRowArray();
        $memberRowId = (int) $memberRow['id'];
        $planService->approveMemberRequest($planId, $memberRowId, $ownerId);

        // Khách và người ngoài không có my_membership.
        $this->assertNull($planService->detail($planId, null)['my_membership']);
        $this->assertNull($planService->detail($planId, $outsiderId)['my_membership']);

        // Thành viên active mới được duyệt có ô trống (amount_owed NULL, unpaid) -> has_unsettled_costs = true.
        $memberDetail = $planService->detail($planId, $memberId);
        $this->assertSame([
            'id'                  => $memberRowId,
            'role'                => 'thanh_vien',
            'status'              => 'active',
            'has_unsettled_costs' => true,
        ], $memberDetail['my_membership']);

        $membersPayload = $planService->members($planId, $ownerId);
        $memberInList   = array_values(array_filter(
            $membersPayload['members'],
            static fn (array $m): bool => $m['id'] === $memberRowId
        ))[0];
        $this->assertTrue($memberInList['has_unsettled_costs']);

        $joinedList = $planService->mine($memberId)['joined'];
        $this->assertTrue($joinedList[0]['has_unsettled_costs']);

        // Sau khi đóng đủ (paid) -> has_unsettled_costs = false ở cả detail(), members() và mine().
        $memberShare = $this->db->table('expense_shares')->where('plan_member_id', $memberRowId)->get()->getRowArray();
        $expenseService->updateShare($planId, (int) $memberShare['id'], $ownerId, [
            'amount_owed' => 100000,
            'status'      => 'paid',
        ]);
        $this->assertFalse($planService->detail($planId, $memberId)['my_membership']['has_unsettled_costs']);
        $membersAfterPaid = $planService->members($planId, $ownerId)['members'];
        $memberAfterPaid  = array_values(array_filter(
            $membersAfterPaid,
            static fn (array $m): bool => $m['id'] === $memberRowId
        ))[0];
        $this->assertFalse($memberAfterPaid['has_unsettled_costs']);
        $this->assertFalse($planService->mine($memberId)['joined'][0]['has_unsettled_costs']);

        // Đổi sang short -> has_unsettled_costs trở lại true.
        $expenseService->updateShare($planId, (int) $memberShare['id'], $ownerId, [
            'amount_owed' => 100000,
            'amount_paid' => 40000,
            'status'      => 'short',
        ]);
        $this->assertTrue($planService->detail($planId, $memberId)['my_membership']['has_unsettled_costs']);

        // Plan Standard: has_unsettled_costs luôn false dù là thành viên active.
        $stdPlan = $planService->create($ownerId, [
            'title'       => 'Plan Standard không cảnh báo',
            'destination' => 'Cần Thơ',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'standard',
        ]);
        $planService->requestToJoin($stdPlan['invite_code'], $memberId);
        $stdMember = $this->db->table('plan_members')->where('plan_id', $stdPlan['id'])->where('user_id', $memberId)->get()->getRowArray();
        $planService->approveMemberRequest((int) $stdPlan['id'], (int) $stdMember['id'], $ownerId);
        $stdDetail = $planService->detail((int) $stdPlan['id'], $memberId);
        $this->assertSame('active', $stdDetail['my_membership']['status']);
        $this->assertFalse($stdDetail['my_membership']['has_unsettled_costs']);
    }

    public function testMemberDepartureWithoutTransactionsDeletesSharesAndRecalculatesCoversOther(): void
    {
        $planService    = new PlanService();
        $expenseService = new ExpenseService();

        $ownerId   = $this->createUser('accp06_owner_' . bin2hex(random_bytes(3)));
        $memberAId = $this->createUser('accp06_mA_' . bin2hex(random_bytes(3)));
        $memberBId = $this->createUser('accp06_mB_' . bin2hex(random_bytes(3)));
        $this->db->table('users')->where('id', $ownerId)->update(['premium_credits' => 1]);

        $plan = $planService->create($ownerId, [
            'title'       => 'Plan AC-CP-06 chưa có giao dịch',
            'destination' => 'Đà Nẵng',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ]);
        $planId  = (int) $plan['id'];
        $routeId = (int) $plan['routes'][0]['id'];

        $memberRows = [];
        foreach ([$memberAId, $memberBId] as $uid) {
            $planService->requestToJoin($plan['invite_code'], $uid);
            $row = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $uid)->get()->getRowArray();
            $planService->approveMemberRequest($planId, (int) $row['id'], $ownerId);
            $memberRows[$uid] = (int) $row['id'];
        }
        $ownerMemberRow = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $ownerId)->get()->getRowArray();
        $ownerMemberId  = (int) $ownerMemberRow['id'];

        $item1 = $planService->addItem($routeId, $ownerId, ['location_id' => $this->createLocation('Điểm A'), 'estimated_cost' => 100000]);
        $item2 = $planService->addItem($routeId, $ownerId, ['location_id' => $this->createLocation('Điểm B'), 'estimated_cost' => 50000]);

        // Item 1 (300k): chia đều 100k/người; Trưởng nhóm bao cả Member A và Member B (amount_paid = 300k).
        $expenseService->splitItemEvenly($planId, (int) $item1['id'], $ownerId, ['actual_cost' => 300000]);
        $item1Shares = $this->sharesByMember($planId, (int) $item1['id']);
        $expenseService->updateShare($planId, (int) $item1Shares[$ownerMemberId]['id'], $ownerId, [
            'status'            => 'covers_other',
            'covered_share_ids' => [(int) $item1Shares[$memberRows[$memberAId]]['id'], (int) $item1Shares[$memberRows[$memberBId]]['id']],
        ]);

        // Item 2 (150k): chia đều 50k/người; Member A unpaid, Member B waived.
        $expenseService->splitItemEvenly($planId, (int) $item2['id'], $ownerId, ['actual_cost' => 150000]);
        $item2Shares = $this->sharesByMember($planId, (int) $item2['id']);
        $expenseService->updateShare($planId, (int) $item2Shares[$memberRows[$memberBId]]['id'], $ownerId, ['status' => 'waived']);

        // 1) Member A rời plan (chỉ có covered + unpaid -> chưa phát sinh giao dịch): xóa toàn bộ ô của A.
        $leaveResult = $planService->leavePlan($planId, $memberAId);
        $this->assertFalse($leaveResult['preserved_expenses']);
        $this->assertSame(0, $this->db->table('expense_shares')->where('plan_member_id', $memberRows[$memberAId])->countAllResults());

        // Ô covers_other của Trưởng nhóm tại Item 1 giảm từ 300k xuống 200k (còn bao Member B).
        $ownerItem1AfterA = $this->db->table('expense_shares')->where('id', $item1Shares[$ownerMemberId]['id'])->get()->getRowArray();
        $this->assertSame('covers_other', $ownerItem1AfterA['status']);
        $this->assertSame(200000, (int) $ownerItem1AfterA['amount_paid']);

        // Member A không còn xuất hiện trên bảng chi phí thực tế; kế toán khớp hoàn toàn.
        $viewAfterA = $expenseService->getActualExpenses($planId, $ownerId);
        $this->assertCount(2, $viewAfterA['members']);
        $this->assertSame($viewAfterA['summary']['total_owed'], $viewAfterA['summary']['collected'] + $viewAfterA['summary']['outstanding']);

        // 2) Trưởng nhóm xóa Member B (chỉ có covered + waived -> chưa có giao dịch): xóa toàn bộ ô của B.
        $planService->removeMember($planId, $memberRows[$memberBId], $ownerId);
        $this->assertSame(0, $this->db->table('expense_shares')->where('plan_member_id', $memberRows[$memberBId])->countAllResults());

        // Trưởng nhóm không còn bao ai tại Item 1 -> tự chuyển covers_other -> paid với amount_paid = 100k.
        $ownerItem1AfterB = $this->db->table('expense_shares')->where('id', $item1Shares[$ownerMemberId]['id'])->get()->getRowArray();
        $this->assertSame('paid', $ownerItem1AfterB['status']);
        $this->assertSame(100000, (int) $ownerItem1AfterB['amount_paid']);

        // plans.actual_total_cost được tính lại theo các ô còn lại (Item 1: 100k + Item 2: 50k = 150k).
        $planRow = $this->db->table('plans')->select('actual_total_cost')->where('id', $planId)->get()->getRowArray();
        $this->assertSame(150000, (int) $planRow['actual_total_cost']);

        $viewAfterB = $expenseService->getActualExpenses($planId, $ownerId);
        $this->assertCount(1, $viewAfterB['members']);
        $this->assertSame(150000, $viewAfterB['summary']['actual_total_cost']);
        $this->assertSame(100000, $viewAfterB['summary']['collected']);
        $this->assertSame(50000, $viewAfterB['summary']['outstanding']);
    }

    public function testMemberDepartureWithTransactionsPreservesSharesLocksEditingAndExcludesFromSplit(): void
    {
        $planService    = new PlanService();
        $expenseService = new ExpenseService();

        $ownerId   = $this->createUser('accp07_owner_' . bin2hex(random_bytes(3)));
        $memberAId = $this->createUser('accp07_mA_' . bin2hex(random_bytes(3)));
        $memberBId = $this->createUser('accp07_mB_' . bin2hex(random_bytes(3)));
        $this->db->table('users')->where('id', $ownerId)->update(['premium_credits' => 1]);

        $plan = $planService->create($ownerId, [
            'title'       => 'Plan AC-CP-07 đã có giao dịch',
            'destination' => 'Ninh Bình',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ]);
        $planId  = (int) $plan['id'];
        $routeId = (int) $plan['routes'][0]['id'];

        $memberRows = [];
        foreach ([$memberAId, $memberBId] as $uid) {
            $planService->requestToJoin($plan['invite_code'], $uid);
            $row = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $uid)->get()->getRowArray();
            $planService->approveMemberRequest($planId, (int) $row['id'], $ownerId);
            $memberRows[$uid] = (int) $row['id'];
        }
        $ownerMemberRow = $this->db->table('plan_members')->where('plan_id', $planId)->where('user_id', $ownerId)->get()->getRowArray();
        $ownerMemberId  = (int) $ownerMemberRow['id'];

        $item1 = $planService->addItem($routeId, $ownerId, ['location_id' => $this->createLocation('Điểm lịch sử 1'), 'estimated_cost' => 100000]);
        $item2 = $planService->addItem($routeId, $ownerId, ['location_id' => $this->createLocation('Điểm lịch sử 2'), 'estimated_cost' => 50000]);

        $expenseService->splitItemEvenly($planId, (int) $item1['id'], $ownerId, ['actual_cost' => 300000]);
        $item1Shares = $this->sharesByMember($planId, (int) $item1['id']);
        // Member A có giao dịch paid; Member B có giao dịch short.
        $expenseService->updateShare($planId, (int) $item1Shares[$memberRows[$memberAId]]['id'], $ownerId, ['status' => 'paid']);
        $expenseService->updateShare($planId, (int) $item1Shares[$memberRows[$memberBId]]['id'], $ownerId, ['status' => 'short', 'amount_paid' => 40000]);

        $expenseService->splitItemEvenly($planId, (int) $item2['id'], $ownerId, ['actual_cost' => 150000]);
        $item2Shares = $this->sharesByMember($planId, (int) $item2['id']);

        $beforeDeparture = $expenseService->getActualExpenses($planId, $ownerId);

        // Member A tự rời plan -> giữ nguyên toàn bộ ô chi phí; Member B bị xóa -> giữ nguyên toàn bộ ô chi phí.
        $leaveResult = $planService->leavePlan($planId, $memberAId);
        $this->assertTrue($leaveResult['preserved_expenses']);
        $planService->removeMember($planId, $memberRows[$memberBId], $ownerId);

        $afterDeparture = $expenseService->getActualExpenses($planId, $ownerId);
        $this->assertCount(3, $afterDeparture['members']);
        $this->assertSame($beforeDeparture['summary']['total_owed'], $afterDeparture['summary']['total_owed']);
        $this->assertSame($beforeDeparture['summary']['collected'], $afterDeparture['summary']['collected']);
        $this->assertSame($beforeDeparture['summary']['outstanding'], $afterDeparture['summary']['outstanding']);

        // Kiểm tra cờ status & can_edit trên bảng chi phí thực tế.
        $memberStatusMap = [];
        foreach ($afterDeparture['members'] as $m) {
            $memberStatusMap[$m['id']] = $m['status'];
        }
        $this->assertSame('active', $memberStatusMap[$ownerMemberId]);
        $this->assertSame('left', $memberStatusMap[$memberRows[$memberAId]]);
        $this->assertSame('removed', $memberStatusMap[$memberRows[$memberBId]]);

        foreach ($afterDeparture['shares'] as $s) {
            $expectedEditable = $s['plan_member_id'] === $ownerMemberId;
            $this->assertSame($expectedEditable, $s['can_edit']);
        }

        // Chặn sửa trực tiếp ô của thành viên left/removed (409 Conflict).
        $this->assertDenied(
            fn () => $expenseService->updateShare($planId, (int) $item1Shares[$memberRows[$memberAId]]['id'], $ownerId, ['amount_owed' => 999999]),
            409
        );
        $this->assertDenied(
            fn () => $expenseService->updateShare($planId, (int) $item2Shares[$memberRows[$memberBId]]['id'], $ownerId, ['status' => 'paid']),
            409
        );

        // Chặn liên kết Bao / Được bao với thành viên đã rời nhóm (409 Conflict).
        $this->assertDenied(
            fn () => $expenseService->updateShare($planId, (int) $item2Shares[$ownerMemberId]['id'], $ownerId, [
                'status'            => 'covers_other',
                'covered_share_ids' => [(int) $item2Shares[$memberRows[$memberAId]]['id']],
            ]),
            409
        );
        $this->assertDenied(
            fn () => $expenseService->updateShare($planId, (int) $item2Shares[$ownerMemberId]['id'], $ownerId, [
                'status'              => 'covered',
                'covered_by_share_id' => (int) $item2Shares[$memberRows[$memberBId]]['id'],
            ]),
            409
        );

        // Chia đều lại Item 2 (200k): chỉ chia cho thành viên active (Trưởng nhóm nhận 200k);
        // giữ nguyên amount_owed = 50k và status = unpaid của Member A và Member B.
        $afterResplit = $expenseService->splitItemEvenly($planId, (int) $item2['id'], $ownerId, ['actual_cost' => 200000]);
        $item2After   = $this->sharesByMember($planId, (int) $item2['id']);
        $this->assertSame(200000, (int) $item2After[$ownerMemberId]['amount_owed']);
        $this->assertSame(50000, (int) $item2After[$memberRows[$memberAId]]['amount_owed']);
        $this->assertSame('unpaid', $item2After[$memberRows[$memberAId]]['status']);
        $this->assertSame(50000, (int) $item2After[$memberRows[$memberBId]]['amount_owed']);
        $this->assertSame('unpaid', $item2After[$memberRows[$memberBId]]['status']);
        $this->assertSame($afterResplit['summary']['total_owed'], $afterResplit['summary']['collected'] + $afterResplit['summary']['outstanding']);

        // Đảm bảo chi phí dự tính (estimated_cost) hoàn toàn không bị thay đổi.
        $this->assertSame(150000, $planService->costSummary($planId, $ownerId)['estimated_total_cost']);
    }

    /** @return array<int,array<string,mixed>> Map [plan_member_id => shareRow] */
    private function sharesByMember(int $planId, int $itemId): array
    {
        $rows = $this->db->table('expense_shares')
            ->where('plan_id', $planId)->where('location_item_id', $itemId)
            ->get()->getResultArray();
        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['plan_member_id']] = $row;
        }

        return $map;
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
