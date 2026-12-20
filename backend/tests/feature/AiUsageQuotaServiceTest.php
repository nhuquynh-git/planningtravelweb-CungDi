<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AiServiceException;
use App\Services\AiUsageQuotaService;
use App\Services\PlanService;
use Tests\Support\DatabaseTestCase;

final class AiUsageQuotaServiceTest extends DatabaseTestCase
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

    public function testSmartPlanAllowsFiveUsesPerDayAndAdminsHaveNoLimit(): void
    {
        $userId = $this->firstUserId();
        $quota = new AiUsageQuotaService($this->db);

        for ($index = 0; $index < 5; $index++) {
            $quota->consumeSmartPlan($userId, false);
        }

        try {
            $quota->consumeSmartPlan($userId, false);
            $this->fail('Smart Plan phải chặn lần sử dụng thứ 6 trong ngày.');
        } catch (AiServiceException $exception) {
            $this->assertSame(429, $exception->httpStatus());
        }

        for ($index = 0; $index < 10; $index++) {
            $quota->consumeSmartPlan($userId, true);
        }

        $count = $this->db->table('ai_usage_daily')
            ->where('user_id', $userId)
            ->where('kind', 'draft')
            ->get()
            ->getRowArray();
        $this->assertSame(5, (int) ($count['count'] ?? 0));
    }

    public function testPlanAssistantKeeps15PerDayAnd40PerPlanLimits(): void
    {
        $userId = $this->firstUserId();
        $quota = new AiUsageQuotaService($this->db);
        $planId = $this->createPlan($userId);

        for ($index = 0; $index < 15; $index++) {
            $this->consumeAssistantInTransaction($quota, $userId, $planId);
        }

        try {
            $this->consumeAssistantInTransaction($quota, $userId, $planId);
            $this->fail('Trợ lý AI trong plan phải chặn tin thứ 16 trong ngày.');
        } catch (AiServiceException $exception) {
            $this->assertSame(429, $exception->httpStatus());
        }

        $secondPlanId = $this->createPlan($userId);
        $this->db->table('plans')->where('id', $secondPlanId)->update(['ai_messages_used' => 39]);
        $this->consumeAssistantInTransaction($quota, $userId, $secondPlanId);

        try {
            $this->consumeAssistantInTransaction($quota, $userId, $secondPlanId);
            $this->fail('Trợ lý AI trong plan phải chặn khi đã dùng hết 40 tin.');
        } catch (AiServiceException $exception) {
            $this->assertSame(429, $exception->httpStatus());
        }

        $used = $this->db->table('plans')->select('ai_messages_used')
            ->where('id', $secondPlanId)->get()->getRowArray();
        $this->assertSame(40, (int) ($used['ai_messages_used'] ?? 0));
    }

    private function consumeAssistantInTransaction(
        AiUsageQuotaService $quota,
        int $userId,
        int $planId
    ): void {
        $this->db->transBegin();
        try {
            $quota->consumePlanAssistant($userId, $planId);
            $this->db->transCommit();
        } catch (\Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    private function createPlan(int $userId): int
    {
        $plan = (new PlanService())->create($userId, [
            'title' => 'Plan AI thử nghiệm',
            'destination' => 'Đà Lạt',
            'type' => 'resort',
            'visibility' => 'private',
        ]);

        return (int) $plan['id'];
    }

    private function firstUserId(): int
    {
        $row = $this->db->table('users')->select('id')->orderBy('id', 'asc')->get()->getRowArray();

        return (int) ($row['id'] ?? 0);
    }
}
