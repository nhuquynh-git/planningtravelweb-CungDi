<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Bộ tính toán chi phí thực tế cho plan Premium (SPEC §8).
 *
 * Gom toàn bộ quy tắc trạng thái, chia đều và tổng hợp vào lớp thuần (không phụ thuộc DB)
 * để dễ kiểm thử đơn vị và dễ điều chỉnh khi nghiệp vụ thay đổi.
 */
class ExpenseCalculator
{
    /** 7 trạng thái chuẩn theo SPEC §3. */
    public const STATUSES = [
        'unpaid',
        'paid',
        'covers_other',
        'covered',
        'advanced',
        'short',
        'waived',
    ];

    /** Ánh xạ giá trị legacy sang chuẩn SPEC khi đọc dữ liệu cũ. */
    private const LEGACY_TO_SPEC = [
        'partial'      => 'short',
        'pays_for_all' => 'covers_other',
        'free'         => 'waived',
    ];

    /** Ánh xạ ngược sang cột legacy payment_status (thỏa CHECK constraint cũ). */
    private const SPEC_TO_LEGACY_PAYMENT_STATUS = [
        'unpaid'       => 'unpaid',
        'paid'         => 'paid',
        'covers_other' => 'pays_for_all',
        'covered'      => 'covered',
        'advanced'     => 'advanced',
        'short'        => 'partial',
        'waived'       => 'free',
    ];

    /** Ngưỡng an toàn VND (tránh tràn BIGINT khi cộng dồn nhiều địa điểm/thành viên). */
    private const MAX_AMOUNT_VND = 100_000_000_000_000;

    /** Chuẩn hóa chuỗi trạng thái (chấp nhận dữ liệu legacy khi đọc). */
    public static function normalizeStatus(?string $status): string
    {
        $raw = strtolower(trim((string) $status));
        if ($raw === '') {
            return 'unpaid';
        }
        if (isset(self::LEGACY_TO_SPEC[$raw])) {
            return self::LEGACY_TO_SPEC[$raw];
        }

        return in_array($raw, self::STATUSES, true) ? $raw : 'unpaid';
    }

    /** Kiểm tra trạng thái đầu vào có thuộc 7 enum chuẩn SPEC §3 không. */
    public static function isValidSpecStatus(string $status): bool
    {
        return in_array($status, self::STATUSES, true);
    }

    /** Chuyển trạng thái SPEC sang giá trị hợp lệ cho cột legacy payment_status. */
    public static function toLegacyPaymentStatus(string $status): string
    {
        $normalized = self::normalizeStatus($status);

        return self::SPEC_TO_LEGACY_PAYMENT_STATUS[$normalized] ?? 'unpaid';
    }

    /** Đồng bộ cờ legacy is_paid (1 nếu đã tất toán / không còn nợ). */
    public static function toIsPaidFlag(string $status): int
    {
        $normalized = self::normalizeStatus($status);

        return in_array($normalized, ['paid', 'covers_other', 'covered', 'advanced', 'waived'], true) ? 1 : 0;
    }

    /**
     * Validate và chuyển đổi số tiền VND (số nguyên không âm).
     * Từ chối số âm, số thập phân, boolean, chuỗi không phải số.
     */
    public static function parseNonNegativeInt(mixed $value, string $fieldLabel = 'Số tiền', bool $allowNull = false): ?int
    {
        if ($value === null || $value === '') {
            if ($allowNull) {
                return null;
            }
            throw new \RuntimeException($fieldLabel . ' là bắt buộc', 422);
        }

        if (is_bool($value) || is_array($value) || is_object($value)) {
            throw new \RuntimeException($fieldLabel . ' phải là số nguyên không âm', 422);
        }

        if (is_int($value)) {
            if ($value < 0) {
                throw new \RuntimeException($fieldLabel . ' không được là số âm', 422);
            }
            if ($value > self::MAX_AMOUNT_VND) {
                throw new \RuntimeException($fieldLabel . ' vượt quá giới hạn cho phép', 422);
            }

            return $value;
        }

        if (is_float($value)) {
            if (! is_finite($value) || floor($value) !== $value) {
                throw new \RuntimeException($fieldLabel . ' phải là số nguyên VND', 422);
            }
            if ($value < 0) {
                throw new \RuntimeException($fieldLabel . ' không được là số âm', 422);
            }
            if ($value > self::MAX_AMOUNT_VND) {
                throw new \RuntimeException($fieldLabel . ' vượt quá giới hạn cho phép', 422);
            }

            return (int) $value;
        }

        $raw = trim((string) $value);
        if ($raw === '') {
            if ($allowNull) {
                return null;
            }
            throw new \RuntimeException($fieldLabel . ' là bắt buộc', 422);
        }

        if (str_starts_with($raw, '-')) {
            throw new \RuntimeException($fieldLabel . ' không được là số âm', 422);
        }

        if (! ctype_digit($raw)) {
            throw new \RuntimeException($fieldLabel . ' phải là số nguyên không âm', 422);
        }

        $intValue = filter_var($raw, FILTER_VALIDATE_INT);
        if ($intValue === false || $intValue < 0 || $intValue > self::MAX_AMOUNT_VND) {
            throw new \RuntimeException($fieldLabel . ' vượt quá giới hạn cho phép', 422);
        }

        return $intValue;
    }

