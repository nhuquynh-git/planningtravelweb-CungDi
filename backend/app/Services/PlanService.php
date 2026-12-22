<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\LocalStorage;
use App\Models\LocationItemModel;
use App\Models\PlanModel;
use App\Models\RouteModel;
use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Nghiệp vụ plan/route/địa điểm (GĐ1). Controller chỉ gọi service này.
 * Quyền: chỉ TN (owner) được sửa; plan private chỉ chủ + thành viên active xem được,
 * và tương tác (like/save/comment/share) bị ẩn hoàn toàn ở API khi không có quyền.
 */
class PlanService
{
    public const ERROR_ALREADY_PREMIUM      = 'ALREADY_PREMIUM';
    public const ALREADY_PREMIUM_MESSAGE    = 'Plan đã là Premium';
    public const ERROR_FORBIDDEN_NOT_LEADER = 'FORBIDDEN_NOT_LEADER';
    public const NOT_LEADER_UPGRADE_MESSAGE = 'Chỉ trưởng nhóm được nâng cấp plan';

    private const VALID_PLAN_TYPES = [
        'resort', 'eco', 'adventure', 'entertainment', 'food_shopping', 'mice',
        'culture', 'sport', 'nghi_duong', 'sinh_thai', 'kham_pha', 'mao_hiem', 'giai_tri',
    ];

    private $db;
    private PlanModel $plans;
    private RouteModel $routes;
    private LocationItemModel $items;
    private CreditService $credits;
    private OsrmDistanceService $osrm;
    private CityCatalogService $cities;
    /** @var callable|null */
    private $distanceCalculator;

    public function __construct(
        ?CreditService $credits = null,
        ?callable $distanceCalculator = null,
        ?OsrmDistanceService $osrm = null
    ) {
        $this->db                 = \Config\Database::connect();
        $this->plans              = new PlanModel();
        $this->routes             = new RouteModel();
        $this->items              = new LocationItemModel();
        $this->credits            = $credits ?? new CreditService();
        $this->distanceCalculator = $distanceCalculator;
        $this->osrm               = $osrm ?? new OsrmDistanceService();
        $this->cities             = new CityCatalogService();
    }

    /**
     * Validate dữ liệu tạo plan và trả danh sách lỗi theo từng trường (AC-QP-06, QP-01 E2).
     *
     * @return array<string,string>
     */
    public function validateCreateInput(array $data): array
    {
        $errors = [];

        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            $errors['title'] = 'Vui lòng nhập tên plan.';
        } elseif (mb_strlen($title) > 255) {
            $errors['title'] = 'Tên plan tối đa 255 ký tự.';
        }

        $destination = trim((string) ($data['destination'] ?? ''));
        if ($destination === '') {
            $errors['destination'] = 'Vui lòng nhập điểm đến.';
        } elseif (mb_strlen($destination) > 255) {
            $errors['destination'] = 'Điểm đến tối đa 255 ký tự.';
        }
        $cityId = $data['destination_city_id'] ?? null;
        if ($cityId !== null && $cityId !== '') {
            if ((! is_int($cityId) && ! is_string($cityId)) || ! ctype_digit((string) $cityId)
                || (int) $cityId < 1 || $this->cities->findById((int) $cityId) === null) {
                $errors['destination'] = 'Vui lòng chọn một thành phố có trong danh mục.';
            }
        }
        if (array_key_exists('destination_city_ids', $data)) {
            $cityIds = $data['destination_city_ids'];
            if (! is_array($cityIds) || $cityIds === [] || count($cityIds) > 20) {
                $errors['destination'] = 'Vui lòng chọn từ 1 đến 20 điểm đến.';
            } else {
                foreach ($cityIds as $destinationId) {
                    if ((! is_int($destinationId) && ! is_string($destinationId))
                        || ! ctype_digit((string) $destinationId) || (int) $destinationId < 1
                        || $this->cities->findById((int) $destinationId) === null) {
                        $errors['destination'] = 'Một hoặc nhiều điểm đến không có trong danh mục.';
                        break;
                    }
                }
            }
        }

        $rawType = $data['type'] ?? 'resort';
        if ($rawType !== '' && $rawType !== null && ! in_array((string) $rawType, self::VALID_PLAN_TYPES, true)) {
            $errors['type'] = 'Loại hình du lịch không hợp lệ.';
        }

        $rawTier = (string) ($data['plan_tier'] ?? 'standard');
        if (! in_array($rawTier, ['standard', 'premium'], true)) {
            $errors['plan_tier'] = 'Loại plan không hợp lệ.';
        }

        $rawVisibility = (string) ($data['visibility'] ?? 'private');
        if (! in_array($rawVisibility, ['private', 'public'], true)) {
            $errors['visibility'] = 'Chế độ hiển thị không hợp lệ.';
        }

        $start = isset($data['start_date']) ? trim((string) $data['start_date']) : '';
        $end   = isset($data['end_date']) ? trim((string) $data['end_date']) : '';
        $startValid = true;
        $endValid   = true;
        if ($start !== '' && ! $this->isValidIsoDate($start)) {
            $errors['start_date'] = 'Ngày bắt đầu không hợp lệ (định dạng YYYY-MM-DD).';
            $startValid = false;
        }
        if ($end !== '' && ! $this->isValidIsoDate($end)) {
            $errors['end_date'] = 'Ngày kết thúc không hợp lệ (định dạng YYYY-MM-DD).';
            $endValid = false;
        }
        if ($start !== '' && $end !== '' && $startValid && $endValid && $end < $start) {
            $errors['end_date'] = 'Ngày kết thúc phải từ ngày bắt đầu trở đi.';
        }

        $rawDuration = $data['duration_days'] ?? null;
        if ($rawDuration !== null && $rawDuration !== '') {
            $durationStr = trim((string) $rawDuration);
            if (! ctype_digit($durationStr) || (int) $durationStr < 1 || (int) $durationStr > 30) {
                $errors['duration_days'] = 'Số ngày phải là số nguyên từ 1 đến 30.';
            }
        }

