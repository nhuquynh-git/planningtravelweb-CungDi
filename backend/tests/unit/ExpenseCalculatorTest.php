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

        // Đã thu theo SPEC §8:
        // Item 10 = 100k (covers_other own) + 100k (covered) + 100k (paid) = 300k;
        // Item 11 = 200k*3 (short) + 300k (min(paid, owed) của advanced) = 900k -> tổng 1.200k.
        $this->assertSame(1200000, $summary['collected']);
        // Còn thiếu: 100k (unpaid Item 10) + 100k*3 (short Item 11) = 400k.
        $this->assertSame(400000, $summary['outstanding']);
        // Bất biến kế toán 1: collected + outstanding === total_owed.
        $this->assertSame($summary['total_owed'], $summary['collected'] + $summary['outstanding']);
        // Ứng trước: M4 trả 600k cho phần 300k -> được hoàn 300k (không tính vào đã thu).
        $this->assertSame(300000, $summary['refund_due_total']);
        // Tổng thực chi raw = 200+0+100+0 + 200+200+200+600 = 1.500k.
        $this->assertSame(1500000, $summary['total_paid_raw']);
        // Bất biến kế toán 2: total_paid_raw === collected + refund_due_total.
        $this->assertSame($summary['total_paid_raw'], $summary['collected'] + $summary['refund_due_total']);

        // Kiểm tra tổng từng thành viên khớp bất biến:
        // M1: paid = 200k + 200k = 400k, outstanding = 100k, refund_due = 0, net = -100k
        $this->assertSame(400000, $result['member_summaries'][1]['paid']);
        $this->assertSame(100000, $result['member_summaries'][1]['outstanding']);
        $this->assertSame(0, $result['member_summaries'][1]['refund_due']);
        $this->assertSame(-100000, $result['member_summaries'][1]['net_balance']);
        // M2: paid = 0 + 200k = 200k, outstanding = 100k, net = -100k
        $this->assertSame(200000, $result['member_summaries'][2]['paid']);
        $this->assertSame(100000, $result['member_summaries'][2]['outstanding']);
        // M4: paid = 600k; còn thiếu 100k ở Item 10, được hoàn 300k ở Item 11 -> net = +200k.
        $this->assertSame(600000, $result['member_summaries'][4]['paid']);
        $this->assertSame(100000, $result['member_summaries'][4]['outstanding']);
        $this->assertSame(300000, $result['member_summaries'][4]['refund_due']);
        $this->assertSame(200000, $result['member_summaries'][4]['net_balance']);

        // Bất biến 3-5: tổng các dòng thành viên bằng đúng summary toàn bảng.
        $this->assertSame($summary['total_paid_raw'], array_sum(array_column($result['member_summaries'], 'paid')));
        $this->assertSame($summary['outstanding'], array_sum(array_column($result['member_summaries'], 'outstanding')));
        $this->assertSame($summary['refund_due_total'], array_sum(array_column($result['member_summaries'], 'refund_due')));
        $this->assertSame(
            $summary['total_paid_raw'] - $summary['total_owed'],
            array_sum(array_column($result['member_summaries'], 'net_balance'))
        );

        // Kiểm tra ô advanced trả về đúng refund_due trên từng share.
        $advancedShare = array_values(array_filter(
            $result['shares'],
            static fn (array $s): bool => $s['id'] === 8
        ))[0];
        $this->assertSame(300000, $advancedShare['refund_due']);
    }

    public function testSummarizeHandlesMultipleAdvancedPayersAndUnenteredNullShares(): void
    {
        $members = [
            ['id' => 1, 'status' => 'active'],
            ['id' => 2, 'status' => 'active'],
            ['id' => 3, 'status' => 'active'],
        ];
        $items = [
            ['id' => 30, 'route_id' => 1, 'location_id' => 300, 'category' => 'noi_o', 'location_name' => 'Khách sạn', 'estimated_cost' => 200000, 'actual_cost' => 600000],
            ['id' => 31, 'route_id' => 1, 'location_id' => 301, 'category' => 'an_uong', 'location_name' => 'Quán ăn', 'estimated_cost' => 150000, 'actual_cost' => null],
        ];
        $shares = [
            // Item 30: 2 người cùng ứng trước (M1 trả 350k/200k dư 150k, M2 trả 250k/200k dư 50k), M3 chưa đóng 200k.
            ['id' => 1, 'plan_id' => 7, 'plan_member_id' => 1, 'location_item_id' => 30, 'amount_owed' => 200000, 'amount_paid' => 350000, 'status' => 'advanced', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 10:00:00'],
            ['id' => 2, 'plan_id' => 7, 'plan_member_id' => 2, 'location_item_id' => 30, 'amount_owed' => 200000, 'amount_paid' => 250000, 'status' => 'advanced', 'covered_by_share_id' => null, 'paid_at' => '2026-12-01 10:00:00'],
            ['id' => 3, 'plan_id' => 7, 'plan_member_id' => 3, 'location_item_id' => 30, 'amount_owed' => 200000, 'amount_paid' => 0, 'status' => 'unpaid', 'covered_by_share_id' => null, 'paid_at' => null],

            // Item 31: tất cả ô đều chưa nhập (NULL) -> KHÔNG trộn estimated_cost (150k) và KHÔNG đổi sang waived.
            ['id' => 4, 'plan_id' => 7, 'plan_member_id' => 1, 'location_item_id' => 31, 'amount_owed' => null, 'amount_paid' => 0, 'status' => 'unpaid', 'covered_by_share_id' => null, 'paid_at' => null],
            ['id' => 5, 'plan_id' => 7, 'plan_member_id' => 2, 'location_item_id' => 31, 'amount_owed' => null, 'amount_paid' => 0, 'status' => 'unpaid', 'covered_by_share_id' => null, 'paid_at' => null],
            ['id' => 6, 'plan_id' => 7, 'plan_member_id' => 3, 'location_item_id' => 31, 'amount_owed' => null, 'amount_paid' => 0, 'status' => 'unpaid', 'covered_by_share_id' => null, 'paid_at' => null],
        ];

        $result  = ExpenseCalculator::summarize($items, $members, $shares);
        $summary = $result['summary'];

        $this->assertSame(600000, $summary['total_owed']);
        $this->assertSame(400000, $summary['collected']);
        $this->assertSame(200000, $summary['outstanding']);
        $this->assertSame(200000, $summary['refund_due_total']);
        $this->assertSame(600000, $summary['total_paid_raw']);
        $this->assertSame(3, $summary['unentered_cells_count']);

        // Cả M1 và M2 đều nhận đúng phần refund_due của riêng mình (không bị ghi đè).
        $this->assertSame(150000, $result['member_summaries'][1]['refund_due']);
        $this->assertSame(50000, $result['member_summaries'][2]['refund_due']);
        $this->assertSame(200000, $result['member_summaries'][3]['outstanding']);

        // Ô chưa nhập giữ nguyên status = unpaid và amount_owed = null.
        $item31Shares = array_values(array_filter(
            $result['shares'],
            static fn (array $s): bool => $s['location_item_id'] === 31
        ));
        foreach ($item31Shares as $s) {
            $this->assertSame('unpaid', $s['status']);
            $this->assertNull($s['amount_owed']);
        }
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
        $this->assertSame(240000, $summary['collected']);   // 100k (paid) + 40k (short) + 100k (min của advanced)
        $this->assertSame(60000, $summary['outstanding']);  // 60k còn thiếu của M2 (short)
        $this->assertSame(50000, $summary['refund_due_total']); // 50k ứng trước dư của M3 (150k - 100k)
        $this->assertSame(290000, $summary['total_paid_raw']);
        $this->assertSame($summary['total_owed'], $summary['collected'] + $summary['outstanding']);
        $this->assertSame($summary['total_paid_raw'], $summary['collected'] + $summary['refund_due_total']);
    }
}
