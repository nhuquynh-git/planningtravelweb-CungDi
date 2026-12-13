<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CreditService;
use App\Services\PlanService;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\DatabaseTestCase;

/**
 * Kiểm thử US-18 (Tính quãng đường và thời gian di chuyển từ điểm mốc qua OSRM):
 * - Chọn/đổi điểm mốc, tự tính lại khi thêm/sửa/đổi phương tiện/sắp xếp, xóa mốc bắt chọn lại.
 * - Lỗi OSRM không rollback thao tác lưu item và cho phép tính lại qua endpoint.
 * - Hiển thị quãng đường trên plan Premium (kể cả Khách xem plan public); ẩn trên plan Standard.
 * - Phân quyền: chỉ Trưởng nhóm mới được đổi điểm mốc và tính lại quãng đường.
 */
final class RouteDistanceTest extends DatabaseTestCase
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
        if (isset($this->db) && $this->db->tableExists('plans')) {
            $this->db->table('plans')->where('status !=', 'active')->update(['status' => 'active']);
        }
        if (isset($this->db) && $this->db->tableExists('notifications')) {
            $this->db->table('notifications')->emptyTable();
        }
        if (isset($this->db) && $this->db->tableExists('locations')) {
            $this->db->table('locations')->where('provider', 'osm')->update(['provider' => 'google']);
        }
        parent::tearDown();
    }

    public function testPremiumRouteAnchorTravelModeDeleteAndPublicVisibility(): void
    {
        $credits = new CreditService();
        $plans   = new PlanService($credits);
        $owner   = $this->createAuthenticatedUser('dist_own_' . bin2hex(random_bytes(3)));
        $member  = $this->createAuthenticatedUser('dist_mem_' . bin2hex(random_bytes(3)));
        $credits->purchase($owner['id'], 'credits_10', 'momo');

        $plan = $plans->create($owner['id'], [
            'title'       => 'Đà Lạt Premium Public',
            'destination' => 'Đà Lạt',
            'type'        => 'resort',
            'visibility'  => 'public',
            'plan_tier'   => 'premium',
        ]);
        $planId  = (int) $plan['id'];
        $routeId = (int) $plan['routes'][0]['id'];

        $loc1 = $this->createLocation('Hồ Xuân Hương', 11.940419, 108.458313);
        $loc2 = $this->createLocation('Thung Lũng Tình Yêu', 11.976542, 108.448905);
        $loc3 = $this->createLocation('Đồi Chè Cầu Đất', 11.835100, 108.555300);

        $item1 = $plans->addItem($routeId, $owner['id'], [
            'location_id' => $loc1,
            'is_anchor'   => true,
            'travel_mode' => 'motorbike',
        ]);
        $item2 = $plans->addItem($routeId, $owner['id'], [
            'location_id' => $loc2,
            'travel_mode' => 'car',
        ]);
        $item3 = $plans->addItem($routeId, $owner['id'], [
            'location_id' => $loc3,
            'travel_mode' => 'motorbike',
        ]);

        // Kiểm tra đồng bộ routes.anchor_item_id và tính quãng đường tự động.
        $routeRow = $this->db->table('routes')->where('id', $routeId)->get()->getRowArray();
        $this->assertSame((int) $item1['id'], (int) $routeRow['anchor_item_id']);
        $this->assertGreaterThan(0.0, (float) $routeRow['total_distance']);
        $this->assertGreaterThan(0, (int) $routeRow['total_duration_minutes']);

        $item2Car = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $this->assertGreaterThan(0, (int) $item2Car['distance_from_anchor_m']);
        $carMinutes = (int) $item2Car['duration_from_anchor_min'];

        // Đổi phương tiện sang đi bộ -> thời gian tăng rõ rệt.
        $plans->updateItem((int) $item2['id'], $owner['id'], ['travel_mode' => 'walking']);
        $item2Walk = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $this->assertGreaterThan($carMinutes, (int) $item2Walk['duration_from_anchor_min']);

        // Khách chưa đăng nhập xem plan Premium public phải thấy được quãng đường & thời gian.
        auth('tokens')->logout();
        $guestRes = $this->get('/api/plans/' . $planId);
        $guestRes->assertStatus(200);
        $guestBody = json_decode($guestRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $guestRoute = $guestBody['data']['routes'][0];
        $this->assertGreaterThan(0.0, (float) $guestRoute['total_distance']);
        $this->assertNotNull($guestRoute['items'][1]['distance_from_anchor_m']);
        $this->assertNotNull($guestRoute['items'][1]['duration_from_anchor_min']);

        // Thành viên/người khác không được đổi điểm mốc hay tính lại (403).
        $forbidAnchor = $this->putJson('/api/routes/' . $routeId . '/anchor', [
            'anchor_item_id' => (int) $item2['id'],
        ], $member['token']);
        $forbidAnchor->assertStatus(403);

        $forbidRecalc = $this->postJson('/api/routes/' . $routeId . '/recalculate-distance', [], $member['token']);
        $forbidRecalc->assertStatus(403);

        // Trưởng nhóm đổi điểm mốc qua API PUT /api/routes/{id}/anchor.
        $changeAnchor = $this->putJson('/api/routes/' . $routeId . '/anchor', [
            'anchor_item_id' => (int) $item2['id'],
        ], $owner['token']);
        $changeAnchor->assertStatus(200);
        $routeAfterAnchor = $this->db->table('routes')->where('id', $routeId)->get()->getRowArray();
        $this->assertSame((int) $item2['id'], (int) $routeAfterAnchor['anchor_item_id']);

        // Xóa điểm mốc -> anchor_item_id = NULL, xóa số liệu quãng đường cũ, trả needs_anchor = true.
        $delResult = $plans->deleteItem((int) $item2['id'], $owner['id']);
        $this->assertTrue($delResult['deleted_anchor']);
        $this->assertTrue($delResult['needs_anchor']);
        $routeAfterDelete = $this->db->table('routes')->where('id', $routeId)->get()->getRowArray();
        $this->assertNull($routeAfterDelete['anchor_item_id']);
        $this->assertSame(0.0, (float) $routeAfterDelete['total_distance']);
        $item3AfterDelete = $this->db->table('location_items')->where('id', $item3['id'])->get()->getRowArray();
        $this->assertNull($item3AfterDelete['distance_from_anchor_m']);
    }

    public function testOsrmFailureDoesNotRollbackSaveAndCanBeRecalculatedLater(): void
    {
        $credits = new CreditService();
        $failing = static function (): array {
            throw new \RuntimeException('OSRM tạm thời quá tải', 502);
        };
        $plansWithFailure = new PlanService($credits, $failing);
        $owner = $this->createAuthenticatedUser('dist_err_' . bin2hex(random_bytes(3)));
        $credits->purchase($owner['id'], 'credits_1', 'bank');

        $plan = $plansWithFailure->create($owner['id'], [
            'title'       => 'Plan lỗi OSRM vẫn lưu',
            'destination' => 'Vũng Tàu',
            'type'        => 'resort',
            'visibility'  => 'private',
            'plan_tier'   => 'premium',
        ]);
        $routeId = (int) $plan['routes'][0]['id'];
        $loc1    = $this->createLocation('Bãi Sau', 10.3360, 107.0920);
        $loc2    = $this->createLocation('Ngọn Hải Đăng', 10.3365, 107.0765);

        $plansWithFailure->addItem($routeId, $owner['id'], ['location_id' => $loc1, 'is_anchor' => true]);
        $item2 = $plansWithFailure->addItem($routeId, $owner['id'], ['location_id' => $loc2]);

        // Item vẫn được lưu nhưng distance/duration là NULL ("Chưa tính quãng đường").
        $stored = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $this->assertNotNull($stored);
        $this->assertNull($stored['distance_from_anchor_m']);
        $this->assertNull($stored['duration_from_anchor_min']);

        // Bấm tính lại qua API POST /api/routes/{id}/recalculate-distance -> cập nhật thành công.
        $retry = $this->postJson('/api/routes/' . $routeId . '/recalculate-distance', [], $owner['token']);
        $retry->assertStatus(200);
        $recalculated = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $this->assertGreaterThan(0, (int) $recalculated['distance_from_anchor_m']);
        $this->assertGreaterThan(0, (int) $recalculated['duration_from_anchor_min']);
    }

    public function testStandardPlanHidesDistanceAndRejectsRecalculateEndpoint(): void
    {
        $plans = new PlanService();
        $owner = $this->createAuthenticatedUser('dist_std_' . bin2hex(random_bytes(3)));

        $plan = $plans->create($owner['id'], [
            'title'       => 'Plan Standard Public',
            'destination' => 'Huế',
            'type'        => 'culture',
            'visibility'  => 'public',
            'plan_tier'   => 'standard',
        ]);
        $planId  = (int) $plan['id'];
        $routeId = (int) $plan['routes'][0]['id'];

        $loc1 = $this->createLocation('Đại Nội Huế', 16.4698, 107.5784);
        $loc2 = $this->createLocation('Chùa Thiên Mụ', 16.4533, 107.5449);
        $plans->addItem($routeId, $owner['id'], ['location_id' => $loc1, 'is_anchor' => true]);
        $plans->addItem($routeId, $owner['id'], ['location_id' => $loc2]);

        $detail = $plans->detail($planId, null);
        $this->assertNull($detail['routes'][0]['total_distance']);
        $this->assertNull($detail['routes'][0]['total_duration_minutes']);
        $this->assertNull($detail['routes'][0]['items'][1]['distance_from_anchor_m']);

        $recalc = $this->postJson('/api/routes/' . $routeId . '/recalculate-distance', [], $owner['token']);
        $recalc->assertStatus(403);
    }

    private function postJson(string $path, array $body, ?string $token)
    {
        auth('tokens')->logout();
        $headers = $token !== null ? ['Authorization' => 'Bearer ' . $token] : [];

        return $this->withHeaders($headers)->withBodyFormat('json')->post($path, $body);
    }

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
            'provider_place_id' => 'dist_loc_' . bin2hex(random_bytes(5)),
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
