<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\ExpenseCalculator;
use CodeIgniter\Test\CIUnitTestCase;

final class ExpenseCalculatorTest extends CIUnitTestCase
{
    public function testSplitEvenlyDistributesRemainderToLowestMemberIds(): void
    {
        // 100.000 chia 3 người -> 33.334 cho người đầu (theo plan_members.id tăng dần), 33.333 cho 2 người còn lại.
        $split = ExpenseCalculator::splitEvenly(100000, [15, 7, 11]);

        $this->assertSame([
            7  => 33334,
            11 => 33333,
            15 => 33333,
        ], $split);
        $this->assertSame(100000, array_sum($split));

        // Chia hết hoàn toàn.
        $even = ExpenseCalculator::splitEvenly(300000, [1, 2, 3]);
        $this->assertSame([1 => 100000, 2 => 100000, 3 => 100000], $even);

        // Chi phí 0đ vẫn chia đều 0đ.
        $zero = ExpenseCalculator::splitEvenly(0, [2, 5]);
        $this->assertSame([2 => 0, 5 => 0], $zero);
    }

    public function testParseNonNegativeIntRejectsInvalidValues(): void
    {
        $this->assertSame(0, ExpenseCalculator::parseNonNegativeInt(0));
        $this->assertSame(250000, ExpenseCalculator::parseNonNegativeInt('250000'));
        $this->assertNull(ExpenseCalculator::parseNonNegativeInt('', 'Chi phí', true));
        $this->assertNull(ExpenseCalculator::parseNonNegativeInt(null, 'Chi phí', true));

        $invalidInputs = [-1, '-500', 'abc', '12.5', 12.5, true, ['100']];
        foreach ($invalidInputs as $bad) {
            $rejected = false;
            try {
                ExpenseCalculator::parseNonNegativeInt($bad, 'Số tiền', true);
            } catch (\RuntimeException $e) {
                $rejected = $e->getCode() === 422;
            }
            $this->assertTrue($rejected, 'Phải từ chối giá trị không hợp lệ: ' . var_export($bad, true));
        }
    }

