<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Libraries\LocalStorage;
use App\Services\AdminDashboardService;
use App\Services\AdminGameService;
use App\Services\AdminManagementService;
use App\Services\AuthService;
use App\Services\LocationDirectoryService;
use CodeIgniter\HTTP\Files\UploadedFile;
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

    public function testAdminUserListReturnsUserGroups(): void
    {
        $user = $this->createUser('user_list_target');

        $result = (new AdminManagementService())->users(['page' => 1, 'per_page' => 20]);
        $listed = array_values(array_filter(
            $result['items'],
            static fn (array $row): bool => (int) $row['id'] === (int) $user->id
        ));

        $this->assertCount(1, $listed);
        $this->assertSame([], $listed[0]['groups']);
    }

    public function testBulkPlanActionsHandleMixedActiveAndHiddenPlans(): void
    {
        $owner = $this->createUser('bulk_plan_owner');
        $admin = $this->createUser('bulk_plan_admin');
        $admin->addGroup('admin');
        $planService = new \App\Services\PlanService();

        $active = $planService->create((int) $owner->id, [
            'title' => 'Plan đang hoạt động',
            'destination' => 'Đà Lạt',
            'type' => 'culture',
            'visibility' => 'private',
        ]);
        $hidden = $planService->create((int) $owner->id, [
            'title' => 'Plan đã ẩn',
            'destination' => 'Huế',
            'type' => 'culture',
            'visibility' => 'private',
        ]);
        (new \App\Services\AdminPlanService())->hidePlan((int) $hidden['id'], (int) $admin->id, 'Đã ẩn trước');

        $management = new AdminManagementService();
        $management->bulkPlans([(int) $active['id'], (int) $hidden['id']], 'hide', 'Lý do hàng loạt', (int) $admin->id);

        $statuses = $this->db->table('plans')->select('id,status')->whereIn('id', [(int) $active['id'], (int) $hidden['id']])->get()->getResultArray();
        $this->assertSame(['hidden_by_admin', 'hidden_by_admin'], array_column($statuses, 'status'));

        $management->bulkPlans([(int) $active['id'], (int) $hidden['id']], 'restore', '', (int) $admin->id);
        $statuses = $this->db->table('plans')->select('id,status')->whereIn('id', [(int) $active['id'], (int) $hidden['id']])->get()->getResultArray();
        $this->assertSame(['active', 'active'], array_column($statuses, 'status'));
    }

    public function testBulkUserActionsHandleMixedBannedAndActiveUsers(): void
    {
        $active = $this->createUser('bulk_user_active');
        $banned = $this->createUser('bulk_user_banned');
        $admin = $this->createUser('bulk_user_admin');
        $admin->addGroup('admin');
        $banned->ban('Đã khóa trước');
        $management = new AdminManagementService();

        $management->bulkUsers([(int) $active->id, (int) $banned->id], 'suspend', 'Khóa hàng loạt', (int) $admin->id, false);
        $management->bulkUsers([(int) $active->id, (int) $banned->id], 'restore', '', (int) $admin->id, false);

        $statuses = $this->db->table('users')->select('id,status')->whereIn('id', [(int) $active->id, (int) $banned->id])->get()->getResultArray();
        $this->assertSame(['active', 'active'], array_column($statuses, 'status'));
    }

    public function testAdminCanSoftHideRestoreAndHardDeleteLocation(): void
    {
        $submitter = $this->createUser('location_bulk_submitter');
        $admin = $this->createUser('location_bulk_admin');
        $admin->addGroup('admin');
        $locationId = $this->createSubmittedLocation((int) $submitter->id, 'manual', 'approved');

        try {
            $this->db->table('location_reviews')->insert([
                'user_id' => (int) $submitter->id,
                'location_id' => $locationId,
                'rating' => 5,
                'comment' => 'Đánh giá thử',
                'status' => 'visible',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->db->table('affiliate_links')->insert([
                'location_id' => $locationId,
                'mini_game_id' => null,
                'provider' => 'test',
                'link_type' => 'hotel',
                'title' => 'Liên kết thử',
                'url' => 'https://example.test',
                'active' => 1,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $management = new AdminManagementService();
            $management->bulkLocations([$locationId], 'soft_hide', (int) $admin->id);

            $submission = $this->db->table('location_submissions')->where('location_id', $locationId)->get()->getRowArray();
            $this->assertSame('rejected', $submission['status']);

            $management->bulkLocations([$locationId], 'restore', (int) $admin->id);
            $submission = $this->db->table('location_submissions')->where('location_id', $locationId)->get()->getRowArray();
            $this->assertSame('approved', $submission['status']);

            $management->bulkLocations([$locationId], 'hard_delete', (int) $admin->id);
            $this->assertNull($this->db->table('locations')->where('id', $locationId)->get()->getRowArray());
        } finally {
            $this->db->table('location_submissions')->where('location_id', $locationId)->delete();
            $this->db->table('locations')->where('id', $locationId)->delete();
        }
    }

    public function testAdminLocationDirectoryIncludesSubmittedLocationsForEveryProvider(): void
    {
        $submitter = $this->createUser('location_list_submitter');
        $locationIds = [
            $this->createSubmittedLocation((int) $submitter->id, 'manual', 'approved'),
            $this->createSubmittedLocation((int) $submitter->id, 'manual', 'pending'),
            $this->createSubmittedLocation((int) $submitter->id, 'osm', 'approved'),
        ];
        try {
            $result = (new AdminManagementService())->locations(['page' => 1, 'per_page' => 20]);

            $listedIds = array_map(
                static fn (array $row): int => (int) $row['id'],
                $result['items']
            );
            $this->assertContains($locationIds[0], $listedIds);
            $this->assertContains($locationIds[1], $listedIds);
            $this->assertContains($locationIds[2], $listedIds);
        } finally {
            $this->db->table('location_submissions')->whereIn('location_id', $locationIds)->delete();
            $this->db->table('locations')->whereIn('id', $locationIds)->delete();
        }
    }

    public function testAdminCanReplacePublicLocationCoverAndClearSelectedReviewCover(): void
    {
        $submitter = $this->createUser('location_cover_submitter');
        $admin = $this->createUser('location_cover_admin');
        $locationId = $this->createSubmittedLocation((int) $submitter->id, 'manual', 'approved');
        $contents = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgYAAAAAMAASsJTYQAAAAASUVORK5CYII=');
        $tempPath = tempnam(sys_get_temp_dir(), 'location-cover-');
        file_put_contents($tempPath, $contents);
        $newPath = null;
        $reviewId = null;

        try {
            $this->db->table('location_reviews')->insert([
                'user_id' => (int) $submitter->id,
                'location_id' => $locationId,
                'rating' => 5,
                'comment' => 'Ảnh bìa cũ',
                'photo_url' => '/uploads/location-submissions/' . bin2hex(random_bytes(16)) . '.png',
                'status' => 'visible',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $reviewId = (int) $this->db->insertID();
            $this->db->table('locations')->where('id', $locationId)->update([
                'initial_photo_url' => '/uploads/location-submissions/' . bin2hex(random_bytes(16)) . '.png',
                'cover_review_id' => $reviewId,
            ]);

            $newPath = (new LocationDirectoryService())->updatePublicLocationPhoto(
                $locationId,
                (int) $admin->id,
                $this->uploadedFile($tempPath, 'new-cover.png', strlen($contents))
            );

            $location = $this->db->table('locations')->where('id', $locationId)->get()->getRowArray();
            $this->assertSame($newPath, $location['initial_photo_url']);
            $this->assertNull($location['cover_review_id']);
            $this->assertFileExists(rtrim(FCPATH, DIRECTORY_SEPARATOR) . str_replace('/', DIRECTORY_SEPARATOR, $newPath));
            $this->assertSame(1, $this->db->table('admin_audit_events')
                ->where('action', 'update')->where('target_type', 'location')->where('target_id', $locationId)->countAllResults());
        } finally {
            if ($newPath !== null) {
                (new LocalStorage('public/uploads/location-covers', '/uploads/location-covers'))->delete($newPath);
            }
            if (is_file($tempPath)) {
                unlink($tempPath);
            }
            if ($reviewId !== null) {
                $this->db->table('location_reviews')->where('id', $reviewId)->delete();
            }
            $this->db->table('admin_audit_events')->where('target_type', 'location')->where('target_id', $locationId)->delete();
            $this->db->table('location_submissions')->where('location_id', $locationId)->delete();
            $this->db->table('locations')->where('id', $locationId)->delete();
        }
    }

    public function testAdminCanGrantUserCreditsAndLedgerBalance(): void
    {
        $user = $this->createUser('credit_grant_target');

        $result = (new \App\Services\CreditService())->grantUserCredits((int) $user->id, 'credits_1', 'Bồi hoàn');

        $this->assertSame(1, $result['credits']);
        $this->assertSame(1, $result['balance']);
        $ledger = $this->db->table('credit_ledger')->where('user_id', $user->id)->get()->getRowArray();
        $this->assertSame('adjust', $ledger['type']);
        $this->assertSame(1, (int) $ledger['delta']);
        $this->assertSame(1, (int) $ledger['balance_after']);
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

    private function createSubmittedLocation(int $userId, string $provider, string $status): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('locations')->insert([
            'provider' => $provider,
            'provider_place_id' => 'admin-location-' . bin2hex(random_bytes(5)),
            'name' => 'Điểm thử',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $locationId = (int) $this->db->insertID();
        $this->db->table('location_submissions')->insert([
            'location_id' => $locationId,
            'submitted_by_user_id' => $userId,
            'status' => $status,
            'proposed_name' => 'Điểm thử',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $locationId;
    }

    private function uploadedFile(string $path, string $name, int $size): UploadedFile
    {
        return new class($path, $name, null, $size, UPLOAD_ERR_OK) extends UploadedFile {
            public function isValid(): bool
            {
                return $this->getError() === UPLOAD_ERR_OK;
            }

            public function getMimeType(): string
            {
                return 'image/png';
            }

            public function move(string $targetPath, ?string $name = null, bool $overwrite = false): bool
            {
                $destination = rtrim($targetPath, '/\\') . DIRECTORY_SEPARATOR . ($name ?? basename($this->path));
                if (! @rename($this->path, $destination)) {
                    return false;
                }

                $this->path = $destination;
                $this->hasMoved = true;

                return true;
            }
        };
    }
}
