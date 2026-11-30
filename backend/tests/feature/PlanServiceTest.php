<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\PlanService;
use Tests\Support\DatabaseTestCase;
use Throwable;

/** Kiểm tra hai đoạn dễ sai của GĐ1: tự tạo route theo ngày & ẩn tương tác private. */
final class PlanServiceTest extends DatabaseTestCase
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

    public function testCreateMakesOneRoutePerDay(): void
    {
        $userId = $this->firstUserId();
        $plan = (new PlanService())->create($userId, [
            'title'      => 'Phú Quốc 3 ngày',
            'destination'=> 'Phú Quốc',
            'type'       => 'resort',
            'start_date' => '2026-12-01',
            'end_date'   => '2026-12-03',
            'visibility' => 'private',
        ]);

        $this->assertCount(3, $plan['routes']);
        $this->assertSame([1, 2, 3], array_map('intval', array_column($plan['routes'], 'day_number')));
        $this->assertMatchesRegularExpression('/^CD-[A-F0-9]{8}$/', $plan['invite_code']);
    }

    public function testPrivatePlanHidesInteractions(): void
    {
        $service = new PlanService();
        $userId  = $this->firstUserId();
        $plan    = $service->create($userId, [
            'title'      => 'Plan riêng',
            'destination'=> 'Đà Nẵng',
            'type'       => 'resort',
            'visibility' => 'private',
        ]);
        $planId = (int) $plan['id'];

        $this->db->table('plan_likes')->insert(['user_id' => $userId, 'plan_id' => $planId]);

        $outsider = $this->createUser('outsider_' . bin2hex(random_bytes(3)));
        foreach ([null, $outsider] as $viewer) {
            $denied = false;
            try {
                $service->detail($planId, $viewer);
            } catch (Throwable $e) {
                $denied = $e->getCode() === 403;
            }
            $this->assertTrue($denied, 'Plan private không được lộ cho người ngoài');
        }

        $ownerView = $service->detail($planId, $userId);
        $this->assertSame(1, $ownerView['interactions']['likes']);
    }

    private function firstUserId(): int
    {
        $row = $this->db->table('users')->select('id')->orderBy('id', 'asc')->get()->getRowArray();

        return (int) ($row['id'] ?? $this->createUser('owner_' . bin2hex(random_bytes(3))));
    }

    private function createUser(string $username): int
    {
        $this->db->table('users')->insert([
            'username'  => $username,
            'role'      => 'user',
            'active'    => 1,
            'created_at'=> date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }
}
