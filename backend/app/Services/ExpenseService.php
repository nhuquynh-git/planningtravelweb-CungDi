<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Nghiệp vụ bảng chi phí thực tế cho plan Premium (US-14..17, SPEC §7-8).
 *
 * - Tự động sinh ô chi phí trống (unpaid, amount_owed = NULL) cho các cặp (plan_member, location_item).
 * - Trưởng nhóm xem & sửa số tiền/trạng thái từng ô, sửa actual_cost và chia đều theo địa điểm.
 * - Thành viên active của plan Premium chỉ xem (read-only).
 * - Khách / người ngoài / plan Standard bị chặn truy cập chi phí thực tế.
 */
class ExpenseService
{
    /** Các trạng thái được coi là đã phát sinh giao dịch (AC-CP-06 / AC-CP-07, kể cả legacy). */
    public const TRANSACTION_HISTORY_STATUSES = [
        'paid', 'covers_other', 'advanced', 'short', 'partial', 'pays_for_all',
    ];

    /** Các trạng thái chưa tất toán theo BR-20 (kể cả legacy partial). */
    public const UNSETTLED_STATUSES = ['unpaid', 'short', 'partial'];

    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    // ------------------------------------------------------------------ unsettled & departure rules

    /**
     * Trả về tập plan_member_id đang có ít nhất 1 ô chi phí chưa tất toán trong 1 plan (BR-20).
     * Chưa tất toán khi: ô không phải miễn phí (waived/free) và (amount_owed IS NULL hoặc status thuộc unpaid/short/partial).
     *
     * @param list<int> $memberIds
     * @return array<int,bool> Map [plan_member_id => true]
     */
    public function unsettledMemberIds(int $planId, array $memberIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->table('expense_shares')
            ->select('plan_member_id')
            ->where('plan_id', $planId)
            ->whereIn('plan_member_id', $ids)
            ->whereNotIn('status', ['waived', 'free'])
            ->groupStart()
                ->where('amount_owed', null)
                ->orWhereIn('status', self::UNSETTLED_STATUSES)
            ->groupEnd()
            ->groupBy('plan_member_id')
            ->get()->getResultArray();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['plan_member_id']] = true;
        }

        return $result;
    }

    /**
     * Phiên bản kiểm tra chưa tất toán cho nhiều plan_member_id cùng lúc (dùng cho danh sách Plan của tôi).
     *
     * @param list<int> $memberIds
     * @return array<int,bool> Map [plan_member_id => true]
     */
    public function unsettledMemberIdsAcrossPlans(array $memberIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $memberIds), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $rows = $this->db->table('expense_shares')
            ->select('plan_member_id')
            ->whereIn('plan_member_id', $ids)
            ->whereNotIn('status', ['waived', 'free'])
            ->groupStart()
                ->where('amount_owed', null)
                ->orWhereIn('status', self::UNSETTLED_STATUSES)
            ->groupEnd()
            ->groupBy('plan_member_id')
            ->get()->getResultArray();

        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row['plan_member_id']] = true;
        }

        return $result;
    }

    /** Kiểm tra 1 thành viên có khoản chi phí chưa tất toán trong plan hay không (BR-20). */
    public function hasUnsettledCostsForMember(int $planId, int $memberId): bool
    {
        return isset($this->unsettledMemberIds($planId, [$memberId])[$memberId]);
    }

    /**
     * Xử lý ô chi phí khi thành viên rời plan (`left`) hoặc bị Trưởng nhóm xóa (`removed`) (BR-26, AC-CP-06/07).
     * Nên gọi bên trong transaction của thao tác rời/xóa thành viên.
     *
     * @return bool true nếu đã có giao dịch và giữ nguyên lịch sử ô chi phí (AC-CP-07); false nếu đã xóa ô (AC-CP-06).
     */
    public function handleMemberDeparture(int $planId, int $memberId, ?string $now = null): bool
    {
        $now ??= date('Y-m-d H:i:s');

        $memberShares = $this->db->query(
            'SELECT * FROM expense_shares WHERE plan_id = ? AND plan_member_id = ? FOR UPDATE',
            [$planId, $memberId]
        )->getResultArray();

        if ($memberShares === []) {
            return false;
        }

        // AC-CP-07: chỉ giữ lại khi có ít nhất 1 ô đã phát sinh giao dịch (paid, covers_other, advanced, short).
        foreach ($memberShares as $share) {
            $rawStatus = strtolower(trim((string) ($share['status'] ?? '')));
            if (in_array($rawStatus, self::TRANSACTION_HISTORY_STATUSES, true)) {
                return true;
            }
        }

        // AC-CP-06: chưa có giao dịch -> thu thập các item & ô covers_other bị ảnh hưởng trước khi xóa.
        $affectedItemIds = [];
        $affectedParents = [];
        foreach ($memberShares as $share) {
            $itemId = (int) $share['location_item_id'];
            $affectedItemIds[$itemId] = true;
            if ($share['covered_by_share_id'] !== null) {
                $affectedParents[$itemId][(int) $share['covered_by_share_id']] = true;
            }
        }

        $oldActualByItem    = [];
        $oldTotalOwedByItem = [];
        foreach (array_keys($affectedItemIds) as $itemId) {
            $itemRow = $this->db->query(
                'SELECT id, actual_cost FROM location_items WHERE id = ? FOR UPDATE',
                [$itemId]
            )->getRowArray();
            $oldActualByItem[$itemId] = $itemRow !== null && $itemRow['actual_cost'] !== null
                ? (int) $itemRow['actual_cost']
                : null;

            $itemShares = $this->db->query(
                'SELECT status, amount_owed FROM expense_shares WHERE plan_id = ? AND location_item_id = ? FOR UPDATE',
                [$planId, $itemId]
            )->getResultArray();
            $sumOwed = 0;
            foreach ($itemShares as $row) {
                if (ExpenseCalculator::normalizeStatus($row['status'] ?? null) !== 'waived') {
                    $sumOwed += max(0, (int) ($row['amount_owed'] ?? 0));
                }
            }
            $oldTotalOwedByItem[$itemId] = $sumOwed;
        }

        // Xóa toàn bộ ô chi phí của thành viên rời khỏi plan.
        $this->db->table('expense_shares')
            ->where('plan_id', $planId)
            ->where('plan_member_id', $memberId)
            ->delete();

        // Cập nhật lại amount_paid (và chuyển về paid nếu không còn bao ai khác) cho các ô covers_other liên quan.
        foreach ($affectedParents as $itemId => $parentMap) {
            foreach (array_keys($parentMap) as $parentShareId) {
                $this->recalculateCoversOtherShare($planId, $itemId, $parentShareId, $now);
            }
        }

        // Đồng bộ lại location_items.actual_cost cho các địa điểm trước đó khớp tổng amount_owed cũ,
        // rồi tính lại plans.actual_total_cost.
        foreach (array_keys($affectedItemIds) as $itemId) {
            if ($oldActualByItem[$itemId] !== null && $oldActualByItem[$itemId] === $oldTotalOwedByItem[$itemId]) {
                $this->syncItemActualCostFromShares($planId, $itemId, $now);
            }
        }
        $this->recalculatePlanActualTotal($planId);

        return false;
    }

    // ------------------------------------------------------------------ blank share generation

    /**
     * Sinh ô chi phí trống cho mọi thành viên active × mọi địa điểm của plan (khi nâng cấp Premium).
     * Nên gọi bên trong transaction của thao tác nâng cấp.
     */
    public function ensureBlankSharesForPlan(int $planId, ?string $now = null): int
    {
        $now ??= date('Y-m-d H:i:s');

        $members = $this->db->table('plan_members')->select('id')
            ->where('plan_id', $planId)->where('status', 'active')
            ->get()->getResultArray();
        $items = $this->db->table('location_items li')->select('li.id')
            ->join('routes r', 'r.id = li.route_id')
            ->where('r.plan_id', $planId)
            ->get()->getResultArray();

        if ($members === [] || $items === []) {
            return 0;
        }

        $memberIds = array_map(static fn (array $row): int => (int) $row['id'], $members);
        $itemIds   = array_map(static fn (array $row): int => (int) $row['id'], $items);

        return $this->insertMissingBlankShares($planId, $memberIds, $itemIds, $now);
    }

    /**
     * Sinh ô chi phí trống cho 1 thành viên mới được duyệt vào plan Premium.
     * Nên gọi bên trong transaction duyệt thành viên.
     */
    public function ensureBlankSharesForMember(int $planId, int $memberId, ?string $now = null): int
    {
        $now ??= date('Y-m-d H:i:s');

        $member = $this->db->table('plan_members')->select('id')
            ->where('id', $memberId)->where('plan_id', $planId)->where('status', 'active')
            ->get()->getRowArray();
        if ($member === null) {
            return 0;
        }

        $items = $this->db->table('location_items li')->select('li.id')
            ->join('routes r', 'r.id = li.route_id')
            ->where('r.plan_id', $planId)
            ->get()->getResultArray();
        if ($items === []) {
            return 0;
        }

        $itemIds = array_map(static fn (array $row): int => (int) $row['id'], $items);

        return $this->insertMissingBlankShares($planId, [$memberId], $itemIds, $now);
    }

    /**
     * Sinh ô chi phí trống cho mọi thành viên active khi thêm địa điểm mới vào plan Premium.
     * Nên gọi bên trong transaction thêm địa điểm.
     */
    public function ensureBlankSharesForItem(int $planId, int $itemId, ?string $now = null): int
    {
        $now ??= date('Y-m-d H:i:s');

        $item = $this->db->table('location_items li')->select('li.id')
            ->join('routes r', 'r.id = li.route_id')
            ->where('li.id', $itemId)->where('r.plan_id', $planId)
            ->get()->getRowArray();
        if ($item === null) {
            return 0;
        }

        $members = $this->db->table('plan_members')->select('id')
            ->where('plan_id', $planId)->where('status', 'active')
            ->get()->getResultArray();
        if ($members === []) {
            return 0;
        }

        $memberIds = array_map(static fn (array $row): int => (int) $row['id'], $members);

        return $this->insertMissingBlankShares($planId, $memberIds, [$itemId], $now);
    }

    /** Tính lại và lưu plans.actual_total_cost = Σ location_items.actual_cost của plan. */
    public function recalculatePlanActualTotal(int $planId): ?int
    {
        $row = $this->db->query(
            'SELECT COUNT(li.actual_cost) AS filled_count, COALESCE(SUM(li.actual_cost), 0) AS total_actual
             FROM location_items li
             INNER JOIN routes r ON r.id = li.route_id
             WHERE r.plan_id = ?',
            [$planId]
        )->getRowArray();

        $filledCount = (int) ($row['filled_count'] ?? 0);
        $totalActual = $filledCount > 0 ? (int) ($row['total_actual'] ?? 0) : null;

        $this->db->table('plans')->where('id', $planId)->update([
            'actual_total_cost' => $totalActual,
            'updated_at'        => date('Y-m-d H:i:s'),
        ]);

        return $totalActual;
    }

    // ------------------------------------------------------------------ read & write APIs

    public function createCustomExpense(int $planId, int $userId, array $data): array
    {
        $access = $this->assertPremiumAccess($planId, $userId, true);
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new \RuntimeException('Tên cột chi phí là bắt buộc', 422);
        }
        if (mb_strlen($name) > 150) {
            throw new \RuntimeException('Tên cột chi phí không được quá 150 ký tự', 422);
        }

        $actualCost = array_key_exists('actual_cost', $data)
            ? ExpenseCalculator::parseNonNegativeInt($data['actual_cost'], 'Giá tiền', true)
            : null;
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();
        $customId = $this->db->table('plan_custom_expenses')->insert([
            'plan_id' => $planId,
            'name' => $name,
            'actual_cost' => $actualCost,
            'created_by' => $userId,
            'created_at' => $now,
            'updated_at' => $now,
        ], true);
        if (! $customId) {
            $this->db->transRollback();
            throw new \RuntimeException('Không thể thêm cột chi phí', 500);
        }

        $members = $this->db->table('plan_members')
            ->select('id')
            ->where('plan_id', $planId)
            ->where('status', 'active')
            ->orderBy('id', 'asc')
            ->get()->getResultArray();
        foreach ($members as $member) {
            $this->db->table('plan_custom_expense_shares')->insert([
                'plan_id' => $planId,
                'custom_expense_id' => (int) $customId,
                'plan_member_id' => (int) $member['id'],
                'amount_owed' => null,
                'amount_paid' => 0,
                'status' => 'unpaid',
                'payment_status' => 'unpaid',
                'is_paid' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $this->db->transComplete();

        if (! $this->db->transStatus()) {
            throw new \RuntimeException('Không thể lưu cột chi phí', 500);
        }
        return $this->getActualExpenses($planId, $userId);
    }

    public function updateCustomExpense(int $planId, int $customId, int $userId, array $data): array
    {
        $this->assertPremiumAccess($planId, $userId, true);
        $custom = $this->db->table('plan_custom_expenses')
            ->where('id', $customId)->where('plan_id', $planId)
            ->get()->getRowArray();
        if ($custom === null) {
            throw new \RuntimeException('Không tìm thấy cột chi phí', 404);
        }

        $patch = [];
        if (array_key_exists('name', $data)) {
            $name = trim((string) $data['name']);
            if ($name === '' || mb_strlen($name) > 150) {
                throw new \RuntimeException('Tên cột chi phí không hợp lệ', 422);
            }
            $patch['name'] = $name;
        }
        if (array_key_exists('actual_cost', $data)) {
            $patch['actual_cost'] = ExpenseCalculator::parseNonNegativeInt($data['actual_cost'], 'Giá tiền', true);
        }
        if ($patch !== []) {
            $patch['updated_at'] = date('Y-m-d H:i:s');
            $this->db->table('plan_custom_expenses')->where('id', $customId)->update($patch);
        }
        return $this->getActualExpenses($planId, $userId);
    }

    public function deleteCustomExpense(int $planId, int $customId, int $userId): array
    {
        $this->assertPremiumAccess($planId, $userId, true);
        $this->db->table('plan_custom_expense_shares')
            ->where('plan_id', $planId)->where('custom_expense_id', $customId)->delete();
        $this->db->table('plan_custom_expenses')
            ->where('id', $customId)->where('plan_id', $planId)->delete();
        return $this->getActualExpenses($planId, $userId);
    }

    public function splitCustomExpense(int $planId, int $customId, int $userId, array $data): array
    {
        $this->assertPremiumAccess($planId, $userId, true);
        $custom = $this->db->table('plan_custom_expenses')
            ->where('id', $customId)->where('plan_id', $planId)
            ->get()->getRowArray();
        if ($custom === null) {
            throw new \RuntimeException('Không tìm thấy cột chi phí', 404);
        }
        $actualCost = ExpenseCalculator::parseNonNegativeInt($data['actual_cost'] ?? null, 'Giá tiền', false);
        $members = $this->db->table('plan_members')
            ->select('id')->where('plan_id', $planId)->where('status', 'active')
            ->orderBy('id', 'asc')->get()->getResultArray();
        $memberIds = array_map(static fn (array $row): int => (int) $row['id'], $members);
        $allocation = ExpenseCalculator::splitEvenly($actualCost, $memberIds);
        $now = date('Y-m-d H:i:s');

        $this->db->transStart();
        $this->db->table('plan_custom_expenses')->where('id', $customId)->update([
            'actual_cost' => $actualCost,
            'updated_at' => $now,
        ]);
        foreach ($allocation as $memberId => $owed) {
            $exists = $this->db->table('plan_custom_expense_shares')
                ->where('custom_expense_id', $customId)->where('plan_member_id', $memberId)
                ->get()->getRowArray();
            $status = $owed === 0 ? 'waived' : 'unpaid';
            $fields = [
                'plan_id' => $planId,
                'custom_expense_id' => $customId,
                'plan_member_id' => $memberId,
                'amount_owed' => $owed,
                'amount_paid' => 0,
                'status' => $status,
                'payment_status' => ExpenseCalculator::toLegacyPaymentStatus($status),
                'is_paid' => ExpenseCalculator::toIsPaidFlag($status),
                'updated_at' => $now,
            ];
            if ($exists) {
                $this->db->table('plan_custom_expense_shares')->where('id', (int) $exists['id'])->update($fields);
            } else {
                $fields['created_at'] = $now;
                $this->db->table('plan_custom_expense_shares')->insert($fields);
            }
        }
        $this->db->transComplete();
        return $this->getActualExpenses($planId, $userId);
    }

    private function updateCustomShare(int $planId, int $shareId, int $userId, array $data): array
    {
        $this->assertPremiumAccess($planId, $userId, true);
        $share = $this->db->table('plan_custom_expense_shares')
            ->where('id', $shareId)->where('plan_id', $planId)
            ->get()->getRowArray();
        if ($share === null) {
            throw new \RuntimeException('Không tìm thấy ô chi phí tùy chỉnh', 404);
        }
        $status = ExpenseCalculator::normalizeStatus((string) ($data['status'] ?? 'unpaid'));
        $owed = array_key_exists('amount_owed', $data)
            ? ExpenseCalculator::parseNonNegativeInt($data['amount_owed'], 'Số tiền phải đóng', true)
            : ($share['amount_owed'] !== null ? (int) $share['amount_owed'] : null);
        $paid = array_key_exists('amount_paid', $data)
            ? ExpenseCalculator::parseNonNegativeInt($data['amount_paid'], 'Số tiền đã đóng', false)
            : (int) ($share['amount_paid'] ?? 0);
        if ($status === 'paid') {
            $paid = (int) ($owed ?? 0);
        } elseif ($status === 'unpaid') {
            $paid = 0;
        } elseif ($status === 'waived') {
            $owed = 0;
            $paid = 0;
        }
        $now = date('Y-m-d H:i:s');
        $this->db->table('plan_custom_expense_shares')->where('id', $shareId)->update([
            'amount_owed' => $owed,
            'amount_paid' => $paid,
            'status' => $status,
            'payment_status' => ExpenseCalculator::toLegacyPaymentStatus($status),
            'is_paid' => ExpenseCalculator::toIsPaidFlag($status),
            'paid_at' => in_array($status, ['paid', 'advanced', 'short'], true) ? $now : null,
            'updated_at' => $now,
        ]);
        return $this->getActualExpenses($planId, $userId);
    }

    /**
     * Lấy đầy đủ bảng chi phí thực tế (thành viên × địa điểm + tổng hợp) của plan Premium.
     * Chỉ Trưởng nhóm và Thành viên active của plan Premium mới được truy cập.
     *
     * @return array<string,mixed>
     */
    public function getActualExpenses(int $planId, int $userId): array
    {
        $access = $this->assertPremiumAccess($planId, $userId, false);
        $plan   = $access['plan'];

        // Thành viên hiển thị: tất cả active + thành viên left/removed còn giữ ô lịch sử chi phí.
        $memberRows = $this->db->query(
            "SELECT pm.id, pm.user_id, pm.role, pm.status, pm.joined_at, pm.left_at,
                    u.name, u.username, u.avatar_url
             FROM plan_members pm
             INNER JOIN users u ON u.id = pm.user_id
             WHERE pm.plan_id = ?
               AND (
                   pm.status = 'active'
                   OR EXISTS (
                       SELECT 1 FROM expense_shares es
                       WHERE es.plan_id = pm.plan_id AND es.plan_member_id = pm.id
                   )
               )
             ORDER BY (pm.role = 'truong_nhom') DESC, (pm.status = 'active') DESC, pm.joined_at ASC, pm.id ASC",
            [$planId]
        )->getResultArray();

        $members = array_map(static fn (array $row): array => [
            'id'         => (int) $row['id'],
            'user_id'    => (int) $row['user_id'],
            'name'       => trim((string) ($row['name'] ?? '')) ?: (string) $row['username'],
            'username'   => (string) $row['username'],
            'avatar_url' => $row['avatar_url'],
            'role'       => (string) $row['role'],
            'status'     => (string) $row['status'],
            'joined_at'  => $row['joined_at'],
            'left_at'    => $row['left_at'],
        ], $memberRows);

        $itemRows = $this->db->table('location_items li')
            ->select(
                'li.id, li.route_id, li.location_id, li.category, li.order_index, '
                . 'li.estimated_cost, li.actual_cost, r.name AS route_name, r.day_number, '
                . 'l.name AS location_name',
                false
            )
            ->join('routes r', 'r.id = li.route_id')
            ->join('locations l', 'l.id = li.location_id')
            ->where('r.plan_id', $planId)
            ->orderBy('r.day_number', 'asc')
            ->orderBy('r.order_index', 'asc')
            ->orderBy('li.order_index', 'asc')
            ->orderBy('li.id', 'asc')
            ->get()->getResultArray();

        $itemIds   = array_map(static fn (array $row): int => (int) $row['id'], $itemRows);
        $memberIds = array_map(static fn (array $row): int => (int) $row['id'], $members);

        $shareRows = [];
        if ($itemIds !== [] && $memberIds !== []) {
            $shareRows = $this->db->table('expense_shares')
                ->where('plan_id', $planId)
                ->whereIn('location_item_id', $itemIds)
                ->whereIn('plan_member_id', $memberIds)
                ->orderBy('id', 'asc')
                ->get()->getResultArray();
        }

        if ($this->db->tableExists('plan_custom_expenses')) {
            $customRows = $this->db->table('plan_custom_expenses')
                ->where('plan_id', $planId)
                ->orderBy('id', 'asc')
                ->get()->getResultArray();
            foreach ($customRows as $custom) {
                $customId = (int) $custom['id'];
                $virtualId = -$customId;
                $itemRows[] = [
                    'id' => $virtualId,
                    'route_id' => null,
                    'route_name' => null,
                    'day_number' => null,
                    'location_id' => null,
                    'location_name' => (string) $custom['name'],
                    'category' => null,
                    'order_index' => null,
                    'estimated_cost' => 0,
                    'actual_cost' => $custom['actual_cost'] !== null ? (int) $custom['actual_cost'] : null,
                    'custom_expense' => true,
                    'custom_expense_id' => $customId,
                ];
            }

            if ($memberIds !== []) {
                $customShareRows = $this->db->table('plan_custom_expense_shares')
                    ->where('plan_id', $planId)
                    ->whereIn('plan_member_id', $memberIds)
                    ->orderBy('id', 'asc')
                    ->get()->getResultArray();
                foreach ($customShareRows as $share) {
                    $shareRows[] = [
                        'id' => -((int) $share['id']),
                        'plan_id' => $planId,
                        'plan_member_id' => (int) $share['plan_member_id'],
                        'location_item_id' => -((int) $share['custom_expense_id']),
                        'amount_owed' => $share['amount_owed'] !== null ? (int) $share['amount_owed'] : null,
                        'amount_paid' => (int) ($share['amount_paid'] ?? 0),
                        'status' => (string) ($share['status'] ?? 'unpaid'),
                        'paid_at' => $share['paid_at'] ?? null,
                        'covered_by_share_id' => null,
                        'custom_expense_share_id' => (int) $share['id'],
                    ];
                }
            }
        }

        $computed = ExpenseCalculator::summarize($itemRows, $members, $shareRows);

        $memberStatusById = [];
        foreach ($members as $member) {
            $memberStatusById[$member['id']] = $member['status'];
        }
        foreach ($computed['shares'] as &$formattedShare) {
            $memberStatus               = $memberStatusById[$formattedShare['plan_member_id']] ?? '';
            $formattedShare['can_edit'] = $access['is_owner'] && $memberStatus === 'active';
        }
        unset($formattedShare);

        return [
            'plan_id'          => $planId,
            'plan_tier'        => (string) ($plan['plan_tier'] ?? 'premium'),
            'can_edit'         => $access['is_owner'],
            'members'          => $members,
            'items'            => $computed['items'],
            'shares'           => $computed['shares'],
            'member_summaries' => array_values($computed['member_summaries']),
            'summary'          => $computed['summary'],
        ];
    }

    /**
     * Trưởng nhóm cập nhật tiền và/hoặc trạng thái của 1 ô chi phí.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateShare(int $planId, int $shareId, int $userId, array $data): array
    {
        $access = $this->assertPremiumAccess($planId, $userId, true);
        $plan   = $access['plan'];
        if ($shareId < 0) {
            return $this->updateCustomShare($planId, -$shareId, $userId, $data);
        }
        $now    = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $share = $this->db->query(
                'SELECT * FROM expense_shares WHERE id = ? AND plan_id = ? FOR UPDATE',
                [$shareId, $planId]
            )->getRowArray();
            if ($share === null) {
                throw new \RuntimeException('Không tìm thấy ô chi phí trong plan này', 404);
            }

            $itemId   = (int) $share['location_item_id'];
            $memberId = (int) $share['plan_member_id'];

            // Đảm bảo location_item và plan_member thực sự khớp plan_id.
            $item = $this->db->query(
                'SELECT li.id, li.actual_cost, li.estimated_cost, r.plan_id
                 FROM location_items li
                 INNER JOIN routes r ON r.id = li.route_id
                 WHERE li.id = ? AND r.plan_id = ? FOR UPDATE',
                [$itemId, $planId]
            )->getRowArray();
            if ($item === null) {
                throw new \RuntimeException('Địa điểm không thuộc plan này', 404);
            }

            $member = $this->db->table('plan_members')->select('id, plan_id, status')
                ->where('id', $memberId)->where('plan_id', $planId)
                ->get()->getRowArray();
            if ($member === null) {
                throw new \RuntimeException('Thành viên không thuộc plan này', 404);
            }
            if (($member['status'] ?? '') !== 'active') {
                throw new \RuntimeException('Không thể chỉnh sửa ô chi phí của thành viên đã rời nhóm', 409);
            }

            // Khóa toàn bộ ô cùng location_item (kèm trạng thái thành viên) để xử lý nguyên tử quan hệ Bao/Được bao.
            $siblingRows = $this->db->query(
                'SELECT es.*, pm.status AS member_status
                 FROM expense_shares es
                 INNER JOIN plan_members pm ON pm.id = es.plan_member_id
                 WHERE es.plan_id = ? AND es.location_item_id = ?
                 FOR UPDATE',
                [$planId, $itemId]
            )->getResultArray();
            $siblings     = [];
            $oldTotalOwed = 0;
            foreach ($siblingRows as $row) {
                $siblings[(int) $row['id']] = $row;
                if (ExpenseCalculator::normalizeStatus($row['status'] ?? null) !== 'waived') {
                    $oldTotalOwed += max(0, (int) ($row['amount_owed'] ?? 0));
                }
            }
            $oldItemActual = $item['actual_cost'] !== null ? (int) $item['actual_cost'] : null;

            $currentStatus = ExpenseCalculator::normalizeStatus($share['status'] ?? null);
            if (array_key_exists('status', $data) && $data['status'] !== null && $data['status'] !== '') {
                $nextStatus = trim((string) $data['status']);
                if (! ExpenseCalculator::isValidSpecStatus($nextStatus)) {
                    throw new \RuntimeException('Trạng thái đóng tiền không hợp lệ', 422);
                }
            } else {
                $nextStatus = $currentStatus;
            }

            $amountOwed = array_key_exists('amount_owed', $data)
                ? ExpenseCalculator::parseNonNegativeInt($data['amount_owed'], 'Số tiền phải đóng', true)
                : ($share['amount_owed'] === null ? null : (int) $share['amount_owed']);

            $inputPaidProvided = array_key_exists('amount_paid', $data);
            $inputPaid         = $inputPaidProvided
                ? ExpenseCalculator::parseNonNegativeInt($data['amount_paid'], 'Số tiền đã đóng', true)
                : (int) ($share['amount_paid'] ?? 0);

            $explicitItemActualProvided = array_key_exists('actual_cost', $data);
            $explicitItemActual         = $explicitItemActualProvided
                ? ExpenseCalculator::parseNonNegativeInt($data['actual_cost'], 'Tổng chi phí thực tế địa điểm', true)
                : null;

            $oldParentId    = $share['covered_by_share_id'] !== null ? (int) $share['covered_by_share_id'] : null;
            $oldPaidAt      = $share['paid_at'] ?? null;
            $parentsToSync  = [];

            if ($nextStatus === 'unpaid') {
                $this->releaseCoveredChildren($shareId, $siblings, $now);
                if ($oldParentId !== null) {
                    $parentsToSync[$oldParentId] = true;
                }
                $this->writeShareRow($shareId, [
                    'amount_owed'               => $amountOwed,
                    'amount_paid'               => 0,
                    'status'                    => 'unpaid',
                    'paid_at'                   => null,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            } elseif ($nextStatus === 'waived') {
                $this->releaseCoveredChildren($shareId, $siblings, $now);
                if ($oldParentId !== null) {
                    $parentsToSync[$oldParentId] = true;
                }
                $this->writeShareRow($shareId, [
                    'amount_owed'               => 0,
                    'amount_paid'               => 0,
                    'status'                    => 'waived',
                    'paid_at'                   => null,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            } elseif ($nextStatus === 'paid') {
                if ($amountOwed === null) {
                    throw new \RuntimeException('Vui lòng nhập số tiền phải đóng trước khi đánh dấu Đã đóng', 422);
                }
                $this->releaseCoveredChildren($shareId, $siblings, $now);
                if ($oldParentId !== null) {
                    $parentsToSync[$oldParentId] = true;
                }
                $this->writeShareRow($shareId, [
                    'amount_owed'               => $amountOwed,
                    'amount_paid'               => $amountOwed,
                    'status'                    => 'paid',
                    'paid_at'                   => $oldPaidAt ?: $now,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            } elseif ($nextStatus === 'short') {
                if ($amountOwed === null || $amountOwed <= 0) {
                    throw new \RuntimeException('Số tiền phải đóng phải lớn hơn 0 khi chọn trạng thái Thiếu', 422);
                }
                if ($inputPaid === null || $inputPaid <= 0 || $inputPaid >= $amountOwed) {
                    throw new \RuntimeException('Số tiền đã đóng phải lớn hơn 0 và nhỏ hơn số tiền phải đóng', 422);
                }
                $this->releaseCoveredChildren($shareId, $siblings, $now);
                if ($oldParentId !== null) {
                    $parentsToSync[$oldParentId] = true;
                }
                $this->writeShareRow($shareId, [
                    'amount_owed'               => $amountOwed,
                    'amount_paid'               => $inputPaid,
                    'status'                    => 'short',
                    'paid_at'                   => $oldPaidAt ?: $now,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            } elseif ($nextStatus === 'advanced') {
                if ($amountOwed === null) {
                    throw new \RuntimeException('Vui lòng nhập số tiền phải đóng trước khi chọn Ứng trước', 422);
                }
                if ($inputPaid === null || $inputPaid <= 0) {
                    throw new \RuntimeException('Số tiền ứng trước phải lớn hơn 0', 422);
                }
                if ($inputPaid < $amountOwed) {
                    throw new \RuntimeException('Số tiền ứng trước phải lớn hơn hoặc bằng số tiền phải đóng', 422);
                }
                $this->releaseCoveredChildren($shareId, $siblings, $now);
                if ($oldParentId !== null) {
                    $parentsToSync[$oldParentId] = true;
                }
                $this->writeShareRow($shareId, [
                    'amount_owed'               => $amountOwed,
                    'amount_paid'               => $inputPaid,
                    'status'                    => 'advanced',
                    'paid_at'                   => $oldPaidAt ?: $now,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            } elseif ($nextStatus === 'covers_other') {
                if ($amountOwed === null) {
                    throw new \RuntimeException('Vui lòng nhập số tiền phần của người bao trước khi chọn Bao', 422);
                }
                $targetIds = $this->resolveCoveredShareIds($shareId, $data, $siblings);
                if ($targetIds === []) {
                    throw new \RuntimeException('Trạng thái Bao bắt buộc chọn ít nhất 1 thành viên được bao trong cùng địa điểm', 422);
                }

                if ($oldParentId !== null) {
                    $parentsToSync[$oldParentId] = true;
                }

                // Kiểm tra từng ô mục tiêu được bao và cộng dồn phần nghĩa vụ của họ.
                $coveredTotal = 0;
                foreach ($targetIds as $targetId) {
                    if ($targetId === $shareId) {
                        throw new \RuntimeException('Thành viên không thể tự bao chính mình', 422);
                    }
                    if (! isset($siblings[$targetId])) {
                        throw new \RuntimeException('Ô chi phí được bao phải thuộc cùng địa điểm', 422);
                    }
                    $target       = $siblings[$targetId];
                    if (($target['member_status'] ?? '') !== 'active') {
                        throw new \RuntimeException('Không thể bao thành viên đã rời nhóm', 409);
                    }
                    $targetStatus = ExpenseCalculator::normalizeStatus($target['status'] ?? null);
                    if ($targetStatus === 'waived') {
                        throw new \RuntimeException('Không thể bao thành viên đang ở trạng thái Miễn phí', 422);
                    }
                    if ($targetStatus === 'covers_other') {
                        throw new \RuntimeException('Không thể bao thành viên đang bao người khác ở địa điểm này', 422);
                    }
                    if ($target['amount_owed'] === null) {
                        throw new \RuntimeException('Thành viên được bao cần có số tiền phải đóng trước khi chọn Bao', 422);
                    }
                    $coveredTotal += max(0, (int) $target['amount_owed']);

                    $targetOldParent = $target['covered_by_share_id'] !== null ? (int) $target['covered_by_share_id'] : null;
                    if ($targetOldParent !== null && $targetOldParent !== $shareId) {
                        if (($siblings[$targetOldParent]['member_status'] ?? 'active') !== 'active') {
                            throw new \RuntimeException('Không thể thay đổi liên kết chi phí của thành viên đã rời nhóm', 409);
                        }
                        $parentsToSync[$targetOldParent] = true;
                    }
                }

                // Bỏ liên kết các ô trước đây được ô này bao nhưng không còn được chọn (giữ nguyên amount_owed gốc).
                foreach ($siblings as $otherId => $otherRow) {
                    $otherParent = $otherRow['covered_by_share_id'] !== null ? (int) $otherRow['covered_by_share_id'] : null;
                    if ($otherParent === $shareId && ! in_array($otherId, $targetIds, true)) {
                        if (($otherRow['member_status'] ?? '') !== 'active') {
                            throw new \RuntimeException('Không thể thay đổi ô chi phí của thành viên đã rời nhóm', 409);
                        }
                        $this->writeShareRow($otherId, [
                            'amount_owed'               => $otherRow['amount_owed'] === null ? null : (int) $otherRow['amount_owed'],
                            'amount_paid'               => 0,
                            'status'                    => 'unpaid',
                            'paid_at'                   => null,
                            'covered_by_share_id'       => null,
                            'covered_by_plan_member_id' => null,
                        ], $now);
                    }
                }

                // Cập nhật các ô được bao sang trạng thái covered, giữ nguyên phần nghĩa vụ gốc amount_owed.
                foreach ($targetIds as $targetId) {
                    $targetRow = $siblings[$targetId];
                    $this->writeShareRow($targetId, [
                        'amount_owed'               => max(0, (int) $targetRow['amount_owed']),
                        'amount_paid'               => 0,
                        'status'                    => 'covered',
                        'paid_at'                   => null,
                        'covered_by_share_id'       => $shareId,
                        'covered_by_plan_member_id' => $memberId,
                    ], $now);
                }

                $this->writeShareRow($shareId, [
                    'amount_owed'               => $amountOwed,
                    'amount_paid'               => $amountOwed + $coveredTotal,
                    'status'                    => 'covers_other',
                    'paid_at'                   => $oldPaidAt ?: $now,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            } elseif ($nextStatus === 'covered') {
                if ($amountOwed === null) {
                    throw new \RuntimeException('Vui lòng nhập số tiền phải đóng của thành viên được bao', 422);
                }
                $rawParent = array_key_exists('covered_by_share_id', $data)
                    ? $data['covered_by_share_id']
                    : $oldParentId;
                $parentShareId = $this->parsePositiveId($rawParent, 'Người bao');
                if ($parentShareId === $shareId) {
                    throw new \RuntimeException('Thành viên không thể tự bao chính mình', 422);
                }
                if (! isset($siblings[$parentShareId])) {
                    throw new \RuntimeException('Người bao phải thuộc cùng địa điểm trong plan', 422);
                }

                $parentRow    = $siblings[$parentShareId];
                if (($parentRow['member_status'] ?? '') !== 'active') {
                    throw new \RuntimeException('Không thể chọn thành viên đã rời nhóm làm người bao', 409);
                }
                $parentStatus = ExpenseCalculator::normalizeStatus($parentRow['status'] ?? null);
                if ($parentStatus === 'waived') {
                    throw new \RuntimeException('Không thể chọn thành viên Miễn phí làm người bao', 422);
                }
                if ($parentStatus === 'covered') {
                    throw new \RuntimeException('Không thể chọn thành viên đang Được bao làm người bao', 422);
                }
                if ($parentRow['amount_owed'] === null) {
                    throw new \RuntimeException('Người bao cần có số tiền phải đóng trước khi liên kết', 422);
                }
                // Nếu ô hiện tại trước đó là covers_other, gỡ các ô con của nó về unpaid.
                $this->releaseCoveredChildren($shareId, $siblings, $now);

                if ($oldParentId !== null && $oldParentId !== $parentShareId) {
                    $parentsToSync[$oldParentId] = true;
                }

                $this->writeShareRow($shareId, [
                    'amount_owed'               => $amountOwed,
                    'amount_paid'               => 0,
                    'status'                    => 'covered',
                    'paid_at'                   => null,
                    'covered_by_share_id'       => $parentShareId,
                    'covered_by_plan_member_id' => (int) $parentRow['plan_member_id'],
                ], $now);

                // Tự động chuyển ô đích sang covers_other và tính lại amount_paid.
                $parentsToSync[$parentShareId] = true;
            }

            // Đồng bộ lại các ô covers_other chịu ảnh hưởng (đổi người bao / đổi owed của ô covered / bỏ bao).
            foreach (array_keys($parentsToSync) as $affectedParentId) {
                if ($affectedParentId !== $shareId) {
                    if (($siblings[$affectedParentId]['member_status'] ?? 'active') !== 'active') {
                        throw new \RuntimeException('Không thể thay đổi ô chi phí của thành viên đã rời nhóm', 409);
                    }
                    $this->recalculateCoversOtherShare($planId, $itemId, $affectedParentId, $now);
                }
            }

            // Đồng bộ actual_cost:
            // - Nếu TN gửi kèm actual_cost tường minh -> dùng giá trị đó.
            // - Nếu trước khi sửa actual_cost đang trống hoặc khớp tổng các ô cũ -> đồng bộ theo tổng ô mới.
            // - Nếu TN đã chủ động đặt tổng thực tế riêng khác tổng ô -> giữ nguyên để cảnh báo chênh lệch.
            if ($explicitItemActualProvided) {
                $this->db->table('location_items')->where('id', $itemId)->update([
                    'actual_cost' => $explicitItemActual,
                    'updated_at'  => $now,
                ]);
            } elseif ($oldItemActual === null || $oldItemActual === $oldTotalOwed) {
                $this->syncItemActualCostFromShares($planId, $itemId, $now);
            }

            $this->recalculatePlanActualTotal($planId);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        (new NotificationService())->notifyCostUpdated($planId, $userId, (string) ($plan['title'] ?? ''));

        return $this->getActualExpenses($planId, $userId);
    }

    /**
     * Trưởng nhóm cập nhật tổng chi phí thực tế cả nhóm (`location_items.actual_cost`) của 1 địa điểm.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function updateItemActualCost(int $planId, int $itemId, int $userId, array $data): array
    {
        $access = $this->assertPremiumAccess($planId, $userId, true);
        $plan   = $access['plan'];
        $now    = date('Y-m-d H:i:s');

        if (! array_key_exists('actual_cost', $data)) {
            throw new \RuntimeException('Thiếu chi phí thực tế của địa điểm', 422);
        }

        $actualCost = ExpenseCalculator::parseNonNegativeInt($data['actual_cost'], 'Chi phí thực tế', true);

        $this->db->transBegin();
        try {
            $item = $this->db->query(
                'SELECT li.id, li.location_id FROM location_items li
                 INNER JOIN routes r ON r.id = li.route_id
                 WHERE li.id = ? AND r.plan_id = ? FOR UPDATE',
                [$itemId, $planId]
            )->getRowArray();
            if ($item === null) {
                throw new \RuntimeException('Không tìm thấy địa điểm trong plan này', 404);
            }

            $this->db->table('location_items')->where('id', $itemId)->update([
                'actual_cost' => $actualCost,
                'updated_at'  => $now,
            ]);

            $this->recalculatePlanActualTotal($planId);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        (new NotificationService())->notifyCostUpdated($planId, $userId, (string) ($plan['title'] ?? ''));

        return $this->getActualExpenses($planId, $userId);
    }

    /**
     * Nút "Chia đều" cho 1 địa điểm (SPEC §8): chia actual_cost đều cho thành viên active (trừ waived).
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function splitItemEvenly(int $planId, int $itemId, int $userId, array $data = []): array
    {
        $access = $this->assertPremiumAccess($planId, $userId, true);
        $plan   = $access['plan'];
        $now    = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $item = $this->db->query(
                'SELECT li.id, li.location_id, li.actual_cost FROM location_items li
                 INNER JOIN routes r ON r.id = li.route_id
                 WHERE li.id = ? AND r.plan_id = ? FOR UPDATE',
                [$itemId, $planId]
            )->getRowArray();
            if ($item === null) {
                throw new \RuntimeException('Không tìm thấy địa điểm trong plan này', 404);
            }

            if (array_key_exists('actual_cost', $data) && $data['actual_cost'] !== null && $data['actual_cost'] !== '') {
                $actualCost = ExpenseCalculator::parseNonNegativeInt($data['actual_cost'], 'Chi phí thực tế', false);
                $this->db->table('location_items')->where('id', $itemId)->update([
                    'actual_cost' => $actualCost,
                    'updated_at'  => $now,
                ]);
            } else {
                if ($item['actual_cost'] === null) {
                    throw new \RuntimeException('Vui lòng nhập tổng chi phí thực tế của địa điểm trước khi chia đều', 422);
                }
                $actualCost = max(0, (int) $item['actual_cost']);
            }

            // Đảm bảo mọi thành viên active đều đã có ô chi phí cho địa điểm này.
            $this->ensureBlankSharesForItem($planId, $itemId, $now);

            if ($actualCost === 0) {
                $this->setZeroCostSharesWaived($planId, $itemId, $now);
                $this->recalculatePlanActualTotal($planId);
                $this->db->transCommit();
                (new NotificationService())->notifyCostUpdated($planId, $userId, (string) ($plan['title'] ?? ''));
                return $this->getActualExpenses($planId, $userId);
            }

            $rows = $this->db->query(
                "SELECT es.*, pm.status AS member_status
                 FROM expense_shares es
                 INNER JOIN plan_members pm ON pm.id = es.plan_member_id
                 WHERE es.plan_id = ? AND es.location_item_id = ?
                 FOR UPDATE",
                [$planId, $itemId]
            )->getResultArray();

            $eligibleMemberIds = [];
            $shareByMemberId   = [];
            $coversOtherIds    = [];
            foreach ($rows as $row) {
                $memberId = (int) $row['plan_member_id'];
                $status   = ExpenseCalculator::normalizeStatus($row['status'] ?? null);
                $shareByMemberId[$memberId] = $row;
                if (($row['member_status'] ?? '') === 'active' && $status !== 'waived') {
                    $eligibleMemberIds[] = $memberId;
                }
                if (($row['member_status'] ?? '') === 'active' && $status === 'covers_other') {
                    $coversOtherIds[] = (int) $row['id'];
                }
            }

            if ($eligibleMemberIds === []) {
                throw new \RuntimeException('Không có thành viên hợp lệ để chia đều chi phí', 422);
            }

            $allocation = ExpenseCalculator::splitEvenly($actualCost, $eligibleMemberIds);

            foreach ($allocation as $memberId => $newOwed) {
                $row     = $shareByMemberId[$memberId];
                $shareId = (int) $row['id'];
                $status  = ExpenseCalculator::normalizeStatus($row['status'] ?? null);
                $oldPaid = max(0, (int) ($row['amount_paid'] ?? 0));
                $paidAt  = $row['paid_at'] ?? null;

                $nextStatus = $status;
                $nextPaid   = $oldPaid;
                $nextPaidAt = $paidAt;

                switch ($status) {
                    case 'unpaid':
                        $nextPaid   = 0;
                        $nextPaidAt = null;
                        break;

                    case 'paid':
                        $nextPaid   = $newOwed;
                        $nextPaidAt = $paidAt ?: $now;
                        break;

                    case 'short':
                        if ($newOwed === 0 || $oldPaid >= $newOwed) {
                            $nextStatus = 'paid';
                            $nextPaid   = $newOwed;
                        } else {
                            $nextPaid = $oldPaid;
                        }
                        $nextPaidAt = $paidAt ?: $now;
                        break;

                    case 'advanced':
                        $nextPaid   = max($oldPaid, $newOwed);
                        $nextPaidAt = $paidAt ?: $now;
                        break;

                    case 'covered':
                        $nextPaid   = 0;
                        $nextPaidAt = null;
                        break;

                    case 'covers_other':
                        // Sẽ tính lại amount_paid sau khi toàn bộ amount_owed của các ô covered đã cập nhật.
                        $nextPaid   = $newOwed;
                        $nextPaidAt = $paidAt ?: $now;
                        break;
                }

                $this->writeShareRow($shareId, [
                    'amount_owed'               => $newOwed,
                    'amount_paid'               => $nextPaid,
                    'status'                    => $nextStatus,
                    'paid_at'                   => $nextPaidAt,
                    'covered_by_share_id'       => $nextStatus === 'covered' ? ($row['covered_by_share_id'] !== null ? (int) $row['covered_by_share_id'] : null) : null,
                    'covered_by_plan_member_id' => $nextStatus === 'covered' ? ($row['covered_by_plan_member_id'] !== null ? (int) $row['covered_by_plan_member_id'] : null) : null,
                ], $now);
            }

            // Tính lại amount_paid cho các ô covers_other của địa điểm sau khi chia đều.
            foreach ($coversOtherIds as $parentId) {
                $this->recalculateCoversOtherShare($planId, $itemId, $parentId, $now);
            }

            $this->recalculatePlanActualTotal($planId);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        (new NotificationService())->notifyCostUpdated($planId, $userId, (string) ($plan['title'] ?? ''));

        return $this->getActualExpenses($planId, $userId);
    }

    // ------------------------------------------------------------------ internal helpers

    /**
     * Kiểm tra quyền truy cập chi phí thực tế (SPEC §5):
     * - Yêu cầu plan tồn tại, không bị xóa mềm, plan_tier === 'premium'.
     * - Chỉ sửa: bắt buộc là Trưởng nhóm (owner).
     * - Xem: Trưởng nhóm hoặc Thành viên active.
     *
     * @return array{plan:array<string,mixed>,is_owner:bool}
     */
    private function assertPremiumAccess(int $planId, int $userId, bool $requireOwner): array
    {
        $plan = $this->db->table('plans')->where('id', $planId)->get()->getRowArray();
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }

        $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
        $isOwner = $ownerId === $userId;

        if ($requireOwner) {
            if (! $isOwner) {
                throw new \RuntimeException('Chỉ trưởng nhóm mới được chỉnh sửa chi phí thực tế', 403);
            }
        } else {
            $isActiveMember = $this->db->table('plan_members')
                ->where('plan_id', $planId)
                ->where('user_id', $userId)
                ->where('status', 'active')
                ->countAllResults() > 0;
            if (! $isOwner && ! $isActiveMember) {
                throw new \RuntimeException('Bạn không có quyền xem chi phí thực tế của plan này', 403);
            }
        }

        if (($plan['plan_tier'] ?? 'standard') !== 'premium') {
            throw new \RuntimeException('Chi phí thực tế chỉ khả dụng cho plan Premium', 403);
        }

        return ['plan' => $plan, 'is_owner' => $isOwner];
    }

    /**
     * Chèn các cặp (plan_member_id, location_item_id) còn thiếu mà không tạo trùng UNIQUE.
     *
     * @param list<int> $memberIds
     * @param list<int> $itemIds
     */
    private function insertMissingBlankShares(int $planId, array $memberIds, array $itemIds, string $now): int
    {
        $existingRows = $this->db->table('expense_shares')
            ->select('plan_member_id, location_item_id')
            ->whereIn('plan_member_id', $memberIds)
            ->whereIn('location_item_id', $itemIds)
            ->get()->getResultArray();

        $existing = [];
        foreach ($existingRows as $row) {
            $existing[(int) $row['plan_member_id'] . ':' . (int) $row['location_item_id']] = true;
        }

        $inserted = 0;
        foreach ($memberIds as $memberId) {
            foreach ($itemIds as $itemId) {
                $key = $memberId . ':' . $itemId;
                if (isset($existing[$key])) {
                    continue;
                }
                if (! $this->db->table('expense_shares')->insert([
                    'plan_id'                   => $planId,
                    'plan_member_id'            => $memberId,
                    'location_item_id'          => $itemId,
                    'amount_owed'               => null,
                    'amount_paid'               => 0,
                    'status'                    => 'unpaid',
                    'payment_status'            => 'unpaid',
                    'is_paid'                   => 0,
                    'paid_at'                   => null,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ])) {
                    throw new \RuntimeException('Không thể tạo ô chi phí cho plan Premium', 500);
                }
                $existing[$key] = true;
                $inserted++;
            }
        }

        return $inserted;
    }

    /**
     * Ghi 1 dòng expense_shares đồng bộ cả cột chuẩn SPEC và cột legacy.
     *
     * @param array{
     *   amount_owed:?int,
     *   amount_paid:int,
     *   status:string,
     *   paid_at:?string,
     *   covered_by_share_id:?int,
     *   covered_by_plan_member_id:?int
     * } $fields
     */
    private function writeShareRow(int $shareId, array $fields, string $now): void
    {
        $status = $fields['status'];
        if (! $this->db->table('expense_shares')->where('id', $shareId)->update([
            'amount_owed'               => $fields['amount_owed'],
            'amount_paid'               => $fields['amount_paid'],
            'status'                    => $status,
            'payment_status'            => ExpenseCalculator::toLegacyPaymentStatus($status),
            'is_paid'                   => ExpenseCalculator::toIsPaidFlag($status),
            'paid_at'                   => $fields['paid_at'],
            'covered_by_share_id'       => $fields['covered_by_share_id'],
            'covered_by_plan_member_id' => $fields['covered_by_plan_member_id'],
            'updated_at'                => $now,
        ])) {
            throw new \RuntimeException('Không thể cập nhật ô chi phí', 500);
        }
    }

    /** Đặt trạng thái miễn phí cho các thành viên đang active khi chia đều 0đ (giữ nguyên lịch sử thành viên đã rời). */
    public function setZeroCostSharesWaived(int $planId, int $itemId, string $now): void
    {
        $activeMemberRows = $this->db->table('plan_members')
            ->select('id')
            ->where('plan_id', $planId)
            ->where('status', 'active')
            ->get()->getResultArray();
        $activeMemberIds = array_map(static fn (array $row): int => (int) $row['id'], $activeMemberRows);
        if ($activeMemberIds === []) {
            return;
        }

        $this->db->table('expense_shares')
            ->where('plan_id', $planId)
            ->where('location_item_id', $itemId)
            ->whereIn('plan_member_id', $activeMemberIds)
            ->update([
                'amount_owed'               => 0,
                'amount_paid'               => 0,
                'status'                    => 'waived',
                'payment_status'            => ExpenseCalculator::toLegacyPaymentStatus('waived'),
                'is_paid'                   => ExpenseCalculator::toIsPaidFlag('waived'),
                'paid_at'                   => null,
                'covered_by_share_id'       => null,
                'covered_by_plan_member_id' => null,
                'updated_at'                => $now,
            ]);
    }

    /**
     * Gỡ các ô covered đang trỏ vào $parentShareId về trạng thái unpaid.
     *
     * @param array<int,array<string,mixed>> $siblings
     */
    private function releaseCoveredChildren(int $parentShareId, array $siblings, string $now): void
    {
        foreach ($siblings as $otherId => $otherRow) {
            $parentId = $otherRow['covered_by_share_id'] !== null ? (int) $otherRow['covered_by_share_id'] : null;
            if ($parentId === $parentShareId) {
                if (($otherRow['member_status'] ?? 'active') !== 'active') {
                    throw new \RuntimeException('Không thể thay đổi ô chi phí của thành viên đã rời nhóm', 409);
                }
                $this->writeShareRow($otherId, [
                    'amount_owed'               => $otherRow['amount_owed'] === null ? null : (int) $otherRow['amount_owed'],
                    'amount_paid'               => 0,
                    'status'                    => 'unpaid',
                    'paid_at'                   => null,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            }
        }
    }

    /**
     * Tính lại ô covers_other sau khi các ô covered liên quan thay đổi.
     * Nếu không còn ô covered nào trỏ tới nó thì chuyển về paid (đảm bảo covers_other luôn có ≥ 1 covered).
     */
    private function recalculateCoversOtherShare(int $planId, int $itemId, int $parentShareId, string $now): void
    {
        $parent = $this->db->table('expense_shares')
            ->where('id', $parentShareId)->where('plan_id', $planId)->where('location_item_id', $itemId)
            ->get()->getRowArray();
        if ($parent === null) {
            return;
        }

        $children = $this->db->table('expense_shares')
            ->where('plan_id', $planId)
            ->where('location_item_id', $itemId)
            ->where('covered_by_share_id', $parentShareId)
            ->where('status', 'covered')
            ->get()->getResultArray();

        $parentOwed = max(0, (int) ($parent['amount_owed'] ?? 0));
        $paidAt     = $parent['paid_at'] ?: $now;

        if ($children === []) {
            if (ExpenseCalculator::normalizeStatus($parent['status'] ?? null) === 'covers_other') {
                $this->writeShareRow($parentShareId, [
                    'amount_owed'               => $parent['amount_owed'] === null ? null : $parentOwed,
                    'amount_paid'               => $parentOwed,
                    'status'                    => 'paid',
                    'paid_at'                   => $paidAt,
                    'covered_by_share_id'       => null,
                    'covered_by_plan_member_id' => null,
                ], $now);
            }

            return;
        }

        $coveredSum = 0;
        foreach ($children as $child) {
            $coveredSum += max(0, (int) ($child['amount_owed'] ?? 0));
        }

        $this->writeShareRow($parentShareId, [
            'amount_owed'               => $parentOwed,
            'amount_paid'               => $parentOwed + $coveredSum,
            'status'                    => 'covers_other',
            'paid_at'                   => $paidAt,
            'covered_by_share_id'       => null,
            'covered_by_plan_member_id' => null,
        ], $now);
    }

    /**
     * Đồng bộ location_items.actual_cost = Σ amount_owed (trừ waived) khi địa điểm chưa đặt riêng.
     */
    private function syncItemActualCostFromShares(int $planId, int $itemId, string $now): void
    {
        $row = $this->db->query(
            "SELECT COUNT(CASE WHEN status = 'waived' OR amount_owed IS NOT NULL THEN 1 END) AS filled,
                    COALESCE(SUM(CASE WHEN status <> 'waived' THEN COALESCE(amount_owed, 0) ELSE 0 END), 0) AS total_owed
             FROM expense_shares
             WHERE plan_id = ? AND location_item_id = ?",
            [$planId, $itemId]
        )->getRowArray();

        $this->db->table('location_items')->where('id', $itemId)->update([
            'actual_cost' => (int) ($row['filled'] ?? 0) > 0 ? max(0, (int) ($row['total_owed'] ?? 0)) : null,
            'updated_at'  => $now,
        ]);
    }

    /**
     * @param array<string,mixed> $data
     * @param array<int,array<string,mixed>> $siblings
     * @return list<int>
     */
    private function resolveCoveredShareIds(int $shareId, array $data, array $siblings): array
    {
        if (array_key_exists('covered_share_ids', $data)) {
            if (! is_array($data['covered_share_ids'])) {
                throw new \RuntimeException('Danh sách thành viên được bao không hợp lệ', 422);
            }
            $ids = [];
            foreach ($data['covered_share_ids'] as $rawId) {
                $ids[] = $this->parsePositiveId($rawId, 'Ô chi phí được bao');
            }

            return array_values(array_unique($ids));
        }

        // Nếu không gửi kèm danh sách mới thì giữ nguyên các ô đang trỏ tới ô hiện tại.
        $current = [];
        foreach ($siblings as $otherId => $otherRow) {
            if ($otherRow['covered_by_share_id'] !== null && (int) $otherRow['covered_by_share_id'] === $shareId) {
                $current[] = $otherId;
            }
        }

        return $current;
    }

    private function parsePositiveId(mixed $value, string $fieldLabel): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }
        if (is_string($value) && ctype_digit(trim($value)) && (int) trim($value) > 0) {
            return (int) trim($value);
        }

        throw new \RuntimeException($fieldLabel . ' không hợp lệ', 422);
    }
}
