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

    public function testOwnerCanUpdatePlanTypeAndInvalidTypeIsRejected(): void
    {
        $service = new PlanService();
        $userId = $this->firstUserId();
        $plan = $service->create($userId, [
            'title' => 'Plan đổi loại hình',
            'destination' => 'Đà Lạt',
            'type' => 'resort',
            'visibility' => 'private',
        ]);

        $updated = $service->update((int) $plan['id'], $userId, ['type' => 'culture']);
        $this->assertSame('culture', $updated['type']);

        try {
            $service->update((int) $plan['id'], $userId, ['type' => 'unknown']);
            $this->fail('Loại hình không hợp lệ phải bị từ chối.');
        } catch (\RuntimeException $exception) {
            $this->assertSame(422, $exception->getCode());
        }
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
        $this->assertSame(0, $ownerView['interactions']['likes']);
        $this->assertSame(1, $this->db->table('plan_likes')->where('plan_id', $planId)->countAllResults());
    }

    public function testAiItineraryApplyPreservesActualCostAndRejectsRemovingPaidStop(): void
    {
        $service = new PlanService();
        $userId = $this->firstUserId();
        $plan = $service->create($userId, [
            'title' => 'Chỉnh lịch trình bằng AI',
            'destination' => 'Đà Lạt',
            'visibility' => 'private',
        ]);
        $planId = (int) $plan['id'];
        $item = $service->addItem((int) $plan['routes'][0]['id'], $userId, [
            'location_id' => $this->createLocation(),
            'estimated_cost' => 250000,
            'actual_cost' => 400000,
        ]);

        $context = $service->aiItineraryContext($planId, $userId);
        $service->applyAiItineraryProposal($planId, $userId, [[
            'day_number' => 1,
            'items' => [[
                'item_id' => (int) $item['id'],
                'location_id' => (int) $item['location_id'],
                'category' => 'an_uong',
                'estimated_cost' => 125000,
                'time' => null,
                'note' => null,
            ]],
        ]], [], $context['fingerprint']);

        $updated = $this->db->table('location_items')
            ->select('estimated_cost, actual_cost')
            ->where('id', $item['id'])
            ->get()->getRowArray();
        $this->assertSame(125000, (int) $updated['estimated_cost']);
        $this->assertSame(400000, (int) $updated['actual_cost']);

        $context = $service->aiItineraryContext($planId, $userId);
        try {
            $service->applyAiItineraryProposal($planId, $userId, [[
                'day_number' => 1,
                'items' => [],
            ]], [(int) $item['id']], $context['fingerprint']);
            $this->fail('Không được xóa địa điểm đã có chi phí thực tế.');
        } catch (Throwable $exception) {
            $this->assertSame(409, $exception->getCode());
        }

        $this->assertSame(1, $this->db->table('location_items')->where('id', $item['id'])->countAllResults());
    }

    public function testExploreCanFindPublicPlanByIdAndReturnsAllInteractionCounts(): void
    {
        $service = new PlanService();
        $userId  = $this->firstUserId();
        $plan    = $service->create($userId, [
            'title'      => 'Plan công khai',
            'destination'=> 'Vũng Tàu',
            'type'       => 'resort',
            'visibility' => 'public',
        ]);
        $planId = (int) $plan['id'];
        $now    = date('Y-m-d H:i:s');

        $this->db->table('plan_likes')->insert(['user_id' => $userId, 'plan_id' => $planId, 'created_at' => $now]);
        $this->db->table('plan_saves')->insert(['user_id' => $userId, 'plan_id' => $planId, 'created_at' => $now]);
        $this->db->table('plan_comments')->insert([
            'plan_id' => $planId, 'user_id' => $userId, 'content' => 'Mong chờ chuyến đi',
            'status' => 'visible', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->db->table('plan_shares')->insert([
            'user_id' => $userId, 'plan_id' => $planId, 'channel' => 'copy_link', 'created_at' => $now,
        ]);

        $matches = $service->explore(['id' => $planId]);
        $this->assertCount(1, $matches);
        $this->assertSame($planId, (int) $matches[0]['id']);
        $this->assertSame(['likes' => 1, 'saves' => 1, 'comments' => 1, 'shares' => 1], $matches[0]['interactions']);

        $private = $service->create($userId, [
            'title'      => 'Plan riêng',
            'destination'=> 'Đà Lạt',
            'type'       => 'resort',
            'visibility' => 'private',
        ]);
        $this->assertSame([], $service->explore(['id' => (int) $private['id']]));
    }

    public function testExploreAppliesDestinationBudgetDurationAndTypeFilters(): void
    {
        $service = new PlanService();
        $userId  = $this->firstUserId();
        $plan    = $service->create($userId, [
            'title'      => 'Hai ngày ở Vũng Tàu',
            'destination'=> 'Vũng Tàu',
            'type'       => 'resort',
            'start_date' => '2026-12-01',
            'end_date'   => '2026-12-02',
            'visibility' => 'public',
        ]);
        $planId = (int) $plan['id'];
        $this->db->table('plans')->where('id', $planId)->update(['est_cost_per_person_day' => 200000]);

        $matches = $service->explore([
            'destination' => 'Vũng Tàu',
            'type' => 'nghi_duong',
            'budget' => 250000,
            'duration' => '2',
        ]);
        $this->assertSame([$planId], array_map(static fn ($row) => (int) $row['id'], $matches));
        $this->assertSame([], $service->explore(['destination' => 'Vũng Tàu', 'budget' => 100000]));
    }

    public function testExplorePageReturnsPaginationAndNonOverlappingPages(): void
    {
        $service = new PlanService();
        $userId = $this->firstUserId();
        for ($index = 1; $index <= 26; $index++) {
            $service->create($userId, [
                'title' => "Plan phân trang {$index}",
                'destination' => 'Đà Lạt',
                'type' => 'resort',
                'visibility' => 'public',
            ]);
        }

        $first = $service->explorePage([], 1, 24);
        $second = $service->explorePage([], 2, 24);
        $firstIds = array_map(static fn ($row) => (int) $row['id'], $first['plans']);
        $secondIds = array_map(static fn ($row) => (int) $row['id'], $second['plans']);

        $this->assertCount(24, $first['plans']);
        $this->assertCount(2, $second['plans']);
        $this->assertSame(['page' => 1, 'per_page' => 24, 'total' => 26, 'pages' => 2], $first['pagination']);
        $this->assertSame(['page' => 2, 'per_page' => 24, 'total' => 26, 'pages' => 2], $second['pagination']);
        $this->assertSame([], array_intersect($firstIds, $secondIds));
    }

    public function testExploreMatchesPrimaryAndStopCitiesWithoutReturningUnrelatedPlans(): void
    {
        $this->db->table('cities')->insertBatch([
            [
                'geoname_id' => 999990001,
                'name' => 'Phú Quốc',
                'ascii_name' => 'Phu Quoc',
                'country_code' => 'VN',
                'latitude' => 10.2270,
                'longitude' => 103.9670,
                'population' => 1000,
            ],
            [
                'geoname_id' => 999990002,
                'name' => 'Vũng Tàu',
                'ascii_name' => 'Vung Tau',
                'country_code' => 'VN',
                'latitude' => 10.3460,
                'longitude' => 107.0840,
                'population' => 1000,
            ],
        ]);
        $service = new PlanService();
        $userId = $this->firstUserId();
        $primaryCityPlan = $service->create($userId, [
            'title' => 'Đảo Ngọc',
            'destination' => 'Đảo Ngọc',
            'destination_city_id' => 999990001,
            'visibility' => 'public',
        ]);
        $stopCityPlan = $service->create($userId, [
            'title' => 'Đi qua đảo',
            'destination' => 'Vũng Tàu',
            'destination_city_id' => 999990002,
            'visibility' => 'public',
        ]);
        $locationId = $this->createLocation();
        $this->db->table('locations')->where('id', $locationId)->update([
            'lat' => 10.2270,
            'lng' => 103.9670,
        ]);
        $item = $service->addItem((int) $stopCityPlan['routes'][0]['id'], $userId, [
            'location_id' => $locationId,
            'estimated_cost' => 0,
            'actual_cost' => null,
        ]);
        $this->assertSame(999990001, (int) $item['city_geoname_id']);
        $farLocationId = $this->createLocation();
        $this->db->table('locations')->where('id', $farLocationId)->update(['lat' => 0, 'lng' => 0]);
        $farItem = $service->addItem((int) $stopCityPlan['routes'][0]['id'], $userId, [
            'location_id' => $farLocationId,
            'estimated_cost' => 0,
            'actual_cost' => null,
        ]);
        $this->assertNull($farItem['city_geoname_id']);

        $matches = $service->explore(['destination' => 'Phú Quốc']);
        $this->assertEqualsCanonicalizing(
            [(int) $primaryCityPlan['id'], (int) $stopCityPlan['id']],
            array_map(static fn ($plan) => (int) $plan['id'], $matches)
        );
    }

    public function testExploreMatchesVietnameseCityAlias(): void
    {
        $this->db->table('cities')->insert([
            'geoname_id' => 999990003,
            'name' => 'Beijing',
            'name_vi' => 'Bắc Kinh',
            'ascii_name' => 'Beijing',
            'alternate_names' => 'Peking,Pei-ching',
            'country_code' => 'CN',
            'feature_type' => 'city',
            'latitude' => 39.9075,
            'longitude' => 116.3972,
            'population' => 1000,
        ]);
        $service = new PlanService();
        $plan = $service->create($this->firstUserId(), [
            'title' => 'Khám phá Bắc Kinh',
            'destination' => 'Beijing',
            'destination_city_id' => 999990003,
            'visibility' => 'public',
        ]);

        $matches = $service->explore(['destination' => 'Bắc Kinh']);
        $this->assertSame(
            [(int) $plan['id']],
            array_map(static fn ($row) => (int) $row['id'], $matches)
        );
        $matches = $service->explore(['destination' => 'Pei-ching']);
        $this->assertSame(
            [(int) $plan['id']],
            array_map(static fn ($row) => (int) $row['id'], $matches)
        );
    }

    public function testExploreMatchesFormerProvinceAndItsRegionAndCapitalPlans(): void
    {
        $this->db->table('cities')->insertBatch([
            [
                'geoname_id' => 999990007,
                'name' => 'Dong Thap',
                'name_vi' => 'Đồng Tháp',
                'ascii_name' => 'Dong Thap',
                'alternate_names' => 'Tiền Giang,Tien Giang',
                'country_code' => 'VN',
                'feature_type' => 'region',
                'latitude' => null,
                'longitude' => null,
                'population' => 0,
                'capital_geoname_id' => 999990008,
            ],
            [
                'geoname_id' => 999990008,
                'name' => 'My Tho',
                'name_vi' => 'Mỹ Tho',
                'ascii_name' => 'My Tho',
                'alternate_names' => null,
                'country_code' => 'VN',
                'feature_type' => 'city',
                'latitude' => 10.36,
                'longitude' => 106.36,
                'population' => 1000,
                'capital_geoname_id' => null,
            ],
        ]);
        $service = new PlanService();
        $userId = $this->firstUserId();
        $regionPlan = $service->create($userId, [
            'title' => 'Đồng Tháp',
            'destination' => 'Đồng Tháp',
            'destination_city_id' => 999990007,
            'visibility' => 'public',
        ]);
        $capitalPlan = $service->create($userId, [
            'title' => 'Mỹ Tho',
            'destination' => 'Mỹ Tho',
            'destination_city_id' => 999990008,
            'visibility' => 'public',
        ]);

        $matches = $service->explore(['destination' => 'Tiền Giang']);
        $this->assertEqualsCanonicalizing(
            [(int) $regionPlan['id'], (int) $capitalPlan['id']],
            array_map(static fn ($row) => (int) $row['id'], $matches)
        );
    }

    public function testExploreSupportsExpandedCategoriesAndWeekDuration(): void
    {
        $service = new PlanService();
        $userId = $this->firstUserId();
        $plan = $service->create($userId, [
            'title' => 'Một tuần khám phá',
            'destination' => 'Đà Lạt',
            'type' => 'culture',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-07',
            'visibility' => 'public',
        ]);
        $this->db->table('plans')->where('id', $plan['id'])->update(['est_cost_per_person_day' => 1500000]);

        $matches = $service->explore([
            'type' => 'culture',
            'budget' => 2000000,
            'duration' => '7',
        ]);

        $this->assertSame([(int) $plan['id']], array_map(static fn ($row) => (int) $row['id'], $matches));
        $this->assertSame([], $service->explore(['type' => 'culture', 'duration' => '14']));
    }

    public function testPublicPlanHidesActualCostsAndInviteCodeFromGuests(): void
    {
        $service = new PlanService();
        $userId = $this->firstUserId();
        $plan = $service->create($userId, [
            'title' => 'Plan Premium',
            'destination' => 'Đà Lạt',
            'type' => 'resort',
            'visibility' => 'public',
        ]);
        $locationId = $this->createLocation();
        $item = $service->addItem((int) $plan['routes'][0]['id'], $userId, [
            'location_id' => $locationId,
            'estimated_cost' => 250000,
            'actual_cost' => 400000,
        ]);
        $this->db->table('plans')->where('id', $plan['id'])->update([
            'plan_tier' => 'premium',
            'actual_total_cost' => 400000,
        ]);

        $guest = $service->detail((int) $plan['id'], null);
        $this->assertArrayNotHasKey('invite_code', $guest);
        $this->assertArrayNotHasKey('actual_total_cost', $guest);
        $this->assertArrayNotHasKey('actual_cost', $guest['routes'][0]['items'][0]);
        $guestCost = $service->costSummary((int) $plan['id'], null);
        $this->assertNull($guestCost['actual_total_cost_group']);
        $this->assertNull($guestCost['items'][0]['actual_cost']);
        $this->assertSame('an_uong', $guestCost['items'][0]['category']);

        $owner = $service->detail((int) $plan['id'], $userId);
        $this->assertArrayHasKey('invite_code', $owner);
        $this->assertSame(400000, (int) $owner['routes'][0]['items'][0]['actual_cost']);
        $this->assertSame((int) $item['id'], (int) $owner['routes'][0]['items'][0]['id']);
    }

    public function testSocialActionsAreIdempotentAndSharesOnlyIncrementCount(): void
    {
        $service = new PlanService();
        $userId = $this->firstUserId();
        $plan = $service->create($userId, [
            'title' => 'Plan tương tác',
            'destination' => 'Vũng Tàu',
            'type' => 'resort',
            'visibility' => 'public',
        ]);
        $planId = (int) $plan['id'];

        $firstLike = $service->setInteraction($planId, $userId, 'like', true);
        $againLike = $service->setInteraction($planId, $userId, 'like', true);
        $saved = $service->setInteraction($planId, $userId, 'save', true);
        $this->assertSame(1, $againLike['interactions']['likes']);
        $this->assertTrue($firstLike['liked']);
        $this->assertTrue($saved['saved']);
        $this->assertSame(1, $saved['interactions']['saves']);

        $service->setInteraction($planId, $userId, 'like', false);
        $this->assertSame(0, $service->detail($planId, $userId)['interactions']['likes']);
        $this->assertSame(['shares' => 1], $service->recordShare($planId, null));
        $share = $this->db->table('plan_shares')->where('plan_id', $planId)->get()->getRowArray();
        $this->assertSame('other', $share['channel']);
        $this->assertNull($share['user_id']);
    }

    public function testCopyingPublicPlanCopiesOnlyPlanContentAndResetsPremiumData(): void
    {
        $service = new PlanService();
        $ownerId = $this->firstUserId();
        $this->db->table('users')->where('id', $ownerId)->update(['name' => 'Chủ plan gốc']);
        $copyOwnerId = $this->createUser('copy_' . bin2hex(random_bytes(3)));
        $source = $service->create($ownerId, [
            'title' => 'Lịch trình gốc',
            'destination' => 'Vũng Tàu',
            'description' => 'Mô tả lịch trình',
            'type' => 'resort',
            'visibility' => 'public',
        ]);
        $locationId = $this->createLocation();
        $item = $service->addItem((int) $source['routes'][0]['id'], $ownerId, [
            'location_id' => $locationId,
            'estimated_cost' => 350000,
            'actual_cost' => 900000,
            'is_anchor' => true,
            'note' => 'Ghé buổi sáng',
        ]);
        $this->db->table('plans')->where('id', $source['id'])->update(['plan_tier' => 'premium']);
        $this->db->table('plan_likes')->insert(['user_id' => $ownerId, 'plan_id' => $source['id']]);

        $copy = $service->copyPublicPlan((int) $source['id'], $copyOwnerId);
        $copyPlan = $service->detail($copy['plan_id'], $copyOwnerId);

        $this->assertSame('private', $copyPlan['visibility']);
        $this->assertSame('standard', $copyPlan['plan_tier']);
        $this->assertSame((int) $source['id'], (int) $copyPlan['copied_from_plan_id']);
        $this->assertSame('Chủ plan gốc', $copyPlan['copied_from_owner']['name']);
        $selfCopy = $service->copyPublicPlan((int) $source['id'], $ownerId);
        $selfCopyPlan = $service->detail($selfCopy['plan_id'], $ownerId);
        $this->assertNull($selfCopyPlan['copied_from_owner']);
        $this->assertCount(1, $copyPlan['routes']);
        $this->assertCount(1, $copyPlan['routes'][0]['items']);
        $copiedItem = $copyPlan['routes'][0]['items'][0];
        $this->assertSame(350000, (int) $copiedItem['estimated_cost']);
        $this->assertArrayNotHasKey('actual_cost', $copiedItem);
        $storedCopyItem = $this->db->table('location_items')->select('actual_cost')
            ->where('id', $copiedItem['id'])->get()->getRowArray();
        $this->assertNull($storedCopyItem['actual_cost']);
        $this->assertSame('Ghé buổi sáng', $copiedItem['note']);
        $this->assertSame(0, $copyPlan['interactions']['likes']);

        // Bản sao không chép điểm mốc (đã bỏ) và số liệu quãng đường cũ.
        $storedCopyItem = $this->db->table('location_items')
            ->select('is_anchor, distance_from_prev_m, duration_from_prev_min')
            ->where('id', $copiedItem['id'])->get()->getRowArray();
        $this->assertSame(0, (int) $storedCopyItem['is_anchor']);
        $this->assertNull($storedCopyItem['distance_from_prev_m']);
        $this->assertNull($storedCopyItem['duration_from_prev_min']);
        $this->assertNull($copyPlan['routes'][0]['anchor_item_id']);
    }

    public function testCommentsArePaginatedThreadedAndReportable(): void
    {
        $service = new PlanService();
        $ownerId = $this->firstUserId();
        $otherId = $this->createUser('comment_' . bin2hex(random_bytes(3)));
        $plan = $service->create($ownerId, [
            'title' => 'Plan có bình luận',
            'destination' => 'Đà Lạt',
            'type' => 'resort',
            'visibility' => 'public',
        ]);
        $planId = (int) $plan['id'];
        $firstCommentId = 0;
        for ($i = 1; $i <= 11; $i++) {
            $comment = $service->createComment($planId, $ownerId, 'Bình luận ' . $i);
            if ($i === 1) {
                $firstCommentId = $comment['id'];
            }
        }

        $service->createComment($planId, $otherId, 'Phản hồi', $firstCommentId);
        $firstPage = $service->comments($planId, null, 1);
        $secondPage = $service->comments($planId, null, 2);
        $this->assertCount(10, $firstPage['comments']);
        $this->assertSame(2, $firstPage['pagination']['pages']);
        $this->assertCount(1, $secondPage['comments']);

        $service->deleteComment($firstCommentId, $ownerId);
        $thread = $service->comments($planId, null, 2);
        $this->assertSame('Bình luận đã bị xóa.', $thread['comments'][0]['content']);
        $this->assertCount(1, $thread['comments'][0]['replies']);

        $reportId = $service->reportComment($thread['comments'][0]['replies'][0]['id'], $ownerId, 'spam');
        $this->assertGreaterThan(0, $reportId);
        try {
            $service->reportComment($thread['comments'][0]['replies'][0]['id'], $ownerId, 'spam');
            $this->fail('Không cho gửi lặp báo cáo đang chờ xử lý');
        } catch (Throwable $e) {
            $this->assertSame(409, $e->getCode());
        }
    }

    public function testMineSeparatesListsAndHidesPrivateInteractionData(): void
    {
        $service = new PlanService();
        $userId = $this->createUser('account_' . bin2hex(random_bytes(3)));
        $ownerId = $this->firstUserId();
        $now = date('Y-m-d H:i:s');

        $createdPublic = $service->create($userId, [
            'title' => 'Plan tôi tạo',
            'destination' => 'Đà Lạt',
            'type' => 'resort',
            'visibility' => 'public',
        ]);
        $createdPublicLocation = $this->createLocation('Địa điểm tổng dự tính');
        $service->addItem((int) $createdPublic['routes'][0]['id'], $userId, [
            'location_id' => $createdPublicLocation,
            'estimated_cost' => 125000,
        ]);
        $createdPrivate = $service->create($userId, [
            'title' => 'Plan riêng của tôi',
            'destination' => 'Vũng Tàu',
            'type' => 'resort',
            'visibility' => 'private',
        ]);
        $joinedPublic = $service->create($ownerId, [
            'title' => 'Plan đã tham gia',
            'destination' => 'Hội An',
            'type' => 'resort',
            'visibility' => 'public',
        ]);
        $pendingPrivate = $service->create($ownerId, [
            'title' => 'Plan chờ duyệt',
            'destination' => 'Huế',
            'type' => 'resort',
            'visibility' => 'private',
        ]);
        $savedPrivate = $service->create($ownerId, [
            'title' => 'Plan đã lưu chuyển riêng tư',
            'destination' => 'Nha Trang',
            'type' => 'resort',
            'visibility' => 'private',
        ]);

        $this->db->table('plan_members')->insert([
            'plan_id' => $joinedPublic['id'], 'user_id' => $userId, 'added_by_user_id' => $ownerId,
            'role' => 'thanh_vien', 'status' => 'active', 'joined_at' => $now, 'created_at' => $now,
        ]);
        $this->db->table('plan_members')->insert([
            'plan_id' => $pendingPrivate['id'], 'user_id' => $userId, 'added_by_user_id' => $userId,
            'role' => 'thanh_vien', 'status' => 'pending', 'joined_at' => null,
            'requested_at' => $now, 'created_at' => $now,
        ]);
        $this->db->table('plan_members')->insert([
            'plan_id' => $createdPublic['id'], 'user_id' => $ownerId, 'added_by_user_id' => $ownerId,
            'role' => 'thanh_vien', 'status' => 'pending', 'joined_at' => null,
            'requested_at' => $now, 'created_at' => $now,
        ]);
        foreach ([$joinedPublic['id'], $savedPrivate['id']] as $planId) {
            $this->db->table('plan_saves')->insert([
                'plan_id' => $planId, 'user_id' => $userId, 'created_at' => $now,
            ]);
        }
        $this->db->table('plan_likes')->insert(['plan_id' => $createdPrivate['id'], 'user_id' => $userId, 'created_at' => $now]);
        $this->db->table('plan_likes')->insert(['plan_id' => $savedPrivate['id'], 'user_id' => $userId, 'created_at' => $now]);

        $lists = $service->mine($userId);
        $this->assertCount(2, $lists['created']);
        $this->assertCount(1, $lists['joined']);
        $this->assertCount(1, $lists['pending']);
        $this->assertCount(2, $lists['saved']);
        $createdPublicSummary = array_values(array_filter(
            $lists['created'],
            static fn ($row) => (int) $row['id'] === (int) $createdPublic['id']
        ))[0];
        $this->assertSame(125000, (int) $createdPublicSummary['estimated_total_cost']);
        $createdPrivateSummary = array_values(array_filter(
            $lists['created'],
            static fn ($row) => (int) $row['id'] === (int) $createdPrivate['id']
        ))[0];
        $savedPrivateSummary = array_values(array_filter(
            $lists['saved'],
            static fn ($row) => (int) $row['id'] === (int) $savedPrivate['id']
        ))[0];
        $this->assertNotEmpty($createdPublicSummary['pending_requests']);
        $this->assertArrayNotHasKey('interactions', $createdPrivateSummary);
        $this->assertSame(1, $createdPrivateSummary['active_member_count']);
        $this->assertArrayNotHasKey('invite_code', $lists['pending'][0]);
        $this->assertArrayNotHasKey('actual_total_cost', $savedPrivateSummary);
        $this->assertFalse($savedPrivateSummary['is_available']);

        $result = $service->setInteraction((int) $savedPrivate['id'], $userId, 'save', false);
        $this->assertFalse($result['saved']);
        $this->assertSame(0, $this->db->table('plan_saves')
            ->where('plan_id', $savedPrivate['id'])->where('user_id', $userId)->countAllResults());
    }

    public function testInviteRequestsApprovalExpenseSharesAndLeaving(): void
    {
        $service = new PlanService();
        $ownerId = $this->firstUserId();
        $memberId = $this->createUser('member_' . bin2hex(random_bytes(3)));
        $plan = $service->create($ownerId, [
            'title' => 'Plan mời thành viên',
            'destination' => 'Vũng Tàu',
            'type' => 'resort',
            'visibility' => 'private',
        ]);
        $locationId = $this->createLocation();
        $item = $service->addItem((int) $plan['routes'][0]['id'], $ownerId, [
            'location_id' => $locationId,
            'estimated_cost' => 100000,
        ]);
        $this->db->table('plans')->where('id', $plan['id'])->update(['plan_tier' => 'premium']);

        $preview = $service->previewInvite($plan['invite_code'], $memberId);
        $this->assertSame((int) $plan['id'], $preview['id']);
        $this->assertArrayNotHasKey('invite_code', $preview);
        $this->assertSame('pending', $service->requestToJoin(strtolower($plan['invite_code']), $memberId)['status']);
        $this->assertSame('pending', $service->previewInvite($plan['invite_code'], $memberId)['membership_status']);
        $this->assertNotEmpty($service->mine($ownerId)['created'][0]['pending_requests']);

        $request = $this->db->table('plan_members')->where('plan_id', $plan['id'])
            ->where('user_id', $memberId)->get()->getRowArray();
        $service->approveMemberRequest((int) $plan['id'], (int) $request['id'], $ownerId);
        $this->assertSame('active', $service->previewInvite($plan['invite_code'], $memberId)['membership_status']);
        $share = $this->db->table('expense_shares')->where('plan_member_id', $request['id'])
            ->where('location_item_id', $item['id'])->get()->getRowArray();
        $this->assertNotNull($share);
        $this->assertSame('unpaid', $share['status']);

        $this->db->table('expense_shares')->where('id', $share['id'])->update(['status' => 'partial']);
        $leave = $service->leavePlan((int) $plan['id'], $memberId);
        $this->assertTrue($leave['preserved_expenses']);
        $this->assertSame(1, $this->db->table('expense_shares')->where('id', $share['id'])->countAllResults());

        try {
            $service->leavePlan((int) $plan['id'], $ownerId);
            $this->fail('Trưởng nhóm không được rời plan');
        } catch (Throwable $e) {
            $this->assertSame(403, $e->getCode());
        }

        $secondMemberId = $this->createUser('second_' . bin2hex(random_bytes(3)));
        $service->requestToJoin($plan['invite_code'], $secondMemberId);
        $secondRequest = $this->db->table('plan_members')->where('plan_id', $plan['id'])
            ->where('user_id', $secondMemberId)->get()->getRowArray();
        $service->rejectMemberRequest((int) $plan['id'], (int) $secondRequest['id'], $ownerId);
        $this->assertSame('rejected', $this->db->table('plan_members')->select('status')
            ->where('id', $secondRequest['id'])->get()->getRowArray()['status']);
        $service->requestToJoin($plan['invite_code'], $secondMemberId);
        $service->cancelJoinRequest((int) $plan['id'], $secondMemberId);
        $this->assertSame('cancelled', $this->db->table('plan_members')->select('status')
            ->where('id', $secondRequest['id'])->get()->getRowArray()['status']);

        $service->requestToJoin($plan['invite_code'], $secondMemberId);
        $service->approveMemberRequest((int) $plan['id'], (int) $secondRequest['id'], $ownerId);
        $membersView = $service->members((int) $plan['id'], $ownerId);
        $this->assertCount(2, $membersView['members']);

        $secondShare = $this->db->table('expense_shares')->where('plan_member_id', $secondRequest['id'])
            ->where('location_item_id', $item['id'])->get()->getRowArray();
        $this->assertNotNull($secondShare);
        $secondSummary = array_values(array_filter(
            $membersView['members'],
            static fn ($row) => (int) $row['id'] === (int) $secondRequest['id']
        ))[0];
        $this->assertTrue($secondSummary['has_unsettled_costs']);

        $memberOnlyView = $service->members((int) $plan['id'], $secondMemberId);
        $this->assertSame([], $memberOnlyView['pending']);

        $removeEmpty = $service->removeMember((int) $plan['id'], (int) $secondRequest['id'], $ownerId);
        $this->assertFalse($removeEmpty['preserved_expenses']);
        $this->assertSame('removed', $this->db->table('plan_members')->select('status')
            ->where('id', $secondRequest['id'])->get()->getRowArray()['status']);
        $this->assertSame(0, $this->db->table('expense_shares')
            ->where('plan_member_id', $secondRequest['id'])->countAllResults());

        $ownerRow = $this->db->table('plan_members')->where('plan_id', $plan['id'])
            ->where('user_id', $ownerId)->get()->getRowArray();
        try {
            $service->removeMember((int) $plan['id'], (int) $ownerRow['id'], $ownerId);
            $this->fail('Không được xóa trưởng nhóm khỏi plan');
        } catch (Throwable $e) {
            $this->assertSame(403, $e->getCode());
        }
    }

    private function firstUserId(): int
    {
        $row = $this->db->table('users')->select('id')->orderBy('id', 'asc')->get()->getRowArray();

        return (int) ($row['id'] ?? $this->createUser('owner_' . bin2hex(random_bytes(3))));
    }

    private function createLocation(): int
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('locations')->insert([
            'provider' => 'google',
            'provider_place_id' => 'test-' . bin2hex(random_bytes(5)),
            'name' => 'Địa điểm thử nghiệm',
            'address' => 'Vũng Tàu',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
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
