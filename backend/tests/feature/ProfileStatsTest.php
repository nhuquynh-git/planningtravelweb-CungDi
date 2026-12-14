<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use App\Services\PlanService;
use Tests\Support\DatabaseTestCase;

/** Kiểm tra số liệu hồ sơ lấy từ DB thật (credit + plan stats). */
final class ProfileStatsTest extends DatabaseTestCase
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

    public function testStatsReflectDatabase(): void
    {
        $row = $this->db->table('users')->select('id')->orderBy('id', 'asc')->get()->getRowArray();
        $userId = (int) ($row['id'] ?? 0);
        $this->assertGreaterThan(0, $userId);

        $this->db->table('users')->where('id', $userId)->update(['premium_credits' => 7]);
        $this->db->table('plans')->insert([
            'owner_user_id'          => $userId,
            'owner_id'               => $userId,
            'title'                  => 'Plan test',
            'destination_source_kind'=> 'manual',
            'destination_name'       => 'Đà Nẵng',
            'destination'            => 'Đà Nẵng',
            'invite_code'            => 'PRF' . strtoupper(bin2hex(random_bytes(3))),
            'type'                   => 'resort',
            'visibility'             => 'public',
            'status'                 => 'active',
            'created_at'             => date('Y-m-d H:i:s'),
        ]);
        $planId = (int) $this->db->insertID();
        $this->db->table('plan_members')->insert([
            'plan_id' => $planId, 'user_id' => $userId, 'added_by_user_id' => $userId,
            'role' => 'truong_nhom', 'status' => 'active', 'joined_at' => date('Y-m-d H:i:s'),
        ]);

        $stats = (new AuthService())->getAccountStats($userId);
        $this->assertSame(7, $stats['premium_credits']);
        $this->assertSame(1, $stats['plans_created']);
        $this->assertSame(1, $stats['plans_joined']);
        $this->assertSame(1, $stats['public_plans']);
        $this->assertContains($stats['role'], ['user', 'admin']);
    }

    public function testProfileNameChangeUpdatesEveryPlanMemberList(): void
    {
        $userId = $this->createUser('account_name_' . bin2hex(random_bytes(3)));
        $service = new PlanService();
        $plan1 = $service->create($userId, [
            'title' => 'Plan một',
            'destination' => 'Đà Lạt',
            'type' => 'resort',
            'visibility' => 'private',
        ]);
        $plan2 = $service->create($userId, [
            'title' => 'Plan hai',
            'destination' => 'Vũng Tàu',
            'type' => 'resort',
            'visibility' => 'private',
        ]);

        $auth = new AuthService();
        $auth->updateProfile($userId, ['display_name' => 'Tên tài khoản mới']);

        foreach ([(int) $plan1['id'], (int) $plan2['id']] as $planId) {
            $members = $service->members($planId, $userId)['members'];
            $this->assertSame('Tên tài khoản mới', $members[0]['name']);
        }
    }

    private function createUser(string $username): int
    {
        $this->db->table('users')->insert([
            'username' => $username,
            'role' => 'user',
            'active' => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }
}