    public function testSummarizeHandlesAllSevenStatusesAndPreservesAccountingInvariant(): void
    {
        $members = [
            ['id' => 1, 'status' => 'active'],
            ['id' => 2, 'status' => 'active'],
            ['id' => 3, 'status' => 'active'],
            ['id' => 4, 'status' => 'active'],
        ];
        $items = [
            ['id' => 10, 'route_id' => 1, 'location_id' => 100, 'category' => 'an_uong', 'location_name' => 'Quán ăn', 'estimated_cost' => 100000, 'actual_cost' => 400000],
            ['id' => 11, 'route_id' => 1, 'location_id' => 101, 'category' => 'noi_o', 'location_name' => 'Homestay', 'estimated_cost' => 300000, 'actual_cost' => 1200000],
            ['id' => 12, 'route_id' => 1, 'location_id' => 102, 'category' => 'vui_choi', 'location_name' => 'Biển', 'estimated_cost' => 0, 'actual_cost' => 0],
        ];
        $shares = [
            // Item 10 (400k = 4 * 100k): M1 covers M2 (200k), M3 paid (100k), M4 unpaid (100k)
            ['id' => 1, 'plan_id' => 5, 'plan_member_id' => 1, 'location_item_id' => 10, 'amount_owed' => 100000, 'amount_paid' => 200000, 'status' => 'covers_other', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 10:00:00'],
            ['id' => 2, 'plan_id' => 5, 'plan_member_id' => 2, 'location_item_id' => 10, 'amount_owed' => 100000, 'amount_paid' => 0, 'status' => 'covered', 'covered_by_share_id' => 1, 'paid_at' => null],
            ['id' => 3, 'plan_id' => 5, 'plan_member_id' => 3, 'location_item_id' => 10, 'amount_owed' => 100000, 'amount_paid' => 100000, 'status' => 'paid', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 10:00:00'],
            ['id' => 4, 'plan_id' => 5, 'plan_member_id' => 4, 'location_item_id' => 10, 'amount_owed' => 100000, 'amount_paid' => 0, 'status' => 'unpaid', 'covered_by_share_id' => null, 'paid_at' => null],

            // Item 11 (1.200k = 4 * 300k): M1,M2,M3 short (paid 200k, thiếu 100k), M4 advanced (paid 600k, dư 300k)
            ['id' => 5, 'plan_id' => 5, 'plan_member_id' => 1, 'location_item_id' => 11, 'amount_owed' => 300000, 'amount_paid' => 200000, 'status' => 'short', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 11:00:00'],
            ['id' => 6, 'plan_id' => 5, 'plan_member_id' => 2, 'location_item_id' => 11, 'amount_owed' => 300000, 'amount_paid' => 200000, 'status' => 'short', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 11:00:00'],
            ['id' => 7, 'plan_id' => 5, 'plan_member_id' => 3, 'location_item_id' => 11, 'amount_owed' => 300000, 'amount_paid' => 200000, 'status' => 'short', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 11:00:00'],
            ['id' => 8, 'plan_id' => 5, 'plan_member_id' => 4, 'location_item_id' => 11, 'amount_owed' => 300000, 'amount_paid' => 600000, 'status' => 'advanced', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 11:00:00'],

            // Item 12: tất cả waived -> loại khỏi tổng
            ['id' => 9,  'plan_id' => 5, 'plan_member_id' => 1, 'location_item_id' => 12, 'amount_owed' => 0, 'amount_paid' => 0, 'status' => 'waived', 'covered_by_share_id' => null, 'paid_at' => null],
            ['id' => 10, 'plan_id' => 5, 'plan_member_id' => 2, 'location_item_id' => 12, 'amount_owed' => 0, 'amount_paid' => 0, 'status' => 'waived', 'covered_by_share_id' => null, 'paid_at' => null],
            ['id' => 11, 'plan_id' => 5, 'plan_member_id' => 3, 'location_item_id' => 12, 'amount_owed' => 0, 'amount_paid' => 0, 'status' => 'waived', 'covered_by_share_id' => null, 'paid_at' => null],
            ['id' => 12, 'plan_id' => 5, 'plan_member_id' => 4, 'location_item_id' => 12, 'amount_owed' => 0, 'amount_paid' => 0, 'status' => 'waived', 'covered_by_share_id' => null, 'paid_at' => null],
        ];

        $result  = ExpenseCalculator::summarize($items, $members, $shares);
        $summary = $result['summary'];

        // Tổng thực tế = 400k + 1.200k + 0 = 1.600k
        $this->assertSame(1600000, $summary['actual_total_cost']);
        $this->assertSame(1600000, $summary['total_owed']);

        // Đã thu: Item 10 = 100k (covers_other) + 100k (covered) + 100k (paid) = 300k;
        // Item 11 = 200k*3 (short) + 300k (min(paid,owed) của advanced) = 900k -> Tổng collected = 1.200k.
        $this->assertSame(1200000, $summary['collected']);
        // Còn thiếu: 100k (unpaid) + 100k*3 (short) = 400k.
        $this->assertSame(400000, $summary['outstanding']);
        // Bất biến kế toán: collected + outstanding === total_owed.
        $this->assertSame($summary['total_owed'], $summary['collected'] + $summary['outstanding']);
        // Phần dư ứng trước tách riêng sang refund_due_total (không tính vào collected, không cấn trừ outstanding).
        $this->assertSame(300000, $summary['refund_due_total']);
        // Tổng thực chi raw = 200+0+100+0 + 200+200+200+600 = 1.500k.
        $this->assertSame(1500000, $summary['total_paid_raw']);

        // Kiểm tra tổng từng thành viên:
        // M1: paid = 200k + 200k = 400k, outstanding = 100k, net = -100k
        $this->assertSame(400000, $result['member_summaries'][1]['paid']);
        $this->assertSame(100000, $result['member_summaries'][1]['outstanding']);
        $this->assertSame(-100000, $result['member_summaries'][1]['net_balance']);
        // M4: paid = 0 + 600k = 600k, outstanding = 100k, refund_due = 300k, net = +200k
        $this->assertSame(600000, $result['member_summaries'][4]['paid']);
        $this->assertSame(100000, $result['member_summaries'][4]['outstanding']);
        $this->assertSame(300000, $result['member_summaries'][4]['refund_due']);
        $this->assertSame(200000, $result['member_summaries'][4]['net_balance']);
    }

    public function testSummarizeKeepsFormerMembersHistoricalTotalsAndCountsOnlyActiveMembers(): void
    {
        $members = [
            ['id' => 1, 'status' => 'active'],
            ['id' => 2, 'status' => 'left'],
            ['id' => 3, 'status' => 'removed'],
        ];
        $items = [
            ['id' => 20, 'route_id' => 1, 'location_id' => 200, 'category' => 'an_uong', 'location_name' => 'Điểm dừng A', 'estimated_cost' => 100000, 'actual_cost' => 300000],
        ];
        $shares = [
            ['id' => 1, 'plan_id' => 9, 'plan_member_id' => 1, 'location_item_id' => 20, 'amount_owed' => 100000, 'amount_paid' => 100000, 'status' => 'paid', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 09:00:00'],
            ['id' => 2, 'plan_id' => 9, 'plan_member_id' => 2, 'location_item_id' => 20, 'amount_owed' => 100000, 'amount_paid' => 40000, 'status' => 'short', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 09:00:00'],
            ['id' => 3, 'plan_id' => 9, 'plan_member_id' => 3, 'location_item_id' => 20, 'amount_owed' => 100000, 'amount_paid' => 150000, 'status' => 'advanced', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 09:00:00'],
        ];

        $result  = ExpenseCalculator::summarize($items, $members, $shares);
        $summary = $result['summary'];

        // Chỉ đếm thành viên active cho active_member_count và estimated_group_total_cost.
        $this->assertSame(1, $summary['active_member_count']);
        $this->assertSame(100000, $summary['estimated_group_total_cost']);

        // Giữ nguyên số liệu lịch sử của thành viên left/removed trong toàn bộ tổng thực tế.
        $this->assertSame(300000, $summary['actual_total_cost']);
        $this->assertSame(300000, $summary['total_owed']);
        $this->assertSame(240000, $summary['collected']);   // 100k + 40k + 100k
        $this->assertSame(60000, $summary['outstanding']);  // 60k từ thành viên left (short)
        $this->assertSame(50000, $summary['refund_due_total']); // 50k ứng trước từ thành viên removed
        $this->assertSame($summary['total_owed'], $summary['collected'] + $summary['outstanding']);
    }
}
