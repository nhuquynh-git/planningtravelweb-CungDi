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
    private $db;
    private PlanModel $plans;
    private RouteModel $routes;
    private LocationItemModel $items;

    public function __construct()
    {
        $this->db    = \Config\Database::connect();
        $this->plans = new PlanModel();
        $this->routes = new RouteModel();
        $this->items  = new LocationItemModel();
    }

    /** @return array<string,mixed> */
    public function create(int $userId, array $data): array
    {
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new \RuntimeException('Tên plan là bắt buộc', 422);
        }

        $start = $data['start_date'] ?? null;
        $end   = $data['end_date'] ?? null;
        $days  = $this->dayCount($start, $end);

        $this->db->transStart();
        try {
            $planId = $this->plans->insert([
                'owner_user_id'          => $userId,
                'owner_id'               => $userId,
                'invite_code'            => $this->generateInviteCode(),
                'title'                  => $title,
                'destination_source_kind'=> 'manual',
                'destination_name'       => trim((string) ($data['destination'] ?? '')),
                'destination'            => trim((string) ($data['destination'] ?? '')),
                'description'            => $data['description'] ?? null,
                'plan_tier'              => 'standard',
                'type'                   => $data['type'] ?? 'resort',
                'plan_photo_url'         => $data['plan_photo_url'] ?? null,
                'status'                 => 'active',
                'visibility'             => $data['visibility'] === 'public' ? 'public' : 'private',
                'estimated_total_cost'   => 0,
                'start_date'             => $start,
                'end_date'               => $end,
                'created_at'             => date('Y-m-d H:i:s'),
            ], true);

            $this->db->table('plan_members')->insert([
                'plan_id'          => $planId,
                'user_id'          => $userId,
                'added_by_user_id' => $userId,
                'role'             => 'truong_nhom',
                'status'           => 'active',
                'joined_at'        => date('Y-m-d H:i:s'),
                'created_at'       => date('Y-m-d H:i:s'),
            ]);

            for ($day = 1; $day <= $days; $day++) {
                $this->routes->insert([
                    'plan_id'               => $planId,
                    'name'                  => 'Ngày ' . $day,
                    'order_index'           => $day,
                    'day_number'            => $day,
                    'total_distance'        => 0,
                    'total_duration_minutes'=> 0,
                    'created_at'            => date('Y-m-d H:i:s'),
                ]);
            }

            $this->db->transComplete();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return $this->detail((int) $planId, $userId);
    }

    /** @return list<array<string,mixed>> */
    public function mine(int $userId): array
    {
        $memberPlans = $this->db->table('plan_members')
            ->select('plan_id')->where('user_id', $userId)->where('status', 'active')
            ->get()->getResultArray();
        $ids = array_map(static fn ($r) => (int) $r['plan_id'], $memberPlans);
        $ids[] = 0; // tránh whereIn rỗng

        return $this->db->table('plans')
            ->whereIn('id', $ids)
            ->where('status !=', 'deleted')
            ->orderBy('id', 'desc')
            ->get()->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    public function explore(): array
    {
        $rows = $this->db->table('plans')
            ->where('visibility', 'public')->where('status', 'active')
            ->orderBy('id', 'desc')->limit(24)
            ->get()->getResultArray();
        foreach ($rows as &$row) {
            $row['interactions'] = $this->interactions((int) $row['id']);
        }
        unset($row);

        return $rows;
    }

    /** @return array<string,mixed> */
    public function detail(int $planId, ?int $userId): array
    {
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }

        $isOwner  = $userId !== null && (int) ($plan['owner_user_id'] ?? 0) === $userId;
        $isMember = $userId !== null && $this->isActiveMember($planId, $userId);
        $canView  = ($plan['visibility'] ?? 'private') === 'public' || $isOwner || $isMember;
        if (! $canView) {
            throw new \RuntimeException('Plan này là riêng tư', 403);
        }

        $routes = $this->routes->where('plan_id', $planId)
            ->orderBy('day_number', 'asc')->orderBy('order_index', 'asc')->findAll();
        foreach ($routes as &$route) {
            $route['items'] = $this->db->table('location_items li')
                ->select('li.*, l.name AS location_name, l.address, l.lat, l.lng, l.provider_place_id')
                ->join('locations l', 'l.id = li.location_id')
                ->where('li.route_id', $route['id'])
                ->orderBy('li.order_index', 'asc')
                ->get()->getResultArray();
        }
        unset($route);

        $plan['routes']       = $routes;
        $plan['can_edit']     = $isOwner;
        // Chỉ người được phép xem plan mới nhận được tương tác; người ngoài bị chặn ở trên.
        $plan['interactions'] = $this->interactions($planId);

        return $plan;
    }

    /** @return array<string,mixed> */
    public function update(int $planId, int $userId, array $data): array
    {
        $this->assertOwner($planId, $userId);
        $allowed = [
            'title', 'destination_name', 'destination', 'description', 'type',
            'plan_photo_url', 'visibility', 'start_date', 'end_date',
        ];
        $patch = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $data)) {
                $patch[$field] = $data[$field];
            }
        }
        if ($patch === []) {
            return $this->detail($planId, $userId);
        }
        $this->db->table('plans')->where('id', $planId)->update($patch);

        // Ngày mới dài hơn thì thêm route; ngắn hơn KHÔNG xóa route (tránh mất địa điểm).
        $plan = $this->plans->find($planId);
        $wanted = $this->dayCount($plan['start_date'] ?? null, $plan['end_date'] ?? null);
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
        $this->db->table('plans')->where('id', $planId)->update(['status' => 'deleted']);
    }

    /** @return array<string,mixed> */
    public function setVisibility(int $planId, int $userId, string $visibility): array
    {
        $this->assertOwner($planId, $userId);
        if (! in_array($visibility, ['private', 'public'], true)) {
            throw new \RuntimeException('Chế độ hiển thị không hợp lệ', 422);
        }
        $this->db->table('plans')->where('id', $planId)->update(['visibility' => $visibility]);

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

    public function deleteRoute(int $routeId, int $userId): void
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $this->assertOwner((int) $route['plan_id'], $userId);
        $this->routes->delete($routeId);
    }

    /** @return array<string,mixed> */
    public function addItem(int $routeId, int $userId, array $data): array
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $this->assertOwner((int) $route['plan_id'], $userId);

        $locationId = (int) ($data['location_id'] ?? 0);
        if ($locationId < 1) {
            throw new \RuntimeException('Thiếu địa điểm', 422);
        }
        if (! empty($data['is_anchor'])) {
            $this->db->table('location_items')->where('route_id', $routeId)->update(['is_anchor' => 0]);
        }
        $id = $this->items->insert([
            'route_id'       => $routeId,
            'location_id'    => $locationId,
            'category'       => $data['category'] ?? 'an_uong',
            'order_index'    => (int) ($data['order_index'] ?? $this->nextOrder($routeId)),
            'is_anchor'      => ! empty($data['is_anchor']) ? 1 : 0,
            'estimated_cost' => (int) ($data['estimated_cost'] ?? 0),
            'actual_cost'    => $data['actual_cost'] ?? null,
            'scheduled_time' => $data['scheduled_time'] ?? null,
            'note'           => $data['note'] ?? null,
            'travel_mode'    => $data['travel_mode'] ?? 'motorbike',
            'created_at'     => date('Y-m-d H:i:s'),
        ], true);

        return $this->items->find($id) ?? [];
    }

    /** @return array<string,mixed> */
    public function updateItem(int $itemId, int $userId, array $data): array
    {
        $item = $this->items->find($itemId);
        if ($item === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm trong route', 404);
        }
        $route = $this->routes->find($item['route_id']);
        $this->assertOwner((int) $route['plan_id'], $userId);

        if (! empty($data['is_anchor'])) {
            $this->db->table('location_items')->where('route_id', $item['route_id'])->update(['is_anchor' => 0]);
        }
        $patch = [];
        foreach ([
            'category', 'order_index', 'is_anchor', 'estimated_cost', 'actual_cost',
            'scheduled_time', 'note', 'travel_mode', 'distance_from_anchor_m', 'duration_from_anchor_min',
        ] as $field) {
            if (array_key_exists($field, $data)) {
                $patch[$field] = $data[$field];
            }
        }
        if ($patch !== []) {
            $this->db->table('location_items')->where('id', $itemId)->update($patch);
        }

        return $this->items->find($itemId) ?? [];
    }

    /** @return array{hidden_anchor:bool} */
    public function deleteItem(int $itemId, int $userId): array
    {
        $item = $this->items->find($itemId);
        if ($item === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm trong route', 404);
        }
        $route = $this->routes->find($item['route_id']);
        $this->assertOwner((int) $route['plan_id'], $userId);
        $wasAnchor = ! empty($item['is_anchor']);
        $routeId   = (int) $item['route_id'];
        $this->items->delete($itemId);

        // shortcut: tự chọn điểm đầu còn lại làm mốc; thay bằng UI chọn mốc khi làm GĐ2.
        if ($wasAnchor) {
            $next = $this->db->table('location_items')->select('id')
                ->where('route_id', $routeId)->orderBy('order_index', 'asc')->get()->getRowArray();
            if ($next !== null) {
                $this->db->table('location_items')->where('id', $next['id'])->update(['is_anchor' => 1]);
            }
        }

        return ['reassigned_anchor' => $wasAnchor];
    }

    /** @return list<array<string,mixed>> */
    public function reorderItems(int $routeId, int $userId, array $ids): array
    {
        $route = $this->routes->find($routeId);
        if ($route === null) {
            throw new \RuntimeException('Không tìm thấy route', 404);
        }
        $this->assertOwner((int) $route['plan_id'], $userId);

        $this->db->transStart();
        foreach (array_values($ids) as $index => $id) {
            $this->db->table('location_items')->where('id', (int) $id)
                ->where('route_id', $routeId)->update(['order_index' => $index + 1]);
        }
        $this->db->transComplete();

        return $this->db->table('location_items')->where('route_id', $routeId)
            ->orderBy('order_index', 'asc')->get()->getResultArray();
    }

    /** @return array<string,mixed> */
    public function costSummary(int $planId, ?int $userId): array
    {
        $this->detail($planId, $userId); // kiểm tra quyền xem

        $rows = $this->db->table('location_items li')
            ->select('li.id, li.route_id, li.location_id, l.name AS location_name, li.estimated_cost, li.actual_cost')
            ->join('routes r', 'r.id = li.route_id')
            ->join('locations l', 'l.id = li.location_id')
            ->where('r.plan_id', $planId)
            ->orderBy('r.day_number', 'asc')->orderBy('li.order_index', 'asc')
            ->get()->getResultArray();

        $estimated = 0;
        $actual    = 0;
        foreach ($rows as $row) {
            $estimated += (int) ($row['estimated_cost'] ?? 0);
            $actual    += (int) ($row['actual_cost'] ?? 0);
        }

        return [
            'currency'                => 'VND',
            'estimated_total_cost'    => $estimated, // theo đầu người (SPEC §8)
            'actual_total_cost_group' => $actual,    // tổng cả nhóm
            'items'                   => $rows,
            'note'                    => 'Chi phí dự tính theo đầu người; chi phí thực tế là tổng cả nhóm.',
        ];
    }

    // ---------------------------------------------------------------- helpers

    private function dayCount(?string $start, ?string $end): int
    {
        if ($start === null || $end === null) {
            return 1;
        }
        $from = strtotime($start);
        $to   = strtotime($end);
        if ($from === false || $to === false || $to < $from) {
            throw new \RuntimeException('Khoảng ngày không hợp lệ', 422);
        }

        return min(30, (int) round(($to - $from) / 86400) + 1);
    }

    private function generateInviteCode(): string
    {
        do {
            $code = 'CD-' . strtoupper(bin2hex(random_bytes(4)));
            $exists = $this->db->table('plans')->where('invite_code', $code)->countAllResults();
        } while ($exists > 0);

        return $code;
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

    private function assertOwner(int $planId, int $userId): void
    {
        $plan = $this->plans->find($planId);
        if ($plan === null || ($plan['status'] ?? '') === 'deleted') {
            throw new \RuntimeException('Không tìm thấy plan', 404);
        }
        if ((int) ($plan['owner_user_id'] ?? 0) !== $userId) {
            throw new \RuntimeException('Chỉ trưởng nhóm được thực hiện thao tác này', 403);
        }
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
}
