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

    public function testSmartPlanAllowsFiveSuccessfulLifetimeUsesPerAccount(): void
    {
        $userId = $this->firstUserId();
        $quota = new AiUsageQuotaService($this->db);

        for ($index = 0; $index < 5; $index++) {
            $this->assertSame(
                $index + 1,
                $quota->withSmartPlanQuota($userId, static fn (): int => $index + 1)
            );
        }

        try {
            $quota->withSmartPlanQuota($userId, static fn (): bool => true);
            $this->fail('Smart Plan phải chặn lần sử dụng thứ 6 của tài khoản.');
        } catch (AiServiceException $exception) {
            $this->assertSame(429, $exception->httpStatus());
            $this->assertFalse($exception->isRetryable());
        }

        $user = $this->db->table('users')->select('smart_plan_uses')->where('id', $userId)->get()->getRowArray();
        $count = $this->db->table('ai_usage_daily')
            ->where('user_id', $userId)
            ->where('kind', 'draft')
            ->get()
            ->getRowArray();
        $this->assertSame(5, (int) ($user['smart_plan_uses'] ?? 0));
        $this->assertSame(5, (int) ($count['count'] ?? 0));
    }

    public function testFailedSmartPlanGenerationDoesNotConsumeALifetimeUse(): void
    {
        $userId = $this->firstUserId();
        $quota = new AiUsageQuotaService($this->db);

        try {
            $quota->withSmartPlanQuota($userId, static function (): never {
                throw new \RuntimeException('AI generation failed.');
            });
            $this->fail('Phải giữ nguyên lỗi phát sinh trong quá trình tạo lịch trình.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('AI generation failed.', $exception->getMessage());
        }

        $user = $this->db->table('users')->select('smart_plan_uses')->where('id', $userId)->get()->getRowArray();
        $count = $this->db->table('ai_usage_daily')
            ->where('user_id', $userId)
            ->where('kind', 'draft')
            ->countAllResults();
        $this->assertSame(0, (int) ($user['smart_plan_uses'] ?? 0));
        $this->assertSame(0, $count);
    }

    public function testSmartPlanQuotaReportsRemainingUses(): void
    {
        $userId = $this->firstUserId();
        $quota = new AiUsageQuotaService($this->db);

        $this->assertSame(
            ['used' => 0, 'limit' => 5, 'remaining' => 5],
            $quota->getSmartPlanQuota($userId)
        );

        $this->db->table('users')->where('id', $userId)->update(['smart_plan_uses' => 3]);
        $this->assertSame(
            ['used' => 3, 'limit' => 5, 'remaining' => 2],
            $quota->getSmartPlanQuota($userId)
        );
    }

    public function testSuccessfulSmartPlanResultIncludesUpdatedQuota(): void
    {
        $userId = $this->firstUserId();
        $quota = new AiUsageQuotaService($this->db);

        $result = $quota->withSmartPlanQuota($userId, static fn (): array => ['itinerary' => []]);

        $this->assertSame(
            ['used' => 1, 'limit' => 5, 'remaining' => 4],
            $result['quota']
        );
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
