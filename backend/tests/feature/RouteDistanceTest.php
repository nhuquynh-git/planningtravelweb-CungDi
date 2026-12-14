<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\CreditService;
use App\Services\PlanService;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\DatabaseTestCase;

/**
 * Kiểm thử US-18 (Tính quãng đường và thời gian di chuyển giữa hai địa điểm liền kề qua OSRM):
 * - Tự tính lại khi thêm/xóa/đổi phương tiện/sắp xếp; địa điểm đầu route không có chặng trước.
 * - Lỗi OSRM không rollback thao tác lưu item và cho phép tính lại qua endpoint.
 * - Hiển thị quãng đường trên plan Premium (kể cả Khách xem plan public); ẩn trên plan Standard.
 * - Phân quyền: chỉ Trưởng nhóm mới được tính lại quãng đường/sắp xếp địa điểm.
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

    public function testPremiumRouteSegmentsTravelModeReorderDeleteAndPublicVisibility(): void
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

        // Điểm đầu route là điểm bắt đầu: không có chặng trước. Điểm sau có chặng từ điểm liền trước.
        $item1Row = $this->db->table('location_items')->where('id', $item1['id'])->get()->getRowArray();
        $item2Row = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $item3Row = $this->db->table('location_items')->where('id', $item3['id'])->get()->getRowArray();
        $this->assertNull($item1Row['distance_from_prev_m']);
        $this->assertNull($item1Row['duration_from_prev_min']);
        $this->assertGreaterThan(0, (int) $item2Row['distance_from_prev_m']);
        $this->assertGreaterThan(0, (int) $item3Row['distance_from_prev_m']);

        // Tổng route = tổng các chặng.
        $routeRow = $this->db->table('routes')->where('id', $routeId)->get()->getRowArray();
        $expectedMeters = (int) $item2Row['distance_from_prev_m'] + (int) $item3Row['distance_from_prev_m'];
        $this->assertEqualsWithDelta(round($expectedMeters / 1000, 2), (float) $routeRow['total_distance'], 0.01);
        $this->assertSame(
            (int) $item2Row['duration_from_prev_min'] + (int) $item3Row['duration_from_prev_min'],
            (int) $routeRow['total_duration_minutes']
        );

        // Đổi phương tiện của điểm đích sang đi bộ -> thời gian tăng rõ rệt.
        $carMinutes = (int) $item2Row['duration_from_prev_min'];
        $plans->updateItem((int) $item2['id'], $owner['id'], ['travel_mode' => 'walking']);
        $item2Walk = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $this->assertGreaterThan($carMinutes, (int) $item2Walk['duration_from_prev_min']);

        // Khách chưa đăng nhập xem plan Premium public phải thấy được quãng đường & thời gian.
        auth('tokens')->logout();
        $guestRes = $this->get('/api/plans/' . $planId);
        $guestRes->assertStatus(200);
        $guestBody = json_decode($guestRes->response()->getBody(), true, 512, JSON_THROW_ON_ERROR);
        $guestRoute = $guestBody['data']['routes'][0];
        $this->assertGreaterThan(0.0, (float) $guestRoute['total_distance']);
        $this->assertNull($guestRoute['items'][0]['distance_from_prev_m']);
        $this->assertNotNull($guestRoute['items'][1]['distance_from_prev_m']);
        $this->assertNotNull($guestRoute['items'][1]['duration_from_prev_min']);

        // Thành viên/người khác không được sắp xếp lại hay tính lại (403).
        $forbidReorder = $this->postJson('/api/routes/' . $routeId . '/items/reorder', [
            'ids' => [(int) $item2['id'], (int) $item1['id'], (int) $item3['id']],
        ], $member['token']);
        $forbidReorder->assertStatus(403);

        $forbidRecalc = $this->postJson('/api/routes/' . $routeId . '/recalculate-distance', [], $member['token']);
        $forbidRecalc->assertStatus(403);

        // Đổi thứ tự: item3 lên đầu -> item3 mất chặng trước, item1 (giờ ở giữa) có chặng mới.
        $plans->reorderItems($routeId, $owner['id'], [$item3['id'], $item2['id'], $item1['id']]);
        $item3First = $this->db->table('location_items')->where('id', $item3['id'])->get()->getRowArray();
        $item1Middle = $this->db->table('location_items')->where('id', $item1['id'])->get()->getRowArray();
        $this->assertNull($item3First['distance_from_prev_m']);
        $this->assertGreaterThan(0, (int) $item1Middle['distance_from_prev_m']);
        $routeAfterReorder = $this->db->table('routes')->where('id', $routeId)->get()->getRowArray();
        $this->assertGreaterThan(0.0, (float) $routeAfterReorder['total_distance']);

        // Xóa địa điểm ở giữa -> chặng còn lại được tính lại, không cần chọn lại điểm mốc.
        $delResult = $plans->deleteItem((int) $item2['id'], $owner['id']);
        $this->assertSame(2, (int) $delResult['items_left']);
        $this->assertFalse($delResult['distance']['has_error']);
        $item1AfterDelete = $this->db->table('location_items')->where('id', $item1['id'])->get()->getRowArray();
        $this->assertGreaterThan(0, (int) $item1AfterDelete['distance_from_prev_m']);
        $routeAfterDelete = $this->db->table('routes')->where('id', $routeId)->get()->getRowArray();
        $this->assertGreaterThan(0.0, (float) $routeAfterDelete['total_distance']);

        // Còn 1 địa điểm -> không có chặng nào, tổng route = 0.
        $plans->deleteItem((int) $item1['id'], $owner['id']);
        $routeSingle = $this->db->table('routes')->where('id', $routeId)->get()->getRowArray();
        $this->assertSame(0.0, (float) $routeSingle['total_distance']);
        $this->assertSame(0, (int) $routeSingle['total_duration_minutes']);
        $lastItem = $this->db->table('location_items')->where('id', $item3['id'])->get()->getRowArray();
        $this->assertNull($lastItem['distance_from_prev_m']);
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

        $plansWithFailure->addItem($routeId, $owner['id'], ['location_id' => $loc1]);
        $item2 = $plansWithFailure->addItem($routeId, $owner['id'], ['location_id' => $loc2]);

        // Item vẫn được lưu nhưng distance/duration là NULL ("Chưa tính quãng đường").
        $stored = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $this->assertNotNull($stored);
        $this->assertNull($stored['distance_from_prev_m']);
        $this->assertNull($stored['duration_from_prev_min']);

        // Bấm tính lại qua API POST /api/routes/{id}/recalculate-distance -> cập nhật thành công.
        $retry = $this->postJson('/api/routes/' . $routeId . '/recalculate-distance', [], $owner['token']);
        $retry->assertStatus(200);
        $recalculated = $this->db->table('location_items')->where('id', $item2['id'])->get()->getRowArray();
        $this->assertGreaterThan(0, (int) $recalculated['distance_from_prev_m']);
        $this->assertGreaterThan(0, (int) $recalculated['duration_from_prev_min']);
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
        $plans->addItem($routeId, $owner['id'], ['location_id' => $loc1]);
        $plans->addItem($routeId, $owner['id'], ['location_id' => $loc2]);

        $detail = $plans->detail($planId, null);
        $this->assertNull($detail['routes'][0]['total_distance']);
        $this->assertNull($detail['routes'][0]['total_duration_minutes']);
        $this->assertNull($detail['routes'][0]['items'][1]['distance_from_prev_m']);
        $this->assertNull($detail['routes'][0]['items'][1]['duration_from_prev_min']);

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
