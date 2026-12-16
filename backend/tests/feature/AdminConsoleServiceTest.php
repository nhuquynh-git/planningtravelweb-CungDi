<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AdminDashboardService;
use App\Services\AdminGameService;
use App\Services\AdminManagementService;
use App\Services\AuthService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\DatabaseTestCase;

final class AdminConsoleServiceTest extends DatabaseTestCase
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

    public function testSuspendingUserRevokesTokensAndWritesAudit(): void
    {
        $target = $this->createUser('suspended_target');
        $admin = $this->createUser('suspending_admin');
        $admin->addGroup('admin');
        $token = $target->generateAccessToken('test')->raw_token;

        (new AdminManagementService())->suspendUser((int) $target->id, (int) $admin->id, 'Vi phạm quy định', false);

        $row = $this->db->table('users')->where('id', $target->id)->get()->getRowArray();
        $this->assertSame('banned', $row['status']);
        $auth = new AuthService();
        $this->assertNull($auth->validateToken($token));
        try {
            $auth->login(['email' => $target->email, 'password' => 'current-password-123']);
            $this->fail('Tài khoản bị khóa không được đăng nhập');
        } catch (\RuntimeException $e) {
            $this->assertSame('Vi phạm quy định', $e->getMessage());
        }
        $this->assertSame(1, $this->db->table('admin_audit_events')
            ->where('action', 'suspend')->where('target_type', 'user')->where('target_id', $target->id)->countAllResults());
    }

    public function testCatalogUpdatePreservesOmittedTagsAndRules(): void
    {
        $admin = $this->createUser('catalog_admin');
        $service = new AdminGameService();
        $id = $service->saveMiniGame([
            'name' => 'Trò chơi mẫu',
            'description' => 'Mô tả',
            'min_players' => 2,
            'max_players' => 8,
            'min_minutes' => 5,
            'max_minutes' => 30,
            'tags' => [['tag_type' => 'equipment', 'value' => 'cards']],
            'rule_steps' => [['title' => 'Chuẩn bị', 'content' => 'Chia bài']],
            'tips' => ['Chơi vui vẻ'],
            'role_suggestions' => ['roles' => ['A', 'B']],
        ], (int) $admin->id);

        $service->saveMiniGame([
            'name' => 'Trò chơi đã sửa',
            'description' => 'Mô tả mới',
            'min_players' => 2,
            'max_players' => 8,
            'min_minutes' => 5,
            'max_minutes' => 30,
        ], (int) $admin->id, $id);

        $game = $this->db->table('mini_games')->where('id', $id)->get()->getRowArray();
        $this->assertSame('Trò chơi đã sửa', $game['name']);
        $this->assertSame(1, $this->db->table('mini_game_tags')->where('mini_game_id', $id)->countAllResults());
        $this->assertSame(1, $this->db->table('mini_game_rule_steps')->where('mini_game_id', $id)->countAllResults());
        $this->assertSame(2, $this->db->table('admin_audit_events')->where('target_type', 'mini_game')->where('target_id', $id)->countAllResults());
    }

    public function testDashboardReturnsAggregatesForSelectedDateRange(): void
    {
        $owner = $this->createUser('dashboard_owner');
        $today = date('Y-m-d');
        $plan = (new \App\Services\PlanService())->create((int) $owner->id, [
            'title' => 'Bản kế hoạch mẫu',
            'destination' => 'Đà Lạt',
            'type' => 'culture',
            'visibility' => 'public',
        ]);

        $report = (new AdminDashboardService())->dashboard([
            'from' => $today,
            'to' => $today,
            'group_by' => 'day',
        ]);

        $this->assertSame($today, $report['filters']['from']);
        $this->assertGreaterThanOrEqual(1, $report['summary']['plans_created']);
        $this->assertSame((int) $plan['id'], (int) $report['top_plans'][0]['id']);
        $this->assertArrayHasKey('ai_messages', $report);
        $this->assertArrayNotHasKey('content', $report['ai_messages']);
    }

    private function createUser(string $username): User
    {
        $user = new User([
            'username' => $username . '_' . bin2hex(random_bytes(3)),
            'email'    => $username . '_' . bin2hex(random_bytes(3)) . '@example.test',
            'password' => 'current-password-123',
            'active'   => 1,
        ]);
        (new UserModel())->save($user);
        $row = $this->db->table('users')->select('id')->where('username', $user->username)->get()->getRowArray();
        $this->assertNotNull($row);
        $user->id = (int) $row['id'];

        return $user;
    }
}
