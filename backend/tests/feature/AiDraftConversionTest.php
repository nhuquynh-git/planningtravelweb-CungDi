<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AiDraftException;
use App\Services\AiDraftService;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\DatabaseTestCase;

final class AiDraftConversionTest extends DatabaseTestCase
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
        parent::tearDown();
    }

    public function testPlanChatAndPlannerRequireAuthentication(): void
    {
        $this->withBodyFormat('json')->post('/api/ai/plans/1/assistant', ['message' => 'Tư vấn plan'])
            ->assertStatus(401);
        $this->withBodyFormat('json')->post('/api/ai/planner', ['action' => 'generate'])
            ->assertStatus(401);
    }

    public function testDraftConvertsToPrivatePlanAndCannotCreateDuplicates(): void
    {
        $userId = $this->firstUserId();
        $locationId = $this->createLocation('Hồ Xuân Hương');
        $draft = (new AiDraftService())->create(
            $userId,
            $this->trip(),
            $this->itinerary('Hồ Xuân Hương')
        );
        $service = new AiDraftService();
        $preview = $service->conversionPreview($userId, $draft['id']);

        $this->assertSame($locationId, $preview['activities'][0]['location_id']);

        $result = $service->convertToPlan($userId, $draft['id'], [[
            'day_number' => 1,
            'activity_index' => 0,
            'location_id' => $locationId,
        ]]);
        $this->assertFalse($result['already_created']);

        $plan = $this->db->table('plans')->where('id', $result['plan_id'])->get()->getRowArray();
        $this->assertSame('private', $plan['visibility']);
        $this->assertSame('standard', $plan['plan_tier']);
        $this->assertSame($userId, (int) $plan['owner_user_id']);
        $this->assertSame(1, $this->db->table('location_items')->countAllResults());

        $retry = $service->convertToPlan($userId, $draft['id'], []);
        $this->assertTrue($retry['already_created']);
        $this->assertSame($result['plan_id'], $retry['plan_id']);
        $this->assertSame(1, $this->db->table('plans')->countAllResults());
    }

    public function testConversionRequiresEveryActivityToUseAnApprovedCatalogLocation(): void
    {
        $userId = $this->firstUserId();
        $draft = (new AiDraftService())->create(
            $userId,
            $this->trip(),
            $this->itinerary('Một địa điểm chưa có trong danh bạ')
        );
        $service = new AiDraftService();
        $preview = $service->conversionPreview($userId, $draft['id']);

        $this->assertNull($preview['activities'][0]['location_id']);
        try {
            $service->convertToPlan($userId, $draft['id'], []);
            $this->fail('Không được tạo plan khi hoạt động chưa được ghép địa điểm.');
        } catch (AiDraftException $exception) {
            $this->assertSame(422, $exception->httpStatus());
        }

        $this->assertSame(0, $this->db->table('plans')->countAllResults());
    }

    private function trip(): array
    {
        return [
            'destination' => 'Đà Lạt',
            'days' => 1,
            'travelers' => 2,
            'budget_vnd' => 500000,
            'start_date' => '2026-12-20',
            'interests' => '',
        ];
    }

    private function itinerary(string $locationName): array
    {
        return [
            'title' => 'Một ngày tại Đà Lạt',
            'destination' => 'Đà Lạt',
            'estimated_total_vnd' => 100000,
            'budget_note' => 'Ước tính tham khảo.',
            'days' => [[
                'day_number' => 1,
                'focus' => 'Trung tâm thành phố',
                'activities' => [[
                    'time' => '10:00',
                    'category' => 'vui_choi',
                    'name' => $locationName,
                    'description' => 'Tham quan địa điểm.',
                    'estimated_cost_vnd' => 100000,
                    'cost_note' => 'Ước tính.',
                    'area' => 'Đà Lạt',
                    'travel_note' => 'Tự kiểm tra phương tiện.',
                ]],
            ]],
            'route_notes' => [],
        ];
    }

    private function firstUserId(): int
    {
        $row = $this->db->table('users')->select('id')->orderBy('id', 'asc')->get()->getRowArray();

        return (int) ($row['id'] ?? 0);
    }

    private function createLocation(string $name): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('locations')->insert([
            'provider' => 'google',
            'provider_place_id' => 'ai-draft-' . bin2hex(random_bytes(5)),
            'name' => $name,
            'address' => 'Đà Lạt',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }
}
