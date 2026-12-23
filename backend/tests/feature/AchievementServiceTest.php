<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AchievementService;
use App\Services\CreditService;
use Tests\Support\DatabaseTestCase;

final class AchievementServiceTest extends DatabaseTestCase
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

    public function testAchievementStarsGrantOneCreditAtEveryTenStarMilestoneWithoutBeingSpent(): void
    {
        $userId = $this->createUser('achievement_' . bin2hex(random_bytes(4)));
        $achievements = new AchievementService();
        $credits = new CreditService();

        $achievements->awardUnique($userId, 'test_award', 'test:9', 9);
        $this->assertSame(0, $credits->balance($userId));

        $achievements->awardUnique($userId, 'test_award', 'test:10', 1);
        $this->assertSame(1, $credits->balance($userId));

        $achievements->awardUnique($userId, 'test_award', 'test:30', 20);
        $achievements->awardUnique($userId, 'test_award', 'test:30', 20);

        $summary = $achievements->summary($userId);
        $this->assertSame(30, $summary['stars']);
        $this->assertSame(3, $summary['progress']['credit_milestones']);
        $this->assertSame(3, $credits->balance($userId));
        $this->assertSame(3, $this->db->table('credit_ledger')
            ->where('user_id', $userId)->where('type', 'adjust')->countAllResults());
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