    /**
     * Chia đều chi phí thực tế của 1 địa điểm cho danh sách thành viên (SPEC §8).
     *
     * base = floor(actual_cost / m), phần dư r = actual_cost % m cộng +1đ cho r thành viên đầu
     * (xếp tăng dần theo plan_members.id) để tổng amount_owed = actual_cost chính xác.
     *
     * @param list<int> $memberIds
     * @return array<int,int> Map [plan_member_id => amount_owed]
     */
    public static function splitEvenly(int $actualCost, array $memberIds): array
    {
        if ($actualCost < 0) {
            throw new \RuntimeException('Chi phí thực tế không được là số âm', 422);
        }

        $uniqueIds = array_values(array_unique(array_map('intval', $memberIds)));
        sort($uniqueIds, SORT_NUMERIC);

        $count = count($uniqueIds);
        if ($count === 0) {
            return [];
        }

        $base      = intdiv($actualCost, $count);
        $remainder = $actualCost % $count;

        $result = [];
        foreach ($uniqueIds as $index => $memberId) {
            $result[$memberId] = $base + ($index < $remainder ? 1 : 0);
        }

        return $result;
    }

    /**
     * Tính tổng hợp đầy đủ bảng chi phí thực tế cho plan Premium.
     *
     * Bất biến kế toán được đảm bảo: collected + outstanding === total_owed.
     * - covers_other + covered: tổng đóng góp vào collected = owed(own) + Σ owed(covered).
     * - advanced: chỉ tính min(paid, owed) vào collected; phần dư (paid - owed) tách sang refund_due_total,
     *   không cấn trừ vào outstanding (SPEC §8).
     *
     * @param list<array<string,mixed>> $items
     * @param list<array<string,mixed>> $members
     * @param list<array<string,mixed>> $shares
     * @return array{
     *   items:list<array<string,mixed>>,
     *   shares:list<array<string,mixed>>,
     *   member_summaries:array<int,array<string,int>>,
     *   summary:array<string,mixed>
     * }
     */
    public static function summarize(array $items, array $members, array $shares): array
    {
        $activeMemberCount = 0;
        $memberSummaries   = [];
        foreach ($members as $member) {
            $memberId = (int) $member['id'];
            if (($member['status'] ?? 'active') === 'active') {
                $activeMemberCount++;
            }
            $memberSummaries[$memberId] = [
                'plan_member_id' => $memberId,
                'owed'           => 0,
                'paid'           => 0,
                'collected'      => 0,
                'outstanding'    => 0,
                'refund_due'     => 0,
                'net_balance'    => 0,
            ];
        }

        $itemStats = [];
        $estimatedByItem = [];
        $actualByItem = [];
        $advancedMemberByItem = [];
        foreach ($items as $item) {
            $itemId             = (int) $item['id'];
            $estimatedByItem[$itemId] = max(0, (int) ($item['estimated_cost'] ?? 0));
            $actualByItem[$itemId] = array_key_exists('actual_cost', $item) && $item['actual_cost'] !== null
                ? max(0, (int) $item['actual_cost'])
                : null;
            $itemStats[$itemId] = [
                'total_owed'       => 0,
                'total_collected'  => 0,
                'total_outstanding'=> 0,
                'total_paid_raw'   => 0,
                'total_refund_due' => 0,
                'unentered_count'  => 0,
            ];
        }

        // Gom danh sách ô được bao theo từng ô bao để trả về cho frontend.
        $coveredChildrenByParent = [];
        foreach ($shares as $share) {
            $status   = self::normalizeStatus($share['status'] ?? null);
            $parentId = isset($share['covered_by_share_id']) && $share['covered_by_share_id'] !== null
                ? (int) $share['covered_by_share_id']
                : null;
            if ($status === 'covered' && $parentId !== null) {
                $coveredChildrenByParent[$parentId][] = (int) $share['id'];
            }
        }

        $totalOwed        = 0;
        $totalCollected   = 0;
        $totalOutstanding = 0;
        $totalRefundDue   = 0;
        $totalPaidRaw     = 0;
        $unenteredCells   = 0;
        $formattedShares  = [];

        foreach ($shares as $share) {
            $shareId    = (int) $share['id'];
            $itemId     = (int) $share['location_item_id'];
            $memberId   = (int) $share['plan_member_id'];
            $status     = self::normalizeStatus($share['status'] ?? null);
            if (($actualByItem[$itemId] ?? null) === 0) {
                $status = 'waived';
            }
            $rawOwed    = array_key_exists('amount_owed', $share) && $share['amount_owed'] !== null
                ? max(0, (int) $share['amount_owed'])
                : null;
            $rawPaid    = max(0, (int) ($share['amount_paid'] ?? 0));
            $coveredBy  = isset($share['covered_by_share_id']) && $share['covered_by_share_id'] !== null
                ? (int) $share['covered_by_share_id']
                : null;

            $owed        = $status === 'waived'
                ? 0
                : ($rawOwed ?? ($status === 'unpaid' ? ($estimatedByItem[$itemId] ?? 0) : 0));
            $paid        = 0;
            $collected   = 0;
            $outstanding = 0;
            $refundDue   = 0;

            if ($status !== 'waived' && $rawOwed === null) {
                $unenteredCells++;
                if (isset($itemStats[$itemId])) {
                    $itemStats[$itemId]['unentered_count']++;
                }
            }

            switch ($status) {
                case 'waived':
                    $owed = 0;
                    $paid = 0;
                    break;

                case 'unpaid':
                    $paid        = 0;
                    $collected   = 0;
                    $outstanding = $owed;
                    break;

                case 'paid':
                    $paid        = $owed;
                    $collected   = $owed;
                    $outstanding = 0;
                    break;

                case 'short':
                    $paid        = min($rawPaid, $owed);
                    $collected   = $paid;
                    $outstanding = max(0, $owed - $paid);
                    break;

                case 'advanced':
                    $paid        = $rawPaid;
                    $collected   = $rawPaid;
                    $outstanding = 0;
                    $advancedMemberByItem[$itemId] = $memberId;
                    break;

                case 'covers_other':
                    // amount_paid lưu tổng thực chi (phần mình + các ô covered).
                    // Phần đóng góp vào collected của ô này là phần mình; phần người được bao được tính ở ô covered
                    // để bảo đảm collected + outstanding === total_owed trong mọi trường hợp.
                    $paid        = max($rawPaid, $owed);
                    $collected   = $owed;
                    $outstanding = 0;
                    break;

                case 'covered':
                    $paid        = 0;
                    $collected   = $owed;
                    $outstanding = 0;
                    break;
            }

            $totalOwed        += $owed;
            $totalCollected   += $collected;
            $totalOutstanding += $outstanding;
            $totalRefundDue   += $refundDue;
            $totalPaidRaw     += $paid;

            if (isset($itemStats[$itemId])) {
                $itemStats[$itemId]['total_owed']        += $owed;
                $itemStats[$itemId]['total_collected']   += $collected;
                $itemStats[$itemId]['total_outstanding'] += $outstanding;
                $itemStats[$itemId]['total_paid_raw']    += $paid;
                $itemStats[$itemId]['total_refund_due']  += $refundDue;
            }

            if (! isset($memberSummaries[$memberId])) {
                $memberSummaries[$memberId] = [
                    'plan_member_id' => $memberId,
                    'owed'           => 0,
                    'paid'           => 0,
                    'collected'      => 0,
                    'outstanding'    => 0,
                    'refund_due'     => 0,
                    'net_balance'    => 0,
                ];
            }

            $memberSummaries[$memberId]['owed']        += $owed;
            $memberSummaries[$memberId]['paid']        += $paid;
            $memberSummaries[$memberId]['collected']   += $collected;
            $memberSummaries[$memberId]['outstanding'] += $outstanding;
            $memberSummaries[$memberId]['refund_due']  += $refundDue;

            $formattedShares[] = [
                'id'                  => $shareId,
                'plan_id'             => (int) $share['plan_id'],
                'plan_member_id'      => $memberId,
                'location_item_id'    => $itemId,
                'amount_owed'         => $status === 'waived' ? 0 : $rawOwed,
                'amount_paid'         => $paid,
                'status'              => $status,
                'paid_at'             => $share['paid_at'] ?? null,
                'covered_by_share_id' => $status === 'covered' ? $coveredBy : null,
                'covered_share_ids'   => $status === 'covers_other'
                    ? ($coveredChildrenByParent[$shareId] ?? [])
                    : [],
                'outstanding'         => $outstanding,
                'refund_due'          => $refundDue,
            ];
        }

        foreach ($itemStats as $itemId => &$itemStat) {
            $itemStat['total_outstanding'] = max(0, $itemStat['total_owed'] - $itemStat['total_collected']);
            $itemStat['total_refund_due'] = max(0, $itemStat['total_collected'] - $itemStat['total_owed']);
            if (isset($advancedMemberByItem[$itemId]) && $itemStat['total_refund_due'] > 0) {
                $advancedMemberId = $advancedMemberByItem[$itemId];
                $memberSummaries[$advancedMemberId]['refund_due'] += $itemStat['total_refund_due'];
            }
        }
        unset($itemStat);

        $totalCollected = 0;
        $totalOutstanding = 0;
        $totalRefundDue = 0;
        foreach ($itemStats as $itemStat) {
            $totalCollected += $itemStat['total_collected'];
            $totalOutstanding += $itemStat['total_outstanding'];
            $totalRefundDue += $itemStat['total_refund_due'];
        }

        foreach ($memberSummaries as &$memberSummary) {
            $memberSummary['net_balance'] = $memberSummary['refund_due'] - $memberSummary['outstanding'];
        }
        unset($memberSummary);

        $actualTotalCost         = 0;
        $hasActualCost           = false;
        $estimatedPerPersonTotal = 0;
        $formattedItems          = [];

        foreach ($items as $item) {
            $itemId       = (int) $item['id'];
            $estimated    = max(0, (int) ($item['estimated_cost'] ?? 0));
            $actual       = array_key_exists('actual_cost', $item) && $item['actual_cost'] !== null
                ? max(0, (int) $item['actual_cost'])
                : null;
            $stats        = $itemStats[$itemId] ?? [
                'total_owed'        => 0,
                'total_collected'   => 0,
                'total_outstanding' => 0,
                'total_paid_raw'    => 0,
                'total_refund_due'  => 0,
                'unentered_count'   => 0,
            ];

            $estimatedPerPersonTotal += $estimated;
            if ($actual !== null) {
                $hasActualCost   = true;
                $actualTotalCost += $actual;
            }

            $formattedItems[] = [
                'id'                => $itemId,
                'route_id'          => (int) ($item['route_id'] ?? 0),
                'route_name'        => (string) ($item['route_name'] ?? ''),
                'day_number'        => isset($item['day_number']) ? (int) $item['day_number'] : null,
                'location_id'       => (int) ($item['location_id'] ?? 0),
                'location_name'     => (string) ($item['location_name'] ?? ''),
                'category'          => (string) ($item['category'] ?? ''),
                'estimated_cost'    => $estimated,
                'actual_cost'       => $actual,
                'total_owed'        => $stats['total_owed'],
                'total_collected'   => $stats['total_collected'],
                'total_outstanding' => $stats['total_outstanding'],
                'total_paid_raw'    => $stats['total_paid_raw'],
                'total_refund_due'  => $stats['total_refund_due'],
                'unentered_count'   => $stats['unentered_count'],
            ];
        }

        return [
            'items'            => $formattedItems,
            'shares'           => $formattedShares,
            'member_summaries' => $memberSummaries,
            'summary'          => [
                'currency'                   => 'VND',
                'actual_total_cost'          => $hasActualCost ? $actualTotalCost : 0,
                'has_actual_cost'            => $hasActualCost,
                'estimated_per_person_total' => $estimatedPerPersonTotal,
                'estimated_group_total_cost' => $estimatedPerPersonTotal * $activeMemberCount,
                'active_member_count'        => $activeMemberCount,
                'total_owed'                 => $totalOwed,
                'collected'                  => $totalCollected,
                'outstanding'                => $totalOutstanding,
                'refund_due_total'           => $totalRefundDue,
                'total_paid_raw'             => $totalPaidRaw,
                'unentered_cells_count'      => $unenteredCells,
            ],
        ];
    }
}
