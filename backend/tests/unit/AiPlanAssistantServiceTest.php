<?php

use App\Services\AiPlanAssistantService;
use App\Services\AiServiceException;
use App\Services\PlanService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AiPlanAssistantServiceTest extends CIUnitTestCase
{
    public function testStandardPlanCannotUsePlanAssistant(): void
    {
        $plans = $this->createMock(PlanService::class);
        $plans->method('detail')->willReturn([
            'id' => 5,
            'plan_tier' => 'standard',
            'can_edit' => true,
        ]);
        $service = new AiPlanAssistantService(null, null, null, $plans);

        try {
            $service->load(5, 12);
            $this->fail('Plan Standard phải bị từ chối dùng trợ lý AI.');
        } catch (AiServiceException $exception) {
            $this->assertSame(403, $exception->httpStatus());
            $this->assertSame('Chỉ plan Premium mới được sử dụng trợ lý AI.', $exception->getMessage());
        }
    }

    public function testPremiumPlanAssistantRequiresLeaderPermission(): void
    {
        $plans = $this->createMock(PlanService::class);
        $plans->method('detail')->willReturn([
            'id' => 5,
            'plan_tier' => 'premium',
            'can_edit' => false,
        ]);
        $service = new AiPlanAssistantService(null, null, null, $plans);

        try {
            $service->load(5, 12);
            $this->fail('Thành viên không phải Trưởng nhóm không được mở trợ lý plan.');
        } catch (AiServiceException $exception) {
            $this->assertSame(403, $exception->httpStatus());
            $this->assertSame('Chỉ Trưởng nhóm mới được trò chuyện với AI trong plan.', $exception->getMessage());
        }
    }

    public function testSystemInstructionIsConversationOnly(): void
    {
        $prompt = (new ReflectionClass(AiPlanAssistantService::class))
            ->getReflectionConstant('SYSTEM_INSTRUCTION')
            ->getValue();

        $this->assertStringContainsString('Không thay đổi, tạo, xóa hoặc áp dụng dữ liệu plan.', $prompt);
        $this->assertStringContainsString('Chỉ dùng dữ liệu plan và lịch trình được cung cấp', $prompt);
        $this->assertStringContainsString('Không nói rằng đã cập nhật plan.', $prompt);
        $this->assertStringContainsString('bảng Markdown 2 cột', $prompt);
        $this->assertStringContainsString('cột đầu là "Giờ", cột sau là "Địa điểm"', $prompt);
        $this->assertStringNotContainsString('ai_proposals', $prompt);
    }

    public function testAcceptsLongAssistantReply(): void
    {
        $service = new AiPlanAssistantService();
        $normalizeReply = new ReflectionMethod(AiPlanAssistantService::class, 'normalizeReply');

        $reply = str_repeat('Gợi ý lịch trình. ', 40);
        $this->assertSame(trim($reply), $normalizeReply->invoke($service, $reply));
    }
}
