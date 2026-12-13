<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AdminPlanService;
use App\Services\CreditService;
use App\Services\PlanService;
use Tests\Support\DatabaseTestCase;

/** Kiểm tra số dư, lịch sử lượt (SCRUM-197) và hoàn lượt khi ẩn plan Premium (SCRUM-199). */
final class CreditAndModerationTest extends DatabaseTestCase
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

    public function testHistoryListsPurchaseConsumeAndRefundEntriesWithPagination(): void
    {
        $ownerId = $this->createUser('credit_owner_' . bin2hex(random_bytes(3)), 'user');
        $adminId = $this->createUser('credit_admin_' . bin2hex(random_bytes(3)), 'admin');

        $credits   = new CreditService();
        $plans     = new PlanService();
        $adminPlan = new AdminPlanService($credits);

        $purchase = $credits->purchase($ownerId, 'credits_10', 'momo');
        $this->assertSame(10, $purchase['balance']);

        $premiumPlan = $plans->create($ownerId, [
            'title'       => 'Đà Lạt Premium',
            'destination' => 'Đà Lạt',
            'type'        => 'nghi_duong',
            'plan_tier'   => 'premium',
            'visibility'  => 'public',
        ]);
        $this->assertSame(9, $credits->balance($ownerId));

        $standardPlan = $plans->create($ownerId, [
            'title'       => 'Vũng Tàu Standard',
            'destination' => 'Vũng Tàu',
            'type'        => 'nghi_duong',
            'plan_tier'   => 'standard',
            'visibility'  => 'public',
        ]);
        $upgrade = $plans->upgradeToPremium((int) $standardPlan['id'], $ownerId);
        $this->assertSame(8, $upgrade['balance']);

        $hidePremium = $adminPlan->hidePlan((int) $premiumPlan['id'], $adminId, 'Vi phạm nội dung');
        $this->assertTrue($hidePremium['refunded']);
        $this->assertSame(9, $hidePremium['balance']);

        $page1 = $credits->history($ownerId, 1, 2);
        $page2 = $credits->history($ownerId, 2, 2);

        $this->assertSame(9, $page1['balance']);
        $this->assertSame(4, $page1['pagination']['total']);
        $this->assertSame(2, $page1['pagination']['pages']);
        $this->assertCount(2, $page1['items']);
        $this->assertCount(2, $page2['items']);

        $types = array_column(array_merge($page1['items'], $page2['items']), 'type');
        $this->assertEqualsCanonicalizing(['purchase', 'consume_create', 'consume_upgrade', 'refund'], $types);
    }

    public function testHidePlanRefundsPremiumOnceAndSkipsStandardPlan(): void
    {
        $ownerId = $this->createUser('mod_owner_' . bin2hex(random_bytes(3)), 'user');
        $adminId = $this->createUser('mod_admin_' . bin2hex(random_bytes(3)), 'admin');

        $credits   = new CreditService();
        $plans     = new PlanService();
        $adminPlan = new AdminPlanService($credits);

        $credits->purchase($ownerId, 'credits_1', 'bank');

        $standardPlan = $plans->create($ownerId, [
            'title'       => 'Standard thường',
            'destination' => 'Huế',
            'type'        => 'culture',
            'plan_tier'   => 'standard',
            'visibility'  => 'public',
        ]);
        $hideStandard = $adminPlan->hidePlan((int) $standardPlan['id'], $adminId);
        $this->assertFalse($hideStandard['refunded']);
        $this->assertNull($hideStandard['balance']);
        $this->assertSame(1, $credits->balance($ownerId));

        $premiumPlan = $plans->create($ownerId, [
            'title'       => 'Premium bị ẩn',
            'destination' => 'Phú Quốc',
            'type'        => 'nghi_duong',
            'plan_tier'   => 'premium',
            'visibility'  => 'public',
        ]);
        $this->assertSame(0, $credits->balance($ownerId));

        // Ẩn lần 1: hoàn 1 lượt + tạo thông báo credit_refunded.
        $firstHide = $adminPlan->hidePlan((int) $premiumPlan['id'], $adminId, 'Ảnh không hợp lệ');
        $this->assertTrue($firstHide['refunded']);
        $this->assertSame(1, $firstHide['balance']);

        $notif = $this->db->table('notifications')
            ->where('recipient_id', $ownerId)
            ->where('type', 'credit_refunded')
            ->where('plan_id', $premiumPlan['id'])
            ->get()->getRowArray();
        $this->assertNotNull($notif);

        // Khôi phục rồi ẩn lần 2: KHÔNG hoàn lượt lần thứ hai.
        $adminPlan->restorePlan((int) $premiumPlan['id']);
        $secondHide = $adminPlan->hidePlan((int) $premiumPlan['id'], $adminId);
        $this->assertFalse($secondHide['refunded']);
        $this->assertNull($secondHide['balance']);
        $this->assertSame(1, $credits->balance($ownerId));

        $refundCount = $this->db->table('credit_ledger')
            ->where('plan_id', $premiumPlan['id'])
            ->where('type', 'refund')
            ->countAllResults();
        $this->assertSame(1, $refundCount);
    }

    private function createUser(string $username, string $role): int
    {
        $this->db->table('users')->insert([
            'username'   => $username,
            'role'       => $role,
            'active'     => 1,
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }
}