        $rawKey = $data['idempotency_key'] ?? null;
        if ($rawKey !== null && trim((string) $rawKey) !== '') {
            if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', trim((string) $rawKey))) {
                $errors['idempotency_key'] = 'Khóa chống trùng lặp (idempotency_key) không hợp lệ.';
            }
        }

        return $errors;
    }

    /** @return array<string,mixed> */
    public function create(int $userId, array $data): array
    {
        $fieldErrors = $this->validateCreateInput($data);
        if ($fieldErrors !== []) {
            throw new \RuntimeException((string) reset($fieldErrors), 422);
        }

        $title       = trim((string) $data['title']);
        $destination = trim((string) $data['destination']);
        $destinationCityIds = $this->normalizeDestinationCityIds($data);
        $destinationCityId = $destinationCityIds[0] ?? null;

        $startRaw = isset($data['start_date']) ? trim((string) $data['start_date']) : '';
        $endRaw   = isset($data['end_date']) ? trim((string) $data['end_date']) : '';
        $start    = $startRaw !== '' ? $startRaw : null;
        $end      = $endRaw !== '' ? $endRaw : null;
        // Số ngày: ưu tiên suy ra từ khoảng ngày; chỉ nhận tay khi thiếu ngày.
        $duration = $this->computedDayCount($start, $end) ?? $this->normalizeDurationDays($data['duration_days'] ?? null);
        $days     = $duration ?? 1;

        $tier          = (string) ($data['plan_tier'] ?? 'standard');
        $rawVisibility = (string) ($data['visibility'] ?? 'private');
        $type          = ($data['type'] ?? '') !== '' ? (string) $data['type'] : 'resort';

        // Chống bấm tạo trùng / 2 tab gửi lặp cùng khóa (SPEC §7.1, US-22).
        $idempotencyKey = $this->normalizeIdempotencyKey($data['idempotency_key'] ?? null);
        if ($idempotencyKey !== null) {
            $existing = $this->findPlanByIdempotencyKey($userId, $idempotencyKey);
            if ($existing !== null) {
                return $this->detail((int) $existing['id'], $userId);
            }
        }

        $now = date('Y-m-d H:i:s');

        // Giao dịch nguyên tử: tạo plan + trưởng nhóm + routes + trừ 1 lượt & ghi sổ (nếu Premium).
        // Bất kỳ bước nào lỗi đều rollback toàn bộ, không tạo plan rác và không trừ lượt nhầm.
        $this->db->transBegin();
        try {
            $planId = $this->plans->insert([
                'owner_user_id'           => $userId,
                'owner_id'                => $userId,
                'invite_code'             => $this->generateInviteCode(),
                'title'                   => $title,
                'destination_source_kind' => 'manual',
                'destination_name'        => $destination,
                'destination'             => $destination,
                'destination_city_id'     => $destinationCityId,
                'description'             => $data['description'] ?? null,
                'plan_tier'               => $tier,
                'type'                    => $type,
                'plan_photo_url'          => $data['plan_photo_url'] ?? null,
                'status'                  => 'active',
                'visibility'              => $rawVisibility,
                'estimated_total_cost'    => 0,
                'start_date'              => $start,
                'end_date'                => $end,
                'duration_days'           => $duration,
                'create_idempotency_key'  => $idempotencyKey,
                'created_at'              => $now,
            ], true);
            if (! $planId || (int) $planId < 1) {
                $errors = $this->plans->errors();
                $first  = $errors !== [] ? (string) reset($errors) : 'Không thể tạo plan';
                throw new \RuntimeException($first, $errors !== [] ? 422 : 500);
            }
            $planId = (int) $planId;
            $this->syncPlanDestinations($planId, $destinationCityIds, $now);

            $memberInserted = $this->db->table('plan_members')->insert([
                'plan_id'          => $planId,
                'user_id'          => $userId,
                'added_by_user_id' => $userId,
                'role'             => 'truong_nhom',
                'status'           => 'active',
                'joined_at'        => $now,
                'created_at'       => $now,
            ]);
            if (! $memberInserted) {
                throw new \RuntimeException('Không thể khởi tạo trưởng nhóm cho plan', 500);
            }

            for ($day = 1; $day <= $days; $day++) {
                $routeId = $this->routes->insert([
                    'plan_id'                => $planId,
                    'name'                   => 'Ngày ' . $day,
                    'order_index'            => $day,
                    'day_number'             => $day,
                    'total_distance'         => 0,
                    'total_duration_minutes' => 0,
                    'created_at'             => $now,
                ], true);
                if (! $routeId || (int) $routeId < 1) {
                    throw new \RuntimeException('Không thể khởi tạo route cho plan', 500);
                }
            }

            if ($tier === 'premium') {
                $this->credits->consumeForCreate($userId, $planId);
            }

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể hoàn tất giao dịch tạo plan', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            // Hai request song song cùng idempotency_key đụng UNIQUE -> trả về plan đã tạo, không trừ thêm lượt.
            if ($idempotencyKey !== null && $this->isDuplicateIdempotencyError($e)) {
                $existing = $this->findPlanByIdempotencyKey($userId, $idempotencyKey);
                if ($existing !== null) {
                    return $this->detail((int) $existing['id'], $userId);
                }
            }

            throw $e;
        }

        return $this->detail($planId, $userId);
    }

    /**
     * Nâng cấp plan Standard lên Premium (US-23, SPEC §7.2).
     * Một transaction: trừ 1 lượt + ghi sổ + đổi tier + tạo ô chi phí trống + thông báo.
     * Sau transaction mới tính quãng đường để lỗi tính quãng đường không hoàn tác nâng cấp (AC-UP-09).
     * Không hạ cấp, không hoàn lượt khi trưởng nhóm tự xóa plan, giữ nguyên ai_messages_used.
     *
     * @return array{
     *   plan:array<string,mixed>,
     *   balance:int,
     *   created_expense_shares:int,
     *   distance_summary:array<string,mixed>
     * }
     */
    public function upgradeToPremium(int $planId, int $userId): array
    {
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }
        $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
        if ($ownerId !== $userId) {
            throw new \RuntimeException(self::NOT_LEADER_UPGRADE_MESSAGE, 403);
        }

        $now           = date('Y-m-d H:i:s');
        $createdShares = 0;

        $this->db->transBegin();
        try {
            // Khóa plan để hai tab bấm cùng lúc không nâng cấp/trừ lượt hai lần (AC-UP-07).
            $locked = $this->db->query(
                'SELECT id, plan_tier, status, title FROM plans WHERE id = ? FOR UPDATE',
                [$planId]
            )->getRowArray();
            if ($locked === null || ($locked['status'] ?? '') === 'deleted') {
                throw new \RuntimeException('Không tìm thấy plan', 404);
            }
            if (($locked['status'] ?? '') !== 'active') {
                throw new \RuntimeException('Plan này không thể nâng cấp lúc này', 409);
            }
            if (($locked['plan_tier'] ?? 'standard') === 'premium') {
                throw new \RuntimeException(self::ALREADY_PREMIUM_MESSAGE, 409);
            }

            // Trừ lượt trước: hết lượt thì rollback, plan vẫn Standard.
            $balance = $this->credits->consumeForUpgrade($userId, $planId);

            if (! $this->db->table('plans')->where('id', $planId)->update([
                'plan_tier'   => 'premium',
                'upgraded_at' => $now,
                'updated_at'  => $now,
            ])) {
                throw new \RuntimeException('Không thể nâng cấp plan', 500);
            }

            $createdShares = (new ExpenseService())->ensureBlankSharesForPlan($planId, $now);
            (new NotificationService())->notifyPlanUpgraded($planId, $userId, (string) ($locked['title'] ?? ''));

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể hoàn tất giao dịch nâng cấp plan', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        // Tính quãng đường SAU transaction: lỗi tính toán tuyệt đối không hoàn tác nâng cấp (AC-UP-04, AC-UP-09).
        $distanceSummary = $this->recalculatePlanDistancesAfterUpgrade($planId);

        return [
            'plan'                   => $this->detail($planId, $userId),
            'balance'                => $balance,
            'created_expense_shares' => $createdShares,
            'distance_summary'       => $distanceSummary,
        ];
    }

    /**
     * Admin ẩn plan vi phạm (SPEC §6, §7.3).
     * Premium được hoàn 1 lượt nếu chưa từng hoàn (`credit_refunded_at IS NULL`).
     *
     * @return array{status:string,refunded:bool}
     */
    public function adminHide(int $planId, int $adminId, string $reason = ''): array
    {
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $plan = $this->db->query(
                'SELECT id, owner_user_id, owner_id, title, plan_tier, status, credit_refunded_at
                 FROM plans WHERE id = ? FOR UPDATE',
                [$planId]
            )->getRowArray();
            if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
                throw new \RuntimeException('Không tìm thấy plan', 404);
            }
            if (($plan['status'] ?? '') === 'hidden_by_admin') {
                throw new \RuntimeException('Plan đã bị ẩn trước đó', 409);
            }

            $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
            $title = (string) ($plan['title'] ?? '');
            $this->db->table('plans')->where('id', $planId)->update([
                'status'     => 'hidden_by_admin',
                'updated_at' => $now,
            ]);

            $refunded = false;
            if (($plan['plan_tier'] ?? 'standard') === 'premium' && $plan['credit_refunded_at'] === null) {
                $this->db->query(
                    'UPDATE plans SET credit_refunded_at = ? WHERE id = ? AND credit_refunded_at IS NULL',
                    [$now, $planId]
                );
                if ($this->db->affectedRows() === 1) {
                    (new CreditService())->refundForHiddenPlan($ownerId, $planId);
                    $refunded = true;
                }
            }

            $notifications = new NotificationService();
            $notifications->notifyPlanHidden($planId, $ownerId, $title, $refunded, $reason);
            $notifications->notifySavedPlanUnavailable($planId, $title);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return ['status' => 'hidden_by_admin', 'refunded' => $refunded];
    }

    /** Admin khôi phục plan đang bị ẩn. Không hoàn thêm lượt. */
    public function adminRestore(int $planId): array
    {
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }
        if (($plan['status'] ?? '') !== 'hidden_by_admin') {
            throw new \RuntimeException('Plan không ở trạng thái bị ẩn', 409);
        }
        $this->db->table('plans')->where('id', $planId)->update([
            'status'     => 'active',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return ['status' => 'active'];
    }

    /** @return array{created:list<array<string,mixed>>,joined:list<array<string,mixed>>,pending:list<array<string,mixed>>,saved:list<array<string,mixed>>} */
    public function mine(int $userId, array $filters = []): array
    {
        $created = $this->db->table('plans')
            ->groupStart()->where('owner_user_id', $userId)->orWhere('owner_id', $userId)->groupEnd()
            ->where('status !=', 'deleted')->orderBy('id', 'desc')->get()->getResultArray();
        $joined = $this->db->table('plans p')
            ->select('p.id, p.title, p.destination, p.destination_name, p.description, p.type, p.plan_tier, '
                . 'p.plan_photo_url, p.status, p.visibility, p.estimated_total_cost, '
                . 'p.est_cost_per_person_day, p.start_date, p.end_date, p.created_at, '
                . 'pm.id AS membership_id, pm.role AS member_role')
            ->join('plan_members pm', 'pm.plan_id = p.id')
            ->where('pm.user_id', $userId)->where('pm.status', 'active')->where('pm.role', 'thanh_vien')
            ->where('p.owner_user_id !=', $userId)->where('p.owner_id !=', $userId)
            ->where('p.status !=', 'deleted')->orderBy('p.id', 'desc')->get()->getResultArray();
        $pending = $this->db->table('plans p')
            ->select('p.id, p.title, p.destination, p.destination_name, p.description, p.type, p.plan_tier, '
                . 'p.plan_photo_url, p.status, p.visibility, p.estimated_total_cost, '
                . 'p.est_cost_per_person_day, p.start_date, p.end_date, '
                . 'pm.id AS membership_id, pm.requested_at')
            ->join('plan_members pm', 'pm.plan_id = p.id')
            ->where('pm.user_id', $userId)->where('pm.status', 'pending')
            ->where('p.status !=', 'deleted')->orderBy('pm.requested_at', 'desc')->get()->getResultArray();
        $saved = $this->db->table('plans p')
            ->select('p.id, p.title, p.destination, p.destination_name, p.type, p.plan_tier, '
                . 'p.plan_photo_url, p.status, p.visibility, p.estimated_total_cost, '
                . 'p.est_cost_per_person_day, p.start_date, p.end_date, ps.created_at AS saved_at')
            ->join('plan_saves ps', 'ps.plan_id = p.id')
            ->where('ps.user_id', $userId)->orderBy('ps.created_at', 'desc')->get()->getResultArray();

        $requestsByPlan = [];
        $createdIds = array_map(static fn ($plan) => (int) $plan['id'], $created);
        if ($createdIds !== []) {
            $requests = $this->db->table('plan_members pm')
                ->select('pm.id, pm.plan_id, pm.user_id, pm.requested_at, u.name, u.username, u.avatar_url')
                ->join('users u', 'u.id = pm.user_id')
                ->whereIn('pm.plan_id', $createdIds)->where('pm.status', 'pending')
                ->orderBy('pm.requested_at', 'asc')->get()->getResultArray();
            $requestIdentities = (new AchievementService())->identitiesForUsers(
                array_map(static fn (array $row): int => (int) $row['user_id'], $requests)
            );
            foreach ($requests as $request) {
                $requestsByPlan[(int) $request['plan_id']][] = [
                    'id' => (int) $request['id'],
                    'user_id' => (int) $request['user_id'],
                    'name' => $requestIdentities[(int) $request['user_id']]['name'] ?? (trim((string) ($request['name'] ?? '')) ?: $request['username']),
                    'username' => $request['username'],
                    'avatar_url' => $requestIdentities[(int) $request['user_id']]['avatar_url'] ?? $request['avatar_url'],
                    'achievement_stars' => $requestIdentities[(int) $request['user_id']]['achievement_stars'] ?? 0,
                    'requested_at' => $request['requested_at'],
                ];
            }
        }
        foreach ($created as &$plan) {
            $plan['pending_requests'] = $requestsByPlan[(int) $plan['id']] ?? [];
        }
        unset($plan);

        $tab = (string) ($filters['tab'] ?? '');
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 12)));
        $pagination = [];
        foreach (['created' => $created, 'joined' => $joined, 'pending' => $pending, 'saved' => $saved] as $key => $rows) {
            $currentPage = $tab === $key || $tab === '' ? $page : 1;
            $total = count($rows);
            $pagination[$key] = [
                'page' => $currentPage,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ];
            $rows = array_slice($rows, ($currentPage - 1) * $perPage, $perPage);
            if ($key === 'created') {
                $created = $rows;
            } elseif ($key === 'joined') {
                $joined = $rows;
            } elseif ($key === 'pending') {
                $pending = $rows;
            } else {
                $saved = $rows;
            }
        }

        $lists = ['created' => $created, 'joined' => $joined, 'pending' => $pending, 'saved' => $saved];
        $this->addAccountInteractions($lists);
        foreach ($lists['saved'] as &$plan) {
            $plan['is_available'] = ($plan['status'] ?? '') === 'active'
                && ($plan['visibility'] ?? '') === 'public';
        }
        unset($plan);
        $this->addAccountMemberCounts($lists);
        $this->addAccountEstimatedTotals($lists);
        $this->addUnsettledCostFlags($lists['joined']);

        $lists['pagination'] = $pagination;
        foreach (['created', 'joined', 'pending', 'saved'] as $key) {
            $this->attachDestinationCities($lists[$key]);
        }
        return $lists;
    }

    /** @return array<string,mixed> */
    public function previewInvite(string $inviteCode, int $userId): array
    {
        $code = strtoupper(trim($inviteCode));
        if ($code === '' || mb_strlen($code) > 16) {
            throw new \RuntimeException('Mã mời không hợp lệ', 422);
        }
        $plan = $this->db->table('plans')->where('invite_code', $code)
            ->where('status', 'active')->get()->getRowArray();
        if ($plan === null) {
            throw new \RuntimeException('Không tìm thấy plan với mã mời này', 404);
        }

        $member = $this->db->table('plan_members')->select('status')
            ->where('plan_id', $plan['id'])->where('user_id', $userId)->get()->getRowArray();
        $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
        $owner = $this->db->table('users')->select('name, username, avatar_url')
            ->where('id', $ownerId)->get()->getRowArray();
        $ownerIdentity = (new AchievementService())->identitiesForUsers([$ownerId])[$ownerId] ?? null;

        return [
            'id' => (int) $plan['id'],
            'title' => $plan['title'],
            'destination' => $plan['destination'] ?? $plan['destination_name'] ?? '',
            'description' => $plan['description'],
            'type' => $plan['type'],
            'plan_tier' => $plan['plan_tier'],
            'visibility' => $plan['visibility'],
            'plan_photo_url' => $plan['plan_photo_url'],
            'start_date' => $plan['start_date'],
            'end_date' => $plan['end_date'],
            'owner' => $ownerIdentity ?? ($owner === null ? null : [
                'name' => trim((string) ($owner['name'] ?? '')) ?: $owner['username'],
                'avatar_url' => $owner['avatar_url'],
                'achievement_stars' => 0,
            ]),
            'membership_status' => $member['status'] ?? null,
        ];
    }

    /** @return array{plan_id:int,status:string} */
    public function requestToJoin(string $inviteCode, int $userId): array
    {
        $code = strtoupper(trim($inviteCode));
        if ($code === '' || mb_strlen($code) > 16) {
            throw new \RuntimeException('Mã mời không hợp lệ', 422);
        }

        $this->db->transBegin();
        try {
            $plan = $this->db->query(
                'SELECT * FROM plans WHERE invite_code = ? AND status = ? FOR UPDATE',
                [$code, 'active']
            )->getRowArray();
            if ($plan === null) {
                throw new \RuntimeException('Không tìm thấy plan với mã mời này', 404);
            }
            $planId = (int) $plan['id'];
            $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
            if ($ownerId === $userId) {
                throw new \RuntimeException('Bạn là trưởng nhóm của plan này', 409);
            }

            $member = $this->db->query(
                'SELECT id, status FROM plan_members WHERE plan_id = ? AND user_id = ? FOR UPDATE',
                [$planId, $userId]
            )->getRowArray();
            $memberId = $member !== null ? (int) $member['id'] : 0;
            $shouldNotify = false;
            if (($member['status'] ?? null) === 'active') {
                $result = ['plan_id' => $planId, 'status' => 'active'];
            } elseif (($member['status'] ?? null) === 'pending') {
                $result = ['plan_id' => $planId, 'status' => 'pending'];
            } else {
                $now = date('Y-m-d H:i:s');
                if ($member === null) {
                    $inserted = $this->db->table('plan_members')->insert([
                        'plan_id' => $planId,
                        'user_id' => $userId,
                        'added_by_user_id' => $userId,
                        'role' => 'thanh_vien',
                        'status' => 'pending',
                        'joined_at' => null,
                        'requested_at' => $now,
                        'created_at' => $now,
                    ]);
                    if (! $inserted) {
                        throw new \RuntimeException('Không thể gửi yêu cầu tham gia', 500);
                    }
                    $memberId = (int) $this->db->insertID();
                } else {
                    $updated = $this->db->table('plan_members')->where('id', $member['id'])->update([
                        'role' => 'thanh_vien',
                        'status' => 'pending',
                        'joined_at' => null,
                        'requested_at' => $now,
                        'left_at' => null,
                    ]);
                    if (! $updated) {
                        throw new \RuntimeException('Không thể gửi lại yêu cầu tham gia', 500);
                    }
                }
                $shouldNotify = $memberId > 0;
                $result = ['plan_id' => $planId, 'status' => 'pending'];
            }

            $this->db->transComplete();
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể gửi yêu cầu tham gia', 500);
            }

            if ($shouldNotify) {
                (new NotificationService())->notifyJoinRequest(
                    $planId, $ownerId, $userId, (string) ($plan['title'] ?? ''), $memberId
                );
            }

            return $result;
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function cancelJoinRequest(int $planId, int $userId): void
    {
        $updated = $this->db->table('plan_members')->where('plan_id', $planId)
            ->where('user_id', $userId)->where('status', 'pending')->update([
            'status' => 'cancelled',
            'joined_at' => null,
        ]);
        if (! $updated) {
            throw new \RuntimeException('Không thể hủy yêu cầu tham gia', 500);
        }
        if ($this->db->affectedRows() !== 1) {
            throw new \RuntimeException('Yêu cầu tham gia không còn ở trạng thái chờ', 409);
        }
    }

    /** @return array{preserved_expenses:bool} */
    public function leavePlan(int $planId, int $userId): array
    {
        $this->db->transBegin();
        try {
            $member = $this->db->query(
                'SELECT * FROM plan_members WHERE plan_id = ? AND user_id = ? AND status = ? FOR UPDATE',
                [$planId, $userId, 'active']
            )->getRowArray();
            if ($member === null) {
                throw new \RuntimeException('Bạn không phải thành viên đang hoạt động của plan này', 404);
            }
            $plan = $this->plans->find($planId);
            if ((int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0) === $userId
                || ($member['role'] ?? '') === 'truong_nhom') {
                throw new \RuntimeException('Trưởng nhóm không thể rời plan', 403);
            }

            $now         = date('Y-m-d H:i:s');
            $outstanding = (new NotificationService())->outstandingForMember((int) $member['id']);
            $hasHistory  = (new ExpenseService())->handleMemberDeparture($planId, (int) $member['id'], $now);
            $updated = $this->db->table('plan_members')->where('id', $member['id'])
                ->where('status', 'active')->update([
                'status' => 'left',
                'left_at' => $now,
            ]);
            if (! $updated || $this->db->affectedRows() !== 1) {
                throw new \RuntimeException('Không thể rời plan', 500);
            }
            $this->db->transComplete();
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể rời plan', 500);
            }

            $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
            $tier = (string) ($plan['plan_tier'] ?? 'standard');
            (new NotificationService())->notifyMemberLeft(
                $planId,
                $ownerId,
                $userId,
                (string) ($plan['title'] ?? ''),
                $tier,
                $tier === 'premium' ? $outstanding : 0
            );
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return ['preserved_expenses' => $hasHistory];
    }

    public function approveMemberRequest(int $planId, int $memberId, int $ownerId): void
    {
        $this->assertOwner($planId, $ownerId);
        $plan = $this->plans->find($planId);
        if (($plan['status'] ?? '') !== 'active') {
            throw new \RuntimeException('Plan không nhận thêm thành viên lúc này', 409);
        }

        $this->db->transBegin();
        try {
            $member = $this->db->query(
                'SELECT id, user_id FROM plan_members WHERE id = ? AND plan_id = ? AND status = ? FOR UPDATE',
                [$memberId, $planId, 'pending']
            )->getRowArray();
            if ($member === null) {
                throw new \RuntimeException('Không tìm thấy yêu cầu tham gia đang chờ', 404);
            }
            if (! $this->db->table('plan_members')->where('id', $memberId)->update([
                'status' => 'active',
                'joined_at' => date('Y-m-d H:i:s'),
                'left_at' => null,
            ])) {
                throw new \RuntimeException('Không thể duyệt yêu cầu tham gia', 500);
            }

            if (($plan['plan_tier'] ?? 'standard') === 'premium') {
                (new ExpenseService())->ensureBlankSharesForMember($planId, $memberId, date('Y-m-d H:i:s'));
            }

            $this->db->transComplete();
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể duyệt yêu cầu tham gia', 500);
            }

            (new NotificationService())->notifyJoinAccepted(
                $planId, (int) $member['user_id'], $ownerId, (string) ($plan['title'] ?? '')
            );
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function rejectMemberRequest(int $planId, int $memberId, int $ownerId): void
    {
        $this->assertOwner($planId, $ownerId);
        $member = $this->db->table('plan_members')->select('user_id')
            ->where('id', $memberId)->where('plan_id', $planId)->where('status', 'pending')
            ->get()->getRowArray();
        if ($member === null) {
            throw new \RuntimeException('Yêu cầu tham gia không còn ở trạng thái chờ', 409);
        }
        $updated = $this->db->table('plan_members')->where('id', $memberId)
            ->where('plan_id', $planId)->where('status', 'pending')->update([
            'status' => 'rejected',
            'joined_at' => null,
        ]);
        if (! $updated) {
            throw new \RuntimeException('Không thể từ chối yêu cầu tham gia', 500);
        }
        if ($this->db->affectedRows() !== 1) {
            throw new \RuntimeException('Yêu cầu tham gia không còn ở trạng thái chờ', 409);
        }

        $plan = $this->plans->find($planId);
        (new NotificationService())->notifyJoinRejected(
            $planId, (int) $member['user_id'], $ownerId, (string) ($plan['title'] ?? '')
        );
    }

    /**
     * Danh sách thành viên đang hoạt động và yêu cầu chờ duyệt (chỉ TN thấy danh sách chờ).
     *
     * @return array{members:list<array<string,mixed>>,pending:list<array<string,mixed>>}
     */
    public function members(int $planId, ?int $userId): array
    {
        $plan = $this->detail($planId, $userId);
        $isOwner = $userId !== null
            && (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0) === $userId;
        $includeUnsettled = ($plan['plan_tier'] ?? 'standard') === 'premium';

        $rows = $this->db->table('plan_members pm')
            ->select('pm.id, pm.user_id, pm.role, pm.status, pm.joined_at, u.name, u.username, u.avatar_url')
            ->join('users u', 'u.id = pm.user_id')
            ->where('pm.plan_id', $planId)->where('pm.status', 'active')
            ->orderBy('pm.joined_at', 'asc')->orderBy('pm.id', 'asc')
            ->get()->getResultArray();
        $identities = (new AchievementService())->identitiesForUsers(
            array_map(static fn (array $row): int => (int) $row['user_id'], $rows)
        );

        $isPremium = ($plan['plan_tier'] ?? 'standard') === 'premium';
        $memberIds = array_map(static fn (array $row): int => (int) $row['id'], $rows);
        $unsettled = $isPremium
            ? (new ExpenseService())->unsettledMemberIds($planId, $memberIds)
            : [];

        $members = array_map(static fn (array $row): array => [
            'id'                  => (int) $row['id'],
            'user_id'             => (int) $row['user_id'],
            'name'                => $identities[(int) $row['user_id']]['name'] ?? (trim((string) ($row['name'] ?? '')) ?: $row['username']),
            'username'            => $row['username'],
            'avatar_url'          => $identities[(int) $row['user_id']]['avatar_url'] ?? $row['avatar_url'],
            'achievement_stars'   => $identities[(int) $row['user_id']]['achievement_stars'] ?? 0,
            'role'                => $row['role'],
            'joined_at'           => $row['joined_at'],
            'has_unsettled_costs' => $isPremium && isset($unsettled[(int) $row['id']]),
        ], $rows);
        // Trưởng nhóm luôn đứng đầu danh sách.
        usort($members, static fn (array $a, array $b): int => ($b['role'] === 'truong_nhom') <=> ($a['role'] === 'truong_nhom'));

        $pending = [];
        if ($isOwner) {
            $pendingRows = $this->db->table('plan_members pm')
                ->select('pm.id, pm.user_id, pm.requested_at, u.name, u.username, u.avatar_url')
                ->join('users u', 'u.id = pm.user_id')
                ->where('pm.plan_id', $planId)->where('pm.status', 'pending')
                ->orderBy('pm.requested_at', 'asc')->orderBy('pm.id', 'asc')
                ->get()->getResultArray();
            $pendingIdentities = (new AchievementService())->identitiesForUsers(
                array_map(static fn (array $row): int => (int) $row['user_id'], $pendingRows)
            );
            $pending = array_map(static fn (array $row): array => [
                'id'           => (int) $row['id'],
                'user_id'      => (int) $row['user_id'],
                'name'         => $pendingIdentities[(int) $row['user_id']]['name'] ?? (trim((string) ($row['name'] ?? '')) ?: $row['username']),
                'username'     => $row['username'],
                'avatar_url'   => $pendingIdentities[(int) $row['user_id']]['avatar_url'] ?? $row['avatar_url'],
                'achievement_stars' => $pendingIdentities[(int) $row['user_id']]['achievement_stars'] ?? 0,
                'requested_at' => $row['requested_at'],
            ], $pendingRows);
        }

        return ['members' => $members, 'pending' => $pending];
    }

    /**
     * TN xóa một thành viên khỏi plan (không xóa được trưởng nhóm).
     *
     * @return array{preserved_expenses:bool}
     */
    public function removeMember(int $planId, int $memberId, int $ownerId): array
    {
        $this->assertOwner($planId, $ownerId);

        $this->db->transBegin();
        try {
            $member = $this->db->query(
                'SELECT id, user_id, role FROM plan_members WHERE id = ? AND plan_id = ? AND status = ? FOR UPDATE',
                [$memberId, $planId, 'active']
            )->getRowArray();
            if ($member === null) {
                throw new \RuntimeException('Không tìm thấy thành viên đang hoạt động', 404);
            }
            if (($member['role'] ?? '') === 'truong_nhom' || (int) $member['user_id'] === $ownerId) {
                throw new \RuntimeException('Không thể xóa trưởng nhóm', 403);
            }

            $now = date('Y-m-d H:i:s');
            // true = còn ô chi phí đã phát sinh nên giữ lại lịch sử (AC-CP-07).
            $hasHistory = (new ExpenseService())->handleMemberDeparture($planId, (int) $member['id'], $now);
            $this->db->table('plan_members')->where('id', $member['id'])->where('status', 'active')->update([
                'status'  => 'removed',
                'left_at' => $now,
            ]);
            if ($this->db->affectedRows() !== 1) {
                throw new \RuntimeException('Không thể xóa thành viên', 500);
            }
            $this->db->transComplete();
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể xóa thành viên', 500);
            }

            $plan = $this->plans->find($planId);
            (new NotificationService())->notifyMemberRemoved(
                $planId, (int) $member['user_id'], $ownerId, (string) ($plan['title'] ?? '')
            );
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return ['preserved_expenses' => $hasHistory];
    }

    /** Xử lý rời hoặc xóa thành viên: giữ lịch sử chi phí nếu đã có phát sinh, ngược lại xóa ô trống. */
    private function exitPlanMember(int $memberId, string $nextStatus, string $errorMessage): bool
    {
        $hasHistory = $this->db->table('expense_shares')
            ->where('plan_member_id', $memberId)
            ->whereIn('status', ['paid', 'covers_other', 'covered', 'advanced', 'short', 'partial', 'pays_for_all'])
            ->countAllResults() > 0;
        if (! $hasHistory) {
            $this->db->table('expense_shares')->where('plan_member_id', $memberId)->delete();
        }
        $updated = $this->db->table('plan_members')->where('id', $memberId)
            ->where('status', 'active')->update([
                'status'  => $nextStatus,
                'left_at' => date('Y-m-d H:i:s'),
            ]);
        if (! $updated || $this->db->affectedRows() !== 1) {
            throw new \RuntimeException($errorMessage, 500);
        }

        return $hasHistory;
    }

    /** @param list<array<string,mixed>> $plans */
    private function addExploreEstimatedTotals(array &$plans): void
    {
        $planIds = [];
        foreach ($plans as $plan) {
            $planIds[(int) $plan['id']] = true;
        }
        if ($planIds === []) {
            return;
        }

        $rows = $this->db->table('routes r')
            ->select('r.plan_id, COALESCE(SUM(li.estimated_cost), 0) AS estimated_total_cost')
            ->join('location_items li', 'li.route_id = r.id')
            ->whereIn('r.plan_id', array_keys($planIds))
            ->groupBy('r.plan_id')
            ->get()->getResultArray();
        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row['plan_id']] = (int) $row['estimated_total_cost'];
        }

        foreach ($plans as &$plan) {
            $planId = (int) $plan['id'];
            $plan['estimated_total_cost'] = $totals[$planId] ?? 0;
        }
        unset($plan);
    }

    /** @param array<string,list<array<string,mixed>>> $lists */
    private function addAccountInteractions(array &$lists): void
    {
        $publicIds = [];
        foreach ($lists as $plans) {
            foreach ($plans as $plan) {
                if (($plan['visibility'] ?? '') === 'public' && ($plan['status'] ?? '') === 'active') {
                    $publicIds[] = (int) $plan['id'];
                }
            }
        }
        $publicIds = array_values(array_unique($publicIds));
        if ($publicIds === []) {
            return;
        }

        $counts = [];
        foreach ([
            'plan_likes' => 'likes',
            'plan_comments' => 'comments',
            'plan_shares' => 'shares',
            'plan_saves' => 'saves',
        ] as $table => $key) {
            $query = $this->db->table($table)->select('plan_id, COUNT(*) AS total')
                ->whereIn('plan_id', $publicIds);
            if ($table === 'plan_comments') {
                $query->where('status', 'visible');
            }
            foreach ($query->groupBy('plan_id')->get()->getResultArray() as $row) {
                $counts[$key][(int) $row['plan_id']] = (int) $row['total'];
            }
        }

        foreach ($lists as &$plans) {
            foreach ($plans as &$plan) {
                $planId = (int) $plan['id'];
                if (($plan['visibility'] ?? '') !== 'public' || ($plan['status'] ?? '') !== 'active') {
                    continue;
                }
                $plan['interactions'] = [
                    'likes' => $counts['likes'][$planId] ?? 0,
                    'comments' => $counts['comments'][$planId] ?? 0,
                    'shares' => $counts['shares'][$planId] ?? 0,
                    'saves' => $counts['saves'][$planId] ?? 0,
                ];
            }
            unset($plan);
        }
        unset($plans);
    }

    /** @param array<string,list<array<string,mixed>>> $lists */
    private function addAccountMemberCounts(array &$lists): void
    {
        $counted = [];
        foreach (['created', 'joined'] as $listName) {
            foreach ($lists[$listName] as $plan) {
                $counted[(int) $plan['id']] = true;
            }
        }
        foreach ($lists['saved'] as $plan) {
            if ($plan['is_available']) {
                $counted[(int) $plan['id']] = true;
            }
        }
        $planIds = array_keys($counted);
        if ($planIds === []) {
            return;
        }

        $rows = $this->db->table('plan_members')->select('plan_id, COUNT(*) AS total')
            ->whereIn('plan_id', $planIds)->where('status', 'active')->groupBy('plan_id')
            ->get()->getResultArray();
        $counts = [];
        foreach ($rows as $row) {
            $counts[(int) $row['plan_id']] = (int) $row['total'];
        }
        foreach (['created', 'joined', 'saved'] as $listName) {
            foreach ($lists[$listName] as &$plan) {
                $planId = (int) $plan['id'];
                if ($listName === 'saved' && ! $plan['is_available']) {
                    continue;
                }
                $plan['active_member_count'] = $counts[$planId] ?? 0;
            }
            unset($plan);
        }
    }

    /** @param array<string,list<array<string,mixed>>> $lists */
    private function addAccountEstimatedTotals(array &$lists): void
    {
        $planIds = [];
        foreach (['created', 'joined', 'pending', 'saved'] as $listName) {
            foreach ($lists[$listName] as $plan) {
                $planIds[(int) $plan['id']] = true;
            }
        }
        if ($planIds === []) {
            return;
        }

        $rows = $this->db->table('routes r')
            ->select('r.plan_id, COALESCE(SUM(li.estimated_cost), 0) AS estimated_total_cost')
            ->join('location_items li', 'li.route_id = r.id')
            ->whereIn('r.plan_id', array_keys($planIds))
            ->groupBy('r.plan_id')
            ->get()->getResultArray();
        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row['plan_id']] = (int) $row['estimated_total_cost'];
        }

        foreach (['created', 'joined', 'pending', 'saved'] as $listName) {
            foreach ($lists[$listName] as &$plan) {
                $planId = (int) $plan['id'];
                $plan['estimated_total_cost'] = $totals[$planId] ?? 0;
            }
            unset($plan);
        }
    }

    /** @param list<array<string,mixed>> $plans */
    private function addUnsettledCostFlags(array &$plans): void
    {
        $memberIds = array_map(static fn ($plan) => (int) $plan['membership_id'], $plans);
        $unsettledIds = $this->unsettledMemberIds($memberIds);
        foreach ($plans as &$plan) {
            $plan['has_unsettled_costs'] = ($plan['plan_tier'] ?? 'standard') === 'premium'
                && isset($unsettledIds[(int) $plan['membership_id']]);
        }
        unset($plan);
    }

    /**
     * @param list<int> $memberIds
     * @return array<int,int>
     */
    private function unsettledMemberIds(array $memberIds): array
    {
        $memberIds = array_values(array_filter(array_unique($memberIds)));
        if ($memberIds === []) {
            return [];
        }
        $unsettledIds = (new ExpenseService())->unsettledMemberIdsAcrossPlans($memberIds);

        return $unsettledIds;
    }

    /** Chuyển 1 địa điểm sang route khác và cập nhật thứ tự hai route. */
    public function moveItem(int $itemId, int $targetRouteId, int $userId, array $sourceIds, array $targetIds): array
    {
        $item = $this->items->find($itemId);
        if ($item === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm', 404);
        }

        $sourceRouteId = (int) $item['route_id'];
        $sourceRoute = $this->routes->find($sourceRouteId);
        $targetRoute = $this->routes->find($targetRouteId);
        if ($sourceRoute === null || $targetRoute === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }

        $planId = (int) $sourceRoute['plan_id'];
        if ((int) $targetRoute['plan_id'] !== $planId) {
            throw new \RuntimeException('Route đích không thuộc cùng plan', 422);
        }
        $this->assertOwner($planId, $userId);

        $this->db->transStart();
        $this->db->table('location_items')->where('id', $itemId)->update([
            'route_id' => $targetRouteId,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $sourceIds = array_values(array_filter(array_map('intval', $sourceIds), static fn (int $id): bool => $id !== $itemId));
        foreach ($sourceIds as $index => $id) {
            $this->db->table('location_items')->where('id', $id)
                ->where('route_id', $sourceRouteId)->update(['order_index' => $index + 1]);
        }

        $targetIds = array_values(array_filter(array_map('intval', $targetIds), static fn (int $id): bool => $id > 0));
        if (! in_array($itemId, $targetIds, true)) {
            $targetIds[] = $itemId;
        }
        foreach ($targetIds as $index => $id) {
            $this->db->table('location_items')->where('id', $id)
                ->where('route_id', $targetRouteId)->update(['order_index' => $index + 1]);
        }
        $this->db->transComplete();

        $plan = $this->db->table('plans')->select('plan_tier')->where('id', $planId)->get()->getRowArray();
        if (($plan['plan_tier'] ?? 'standard') === 'premium') {
            $this->recalculateSingleRoute($sourceRouteId);
            $this->recalculateSingleRoute($targetRouteId);
        }

        return $this->db->table('location_items')->where('route_id', $targetRouteId)
            ->orderBy('order_index', 'asc')->get()->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    public function explore(array $filters = []): array
    {
        return $this->explorePage($filters, 1, 24)['plans'];
    }

    /** @return array{plans:list<array<string,mixed>>,pagination:array<string,int>} */
    public function explorePage(array $filters = [], int $page = 1, int $perPage = 24): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(24, $perPage));
        $total = $this->exploreQuery($filters)->countAllResults();
        $rows = $this->exploreQuery($filters)
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();
        $planIds = array_map(static fn ($row) => (int) $row['id'], $rows);
        $interactions = $this->exploreInteractions($planIds);
        $this->addExploreEstimatedTotals($rows);
        $this->attachDestinationCities($rows);
        $ownerIds = array_map(
            static fn (array $row): int => (int) ($row['owner_user_id'] ?? $row['owner_id'] ?? 0),
            $rows
        );
        $owners = (new AchievementService())->identitiesForUsers($ownerIds);

        foreach ($rows as &$row) {
            $row['interactions'] = $interactions[(int) $row['id']];
            $row['owner'] = $owners[(int) ($row['owner_user_id'] ?? $row['owner_id'] ?? 0)] ?? null;
        }
        unset($row);

        return [
            'plans' => $rows,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    private function exploreQuery(array $filters)
    {
        $query = $this->db->table('plans')
            ->where('visibility', 'public')->where('status', 'active');
        if (isset($filters['id'])) {
            $query->where('id', $filters['id']);
        }
        if (! empty($filters['destination'])) {
            $capitalCityIds = $this->cities->capitalCityIdsForSearch($filters['destination']);
            $cityQuery = $this->db->table('cities')
                ->select('geoname_id')
                ->groupStart()
                ->like('name', $filters['destination'])
                ->orLike('name_vi', $filters['destination'])
                ->orLike('ascii_name', $filters['destination'])
                ->orLike('alternate_names', $filters['destination'])
                ->orLike('country_code', $filters['destination'])
                ->groupEnd();
            if ($capitalCityIds !== []) {
                $cityQuery->orWhereIn('geoname_id', $capitalCityIds);
            }
            $stopPlanQuery = $this->db->table('location_items li')
                ->select('r.plan_id')
                ->join('routes r', 'r.id = li.route_id')
                ->join('cities c', 'c.geoname_id = li.city_geoname_id')
                ->groupStart()
                ->like('c.name', $filters['destination'])
                ->orLike('c.name_vi', $filters['destination'])
                ->orLike('c.ascii_name', $filters['destination'])
                ->orLike('c.alternate_names', $filters['destination'])
                ->orLike('c.country_code', $filters['destination'])
                ->groupEnd();
            if ($capitalCityIds !== []) {
                $stopPlanQuery->orWhereIn('li.city_geoname_id', $capitalCityIds);
            }

            $destinationPlanQuery = $this->db->table('plan_destinations')
                ->select('plan_id')
                ->whereIn('city_geoname_id', clone $cityQuery);
            $query->groupStart()
                ->like('plans.destination', $filters['destination'])
                ->orLike('plans.destination_name', $filters['destination'])
                ->orWhereIn('plans.destination_city_id', $cityQuery)
                ->orWhereIn('plans.id', $destinationPlanQuery)
                ->orWhereIn('plans.id', $stopPlanQuery)
                ->groupEnd();
        }
        if (! empty($filters['type'])) {
            $typeGroups = [
                'nghi_duong' => ['nghi_duong', 'resort'],
                'resort' => ['nghi_duong', 'resort'],
                'sinh_thai' => ['sinh_thai', 'eco'],
                'eco' => ['sinh_thai', 'eco'],
                'giai_tri' => ['giai_tri', 'entertainment'],
                'entertainment' => ['giai_tri', 'entertainment'],
                'adventure' => ['adventure', 'kham_pha', 'mao_hiem'],
                'kham_pha' => ['adventure', 'kham_pha', 'mao_hiem'],
                'mao_hiem' => ['adventure', 'kham_pha', 'mao_hiem'],
            ];
            $query->whereIn('type', $typeGroups[$filters['type']] ?? [$filters['type']]);
        }
        if (isset($filters['budget'])) {
            $query->where('est_cost_per_person_day <=', $filters['budget']);
        }
        if (! empty($filters['duration'])) {
            $days = 'DATEDIFF(end_date, start_date) + 1';
            $exactDays = ['2' => 2, '3' => 3, '7' => 7, '14' => 14, '30' => 30];
            if (isset($exactDays[$filters['duration']])) {
                $query->where($days . ' = ' . $exactDays[$filters['duration']], null, false);
            } elseif ($filters['duration'] === '3-4') {
                $query->where($days . ' >= 3 AND ' . $days . ' <= 4', null, false);
            } elseif ($filters['duration'] === '5+') {
                $query->where($days . ' >= 5', null, false);
            }
        }

        if (($filters['sort'] ?? 'newest') === 'likes') {
            $query->orderBy('(SELECT COUNT(*) FROM plan_likes WHERE plan_likes.plan_id = plans.id)', 'DESC', false)
                ->orderBy('id', 'DESC');
        } elseif (($filters['sort'] ?? '') === 'budget') {
            $budget = 'COALESCE(NULLIF(est_cost_per_person_day, 0), NULLIF(estimated_total_cost, 0))';
            $query->orderBy($budget . ' IS NULL', 'ASC', false)
                ->orderBy($budget, 'ASC', false)
                ->orderBy('id', 'DESC');
        } else {
            $query->orderBy('id', 'DESC');
        }

        return $query;
    }

    /** @param list<int> $planIds
     *  @return array<int,array<string,int>>
     */
    private function exploreInteractions(array $planIds): array
    {
        $counts = [];
        foreach ($planIds as $planId) {
            $counts[$planId] = ['likes' => 0, 'saves' => 0, 'comments' => 0, 'shares' => 0];
        }
        if ($planIds === []) {
            return $counts;
        }

        foreach ([
            'likes' => ['plan_likes', null],
            'saves' => ['plan_saves', null],
            'comments' => ['plan_comments', 'visible'],
            'shares' => ['plan_shares', null],
        ] as $key => [$table, $status]) {
            $query = $this->db->table($table)
                ->select('plan_id, COUNT(*) AS aggregate_count', false)
                ->whereIn('plan_id', $planIds);
            if ($status !== null) {
                $query->where('status', $status);
            }
            foreach ($query->groupBy('plan_id')->get()->getResultArray() as $row) {
                $counts[(int) $row['plan_id']][$key] = (int) $row['aggregate_count'];
            }
        }

        return $counts;
    }

    /** @return array<string,mixed> */
    public function detail(int $planId, ?int $userId): array
    {
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }

        $isOwner  = $userId !== null && (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0) === $userId;
        $isMember = $userId !== null && $this->isActiveMember($planId, $userId);
        $isPublic = ($plan['visibility'] ?? 'private') === 'public' && ($plan['status'] ?? '') === 'active';
        $canView  = $isPublic || $isOwner || $isMember;
        if (! $canView) {
            throw new \RuntimeException('Plan này là riêng tư', 403);
        }
        $isPremium = ($plan['plan_tier'] ?? 'standard') === 'premium';
        $canViewActualCost = $isPremium && ($isOwner || $isMember);
        $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
        $plan['destination_city'] = isset($plan['destination_city_id'])
            ? $this->cities->findById((int) $plan['destination_city_id'])
            : null;
        $plan['destination_cities'] = $this->destinationCities((int) $plan['id']);

        $routes = $this->routes->where('plan_id', $planId)
            ->orderBy('day_number', 'asc')->orderBy('order_index', 'asc')->findAll();
        foreach ($routes as &$route) {
            $cityColumns = $canViewActualCost
                ? ', COALESCE(c.name_vi, c.name) AS city_name, c.country_code AS city_country_code'
                : ', li.city_geoname_id, COALESCE(c.name_vi, c.name) AS city_name, c.country_code AS city_country_code';
            $route['items'] = $this->db->table('location_items li')
                ->select(
                    ($canViewActualCost ? 'li.*' : 'li.id, li.route_id, li.location_id, li.category, li.order_index, li.estimated_cost, li.scheduled_time, li.note, li.travel_mode, li.distance_from_prev_m, li.duration_from_prev_min')
                    . ', l.name AS location_name, l.address, l.lat, l.lng, l.provider_place_id,
                        EXISTS (
                            SELECT 1 FROM location_submissions ls
                            WHERE ls.location_id = l.id AND ls.status = \'approved\'
                        ) AS is_public_location',
                    false
                )
                ->join('locations l', 'l.id = li.location_id')
                ->join('cities c', 'c.geoname_id = li.city_geoname_id', 'left')
                ->where('li.route_id', $route['id'])
                ->orderBy('li.order_index', 'asc')
                ->get()->getResultArray();

            // Plan Standard không tính và không hiển thị quãng đường/thời gian di chuyển (SPEC §6).
            // Plan Premium hiển thị quãng đường cho cả thành viên lẫn Khách xem plan public (SPEC §2.7, §5).
            if (! $isPremium) {
                $route['total_distance']         = null;
                $route['total_duration_minutes'] = null;
                foreach ($route['items'] as &$routeItem) {
                    $routeItem['distance_from_prev_m']   = null;
                    $routeItem['duration_from_prev_min'] = null;
                }
                unset($routeItem);
            }
        }
        unset($route);

        $achievementService = new AchievementService();
        $plan['owner'] = $achievementService->identitiesForUsers([$ownerId])[$ownerId] ?? null;
        $plan['copied_from_owner'] = null;
        if (! empty($plan['copied_from_plan_id'])) {
            $sourcePlan = $this->plans->find((int) $plan['copied_from_plan_id']);
            if ($sourcePlan !== null) {
                $sourceOwnerId = (int) ($sourcePlan['owner_user_id'] ?? $sourcePlan['owner_id'] ?? 0);
                if ($sourceOwnerId > 0 && $sourceOwnerId !== $ownerId) {
                    $plan['copied_from_owner'] = $achievementService->identitiesForUsers([$sourceOwnerId])[$sourceOwnerId] ?? null;
                }
            }
        }
        $plan['routes']       = $routes;
        $plan['can_edit']     = $isOwner;
        $plan['can_view_actual_cost'] = $canViewActualCost;
        // Số thành viên đang hoạt động — dùng để quy đổi chi phí dự tính / người -> cả nhóm.
        $plan['active_member_count'] = (int) $this->db->table('plan_members')
            ->where('plan_id', $planId)->where('status', 'active')->countAllResults();

        // Trả thông tin thành viên hiện tại để hiển thị nút Rời plan & cảnh báo chưa tất toán (BR-20).
        $plan['my_membership'] = null;
        if ($userId !== null) {
            $myMember = $this->db->table('plan_members')
                ->select('id, role, status')
                ->where('plan_id', $planId)
                ->where('user_id', $userId)
                ->get()->getRowArray();
            if ($myMember !== null) {
                $myMemberId = (int) $myMember['id'];
                $plan['my_membership'] = [
                    'id'                  => $myMemberId,
                    'role'                => (string) $myMember['role'],
                    'status'              => (string) $myMember['status'],
                    'has_unsettled_costs' => ($plan['plan_tier'] ?? 'standard') === 'premium'
                        && ($myMember['status'] ?? '') === 'active'
                        && (new ExpenseService())->hasUnsettledCostsForMember($planId, $myMemberId),
                ];
            }
        }
        if (! $isOwner) {
            unset($plan['invite_code']);
        }
        if (! $canViewActualCost) {
            unset($plan['actual_total_cost']);
        }
        $plan['interactions'] = $isPublic
            ? $this->interactions($planId)
            : ['likes' => 0, 'saves' => 0, 'comments' => 0, 'shares' => 0];
        $plan['interaction_state'] = [
            'liked' => $isPublic && $userId !== null && $this->hasInteraction('plan_likes', $planId, $userId),
            'saved' => $isPublic && $userId !== null && $this->hasInteraction('plan_saves', $planId, $userId),
        ];

        return $plan;
    }

    /** @return array{liked:bool,saved:bool,interactions:array<string,int>} */
    public function setInteraction(int $planId, int $userId, string $kind, bool $enabled): array
    {
        $tables = ['like' => 'plan_likes', 'save' => 'plan_saves'];
        if (! isset($tables[$kind])) {
            throw new \RuntimeException('Loại tương tác không hợp lệ', 422);
        }
        $table = $tables[$kind];

        if ($enabled) {
            $this->detail($planId, $userId);
            $this->assertPublicPlan($planId);
            $planRow = $kind === 'like'
                ? $this->db->table('plans')->select('owner_user_id, owner_id, title')
                    ->where('id', $planId)->get()->getRowArray()
                : null;
            $inserted = $this->db->query(
                'INSERT INTO ' . $table . ' (user_id, plan_id, created_at) VALUES (?, ?, ?) '
                . 'ON DUPLICATE KEY UPDATE plan_id = VALUES(plan_id)',
                [$userId, $planId, date('Y-m-d H:i:s')]
            );
            if ($inserted === false) {
                throw new \RuntimeException('Không thể cập nhật tương tác plan', 500);
            }
            if ($kind === 'like' && $planRow !== null && $this->db->affectedRows() === 1) {
                $ownerId = (int) ($planRow['owner_user_id'] ?? $planRow['owner_id'] ?? 0);
                (new NotificationService())->notifyPlanLiked(
                    $planId, $ownerId, $userId, (string) ($planRow['title'] ?? '')
                );
            }
            if ($kind === 'like') {
                (new AchievementService())->checkPlanMilestone($planId);
            }
        } else {
            if ($kind !== 'save') {
                $this->detail($planId, $userId);
                $this->assertPublicPlan($planId);
            }
            $this->db->table($table)->where('user_id', $userId)->where('plan_id', $planId)->delete();
        }

        $plan = $this->plans->find($planId);
        $isPublic = $plan !== null && ($plan['status'] ?? '') === 'active'
            && ($plan['visibility'] ?? '') === 'public';
        return [
            'liked' => $isPublic && $this->hasInteraction('plan_likes', $planId, $userId),
            'saved' => $isPublic && $this->hasInteraction('plan_saves', $planId, $userId),
            'interactions' => $isPublic
                ? $this->interactions($planId)
                : ['likes' => 0, 'saves' => 0, 'comments' => 0, 'shares' => 0],
        ];
    }

    /** @return array{shares:int} */
    public function recordShare(int $planId, ?int $userId): array
    {
        $this->detail($planId, $userId);
        $this->assertPublicPlan($planId);
        if (! $this->db->table('plan_shares')->insert([
            'plan_id' => $planId,
            'user_id' => $userId,
            'channel' => 'other',
            'created_at' => date('Y-m-d H:i:s'),
        ])) {
            throw new \RuntimeException('Không thể ghi nhận lượt chia sẻ', 500);
        }

        return ['shares' => $this->interactions($planId)['shares']];
    }

    /** @return array{plan_id:int} */
    public function copyPublicPlan(int $planId, int $userId): array
    {
        $source = $this->plans->find($planId);
        if ($source === null || ($source['status'] ?? '') !== 'active'
            || ($source['visibility'] ?? '') !== 'public') {
            throw new \RuntimeException('Không tìm thấy plan công khai', 404);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $copyId = $this->plans->insert([
                'owner_user_id'          => $userId,
                'owner_id'               => $userId,
                'invite_code'            => $this->generateInviteCode(),
                'title'                  => $source['title'],
                'destination_source_kind'=> $source['destination_source_kind'] ?? 'manual',
                'destination_source_key' => $source['destination_source_key'] ?? null,
                'destination_source_reference' => $source['destination_source_reference'] ?? null,
                'destination_name'       => $source['destination_name'] ?? $source['destination'] ?? '',
                'destination'            => $source['destination'] ?? $source['destination_name'] ?? '',
                'destination_city_id'    => $source['destination_city_id'] ?? null,
                'description'            => $source['description'] ?? null,
                'plan_tier'              => 'standard',
                'type'                   => $source['type'],
                'plan_photo_url'         => $source['plan_photo_url'] ?? null,
                'status'                 => 'active',
                'visibility'             => 'private',
                'estimated_total_cost'   => $source['estimated_total_cost'] ?? 0,
                'start_date'             => $source['start_date'] ?? null,
                'end_date'               => $source['end_date'] ?? null,
                'copied_from_plan_id'    => $planId,
                'created_at'             => $now,
            ], true);
            if (! $copyId) {
                throw new \RuntimeException('Không thể tạo bản sao plan', 500);
            }
            $copyId = (int) $copyId;
            $sourceDestinationIds = $this->destinationCityIds($planId);
            $this->syncPlanDestinations($copyId, $sourceDestinationIds, $now);

            if (! $this->db->table('plan_members')->insert([
                'plan_id'          => $copyId,
                'user_id'          => $userId,
                'added_by_user_id' => $userId,
                'role'             => 'truong_nhom',
                'status'           => 'active',
                'joined_at'        => $now,
                'created_at'       => $now,
            ])) {
                throw new \RuntimeException('Không thể tạo trưởng nhóm cho bản sao plan', 500);
            }

            $sourceRoutes = $this->routes->where('plan_id', $planId)
                ->orderBy('day_number', 'asc')->orderBy('order_index', 'asc')->findAll();
            foreach ($sourceRoutes as $sourceRoute) {
                $newRouteId = $this->routes->insert([
                    'plan_id'                => $copyId,
                    'name'                   => $sourceRoute['name'],
                    'order_index'            => $sourceRoute['order_index'],
                    'day_number'             => $sourceRoute['day_number'],
                    'anchor_item_id'         => null,
                    'total_distance'         => 0,
                    'total_duration_minutes' => 0,
                    'created_at'             => $now,
                ], true);
                if (! $newRouteId) {
                    throw new \RuntimeException('Không thể sao chép route', 500);
                }
                $newRouteId = (int) $newRouteId;
                $sourceItems = $this->db->table('location_items')
                    ->where('route_id', $sourceRoute['id'])
                    ->orderBy('order_index', 'asc')->get()->getResultArray();
                foreach ($sourceItems as $sourceItem) {
                    if (! $this->items->insert([
                        'route_id'       => $newRouteId,
                        'location_id'    => $sourceItem['location_id'],
                        'city_geoname_id' => $sourceItem['city_geoname_id'] ?? null,
                        'category'       => $sourceItem['category'],
                        'order_index'    => $sourceItem['order_index'],
                        'estimated_cost' => $sourceItem['estimated_cost'],
                        'actual_cost'    => null,
                        'scheduled_time' => $sourceItem['scheduled_time'] ?? null,
                        'note'           => $sourceItem['note'] ?? null,
                        'travel_mode'    => $sourceItem['travel_mode'] ?? 'motorbike',
                        'distance_from_prev_m'   => null,
                        'duration_from_prev_min' => null,
                        'created_at'     => $now,
                    ])) {
                        throw new \RuntimeException('Không thể sao chép địa điểm', 500);
                    }
                }
            }

            $this->db->transComplete();
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể sao chép plan', 500);
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return ['plan_id' => $copyId];
    }

    /** @return array{comments:list<array<string,mixed>>,pagination:array<string,int>} */
    public function comments(int $planId, ?int $userId, int $page = 1): array
    {
        $plan = $this->detail($planId, $userId);
        if ($page < 1 || $page > intdiv(PHP_INT_MAX, 10) + 1) {
            throw new \RuntimeException('Số trang không hợp lệ', 422);
        }
        if (($plan['visibility'] ?? 'private') !== 'public') {
            return ['comments' => [], 'pagination' => ['page' => $page, 'per_page' => 10, 'total' => 0, 'pages' => 0]];
        }

        $threadFilter = "c.plan_id = ? AND c.parent_comment_id IS NULL AND (c.status = 'visible' OR "
            . "(c.status = 'deleted' AND EXISTS (SELECT 1 FROM plan_comments child "
            . "WHERE child.parent_comment_id = c.id AND child.status = 'visible')))";
        $count = (int) $this->db->query(
            'SELECT COUNT(*) AS total FROM plan_comments c WHERE ' . $threadFilter,
            [$planId]
        )->getRowArray()['total'];
        $rows = $this->db->query(
            'SELECT c.id, c.user_id, c.parent_comment_id, c.content, c.status, c.created_at, '
            . 'u.name, u.username, u.avatar_url FROM plan_comments c '
            . 'LEFT JOIN users u ON u.id = c.user_id WHERE ' . $threadFilter
            . ' ORDER BY c.created_at DESC, c.id DESC LIMIT 10 OFFSET ' . (($page - 1) * 10),
            [$planId]
        )->getResultArray();

        $ids = array_map(static fn ($row) => (int) $row['id'], $rows);
        $repliesByParent = [];
        if ($ids !== []) {
            $replies = $this->db->table('plan_comments c')
                ->select('c.id, c.user_id, c.parent_comment_id, c.content, c.status, c.created_at, u.name, u.username, u.avatar_url')
                ->join('users u', 'u.id = c.user_id', 'left')
                ->where('c.plan_id', $planId)->whereIn('c.parent_comment_id', $ids)
                ->where('c.status', 'visible')->orderBy('c.created_at', 'asc')->get()->getResultArray();
            foreach ($replies as $reply) {
                $formattedReply = $this->formatComment($reply, $userId);
                $formattedReply['_user_id'] = (int) $reply['user_id'];
                $repliesByParent[(int) $reply['parent_comment_id']][] = $formattedReply;
            }
        }

        $authorIds = array_map(static fn (array $row): int => (int) $row['user_id'], $rows);
        foreach ($repliesByParent as $replies) {
            foreach ($replies as $reply) {
                $authorIds[] = (int) ($reply['_user_id'] ?? 0);
            }
        }
        $authorStars = (new AchievementService())->identitiesForUsers($authorIds);

        $comments = [];
        foreach ($rows as $row) {
            $comment = $this->formatComment($row, $userId);
            $author = $authorStars[(int) $row['user_id']] ?? null;
            $comment['author_name'] = $author['name'] ?? $comment['author_name'];
            $comment['avatar_url'] = $author['avatar_url'] ?? $comment['avatar_url'];
            $comment['achievement_stars'] = $author['achievement_stars'] ?? 0;
            foreach ($repliesByParent[(int) $row['id']] ?? [] as &$reply) {
                $replyAuthor = $authorStars[(int) ($reply['_user_id'] ?? 0)] ?? null;
                $reply['author_name'] = $replyAuthor['name'] ?? $reply['author_name'];
                $reply['avatar_url'] = $replyAuthor['avatar_url'] ?? $reply['avatar_url'];
                $reply['achievement_stars'] = $replyAuthor['achievement_stars'] ?? 0;
                unset($reply['_user_id']);
            }
            unset($reply);
            $comment['replies'] = $repliesByParent[(int) $row['id']] ?? [];
            $comments[] = $comment;
        }

        return [
            'comments' => $comments,
            'pagination' => ['page' => $page, 'per_page' => 10, 'total' => $count, 'pages' => (int) ceil($count / 10)],
        ];
    }

    /** @return array<string,mixed> */
    public function createComment(int $planId, int $userId, string $content, ?int $parentId = null): array
    {
        $plan = $this->detail($planId, $userId);
        $this->assertPublicPlan($planId);
        $content = trim($content);
        if ($content === '' || mb_strlen($content) > 2000) {
            throw new \RuntimeException('Bình luận phải có từ 1 đến 2.000 ký tự', 422);
        }
        $parentUserId = null;
        if ($parentId !== null) {
            $parent = $this->db->table('plan_comments')->where('id', $parentId)
                ->where('plan_id', $planId)->where('parent_comment_id', null)
                ->where('status', 'visible')->get()->getRowArray();
            if ($parent === null) {
                throw new \RuntimeException('Không tìm thấy bình luận cần trả lời', 404);
            }
            $parentUserId = (int) $parent['user_id'];
        }

        $now = date('Y-m-d H:i:s');
        $inserted = $this->db->table('plan_comments')->insert([
            'plan_id' => $planId,
            'user_id' => $userId,
            'parent_comment_id' => $parentId,
            'content' => $content,
            'status' => 'visible',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if (! $inserted) {
            throw new \RuntimeException('Không thể gửi bình luận', 500);
        }
        $commentId = (int) $this->db->insertID();

        $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
        $planTitle = (string) ($plan['title'] ?? '');
        $notifications = new NotificationService();
        if ($ownerId !== $userId) {
            $notifications->notifyPlanComment(
                $planId, $ownerId, $userId, $planTitle, $commentId, $content
            );
        }
        if ($parentUserId !== null && $parentUserId !== $userId && $parentUserId !== $ownerId) {
            $notifications->notifyCommentReply(
                $planId, $parentUserId, $userId, $planTitle, $commentId, $content
            );
        }
        (new AchievementService())->checkPlanMilestone($planId);

        return ['id' => $commentId];
    }

    public function deleteComment(int $commentId, int $userId): void
    {
        $comment = $this->db->table('plan_comments')->where('id', $commentId)->get()->getRowArray();
        if ($comment === null || $comment['status'] !== 'visible') {
            throw new \RuntimeException('Không tìm thấy bình luận', 404);
        }
        if ((int) $comment['user_id'] !== $userId) {
            throw new \RuntimeException('Chỉ được xóa bình luận của mình', 403);
        }

        $this->db->table('plan_comments')->where('id', $commentId)
            ->update(['status' => 'deleted', 'updated_at' => date('Y-m-d H:i:s')]);
    }

    public function reportComment(int $commentId, int $userId, string $reason, string $description = ''): int
    {
        $comment = $this->db->table('plan_comments')->where('id', $commentId)
            ->where('status', 'visible')->get()->getRowArray();
        if ($comment === null) {
            throw new \RuntimeException('Không tìm thấy bình luận', 404);
        }
        $this->detail((int) $comment['plan_id'], $userId);
        $this->assertPublicPlan((int) $comment['plan_id']);
        if ((int) $comment['user_id'] === $userId) {
            throw new \RuntimeException('Không thể báo cáo bình luận của mình', 422);
        }
        if (! in_array($reason, ['spam', 'offensive', 'inappropriate_photo', 'other'], true)
            || mb_strlen($description) > 2000) {
            throw new \RuntimeException('Thông tin báo cáo không hợp lệ', 422);
        }
        $existing = $this->db->table('reports')->where('reporter_id', $userId)
            ->where('reported_comment_id', $commentId)->where('status', 'pending')->countAllResults();
        if ($existing > 0) {
            throw new \RuntimeException('Bạn đã báo cáo bình luận này', 409);
        }

        if (! $this->db->table('reports')->insert([
            'reporter_id' => $userId,
            'reported_comment_id' => $commentId,
            'reason' => $reason,
            'description' => $description === '' ? null : $description,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
        ])) {
            throw new \RuntimeException('Không thể gửi báo cáo', 500);
        }

        return (int) $this->db->insertID();
    }

    /** @return array<string,mixed> */
    public function update(int $planId, int $userId, array $data): array
    {
        $this->assertOwner($planId, $userId);
        $previousPlan = $this->plans->find($planId);
        $previousVisibility = (string) ($previousPlan['visibility'] ?? 'private');
        $allowed = [
            'title', 'destination_name', 'destination', 'destination_city_id', 'destination_city_ids', 'description', 'type',
            'plan_photo_url', 'visibility', 'start_date', 'end_date', 'duration_days',
        ];
        $patch = [];
        foreach ($allowed as $field) {
            if ($field !== 'destination_city_ids' && array_key_exists($field, $data)) {
                $patch[$field] = $data[$field];
            }
        }
        if (array_key_exists('type', $patch)
            && (! is_string($patch['type']) || ! in_array($patch['type'], self::VALID_PLAN_TYPES, true))) {
            throw new \RuntimeException('Loại hình du lịch không hợp lệ', 422);
        }
        $destinationCityIds = null;
        if (array_key_exists('destination_city_ids', $data)) {
            $destinationCityIds = $this->normalizeDestinationCityIds($data);
            if ($destinationCityIds === []) {
                throw new \RuntimeException('Vui lòng chọn ít nhất một điểm đến', 422);
            }
            $patch['destination_city_id'] = $destinationCityIds[0];
        }
        if (array_key_exists('destination', $patch) || array_key_exists('destination_name', $patch)) {
            $destination = trim((string) ($patch['destination'] ?? $patch['destination_name']));
            if ($destination === '' || mb_strlen($destination) > 255) {
                throw new \RuntimeException('Điểm đến bắt buộc và tối đa 255 ký tự', 422);
            }
            $patch['destination'] = $destination;
            $patch['destination_name'] = $destination;
            if (! array_key_exists('destination_city_id', $patch)) {
                $patch['destination_city_id'] = null;
            }
        }
        if (array_key_exists('destination_city_id', $patch)) {
            $cityId = $patch['destination_city_id'];
            if ($cityId === '' || $cityId === null) {
                $patch['destination_city_id'] = null;
            } elseif ((! is_int($cityId) && ! is_string($cityId)) || ! ctype_digit((string) $cityId)
                || (int) $cityId < 1 || $this->cities->findById((int) $cityId) === null) {
                throw new \RuntimeException('Vui lòng chọn một thành phố có trong danh mục', 422);
            } else {
                $patch['destination_city_id'] = (int) $cityId;
            }
        }
        if ($patch === []) {
            return $this->detail($planId, $userId);
        }
        // Chuẩn hóa/validate số ngày nhập tay TRƯỚC khi ghi để không lưu giá trị sai.
        if (array_key_exists('duration_days', $patch)) {
            $patch['duration_days'] = $this->normalizeDurationDays($patch['duration_days']);
        }
        $this->db->transBegin();
        try {
            $this->db->table('plans')->where('id', $planId)->update($patch);
            if ($destinationCityIds !== null) {
                $this->syncPlanDestinations($planId, $destinationCityIds, gmdate('Y-m-d H:i:s'));
            } elseif (array_key_exists('destination_city_id', $patch)) {
                $this->syncPlanDestinations(
                    $planId,
                    $patch['destination_city_id'] === null ? [] : [(int) $patch['destination_city_id']],
                    gmdate('Y-m-d H:i:s')
                );
            }
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể cập nhật điểm đến cho plan', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $plan = $this->plans->find($planId);
        if (array_key_exists('visibility', $patch)
            && $patch['visibility'] === 'private'
            && $previousVisibility === 'public') {
            (new NotificationService())->notifySavedPlanUnavailable($planId, (string) ($plan['title'] ?? ''));
        }

        // Số ngày: có đủ ngày bắt đầu + kết thúc thì luôn suy ra từ khoảng ngày,
        // ngược lại giữ giá trị nhập tay (hoặc null = chưa xác định).
        $plan = $this->plans->find($planId);
        $computed = $this->computedDayCount($plan['start_date'] ?? null, $plan['end_date'] ?? null);
        $manual = array_key_exists('duration_days', $patch)
            ? $patch['duration_days']
            : $this->normalizeDurationDays($plan['duration_days'] ?? null);
        $duration = $computed ?? $manual;
        if ((int) ($plan['duration_days'] ?? 0) !== (int) ($duration ?? 0)) {
            $this->db->table('plans')->where('id', $planId)->update(['duration_days' => $duration]);
            $plan['duration_days'] = $duration;
        }

        // Ngày mới dài hơn thì thêm route; ngắn hơn KHÔNG xóa route (tránh mất địa điểm).
        $wanted = $duration ?? 1;
        $current = (int) $this->db->table('routes')->selectMax('day_number')->where('plan_id', $planId)->get()->getRow()->day_number;
        for ($day = $current + 1; $day <= $wanted; $day++) {
            $this->routes->insert([
                'plan_id' => $planId, 'name' => 'Ngày ' . $day, 'order_index' => $day,
                'day_number' => $day, 'total_distance' => 0, 'total_duration_minutes' => 0,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        }

        return $this->detail($planId, $userId);
    }

    /** @return array<string,mixed> */
    public function savePhoto(int $planId, int $userId, ?UploadedFile $file): array
    {
        $this->assertOwner($planId, $userId);
        if ($file === null) {
            throw new \RuntimeException('Vui lòng chọn ảnh', 422);
        }

        $path = (new LocalStorage())->save($file);
        $this->db->table('plans')->where('id', $planId)->update(['plan_photo_url' => $path]);

        return ['plan_photo_url' => $path];
    }

    public function softDelete(int $planId, int $userId): void
    {
        $this->assertOwner($planId, $userId);
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }
        $this->db->table('plans')->where('id', $planId)->update([
            'status' => 'deleted',
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $title = (string) ($plan['title'] ?? '');
        $notifications = new NotificationService();
        $notifications->notifyPlanDeleted($planId, $userId, $title);
        $notifications->notifySavedPlanUnavailable($planId, $title);
    }

    /** @return array<string,mixed> */
    public function setVisibility(int $planId, int $userId, string $visibility): array
    {
        $this->assertOwner($planId, $userId);
        if (! in_array($visibility, ['private', 'public'], true)) {
            throw new \RuntimeException('Chế độ hiển thị không hợp lệ', 422);
        }
        $plan = $this->plans->find($planId);
        $this->db->table('plans')->where('id', $planId)->update([
            'visibility' => $visibility,
            'updated_at' => date('Y-m-d H:i:s'),
        ]);
        if ($visibility === 'private' && ($plan['visibility'] ?? '') === 'public') {
            (new NotificationService())->notifySavedPlanUnavailable($planId, (string) ($plan['title'] ?? ''));
        }

        return $this->detail($planId, $userId);
    }

    /** @return array<string,mixed> */
    public function addRoute(int $planId, int $userId, array $data): array
    {
        $this->assertOwner($planId, $userId);
        $day = (int) ($data['day_number'] ?? 0);
        if ($day < 1) {
            $max = $this->db->table('routes')->selectMax('day_number')->where('plan_id', $planId)->get()->getRow()->day_number ?? 0;
            $day = (int) $max + 1;
        }
        $id = $this->routes->insert([
            'plan_id' => $planId, 'name' => $data['name'] ?? ('Ngày ' . $day),
            'order_index' => $data['order_index'] ?? $day, 'day_number' => $day,
            'total_distance' => 0, 'total_duration_minutes' => 0,
            'created_at' => date('Y-m-d H:i:s'),
        ], true);

        return $this->routes->find($id) ?? [];
    }

    /** @return array<string,mixed> */
    public function updateRoute(int $routeId, int $userId, array $data): array
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $this->assertOwner((int) $route['plan_id'], $userId);
        $patch = [];
        foreach (['name', 'order_index', 'day_number'] as $field) {
            if (array_key_exists($field, $data)) {
                $patch[$field] = $data[$field];
            }
        }
        if ($patch !== []) {
            $this->db->table('routes')->where('id', $routeId)->update($patch);
        }

        return $this->routes->find($routeId) ?? [];
    }

    /** @return list<array<string,mixed>> */
    public function reorderRoutes(int $planId, int $userId, array $ids): array
    {
        $this->assertOwner($planId, $userId);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0)));
        if ($ids === []) {
            throw new \RuntimeException('Danh sách route không hợp lệ', 422);
        }

        $routes = $this->routes->where('plan_id', $planId)
            ->orderBy('day_number', 'asc')->orderBy('order_index', 'asc')->findAll();
        $existingIds = array_map(static fn (array $route): int => (int) $route['id'], $routes);
        if (count($ids) !== count($existingIds) || count(array_diff($existingIds, $ids)) !== 0) {
            throw new \RuntimeException('Danh sách route không khớp với plan', 422);
        }

        $this->db->transStart();
        foreach ($ids as $index => $routeId) {
            $number = $index + 1;
            $route = $routes[array_search($routeId, $existingIds, true)];
            $name = (string) ($route['name'] ?? '');
            $patch = [
                'day_number' => $number,
                'order_index' => $number,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            if (preg_match('/^Ngày\s+\d+$/iu', trim($name))) {
                $patch['name'] = 'Ngày ' . $number;
            }
            $this->db->table('routes')->where('id', $routeId)
                ->where('plan_id', $planId)->update($patch);
        }
        $this->db->transComplete();

        return $this->routes->where('plan_id', $planId)
            ->orderBy('day_number', 'asc')->orderBy('order_index', 'asc')->findAll();
    }

    private function normalizeRouteNumbers(int $planId): void
    {
        $routes = $this->routes->where('plan_id', $planId)
            ->orderBy('day_number', 'asc')->orderBy('order_index', 'asc')->findAll();
        $now = date('Y-m-d H:i:s');
        foreach (array_values($routes) as $index => $route) {
            $number = $index + 1;
            $name = (string) ($route['name'] ?? '');
            $patch = [
                'day_number' => $number,
                'order_index' => $number,
                'updated_at' => $now,
            ];
            if (preg_match('/^Ngày\s+\d+$/iu', trim($name))) {
                $patch['name'] = 'Ngày ' . $number;
            }
            $this->db->table('routes')->where('id', (int) $route['id'])
                ->where('plan_id', $planId)->update($patch);
        }
    }

    public function deleteRoute(int $routeId, int $userId): void
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $planId = (int) $route['plan_id'];
        $this->assertOwner($planId, $userId);
        $this->routes->delete($routeId);
        $this->normalizeRouteNumbers($planId);

        $plan = $this->db->table('plans')->select('plan_tier')->where('id', $planId)->get()->getRowArray();
        if (($plan['plan_tier'] ?? 'standard') === 'premium') {
            (new ExpenseService())->recalculatePlanActualTotal($planId);
        }
    }

    /** @return array<string,mixed> */
    public function addItem(int $routeId, int $userId, array $data): array
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $planId = (int) $route['plan_id'];
        $this->assertOwner($planId, $userId);

        $locationId = (int) ($data['location_id'] ?? 0);
        if ($locationId < 1) {
            throw new \RuntimeException('Thiếu địa điểm', 422);
        }
        $location = $this->db->table('locations')
            ->select('provider, lat, lng')
            ->where('id', $locationId)
            ->get()->getRowArray();
        if ($location === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm', 404);
        }
        if ($location['provider'] === 'manual'
            && $this->db->table('location_submissions')
                ->where('location_id', $locationId)
                ->where('status', 'approved')
                ->countAllResults() === 0) {
            throw new \RuntimeException('Địa điểm đang chờ duyệt nên chưa thể thêm vào plan', 404);
        }
        $nearestCity = is_numeric($location['lat']) && is_numeric($location['lng'])
            ? $this->cities->nearest((float) $location['lat'], (float) $location['lng'])
            : null;
        $cityGeonameId = $nearestCity === null ? null : (int) $nearestCity['id'];
        if ($cityGeonameId !== null) {
            $this->db->table('locations')
                ->where('id', $locationId)
                ->where('city_geoname_id IS NULL', null, false)
                ->update(['city_geoname_id' => $cityGeonameId]);
        }

        $travelMode = (string) ($data['travel_mode'] ?? 'motorbike');
        if (! in_array($travelMode, ['motorbike', 'car', 'walking'], true)) {
            throw new \RuntimeException('Phương tiện di chuyển không hợp lệ', 422);
        }

        $actualCost = array_key_exists('actual_cost', $data)
            ? ExpenseCalculator::parseNonNegativeInt($data['actual_cost'], 'Chi phí thực tế', true)
            : null;
        $estimatedCost = (int) ($data['estimated_cost'] ?? 0);
        $plan = $this->db->table('plans')
            ->select('id, owner_user_id, owner_id, title, plan_tier, destination_city_id')
            ->where('id', $planId)->get()->getRowArray();
        $isPremium = $plan !== null && ($plan['plan_tier'] ?? 'standard') === 'premium';
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();
        try {
            $id = $this->items->insert([
                'route_id'       => $routeId,
                'location_id'    => $locationId,
                'city_geoname_id' => $cityGeonameId,
                'category'       => $data['category'] ?? 'an_uong',
                'order_index'    => (int) ($data['order_index'] ?? $this->nextOrder($routeId)),
                'estimated_cost' => $estimatedCost,
                'actual_cost'    => $actualCost,
                'scheduled_time' => $data['scheduled_time'] ?? null,
                'note'           => $data['note'] ?? null,
                'travel_mode'    => $travelMode,
                'created_at'     => $now,
            ], true);
            if (! $id) {
                throw new \RuntimeException('Không thể thêm địa điểm vào route', 500);
            }

            if ($isPremium) {
                $expenseService = new ExpenseService();
                $expenseService->ensureBlankSharesForItem($planId, (int) $id, $now);
                if ($actualCost !== null) {
                    $expenseService->recalculatePlanActualTotal($planId);
                }
            }

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        if ($isPremium) {
            // Tính quãng đường SAU transaction: lỗi OSRM/tọa độ không hoàn tác việc thêm địa điểm.
            $this->recalculateSingleRoute($routeId);
        }

        if ($actualCost !== null && $isPremium) {
            (new NotificationService())->notifyCostUpdated(
                $planId, $userId, (string) ($plan['title'] ?? '')
            );
        }

        $item = $this->items->find($id) ?? [];
        $item['city_assignment'] = $nearestCity === null ? null : [
            'id' => (int) $nearestCity['id'],
            'name' => (string) $nearestCity['name'],
            'name_vi' => $nearestCity['name_vi'] ?? null,
            'country_code' => (string) $nearestCity['country_code'],
        ];
        $item['route_warning'] = null;
        $item['route_warning_unavailable'] = false;
        if ($nearestCity !== null && ! empty($plan['destination_city_id'])) {
            try {
                $item['route_warning'] = $this->routeDestinationWarning(
                    $planId,
                    (int) $nearestCity['id'],
                    (int) $plan['destination_city_id']
                );
            } catch (\Throwable $e) {
                log_message('warning', 'Không thể đánh giá tuyến đường theo OSRM: ' . $e->getMessage());
                $item['route_warning_unavailable'] = true;
            }
        }

        return $item;
    }

    /** @return array<string,mixed>|null */
    private function routeDestinationWarning(int $planId, int $newCityId, int $destinationCityId): ?array
    {
        $destinationCity = $this->cities->findById($destinationCityId);
        $newCity = $this->cities->findById($newCityId);
        if ($destinationCity === null || $newCity === null) {
            return null;
        }
        $destinationIds = $this->destinationCityIds($planId);
        $regionIds = [];
        foreach ($destinationIds as $destinationId) {
            $selected = $this->cities->findById($destinationId);
            if (($selected['feature_type'] ?? '') === 'region') {
                $regionIds[] = $destinationId;
            }
        }
        if (in_array($newCityId, $destinationIds, true)
            || ($regionIds !== [] && in_array((int) ($newCity['admin1_geoname_id'] ?? 0), $regionIds, true))) {
            return null;
        }
        if (($destinationCity['feature_type'] ?? 'city') === 'region') {
            $region = $this->db->table('cities')
                ->select('capital_geoname_id')
                ->where('geoname_id', $destinationCityId)
                ->get()->getRowArray();
            $destinationCity = ! empty($region['capital_geoname_id'])
                ? $this->cities->findById((int) $region['capital_geoname_id'])
                : null;
        }
        if ($destinationCity === null || $destinationCity['latitude'] === null || $destinationCity['longitude'] === null) {
            return null;
        }
        $firstStop = $this->db->table('location_items li')
            ->select('c.geoname_id, c.name, c.latitude, c.longitude')
            ->join('routes r', 'r.id = li.route_id')
            ->join('cities c', 'c.geoname_id = li.city_geoname_id')
            ->where('r.plan_id', $planId)
            ->orderBy('r.day_number', 'asc')
            ->orderBy('li.order_index', 'asc')
            ->orderBy('li.id', 'asc')
            ->get()->getRowArray();
        if ($firstStop === null
            || (int) $firstStop['geoname_id'] === $newCityId) {
            return null;
        }

        $destination = [
            'lat' => $destinationCity['latitude'],
            'lng' => $destinationCity['longitude'],
            'travel_mode' => 'car',
        ];
        $firstDistance = $this->osrm->calculate([
            'lat' => $firstStop['latitude'],
            'lng' => $firstStop['longitude'],
        ], $destination)['distance_m'];
        $newDistance = $this->osrm->calculate([
            'lat' => $newCity['latitude'],
            'lng' => $newCity['longitude'],
        ], $destination)['distance_m'];

        if ($newDistance <= $firstDistance) {
            return null;
        }

        return [
            'from_city' => (string) $newCity['name'],
            'first_city' => (string) $firstStop['name'],
            'destination' => (string) $destinationCity['name'],
            'additional_distance_m' => $newDistance - $firstDistance,
        ];
    }

    /** @return array<string,mixed> */
    public function updateItem(int $itemId, int $userId, array $data): array
    {
        $item = $this->items->find($itemId);
        if ($item === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm trong route', 404);
        }
        $routeId = (int) $item['route_id'];
        $route   = $this->routes->find($routeId);
        $planId  = (int) $route['plan_id'];
        $this->assertOwner($planId, $userId);

        if (array_key_exists('travel_mode', $data)
            && ! in_array((string) $data['travel_mode'], ['motorbike', 'car', 'walking'], true)) {
            throw new \RuntimeException('Phương tiện di chuyển không hợp lệ', 422);
        }
        if (array_key_exists('actual_cost', $data)) {
            $data['actual_cost'] = ExpenseCalculator::parseNonNegativeInt($data['actual_cost'], 'Chi phí thực tế', true);
        }

        $now  = date('Y-m-d H:i:s');
        $patch = [];
        foreach ([
            'category', 'order_index', 'estimated_cost', 'actual_cost',
            'scheduled_time', 'note', 'travel_mode',
        ] as $field) {
            if (array_key_exists($field, $data)) {
                $patch[$field] = $data[$field];
            }
        }

        if ($patch !== []) {
            $patch['updated_at'] = $now;
            $this->db->table('location_items')->where('id', $itemId)->update($patch);
        }

        $plan = $this->db->table('plans')
            ->select('id, owner_user_id, owner_id, title, plan_tier')
            ->where('id', $planId)->get()->getRowArray();
        $isPremium = $plan !== null && ($plan['plan_tier'] ?? 'standard') === 'premium';

        if ($isPremium) {
            $distanceInputsChanged = (array_key_exists('travel_mode', $data) && (string) $data['travel_mode'] !== (string) ($item['travel_mode'] ?? 'motorbike'))
                || (array_key_exists('order_index', $data) && (int) $data['order_index'] !== (int) ($item['order_index'] ?? 0));
            if ($distanceInputsChanged) {
                $this->recalculateSingleRoute($routeId);
            }
        }

        if (array_key_exists('actual_cost', $data)
            && (string) ($item['actual_cost'] ?? '') !== (string) ($data['actual_cost'] ?? '')
            && $isPremium) {
            (new ExpenseService())->recalculatePlanActualTotal($planId);
            (new NotificationService())->notifyCostUpdated($planId, $userId, (string) ($plan['title'] ?? ''));
        }

        return $this->items->find($itemId) ?? [];
    }

    /**
     * Xóa địa điểm khỏi route. Plan Premium tự tính lại các chặng liền kề còn lại.
     *
     * @return array{route_id:int,items_left:int,distance:array<string,mixed>|null}
     */
    public function deleteItem(int $itemId, int $userId): array
    {
        $item = $this->items->find($itemId);
        if ($item === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm trong route', 404);
        }
        $routeId   = (int) $item['route_id'];
        $route     = $this->routes->find($routeId);
        $planId    = (int) $route['plan_id'];
        $this->assertOwner($planId, $userId);

        $this->items->delete($itemId);

        $remainingCount = (int) $this->db->table('location_items')->where('route_id', $routeId)->countAllResults();

        $plan = $this->db->table('plans')->select('plan_tier')->where('id', $planId)->get()->getRowArray();
        $isPremium = ($plan['plan_tier'] ?? 'standard') === 'premium';
        $distance = null;
        if ($isPremium) {
            (new ExpenseService())->recalculatePlanActualTotal($planId);
            $distance = $this->recalculateSingleRoute($routeId);
        }

        return [
            'route_id'   => $routeId,
            'items_left' => $remainingCount,
            'distance'   => $distance,
        ];
    }

    /** @return list<array<string,mixed>> */
    public function reorderItems(int $routeId, int $userId, array $ids): array
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $planId = (int) $route['plan_id'];
        $this->assertOwner($planId, $userId);

        $this->db->transStart();
        foreach (array_values($ids) as $index => $id) {
            $this->db->table('location_items')->where('id', (int) $id)
                ->where('route_id', $routeId)->update(['order_index' => $index + 1]);
        }
        $this->db->transComplete();

        $plan = $this->db->table('plans')->select('plan_tier')->where('id', $planId)->get()->getRowArray();
        if (($plan['plan_tier'] ?? 'standard') === 'premium') {
            $this->recalculateSingleRoute($routeId);
        }

        return $this->db->table('location_items')->where('route_id', $routeId)
            ->orderBy('order_index', 'asc')->get()->getResultArray();
    }

    /**
     * Trả ngữ cảnh lịch trình tối thiểu cho AI; không bao gồm chi phí thực tế hay dữ liệu thành viên.
     *
     * @return array{plan:array<string,mixed>,routes:list<array<string,mixed>>,fingerprint:string,approved_public_locations:list<array<string,mixed>>}
     */
    public function aiItineraryContext(int $planId, int $userId): array
    {
        $this->assertOwner($planId, $userId);

        $state = $this->readAiItineraryState($planId, false);
        $state['approved_public_locations'] = $this->approvedAiLocationCandidates(
            (string) ($state['plan']['destination'] ?? '')
        );
        return $state;
    }

    /** @return array{routes:list<array<string,mixed>>,items:list<array<string,mixed>>} */
    public function aiItinerarySnapshot(int $planId, int $userId): array
    {
        $this->assertOwner($planId, $userId);
        $this->db->query('SELECT id FROM plans WHERE id = ? FOR UPDATE', [$planId]);
        $routes = $this->db->query(
            'SELECT * FROM routes WHERE plan_id = ? ORDER BY id FOR UPDATE',
            [$planId]
        )->getResultArray();
        $routeIds = array_map(static fn (array $route): int => (int) $route['id'], $routes);
        $items = [];
        if ($routeIds !== []) {
            $items = $this->db->query(
                'SELECT * FROM location_items WHERE route_id IN ('
                . implode(',', array_fill(0, count($routeIds), '?')) . ') ORDER BY id FOR UPDATE',
                $routeIds
            )->getResultArray();
            foreach ($items as &$item) {
                unset($item['actual_cost']);
            }
            unset($item);
        }
        return ['routes' => $routes, 'items' => $items];
    }

    /**
     * Áp dụng một batch thao tác do AI đề xuất sau khi trưởng nhóm xác nhận.
     *
     * @param list<array<string,mixed>> $operations
     * @return array<string,mixed>
     */
    /** Hoàn tác batch AI bằng cách khôi phục đúng các bản ghi lịch trình trước thao tác. */
    public function restoreAiItinerarySnapshot(
        int $planId,
        int $userId,
        array $snapshot,
        string $expectedFingerprint
    ): array
    {
        $this->assertOwner($planId, $userId);
        $this->db->transBegin();
        try {
            $currentState = $this->readAiItineraryState($planId, true);
            if (! hash_equals($currentState['fingerprint'], $expectedFingerprint)) {
                throw new \RuntimeException('Plan hoặc chi phí đã thay đổi sau khi áp dụng AI; không thể hoàn tác an toàn.', 409);
            }
            if (! is_array($snapshot['routes'] ?? null) || ! is_array($snapshot['items'] ?? null)) {
                throw new \RuntimeException('Dữ liệu hoàn tác AI không hợp lệ.', 422);
            }

            $oldRouteRows = [];
            foreach ($snapshot['routes'] as $row) {
                if (! is_array($row) || (int) ($row['plan_id'] ?? 0) !== $planId) {
                    throw new \RuntimeException('Dữ liệu route hoàn tác AI không hợp lệ.', 422);
                }
                $oldRouteRows[(int) $row['id']] = $row;
            }
            $oldItemRows = [];
            foreach ($snapshot['items'] as $row) {
                if (! is_array($row) || ! isset($row['id'], $row['route_id'])
                    || ! isset($oldRouteRows[(int) $row['route_id']])) {
                    throw new \RuntimeException('Dữ liệu địa điểm hoàn tác AI không hợp lệ.', 422);
                }
                $oldItemRows[(int) $row['id']] = $row;
            }

            $currentRoutes = [];
            foreach ($currentState['routes'] as $route) {
                $currentRoutes[(int) $route['id']] = true;
            }
            $currentItems = [];
            foreach ($currentState['routes'] as $route) {
                foreach ($route['items'] as $item) {
                    $currentItems[(int) $item['id']] = true;
                }
            }

            foreach (array_diff_key($currentItems, $oldItemRows) as $itemId => $_) {
                $this->db->table('expense_shares')->where('location_item_id', (int) $itemId)->delete();
                $this->db->table('location_items')->where('id', (int) $itemId)->delete();
            }
            foreach (array_diff_key($currentRoutes, $oldRouteRows) as $routeId => $_) {
                $this->db->table('routes')->where('id', (int) $routeId)->where('plan_id', $planId)->delete();
            }

            foreach ($oldRouteRows as $routeId => $row) {
                $values = $row;
                $anchorItemId = $values['anchor_item_id'] ?? null;
                if (array_key_exists('anchor_item_id', $values)) {
                    $values['anchor_item_id'] = null;
                }
                unset($values['id']);
                if (isset($currentRoutes[$routeId])) {
                    $this->db->table('routes')->where('id', $routeId)->where('plan_id', $planId)->update($values);
                } else {
                    $this->db->table('routes')->insert(['id' => $routeId] + $values);
                }
                $oldRouteRows[$routeId]['anchor_item_id'] = $anchorItemId;
            }
            foreach ($oldItemRows as $itemId => $row) {
                $values = $row;
                unset($values['id'], $values['actual_cost']);
                if (isset($currentItems[$itemId])) {
                    $this->db->table('location_items')->where('id', $itemId)->update($values);
                } else {
                    $this->db->table('location_items')->insert(['id' => $itemId, 'actual_cost' => null] + $values);
                }
            }
            foreach ($oldRouteRows as $routeId => $row) {
                if (array_key_exists('anchor_item_id', $row)) {
                    $this->db->table('routes')->where('id', $routeId)->where('plan_id', $planId)
                        ->update(['anchor_item_id' => $row['anchor_item_id']]);
                }
            }

            $estimatedTotal = $this->db->table('location_items li')
                ->select('COALESCE(SUM(li.estimated_cost), 0) AS total')
                ->join('routes r', 'r.id = li.route_id')
                ->where('r.plan_id', $planId)
                ->get()->getRowArray();
            $this->db->table('plans')->where('id', $planId)->update([
                'estimated_total_cost' => (int) ($estimatedTotal['total'] ?? 0),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            if (! $this->db->transStatus()) {
                throw new \RuntimeException('Không thể hoàn tác thay đổi AI.', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        $plan = $this->db->table('plans')->select('plan_tier')->where('id', $planId)->get()->getRowArray();
        if (($plan['plan_tier'] ?? 'standard') === 'premium') {
            $this->recalculateAllRoutes($planId);
        }
        return ['plan' => $this->detail($planId, $userId)];
    }

    public function applyAiOperationsProposal(
        int $planId,
        int $userId,
        array $operations,
        string $expectedFingerprint
    ): array {
        $this->assertOwner($planId, $userId);
        if ($operations === [] || count($operations) > 100) {
            throw new \RuntimeException('Danh sách thay đổi AI không hợp lệ.', 422);
        }

        $this->db->transBegin();
        try {
            $state = $this->readAiItineraryState($planId, true);
            if (! hash_equals($state['fingerprint'], $expectedFingerprint)) {
                throw new \RuntimeException('Plan đã thay đổi sau khi AI tạo đề xuất. Hãy yêu cầu AI xem lại plan.', 409);
            }
            $plan = $this->db->table('plans')
                ->select('plan_tier')
                ->where('id', $planId)
                ->get()->getRowArray();
            $isPremium = (($plan['plan_tier'] ?? 'standard') === 'premium');

            $routeRefs = [];
            foreach ($state['routes'] as $route) {
                $routeRefs[(string) $route['id']] = (int) $route['id'];
            }
            $routesToRecalculate = [];
            $applied = [];
            $now = date('Y-m-d H:i:s');

            foreach ($operations as $operation) {
                if (! is_array($operation) || ! is_string($operation['type'] ?? null)) {
                    throw new \RuntimeException('Một thao tác AI không hợp lệ.', 422);
                }
                $type = $operation['type'];

                if ($type === 'add_route') {
                    $day = $this->normalizeAiPositiveInteger($operation['day_number'] ?? null, 'Ngày route', 30);
                    $nameValue = $operation['name'] ?? '';
                    if (! is_string($nameValue)) {
                        throw new \RuntimeException('Thông tin route AI không hợp lệ.', 422);
                    }
                    $name = trim($nameValue);
                    if (mb_strlen($name) > 255) {
                        throw new \RuntimeException('Thông tin route AI không hợp lệ.', 422);
                    }
                    $routeId = $this->routes->insert([
                        'plan_id' => $planId,
                        'name' => $name !== '' ? $name : 'Ngày ' . $day,
                        'order_index' => $this->normalizeAiPositiveInteger($operation['order_index'] ?? $day, 'Thứ tự route', 30),
                        'day_number' => $day,
                        'total_distance' => 0,
                        'total_duration_minutes' => 0,
                        'created_at' => $now,
                    ], true);
                    if (! $routeId) {
                        throw new \RuntimeException('Không thể tạo route theo đề xuất AI.', 500);
                    }
                    $routeRef = trim((string) ($operation['route_ref'] ?? ''));
                    if ($routeRef !== '') {
                        $routeRefs[$routeRef] = (int) $routeId;
                    }
                    $routeRefs[(string) $routeId] = (int) $routeId;
                    $applied[] = ['type' => 'add_route', 'route_id' => (int) $routeId];
                    continue;
                }

                if ($type === 'update_route') {
                    $routeId = $this->resolveAiRouteId($operation['route_id'] ?? null, $routeRefs);
                    $patch = [];
                    foreach (['name', 'order_index', 'day_number'] as $field) {
                        if (array_key_exists($field, $operation)) {
                            if ($field === 'name') {
                                if (! is_string($operation[$field]) || trim($operation[$field]) === ''
                                    || mb_strlen($operation[$field]) > 255) {
                                    throw new \RuntimeException('Tên route AI không hợp lệ.', 422);
                                }
                                $patch[$field] = trim($operation[$field]);
                            } elseif ($field === 'day_number') {
                                $patch[$field] = $this->normalizeAiPositiveInteger($operation[$field], 'Ngày route', 30);
                            } else {
                                $patch[$field] = $this->normalizeAiPositiveInteger($operation[$field], 'Thứ tự route', 30);
                            }
                        }
                    }
                    if ($patch === []) {
                        throw new \RuntimeException('Thao tác sửa route AI không có nội dung thay đổi.', 422);
                    }
                    $patch['updated_at'] = $now;
                    $this->db->table('routes')->where('id', $routeId)->where('plan_id', $planId)->update($patch);
                    $applied[] = ['type' => 'update_route', 'route_id' => $routeId];
                    continue;
                }

                if ($type === 'delete_route') {
                    $routeId = $this->resolveAiRouteId($operation['route_id'] ?? null, $routeRefs);
                    $items = $this->db->table('location_items')->where('route_id', $routeId)->get()->getResultArray();
                    foreach ($items as $item) {
                        $this->assertAiItemCanBeDeleted((int) $item['id']);
                    }
                    $this->routes->delete($routeId);
                    $applied[] = ['type' => 'delete_route', 'route_id' => $routeId];
                    continue;
                }

                if ($type === 'reorder_items') {
                    $routeId = $this->resolveAiRouteId($operation['route_id'] ?? null, $routeRefs);
                    $ids = $operation['item_ids'] ?? null;
                    if (! is_array($ids) || ! array_is_list($ids) || $ids === []) {
                        throw new \RuntimeException('Thứ tự địa điểm trong đề xuất AI không hợp lệ.', 422);
                    }
                    $routeItemIds = array_map('intval', array_column(
                        $this->db->table('location_items')->select('id')->where('route_id', $routeId)
                            ->get()->getResultArray(),
                        'id'
                    ));
                    $requestedItemIds = array_map('intval', $ids);
                    sort($routeItemIds);
                    $sortedRequestedIds = $requestedItemIds;
                    sort($sortedRequestedIds);
                    if ($routeItemIds !== $sortedRequestedIds || count(array_unique($requestedItemIds)) !== count($requestedItemIds)) {
                        throw new \RuntimeException('Thứ tự đề xuất phải chứa đúng một lần mọi địa điểm của route.', 422);
                    }
                    foreach (array_values($ids) as $index => $itemId) {
                        if (! is_int($itemId) && (! is_string($itemId) || ! ctype_digit($itemId))) {
                            throw new \RuntimeException('ID địa điểm trong thứ tự AI không hợp lệ.', 422);
                        }
                        $this->db->table('location_items')
                            ->where('id', (int) $itemId)
                            ->where('route_id', $routeId)
                            ->update(['order_index' => $index + 1, 'updated_at' => $now]);
                    }
                    $routesToRecalculate[(string) $routeId] = $routeId;
                    $applied[] = ['type' => 'reorder_items', 'route_id' => $routeId];
                    continue;
                }

                if ($type === 'move_item') {
                    $itemId = $this->normalizeAiPositiveInteger($operation['item_id'] ?? null, 'Địa điểm', 2147483647);
                    $routeId = $this->resolveAiRouteId($operation['route_id'] ?? null, $routeRefs);
                    $item = $this->db->table('location_items')->where('id', $itemId)->get()->getRowArray();
                    if ($item === null) {
                        throw new \RuntimeException('Không tìm thấy địa điểm cần dời.', 404);
                    }
                    $sourceRoute = $this->routes->find((int) $item['route_id']);
                    if ($sourceRoute === null || (int) $sourceRoute['plan_id'] !== $planId) {
                        throw new \RuntimeException('Địa điểm cần dời không thuộc plan.', 422);
                    }
                    $targetRoute = $this->routes->find($routeId);
                    if ($targetRoute === null || (int) $targetRoute['plan_id'] !== $planId) {
                        throw new \RuntimeException('Route đích không thuộc plan.', 422);
                    }
                    $this->db->table('location_items')->where('id', $itemId)->update([
                        'route_id' => $routeId,
                        'order_index' => $this->normalizeAiPositiveInteger(
                            $operation['order_index'] ?? $this->nextOrder($routeId),
                            'Thứ tự địa điểm'
                        ),
                        'updated_at' => $now,
                    ]);
                    $routesToRecalculate[(string) $item['route_id']] = (int) $item['route_id'];
                    $routesToRecalculate[(string) $routeId] = $routeId;
                    $applied[] = ['type' => 'move_item', 'item_id' => $itemId, 'route_id' => $routeId];
                    continue;
                }

                if ($type === 'delete_item') {
                    $itemId = $this->normalizeAiPositiveInteger($operation['item_id'] ?? null, 'Địa điểm', 2147483647);
                    $item = $this->db->table('location_items')->where('id', $itemId)->get()->getRowArray();
                    if ($item === null) {
                        throw new \RuntimeException('Không tìm thấy địa điểm cần xóa.', 404);
                    }
                    $route = $this->routes->find((int) $item['route_id']);
                    if ($route === null || (int) $route['plan_id'] !== $planId) {
                        throw new \RuntimeException('Địa điểm cần xóa không thuộc plan.', 422);
                    }
                    $this->assertAiItemCanBeDeleted($itemId);
                    $this->db->table('location_items')->where('id', $itemId)->delete();
                    $routesToRecalculate[(string) $item['route_id']] = (int) $item['route_id'];
                    $applied[] = ['type' => 'delete_item', 'item_id' => $itemId];
                    continue;
                }

                if ($type === 'update_item') {
                    $itemId = $this->normalizeAiPositiveInteger($operation['item_id'] ?? null, 'Địa điểm', 2147483647);
                    $item = $this->db->table('location_items')->where('id', $itemId)->get()->getRowArray();
                    if ($item === null) {
                        throw new \RuntimeException('Không tìm thấy địa điểm cần sửa.', 404);
                    }
                    $route = $this->routes->find((int) $item['route_id']);
                    if ($route === null || (int) $route['plan_id'] !== $planId) {
                        throw new \RuntimeException('Địa điểm cần sửa không thuộc plan.', 422);
                    }
                    $patch = [];
                    foreach (['category', 'estimated_cost', 'scheduled_time', 'note', 'travel_mode', 'order_index'] as $field) {
                        if (array_key_exists($field, $operation)) {
                            $patch[$field] = $operation[$field];
                        }
                    }
                    if (array_key_exists('location', $operation)) {
                        $this->assertAiItemCanChangeLocation($itemId);
                        $patch['location_id'] = $this->resolveAiLocation($planId, $operation['location']);
                    }
                    if ($patch === []) {
                        throw new \RuntimeException('Thao tác sửa địa điểm AI không có nội dung thay đổi.', 422);
                    }
                    $this->validateAiItemFields($patch);
                    $patch['updated_at'] = $now;
                    $this->db->table('location_items')->where('id', $itemId)->update($patch);
                    if (array_key_exists('travel_mode', $patch) || array_key_exists('order_index', $patch)
                        || array_key_exists('location_id', $patch)) {
                        $routesToRecalculate[(string) $item['route_id']] = (int) $item['route_id'];
                    }
                    $applied[] = ['type' => 'update_item', 'item_id' => $itemId];
                    continue;
                }

                if ($type === 'add_item') {
                    $routeId = $this->resolveAiRouteId($operation['route_id'] ?? null, $routeRefs);
                    $targetRoute = $this->routes->find($routeId);
                    if ($targetRoute === null || (int) $targetRoute['plan_id'] !== $planId) {
                        throw new \RuntimeException('Route đích không thuộc plan.', 422);
                    }
                    $locationId = $this->resolveAiLocation($planId, $operation['location'] ?? null);
                    $fields = [
                        'category' => $operation['category'] ?? 'an_uong',
                        'estimated_cost' => $operation['estimated_cost'] ?? 0,
                        'scheduled_time' => $operation['scheduled_time'] ?? null,
                        'note' => $operation['note'] ?? null,
                        'travel_mode' => $operation['travel_mode'] ?? 'motorbike',
                        'order_index' => $this->normalizeAiPositiveInteger(
                            $operation['order_index'] ?? $this->nextOrder($routeId),
                            'Thứ tự địa điểm'
                        ),
                    ];
                    $this->validateAiItemFields($fields);
                    $location = $this->db->table('locations')
                        ->select('lat,lng')->where('id', $locationId)->get()->getRowArray();
                    $nearestCity = is_numeric($location['lat'] ?? null) && is_numeric($location['lng'] ?? null)
                        ? $this->cities->nearest((float) $location['lat'], (float) $location['lng'])
                        : null;
                    $itemId = $this->items->insert([
                        'route_id' => $routeId,
                        'location_id' => $locationId,
                        'city_geoname_id' => $nearestCity === null ? null : (int) $nearestCity['id'],
                        'category' => $fields['category'],
                        'order_index' => $fields['order_index'],
                        'estimated_cost' => (int) $fields['estimated_cost'],
                        'actual_cost' => null,
                        'scheduled_time' => $fields['scheduled_time'],
                        'note' => $fields['note'],
                        'travel_mode' => $fields['travel_mode'],
                        'created_at' => $now,
                    ], true);
                    if (! $itemId) {
                        throw new \RuntimeException('Không thể thêm địa điểm theo đề xuất AI.', 500);
                    }
                    if ($isPremium) {
                        (new ExpenseService())->ensureBlankSharesForItem($planId, (int) $itemId, $now);
                    }
                    $routesToRecalculate[(string) $routeId] = $routeId;
                    $applied[] = ['type' => 'add_item', 'item_id' => (int) $itemId, 'route_id' => $routeId];
                    continue;
                }

                throw new \RuntimeException('Loại thao tác AI không được hỗ trợ.', 422);
            }

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể áp dụng thay đổi AI.', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        if ($isPremium) {
            foreach ($routesToRecalculate as $routeId) {
                $this->recalculateSingleRoute((int) $routeId);
            }
        }

        return [
            'applied' => $applied,
            'plan' => $this->detail($planId, $userId),
        ];
    }

    /**
     * Áp dụng một đề xuất lịch trình đã được trưởng nhóm xác nhận.
     *
     * @param list<array{day_number:int,items:list<array<string,mixed>>}> $days
     * @param list<int> $removedItemIds
     * @return array{routes_to_recalculate:list<int>,is_premium:bool}
     */
    public function applyAiItineraryProposal(
        int $planId,
        int $userId,
        array $days,
        array $removedItemIds,
        string $expectedFingerprint
    ): array {
        $this->assertOwner($planId, $userId);
        $this->db->transBegin();

        try {
            $state = $this->readAiItineraryState($planId, true);
            if (! hash_equals($state['fingerprint'], $expectedFingerprint)) {
                throw new \RuntimeException('Plan đã thay đổi sau khi AI tạo đề xuất. Hãy yêu cầu AI xem lại plan.', 409);
            }

            $routeByDay = [];
            foreach ($state['routes'] as $route) {
                $day = (int) $route['day_number'];
                if ($day < 1 || isset($routeByDay[$day])) {
                    throw new \RuntimeException('Plan có cấu trúc ngày không hỗ trợ chỉnh sửa bằng AI.', 409);
                }
                $routeByDay[$day] = $route;
            }

            $currentItems = [];
            $itemsByDay = [];
            foreach ($state['routes'] as $route) {
                foreach ($route['items'] as $item) {
                    $currentItems[(int) $item['id']] = $item;
                    $itemsByDay[(int) $route['day_number']][] = $item;
                }
            }

            $proposalDays = [];
            foreach ($days as $day) {
                $dayNumber = (int) ($day['day_number'] ?? 0);
                if (! isset($routeByDay[$dayNumber]) || isset($proposalDays[$dayNumber])) {
                    throw new \RuntimeException('Ngày trong đề xuất AI không khớp với plan.', 422);
                }
                $items = $day['items'] ?? null;
                if (! is_array($items) || ! array_is_list($items) || count($items) > 50) {
                    throw new \RuntimeException('Danh sách địa điểm trong đề xuất AI không hợp lệ.', 422);
                }
                $proposalDays[$dayNumber] = $items;
            }
            if (count($proposalDays) !== count($routeByDay)) {
                throw new \RuntimeException('Đề xuất AI phải bao gồm tất cả ngày của plan.', 422);
            }

            $keptItemIds = [];
            $newLocationIds = [];
            foreach ($proposalDays as $items) {
                foreach ($items as $item) {
                    if (! is_array($item)) {
                        throw new \RuntimeException('Địa điểm trong đề xuất AI không hợp lệ.', 422);
                    }
                    if (! in_array($item['category'] ?? null, ['di_chuyen', 'noi_o', 'an_uong', 'ca_phe', 'vui_choi', 'mua_sam'], true)) {
                        throw new \RuntimeException('Loại hoạt động trong đề xuất AI không hợp lệ.', 422);
                    }
                    $estimatedCost = $item['estimated_cost'] ?? null;
                    if (! is_int($estimatedCost) || $estimatedCost < 0 || $estimatedCost > 1000000000) {
                        throw new \RuntimeException('Chi phí dự kiến trong đề xuất AI không hợp lệ.', 422);
                    }
                    $time = $item['time'] ?? null;
                    if ($time !== null && (! is_string($time) || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time) !== 1)) {
                        throw new \RuntimeException('Khung giờ trong đề xuất AI không hợp lệ.', 422);
                    }
                    $note = $item['note'] ?? null;
                    if ($note !== null && (! is_string($note) || mb_strlen($note) > 1000)) {
                        throw new \RuntimeException('Ghi chú trong đề xuất AI không hợp lệ.', 422);
                    }

                    $itemId = $item['item_id'] ?? null;
                    if (
                        $itemId !== null
                        && ! is_int($itemId)
                        && (! is_string($itemId) || ! ctype_digit($itemId))
                    ) {
                        throw new \RuntimeException('Địa điểm trong đề xuất AI không hợp lệ.', 422);
                    }
                    $locationId = (int) ($item['location_id'] ?? 0);
                    if ($locationId < 1) {
                        throw new \RuntimeException('Địa điểm trong đề xuất AI không hợp lệ.', 422);
                    }

                    if ($itemId === null) {
                        $newLocationIds[] = $locationId;
                    } else {
                        $itemId = (int) $itemId;
                        if (
                            ! isset($currentItems[$itemId])
                            || (int) $currentItems[$itemId]['location_id'] !== $locationId
                            || isset($keptItemIds[$itemId])
                        ) {
                            throw new \RuntimeException('Đề xuất AI chứa địa điểm không thuộc plan.', 422);
                        }
                        $keptItemIds[$itemId] = true;
                    }
                }
            }

            $removedIds = [];
            foreach ($removedItemIds as $removedItemId) {
                $removedItemId = (int) $removedItemId;
                if (! isset($currentItems[$removedItemId]) || isset($removedIds[$removedItemId])) {
                    throw new \RuntimeException('Địa điểm cần xóa trong đề xuất AI không hợp lệ.', 422);
                }
                $removedIds[$removedItemId] = true;
            }
            if (count($keptItemIds) + count($removedIds) !== count($currentItems)) {
                throw new \RuntimeException('Đề xuất AI chưa chỉ rõ địa điểm được giữ hoặc xóa.', 422);
            }

            $locations = [];
            if ($newLocationIds !== []) {
                $locationRows = $this->db->table('locations')
                    ->select('id, provider, lat, lng')
                    ->whereIn('id', array_values(array_unique($newLocationIds)))
                    ->get()->getResultArray();
                foreach ($locationRows as $location) {
                    if (
                        $location['provider'] === 'manual'
                        && $this->db->table('location_submissions')
                            ->where('location_id', $location['id'])
                            ->where('status', 'approved')
                            ->countAllResults() === 0
                    ) {
                        throw new \RuntimeException('Địa điểm mới chưa được duyệt nên không thể thêm vào plan.', 422);
                    }
                    $locations[(int) $location['id']] = $location;
                }
                foreach (array_unique($newLocationIds) as $locationId) {
                    if (! isset($locations[(int) $locationId])) {
                        throw new \RuntimeException('Không tìm thấy địa điểm mới trong danh bạ.', 422);
                    }
                }
            }

            foreach (array_keys($removedIds) as $itemId) {
                $actualCostRow = $this->db->query(
                    'SELECT actual_cost FROM location_items WHERE id = ? FOR UPDATE',
                    [$itemId]
                )->getRowArray();
                $actualCost = $actualCostRow['actual_cost'] ?? null;
                if ($actualCost !== null && (int) $actualCost > 0) {
                    throw new \RuntimeException('Không thể xóa địa điểm đã có chi phí thực tế.', 409);
                }
                $hasFinancialShares = $this->db->table('expense_shares')
                    ->where('location_item_id', $itemId)
                    ->groupStart()
                        ->where('amount_owed >', 0)
                        ->orWhere('amount_paid >', 0)
                        ->orWhere('status !=', 'unpaid')
                        ->orWhere('payment_status !=', 'unpaid')
                        ->orWhere('is_paid !=', 0)
                        ->orWhere('covered_by_share_id IS NOT NULL', null, false)
                        ->orWhere('covered_by_plan_member_id IS NOT NULL', null, false)
                        ->orWhere('paid_at IS NOT NULL', null, false)
                    ->groupEnd()
                    ->countAllResults() > 0;
                if ($hasFinancialShares) {
                    throw new \RuntimeException('Không thể xóa địa điểm có dữ liệu chia chi phí.', 409);
                }
            }

            $plan = $this->db->table('plans')
                ->select('start_date, plan_tier')
                ->where('id', $planId)->get()->getRowArray();
            $isPremium = ($plan['plan_tier'] ?? 'standard') === 'premium';
            $startDate = $plan['start_date'] === null ? null : substr((string) $plan['start_date'], 0, 10);
            $now = date('Y-m-d H:i:s');
            $routesToRecalculate = [];

            foreach ($proposalDays as $dayNumber => $items) {
                $route = $routeByDay[$dayNumber];
                $routeId = (int) $route['id'];
                $routesToRecalculate[$routeId] = $routeId;

                foreach (array_values($items) as $index => $item) {
                    $time = $item['time'] ?? null;
                    $scheduledTime = null;
                    if ($time !== null) {
                        $date = $startDate === null ? null : date('Y-m-d', strtotime($startDate . ' +' . ($dayNumber - 1) . ' days'));
                        $itemId = $item['item_id'] ?? null;
                        if ($date === null && $itemId !== null) {
                            $oldItem = $currentItems[(int) $itemId];
                            if (
                                (int) $oldItem['day_number'] === $dayNumber
                                && ! empty($oldItem['scheduled_time'])
                            ) {
                                $date = substr((string) $oldItem['scheduled_time'], 0, 10);
                            }
                        }
                        if ($date === null) {
                            foreach ($itemsByDay[$dayNumber] ?? [] as $dayItem) {
                                if (! empty($dayItem['scheduled_time'])) {
                                    $date = substr((string) $dayItem['scheduled_time'], 0, 10);
                                    break;
                                }
                            }
                        }
                        if ($date === null) {
                            throw new \RuntimeException('Đặt ngày bắt đầu cho plan trước khi áp dụng khung giờ từ AI.', 422);
                        }
                        $scheduledTime = $date . ' ' . $time . ':00';
                    }

                    $itemId = $item['item_id'] ?? null;
                    $patch = [
                        'route_id' => $routeId,
                        'category' => (string) ($item['category'] ?? ''),
                        'order_index' => $index + 1,
                        'estimated_cost' => (int) ($item['estimated_cost'] ?? 0),
                        'scheduled_time' => $scheduledTime,
                        'note' => $item['note'] ?? null,
                        'updated_at' => $now,
                    ];

                    if ($itemId !== null) {
                        $this->db->table('location_items')->where('id', (int) $itemId)->update($patch);
                        continue;
                    }

                    $locationId = (int) $item['location_id'];
                    $location = $locations[$locationId];
                    $nearestCity = is_numeric($location['lat']) && is_numeric($location['lng'])
                        ? $this->cities->nearest((float) $location['lat'], (float) $location['lng'])
                        : null;
                    $newItemId = $this->items->insert([
                        'route_id' => $routeId,
                        'location_id' => $locationId,
                        'city_geoname_id' => $nearestCity === null ? null : (int) $nearestCity['id'],
                        'category' => $patch['category'],
                        'order_index' => $patch['order_index'],
                        'estimated_cost' => $patch['estimated_cost'],
                        'actual_cost' => null,
                        'scheduled_time' => $scheduledTime,
                        'note' => $patch['note'],
                        'travel_mode' => 'motorbike',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ], true);
                    if (! $newItemId) {
                        throw new \RuntimeException('Không thể thêm địa điểm được đề xuất vào plan.', 500);
                    }
                    if ($isPremium) {
                        (new ExpenseService())->ensureBlankSharesForItem($planId, (int) $newItemId, $now);
                    }
                }
            }

            foreach (array_keys($removedIds) as $itemId) {
                $this->items->delete((int) $itemId);
            }

            $estimatedTotal = $this->db->table('location_items li')
                ->select('COALESCE(SUM(li.estimated_cost), 0) AS total')
                ->join('routes r', 'r.id = li.route_id')
                ->where('r.plan_id', $planId)
                ->get()->getRowArray();
            $this->db->table('plans')->where('id', $planId)->update([
                'estimated_total_cost' => (int) ($estimatedTotal['total'] ?? 0),
                'updated_at' => $now,
            ]);

            if (! $this->db->transStatus()) {
                throw new \RuntimeException('Không thể áp dụng đề xuất AI vào plan.', 500);
            }
            $this->db->transCommit();

            return [
                'routes_to_recalculate' => array_values($routesToRecalculate),
                'is_premium' => $isPremium,
            ];
        } catch (\Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    /**
     * Tính lại quãng đường/thời gian cho một route của plan Premium (dùng cho nút "Tính lại" khi OSRM lỗi).
     *
     * @return array<string,mixed>
     */
    public function recalculateRouteDistance(int $routeId, int $userId): array
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $planId = (int) $route['plan_id'];
        $this->assertOwner($planId, $userId);

        $plan = $this->db->table('plans')->select('plan_tier')->where('id', $planId)->get()->getRowArray();
        if (($plan['plan_tier'] ?? 'standard') !== 'premium') {
            throw new \RuntimeException('Chỉ plan Premium mới hỗ trợ tính quãng đường', 403);
        }

        return $this->recalculateSingleRoute($routeId);
    }

    /** @return array<string,mixed> */
    public function costSummary(int $planId, ?int $userId): array
    {
        $plan = $this->detail($planId, $userId); // kiểm tra quyền xem
        $canViewActual = ! empty($plan['can_view_actual_cost']);

        $rows = $this->db->table('location_items li')
            ->select(
                'li.id, li.route_id, li.location_id, li.category, l.name AS location_name, li.estimated_cost, '
                . ($canViewActual ? 'li.actual_cost' : 'NULL AS actual_cost'),
                false
            )
            ->join('routes r', 'r.id = li.route_id')
            ->join('locations l', 'l.id = li.location_id')
            ->where('r.plan_id', $planId)
            ->orderBy('r.day_number', 'asc')->orderBy('li.order_index', 'asc')
            ->get()->getResultArray();

        $estimated = 0;
        $actual    = 0;
        $hasActual = false;
        $grouped = [];
        $locationOrder = [];
        foreach ($rows as $row) {
            $locationId = (int) ($row['location_id'] ?? 0);
            $estimatedCost = (int) ($row['estimated_cost'] ?? 0);
            $estimated += $estimatedCost;
            $key = $locationId > 0 ? 'location:' . $locationId : 'item:' . (int) $row['id'];
            if (! isset($grouped[$key])) {
                $locationOrder[] = $key;
                $grouped[$key] = $row;
                $grouped[$key]['estimated_cost'] = 0;
                $grouped[$key]['actual_cost'] = null;
                $grouped[$key]['categories'] = [];
                $grouped[$key]['location_item_ids'] = [(int) $row['id']];
            } else {
                $grouped[$key]['location_item_ids'][] = (int) $row['id'];
            }
            $category = (string) ($row['category'] ?? '');
            if ($category !== '' && ! in_array($category, $grouped[$key]['categories'], true)) {
                $grouped[$key]['categories'][] = $category;
            }
            $grouped[$key]['estimated_cost'] = (int) $grouped[$key]['estimated_cost'] + $estimatedCost;
            if ($canViewActual) {
                $itemActual = $row['actual_cost'] !== null ? (int) $row['actual_cost'] : null;
                if ($itemActual !== null) {
                    $hasActual = true;
                    $grouped[$key]['actual_cost'] = (int) ($grouped[$key]['actual_cost'] ?? 0) + $itemActual;
                    $actual += $itemActual;
                }
            }
        }
        $resultRows = array_map(static fn (string $key): array => $grouped[$key], $locationOrder);

        return [
            'currency'                => 'VND',
            'estimated_total_cost'    => $estimated, // theo đầu người (SPEC §8)
            'actual_total_cost_group' => $canViewActual && $hasActual ? $actual : null, // tổng cả nhóm, chỉ Premium và thành viên
            'items'                   => $resultRows,
            'note'                    => 'Chi phí dự tính theo đầu người; chi phí thực tế là tổng cả nhóm.',
        ];
    }

    // ---------------------------------------------------------------- helpers

    /**
     * Tính lại quãng đường & thời gian di chuyển cho 1 route qua OSRM.
     * Mỗi địa điểm lưu chặng từ địa điểm liền trước tới nó (US-18):
     * địa điểm đầu route là điểm bắt đầu nên distance/duration = NULL.
     * Lỗi từng chặng sẽ đặt distance/duration của điểm đích về NULL để UI báo
     * "Chưa tính quãng đường" và cho tính lại; tổng route = tổng các chặng tính được.
     *
     * @return array{
     *   route_id:int,
     *   total_distance:float,
     *   total_duration_minutes:int,
     *   calculated_segments:int,
     *   failed_items:list<array{item_id:int,reason:string}>,
     *   has_error:bool
     * }
     */
    private function recalculateSingleRoute(int $routeId): array
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            return [
                'route_id'               => $routeId,
                'total_distance'         => 0.0,
                'total_duration_minutes' => 0,
                'calculated_segments'    => 0,
                'failed_items'           => [],
                'has_error'              => false,
            ];
        }

        $now   = date('Y-m-d H:i:s');
        $items = $this->db->table('location_items li')
            ->select('li.id, li.travel_mode, li.order_index, l.lat, l.lng')
            ->join('locations l', 'l.id = li.location_id')
            ->where('li.route_id', $routeId)
            ->orderBy('li.order_index', 'asc')
            ->orderBy('li.id', 'asc')
            ->get()->getResultArray();

        if ($items === []) {
            $this->db->table('routes')->where('id', $routeId)->update([
                'total_distance'         => 0,
                'total_duration_minutes' => 0,
                'updated_at'             => $now,
            ]);

            return [
                'route_id'               => $routeId,
                'total_distance'         => 0.0,
                'total_duration_minutes' => 0,
                'calculated_segments'    => 0,
                'failed_items'           => [],
                'has_error'              => false,
            ];
        }

        // Điểm đầu route không có chặng trước: xóa số liệu cũ nếu nó vừa được dời lên đầu.
        $this->db->table('location_items')->where('id', (int) $items[0]['id'])->update([
            'distance_from_prev_m'   => null,
            'duration_from_prev_min' => null,
            'updated_at'             => $now,
        ]);

        $totalMeters        = 0;
        $totalMinutes       = 0;
        $calculatedSegments = 0;
        $failedItems        = [];

        for ($index = 1, $count = count($items); $index < $count; $index++) {
            $from   = $items[$index - 1];
            $to     = $items[$index];
            $itemId = (int) $to['id'];

            try {
                $segment = $this->calculateSegmentDistance($from, $to, $route);
                $distM   = max(0, (int) ($segment['distance_m'] ?? 0));
                $durMin  = max(0, (int) ($segment['duration_min'] ?? 0));

                $this->db->table('location_items')->where('id', $itemId)->update([
                    'distance_from_prev_m'   => $distM,
                    'duration_from_prev_min' => $durMin,
                    'updated_at'             => $now,
                ]);

                $totalMeters  += $distM;
                $totalMinutes += $durMin;
                $calculatedSegments++;
            } catch (\Throwable $e) {
                log_message('warning', sprintf(
                    'Không tính được quãng đường cho route=%d item=%d: %s',
                    $routeId,
                    $itemId,
                    $e->getMessage()
                ));
                $this->db->table('location_items')->where('id', $itemId)->update([
                    'distance_from_prev_m'   => null,
                    'duration_from_prev_min' => null,
                    'updated_at'             => $now,
                ]);
                $failedItems[] = [
                    'item_id' => $itemId,
                    'reason'  => $e->getMessage(),
                ];
            }
        }

        $totalDistanceKm = round($totalMeters / 1000, 2);
        $this->db->table('routes')->where('id', $routeId)->update([
            'total_distance'         => $totalDistanceKm,
            'total_duration_minutes' => $totalMinutes,
            'updated_at'             => $now,
        ]);

        return [
            'route_id'               => $routeId,
            'total_distance'         => $totalDistanceKm,
            'total_duration_minutes' => $totalMinutes,
            'calculated_segments'    => $calculatedSegments,
            'failed_items'           => $failedItems,
            'has_error'              => $failedItems !== [],
        ];
    }

    /**
     * Tính lại quãng đường cho toàn bộ route của plan sau khi nâng cấp Premium (SPEC §7.2, AC-UP-04/09).
     * Chạy ngoài transaction: lỗi tính toán chỉ được ghi nhận trong kết quả trả về, không làm hỏng nâng cấp.
     *
     * @return array{
     *   status:string,
     *   calculated_routes:int,
     *   failed_routes:list<array{id:int,name:string,day_number:int,reason:string}>,
     *   has_error:bool
     * }
     */
    private function recalculatePlanDistancesAfterUpgrade(int $planId): array
    {
        $routes = $this->routes->where('plan_id', $planId)
            ->orderBy('day_number', 'asc')->orderBy('order_index', 'asc')->findAll();

        $calculatedRoutes = 0;
        $routesWithItems  = 0;
        $failedRoutes     = [];

        foreach ($routes as $route) {
            $routeId   = (int) $route['id'];
            $routeMeta = [
                'id'         => $routeId,
                'name'       => (string) ($route['name'] ?? ('Ngày ' . ($route['day_number'] ?? $route['order_index'] ?? 1))),
                'day_number' => (int) ($route['day_number'] ?? $route['order_index'] ?? 1),
            ];

            $itemCount = (int) $this->db->table('location_items')->where('route_id', $routeId)->countAllResults();
            if ($itemCount === 0) {
                continue;
            }
            $routesWithItems++;

            $result = $this->recalculateSingleRoute($routeId);
            if ($result['has_error']) {
                $failedRoutes[] = $routeMeta + [
                    'reason' => (string) ($result['failed_items'][0]['reason'] ?? 'Không thể tính quãng đường'),
                ];
                continue;
            }
            $calculatedRoutes++;
        }

        if ($routesWithItems === 0) {
            $status = 'no_routes';
        } elseif ($failedRoutes !== []) {
            $status = $calculatedRoutes > 0 ? 'partial_failed' : 'failed';
        } else {
            $status = 'calculated';
        }

        return [
            'status'            => $status,
            'calculated_routes' => $calculatedRoutes,
            'failed_routes'     => $failedRoutes,
            'has_error'         => $failedRoutes !== [],
        ];
    }

    /**
     * Tính khoảng cách/thời gian của chặng từ địa điểm liền trước tới địa điểm hiện tại qua OSRM (OpenStreetMap).
     * Phương tiện của chặng là travel_mode của địa điểm đích.
     *
     * @param array<string,mixed> $from
     * @param array<string,mixed> $to
     * @param array<string,mixed> $route
     * @return array{distance_m:int,duration_min:int}
     */
    private function calculateSegmentDistance(array $from, array $to, array $route): array
    {
        if ($this->distanceCalculator !== null) {
            $custom = ($this->distanceCalculator)($from, $to, $route);
            if (! is_array($custom) || ! isset($custom['distance_m'], $custom['duration_min'])) {
                throw new \RuntimeException('Dữ liệu quãng đường trả về không hợp lệ');
            }

            return [
                'distance_m'   => max(0, (int) $custom['distance_m']),
                'duration_min' => max(0, (int) $custom['duration_min']),
            ];
        }

        return $this->osrm->calculate($from, $to);
    }

    /** Chuẩn hóa/validate idempotency_key phía client gửi khi tạo plan (8–64 ký tự). */
    private function normalizeIdempotencyKey(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $key = trim((string) $value);
        if ($key === '') {
            return null;
        }
        if (! preg_match('/^[A-Za-z0-9_-]{8,64}$/', $key)) {
            throw new \RuntimeException('Khóa chống trùng lặp (idempotency_key) không hợp lệ', 422);
        }

        return $key;
    }

    /** @return array<string,mixed>|null */
    private function findPlanByIdempotencyKey(int $userId, string $idempotencyKey): ?array
    {
        return $this->db->table('plans')
            ->select('id')
            ->where('owner_id', $userId)
            ->where('create_idempotency_key', $idempotencyKey)
            ->get()->getRowArray();
    }

    private function isDuplicateIdempotencyError(\Throwable $e): bool
    {
        $message = $e->getMessage();

        return (int) $e->getCode() === 1062
            || str_contains($message, 'uq_plans_owner_idempotency')
            || str_contains($message, 'Duplicate entry');
    }

    private function isValidIsoDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== false && $date->format('Y-m-d') === $value;
    }

    /** Số ngày suy ra từ khoảng ngày; null khi thiếu ngày hoặc ngày không hợp lệ. */
    private function computedDayCount(?string $start, ?string $end): ?int
    {
        if ($start === null || $start === '' || $end === null || $end === '') {
            return null;
        }
        $from = strtotime($start);
        $to   = strtotime($end);
        if ($from === false || $to === false) {
            return null;
        }
        if ($to < $from) {
            throw new \RuntimeException('Khoảng ngày không hợp lệ', 422);
        }

        return min(30, (int) round(($to - $from) / 86400) + 1);
    }

    /** Số ngày nhập tay (chỉ dùng khi chưa có đủ ngày bắt đầu/kết thúc). */
    private function normalizeDurationDays(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $raw = trim((string) $value);
        if (! ctype_digit($raw)) {
            throw new \RuntimeException('Số ngày phải là số nguyên dương', 422);
        }
        $days = (int) $raw;
        if ($days < 1 || $days > 30) {
            throw new \RuntimeException('Số ngày phải từ 1 đến 30', 422);
        }

        return $days;
    }

    /** @return list<int> */
    private function normalizeDestinationCityIds(array $data): array
    {
        $rawIds = $data['destination_city_ids'] ?? null;
        if ($rawIds === null) {
            $singleId = $data['destination_city_id'] ?? null;
            if ($singleId === null || $singleId === '') {
                return [];
            }
            $rawIds = [$singleId];
        }
        if (! is_array($rawIds) || count($rawIds) > 20) {
            throw new \RuntimeException('Danh sách điểm đến không hợp lệ', 422);
        }

        $ids = [];
        foreach ($rawIds as $rawId) {
            if ((! is_int($rawId) && ! is_string($rawId))
                || ! ctype_digit((string) $rawId) || (int) $rawId < 1
                || $this->cities->findById((int) $rawId) === null) {
                throw new \RuntimeException('Một hoặc nhiều điểm đến không có trong danh mục', 422);
            }
            $ids[] = (int) $rawId;
        }

        return array_values(array_unique($ids));
    }

    /** @param list<int> $cityIds */
    private function syncPlanDestinations(int $planId, array $cityIds, string $createdAt): void
    {
        $this->db->table('plan_destinations')->where('plan_id', $planId)->delete();
        foreach ($cityIds as $cityId) {
            if (! $this->db->table('plan_destinations')->insert([
                'plan_id' => $planId,
                'city_geoname_id' => $cityId,
                'created_at' => $createdAt,
            ])) {
                throw new \RuntimeException('Không thể lưu điểm đến cho plan', 500);
            }
        }
    }

    /** @return list<int> */
    private function destinationCityIds(int $planId): array
    {
        $ids = array_map(
            static fn (array $row): int => (int) $row['city_geoname_id'],
            $this->db->table('plan_destinations')
                ->select('city_geoname_id')
                ->where('plan_id', $planId)
                ->orderBy('id', 'asc')
                ->get()->getResultArray()
        );
        if ($ids !== []) {
            return $ids;
        }

        $plan = $this->db->table('plans')->select('destination_city_id')->where('id', $planId)->get()->getRowArray();

        return $plan !== null && $plan['destination_city_id'] !== null
            ? [(int) $plan['destination_city_id']]
            : [];
    }

    /** @return list<array<string,mixed>> */
    private function destinationCities(int $planId): array
    {
        $destinations = $this->db->table('plan_destinations pd')
            ->select('c.geoname_id AS id, c.name, c.name_vi, c.ascii_name, c.country_code, c.feature_type, c.latitude, c.longitude')
            ->join('cities c', 'c.geoname_id = pd.city_geoname_id')
            ->where('pd.plan_id', $planId)
            ->orderBy('pd.id', 'asc')
            ->get()->getResultArray();
        if ($destinations !== []) {
            return $destinations;
        }

        $ids = $this->destinationCityIds($planId);

        return array_values(array_filter(array_map(
            fn (int $id): ?array => $this->cities->findById($id),
            $ids
        )));
    }

    /** @param list<array<string,mixed>> $plans */
    private function attachDestinationCities(array &$plans): void
    {
        $planIds = array_values(array_unique(array_map(
            static fn (array $plan): int => (int) $plan['id'],
            $plans
        )));
        if ($planIds === []) {
            return;
        }
        $destinationsByPlan = [];
        $destinations = $this->db->table('plan_destinations pd')
            ->select('pd.plan_id, c.geoname_id AS id, c.name, c.name_vi, c.ascii_name, c.country_code, c.feature_type, c.latitude, c.longitude')
            ->join('cities c', 'c.geoname_id = pd.city_geoname_id')
            ->whereIn('pd.plan_id', $planIds)
            ->orderBy('pd.id', 'asc')
            ->get()->getResultArray();
        foreach ($destinations as $destination) {
            $destinationsByPlan[(int) $destination['plan_id']][] = $destination;
        }
        foreach ($plans as &$plan) {
            $plan['destination_cities'] = $destinationsByPlan[(int) $plan['id']]
                ?? $this->destinationCities((int) $plan['id']);
        }
        unset($plan);
    }

    private function generateInviteCode(): string
    {
        do {
            $code = 'CD-' . strtoupper(bin2hex(random_bytes(4)));
            $exists = $this->db->table('plans')->where('invite_code', $code)->countAllResults();
        } while ($exists > 0);

        return $code;
    }

    private function recalculateAllRoutes(int $planId): void
    {
        $routes = $this->routes->where('plan_id', $planId)->findAll();
        foreach ($routes as $route) {
            $this->recalculateSingleRoute((int) $route['id']);
        }
    }

    private function resolveAiRouteId(mixed $value, array $routeRefs): int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) {
            $routeId = (int) $value;
            if ($routeId > 0 && isset($routeRefs[(string) $routeId])) {
                return $routeId;
            }
        }
        if (is_string($value) && isset($routeRefs[$value])) {
            return (int) $routeRefs[$value];
        }
        throw new \RuntimeException('Route trong đề xuất AI không tồn tại.', 422);
    }

    private function validateAiItemFields(array $fields): void
    {
        if (isset($fields['category'])
            && (! is_string($fields['category'])
                || ! in_array($fields['category'], ['di_chuyen', 'noi_o', 'an_uong', 'ca_phe', 'vui_choi', 'mua_sam'], true))) {
            throw new \RuntimeException('Loại địa điểm trong đề xuất AI không hợp lệ.', 422);
        }
        if (isset($fields['travel_mode'])
            && (! is_string($fields['travel_mode'])
                || ! in_array($fields['travel_mode'], ['motorbike', 'car', 'walking'], true))) {
            throw new \RuntimeException('Phương tiện di chuyển trong đề xuất AI không hợp lệ.', 422);
        }
        if (isset($fields['estimated_cost'])
            && ((! is_int($fields['estimated_cost']) && ! ctype_digit((string) $fields['estimated_cost']))
                || (int) $fields['estimated_cost'] < 0
                || (int) $fields['estimated_cost'] > 1000000000)) {
            throw new \RuntimeException('Chi phí dự kiến trong đề xuất AI không hợp lệ.', 422);
        }
        if (isset($fields['scheduled_time']) && $fields['scheduled_time'] !== null) {
            if (! is_string($fields['scheduled_time'])
                || preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $fields['scheduled_time']) !== 1) {
                throw new \RuntimeException('Khung giờ trong đề xuất AI không hợp lệ.', 422);
            }
        }
        if (isset($fields['note']) && $fields['note'] !== null
            && (! is_string($fields['note']) || mb_strlen($fields['note']) > 1000)) {
            throw new \RuntimeException('Ghi chú địa điểm trong đề xuất AI quá dài.', 422);
        }
        if (isset($fields['order_index'])) {
            $this->normalizeAiPositiveInteger($fields['order_index'], 'Thứ tự địa điểm');
        }
    }

    private function normalizeAiPositiveInteger(mixed $value, string $label, int $max = 1000): int
    {
        if ((! is_int($value) && (! is_string($value) || ! ctype_digit($value)))
            || (int) $value < 1 || (int) $value > $max) {
            throw new \RuntimeException($label . ' trong đề xuất AI không hợp lệ.', 422);
        }
        return (int) $value;
    }

    private function resolveAiLocation(int $planId, mixed $location): int
    {
        if (! is_array($location)) {
            throw new \RuntimeException('Địa điểm trong đề xuất AI không hợp lệ.', 422);
        }
        $source = (string) ($location['source'] ?? '');
        $name = trim((string) ($location['name'] ?? ''));
        $address = trim((string) ($location['address'] ?? ''));

        if ($source === 'public') {
            $locationId = (int) ($location['location_id'] ?? 0);
            $row = $this->db->table('locations l')
                ->select('l.id')
                ->join('location_submissions ls', 'ls.location_id = l.id')
                ->where('l.id', $locationId)
                ->where('ls.status', 'approved')
                ->get()->getRowArray();
            if ($row === null) {
                throw new \RuntimeException('Địa điểm công khai trong đề xuất AI không tồn tại hoặc chưa được duyệt.', 404);
            }
            return (int) $row['id'];
        }

        if (! in_array($source, ['osm', 'manual'], true)) {
            throw new \RuntimeException('Nguồn địa điểm trong đề xuất AI không hợp lệ.', 422);
        }
        if ($name === '' || mb_strlen($name) > 255
            || mb_strlen($address) > 500
            || ! is_numeric($location['lat'] ?? null)
            || ! is_numeric($location['lng'] ?? null)
            || (float) $location['lat'] < -90 || (float) $location['lat'] > 90
            || (float) $location['lng'] < -180 || (float) $location['lng'] > 180) {
            throw new \RuntimeException('Thông tin địa điểm OSM/tọa độ trong đề xuất AI không hợp lệ.', 422);
        }
        $lat = round((float) $location['lat'], 7);
        $lng = round((float) $location['lng'], 7);

        if ($source === 'osm') {
            $providerPlaceId = trim((string) ($location['provider_place_id'] ?? ''));
            $locationId = (int) ($location['location_id'] ?? 0);
            if ($providerPlaceId === '' || mb_strlen($providerPlaceId) > 255 || $locationId < 1) {
                throw new \RuntimeException('Mã vị trí OSM trong đề xuất AI không hợp lệ.', 422);
            }
            $existing = $this->db->table('locations')
                ->where('id', $locationId)
                ->where('provider', 'osm')
                ->where('provider_place_id', $providerPlaceId)
                ->get()->getRowArray();
            if ($existing === null) {
                throw new \RuntimeException('Địa điểm OSM chưa được xác minh bởi hệ thống.', 422);
            }
            return (int) $existing['id'];
        }

        $providerPlaceId = 'plan_manual:' . hash('sha256', $lat . ':' . $lng . ':' . $name);
        $existing = $this->db->table('locations')
            ->where('provider', 'manual')
            ->where('provider_place_id', $providerPlaceId)
            ->get()->getRowArray();
        if ($existing !== null) {
            return (int) $existing['id'];
        }
        $now = date('Y-m-d H:i:s');
        $inserted = $this->db->table('locations')->insert([
            'provider' => 'manual',
            'provider_place_id' => $providerPlaceId,
            'name' => $name,
            'address' => $address !== '' ? $address : null,
            'lat' => $lat,
            'lng' => $lng,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        if (! $inserted) {
            throw new \RuntimeException('Không thể lưu địa điểm thủ công theo đề xuất AI.', 500);
        }
        return (int) $this->db->insertID();
    }

    private function nextOrder(int $routeId): int
    {
        return (int) ($this->db->table('location_items')->selectMax('order_index')
            ->where('route_id', $routeId)->get()->getRow()->order_index ?? 0) + 1;
    }

    private function isActiveMember(int $planId, int $userId): bool
    {
        return $this->db->table('plan_members')->where('plan_id', $planId)
            ->where('user_id', $userId)->where('status', 'active')->countAllResults() > 0;
    }

    private function assertPublicPlan(int $planId): void
    {
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') !== 'active'
            || ($plan['visibility'] ?? '') !== 'public') {
            throw new \RuntimeException('Plan công khai không tồn tại', 404);
        }
    }

    private function assertOwner(int $planId, int $userId): void
    {
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }
        if ((int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0) !== $userId) {
            throw new \RuntimeException('Chỉ trưởng nhóm được thực hiện thao tác này', 403);
        }
    }

    /**
     * @return array{plan:array<string,mixed>,routes:list<array<string,mixed>>,fingerprint:string}
     */
    private function readAiItineraryState(int $planId, bool $lock): array
    {
        $lockSql = $lock ? ' FOR UPDATE' : '';
        $plan = $this->db->query(
            'SELECT id, title, destination, destination_city_id, start_date, duration_days, status
             FROM plans WHERE id = ?' . $lockSql,
            [$planId]
        )->getRowArray();
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }

        $routes = $this->db->query(
            'SELECT id, day_number, name, order_index, total_distance, total_duration_minutes
             FROM routes WHERE plan_id = ? ORDER BY day_number, order_index' . $lockSql,
            [$planId]
        )->getResultArray();
        $routeIds = array_map(static fn ($route): int => (int) $route['id'], $routes);
        $items = [];
        if ($routeIds !== []) {
            $placeholders = implode(',', array_fill(0, count($routeIds), '?'));
            $items = $this->db->query(
                'SELECT li.id, li.route_id, li.location_id, li.category, li.order_index,
                        li.estimated_cost, li.actual_cost, li.scheduled_time, li.note, li.travel_mode,
                        li.distance_from_prev_m, li.duration_from_prev_min, li.city_geoname_id,
                        r.day_number, l.name AS location_name, l.address
                 FROM location_items li
                 JOIN routes r ON r.id = li.route_id
                 JOIN locations l ON l.id = li.location_id
                 WHERE li.route_id IN (' . $placeholders . ')
                 ORDER BY r.day_number, li.order_index, li.id' . $lockSql,
                $routeIds
            )->getResultArray();
        }

        $itemsByRoute = [];
        $fingerprintItems = [];
        foreach ($items as $item) {
            $item['id'] = (int) $item['id'];
            $item['route_id'] = (int) $item['route_id'];
            $item['location_id'] = (int) $item['location_id'];
            $item['day_number'] = (int) $item['day_number'];
            $item['order_index'] = (int) $item['order_index'];
            $item['estimated_cost'] = (int) $item['estimated_cost'];
            $itemsByRoute[$item['route_id']][] = $item;
            $fingerprintItems[] = [
                'id' => $item['id'],
                'route_id' => $item['route_id'],
                'location_id' => $item['location_id'],
                'category' => $item['category'],
                'order_index' => $item['order_index'],
                'estimated_cost' => $item['estimated_cost'],
                'actual_cost' => $item['actual_cost'],
                'scheduled_time' => $item['scheduled_time'],
                'note' => $item['note'],
                'travel_mode' => $item['travel_mode'],
                'distance_from_prev_m' => $item['distance_from_prev_m'],
                'duration_from_prev_min' => $item['duration_from_prev_min'],
                'city_geoname_id' => $item['city_geoname_id'],
            ];
        }

        $contextRoutes = [];
        $fingerprintRoutes = [];
        foreach ($routes as $route) {
            $route['id'] = (int) $route['id'];
            $route['day_number'] = $route['day_number'] === null ? null : (int) $route['day_number'];
            $route['order_index'] = (int) $route['order_index'];
            $routeItems = $itemsByRoute[$route['id']] ?? [];
            $fingerprintRoutes[] = [
                'id' => $route['id'],
                'day_number' => $route['day_number'],
                'order_index' => $route['order_index'],
                'name' => $route['name'],
                'total_distance' => $route['total_distance'],
                'total_duration_minutes' => $route['total_duration_minutes'],
                'items' => array_map(static fn ($item): int => (int) $item['id'], $routeItems),
            ];
            $route['items'] = array_map(static function (array $item): array {
                unset($item['actual_cost']);

                return $item;
            }, $routeItems);
            $contextRoutes[] = $route;
        }

        $financialState = [];
        if ($routeIds !== []) {
            $shareRows = $this->db->query(
                'SELECT es.*
                 FROM expense_shares es
                 JOIN location_items li ON li.id = es.location_item_id
                 WHERE li.route_id IN (' . implode(',', array_fill(0, count($routeIds), '?')) . ')
                 ORDER BY es.id' . $lockSql,
                $routeIds
            )->getResultArray();
            $financialState = $shareRows;
        }
        $fingerprint = hash('sha256', json_encode([
            'plan' => [
                'id' => (int) $plan['id'],
                'destination' => (string) ($plan['destination'] ?? ''),
                'destination_city_id' => $plan['destination_city_id'] === null
                    ? null
                    : (int) $plan['destination_city_id'],
                'start_date' => $plan['start_date'],
                'duration_days' => $plan['duration_days'] === null ? null : (int) $plan['duration_days'],
            ],
            'routes' => $fingerprintRoutes,
            'items' => $fingerprintItems,
            'expense_shares' => $financialState,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return [
            'plan' => $plan,
            'routes' => $contextRoutes,
            'fingerprint' => $fingerprint,
        ];
    }

    private function assertAiItemCanBeDeleted(int $itemId): void
    {
        $item = $this->db->query(
            'SELECT actual_cost FROM location_items WHERE id = ? FOR UPDATE',
            [$itemId]
        )->getRowArray();
        if ($item === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm cần xóa.', 404);
        }
        if ($item['actual_cost'] !== null) {
            throw new \RuntimeException('Không thể xóa địa điểm đã có chi phí thực tế.', 409);
        }
        if ($this->db->table('expense_shares')->where('location_item_id', $itemId)->countAllResults() > 0) {
            throw new \RuntimeException('Không thể xóa địa điểm đang có ô chia chi phí; hãy xử lý dữ liệu chi phí trước.', 409);
        }
    }

    private function assertAiItemCanChangeLocation(int $itemId): void
    {
        $item = $this->db->query(
            'SELECT actual_cost FROM location_items WHERE id = ? FOR UPDATE',
            [$itemId]
        )->getRowArray();
        if ($item === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm cần sửa.', 404);
        }
        if ($item['actual_cost'] !== null) {
            throw new \RuntimeException('Không thể đổi địa điểm đã có chi phí thực tế.', 409);
        }
        $shares = $this->db->query(
            'SELECT * FROM expense_shares WHERE location_item_id = ? FOR UPDATE',
            [$itemId]
        )->getResultArray();
        foreach ($shares as $share) {
            if (($share['status'] ?? 'unpaid') !== 'unpaid'
                || (int) ($share['amount_owed'] ?? 0) > 0
                || (int) ($share['amount_paid'] ?? 0) > 0
                || ! empty($share['paid_at'])
                || ! empty($share['covered_by_share_id'])
                || ! empty($share['covered_by_plan_member_id'])
                || (array_key_exists('payment_status', $share) && $share['payment_status'] !== 'unpaid')
                || (array_key_exists('is_paid', $share) && ! in_array($share['is_paid'], [0, '0', false, null], true))) {
                throw new \RuntimeException('Không thể đổi địa điểm đang có dữ liệu chia chi phí.', 409);
            }
        }
    }

    /** @return list<array<string,mixed>> */
    private function approvedAiLocationCandidates(string $destination): array
    {
        $destination = trim($destination);
        if ($destination === '') {
            return [];
        }
        return $this->db->table('locations l')
            ->select('l.id, l.name, l.address, l.provider_class, l.provider_type')
            ->join('location_submissions ls', 'ls.location_id = l.id')
            ->where('ls.status', 'approved')
            ->groupStart()
                ->like('l.name', $destination)
                ->orLike('l.address', $destination)
            ->groupEnd()
            ->orderBy('l.name', 'ASC')
            ->limit(12)
            ->get()->getResultArray();
    }

    /** @return array<string,int> */
    private function interactions(int $planId): array
    {
        $count = fn (string $table, array $extra = []): int => (int) $this->db->table($table)
            ->where('plan_id', $planId)->where($extra)->countAllResults();

        return [
            'likes'    => $count('plan_likes'),
            'saves'    => $count('plan_saves'),
            'comments' => $count('plan_comments', ['status' => 'visible']),
            'shares'   => $count('plan_shares'),
        ];
    }

    private function hasInteraction(string $table, int $planId, int $userId): bool
    {
        return $this->db->table($table)->where('plan_id', $planId)
            ->where('user_id', $userId)->countAllResults() > 0;
    }

    /** @return array<string,mixed> */
    private function formatComment(array $row, ?int $userId): array
    {
        $deleted = ($row['status'] ?? '') === 'deleted';
        return [
            'id' => (int) $row['id'],
            'user_id' => (int) $row['user_id'],
            'parent_comment_id' => $row['parent_comment_id'] === null ? null : (int) $row['parent_comment_id'],
            'content' => $deleted ? 'Bình luận đã bị xóa.' : $row['content'],
            'created_at' => $row['created_at'],
            'author_name' => trim((string) ($row['name'] ?? '')) ?: (string) ($row['username'] ?? 'Người dùng'),
            'avatar_url' => $row['avatar_url'] ?? null,
            'is_own' => $userId !== null && (int) $row['user_id'] === $userId,
            'is_deleted' => $deleted,
        ];
    }
}
