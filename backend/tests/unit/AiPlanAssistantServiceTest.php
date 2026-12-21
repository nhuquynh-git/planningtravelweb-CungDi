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

    public function testSystemInstructionRequiresConfirmationForPlanChanges(): void
    {
        $prompt = (new ReflectionClass(AiPlanAssistantService::class))
            ->getReflectionConstant('SYSTEM_INSTRUCTION')
            ->getValue();

        $this->assertStringContainsString('Chỉ trưởng nhóm xác nhận nút Áp dụng mới ghi thay đổi.', $prompt);
        $this->assertStringContainsString('"proposal":{"operations":[...]}', $prompt);
        $this->assertStringContainsString('Chỉ dùng dữ liệu plan, lịch trình và danh sách approved_public_locations', $prompt);
        $this->assertStringContainsString('không khẳng định plan đã được cập nhật', $prompt);
        $this->assertStringContainsString('approved_public_locations', $prompt);
        $this->assertStringContainsString('search_query', $prompt);
        $this->assertStringContainsString('bảng Markdown 2 cột', $prompt);
        $this->assertStringContainsString('cột đầu là "Giờ", cột sau là "Địa điểm"', $prompt);
    }

    public function testManualCoordinatesMustAppearInTheUserMessage(): void
    {
        $service = new AiPlanAssistantService();
        $method = new ReflectionMethod(AiPlanAssistantService::class, 'coordinatesWereProvided');
        $this->assertTrue($method->invoke($service, ['lat' => 10.762622, 'lng' => 106.660172], 'Thêm địa điểm 10.762622, 106.660172'));
        $this->assertFalse($method->invoke($service, ['lat' => 10.762622, 'lng' => 106.660172], 'Thêm một địa điểm ở trung tâm'));
    }

    public function testAcceptsLongAssistantReply(): void
    {
        $service = new AiPlanAssistantService();
        $normalizeReply = new ReflectionMethod(AiPlanAssistantService::class, 'normalizeReply');

        $reply = str_repeat('Gợi ý lịch trình. ', 40);
        $this->assertSame(trim($reply), $normalizeReply->invoke($service, $reply));
    }
}
