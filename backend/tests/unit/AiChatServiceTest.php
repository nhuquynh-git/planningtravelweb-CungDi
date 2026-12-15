<?php

use App\Services\AiChatException;
use App\Services\AiChatService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AiChatServiceTest extends CIUnitTestCase
{
    public function testNormalizesVietnameseMultilineConversation(): void
    {
        $conversation = (new AiChatService())->normalizeConversation(
            "  Lên lịch Đà Lạt\n3 ngày 2 đêm  ",
            [
                ['role' => 'user', 'content' => 'Tôi muốn đi Đà Lạt.'],
                ['role' => 'assistant', 'content' => 'Bạn đi mấy ngày?'],
            ]
        );

        $this->assertSame("Lên lịch Đà Lạt\n3 ngày 2 đêm", $conversation['message']);
        $this->assertCount(2, $conversation['history']);
    }

    public function testAcceptsAssistantReplyLongerThanUserMessageLimit(): void
    {
        $assistantReply = str_repeat('a', 2001);
        $conversation = (new AiChatService())->normalizeConversation(
            'Câu hỏi tiếp theo',
            [
                ['role' => 'user', 'content' => 'Lên lịch Đà Lạt.'],
                ['role' => 'assistant', 'content' => $assistantReply],
            ]
        );

        $this->assertSame($assistantReply, $conversation['history'][1]['content']);
    }

    public function testAcceptsNamespacedRouterModelId(): void
    {
        $isValidModelId = new ReflectionMethod(AiChatService::class, 'isValidModelId');
        $isValidModelId->setAccessible(true);

        $this->assertTrue($isValidModelId->invoke(new AiChatService(), 'gemini/gemini-4-hydrogen'));
        $this->assertFalse($isValidModelId->invoke(new AiChatService(), 'gemini/gemini 4'));
    }

    public function testRejectsBlankMessage(): void
    {
        try {
            (new AiChatService())->normalizeConversation(" \n ", []);
            $this->fail('Câu hỏi rỗng phải bị từ chối.');
        } catch (AiChatException $exception) {
            $this->assertSame(400, $exception->httpStatus());
        }
    }

    public function testRejectsOversizedMessageAndInvalidHistoryOrder(): void
    {
        $service = new AiChatService();

        try {
            $service->normalizeConversation(str_repeat('a', 2001), []);
            $this->fail('Câu hỏi quá dài phải bị từ chối.');
        } catch (AiChatException $exception) {
            $this->assertSame(400, $exception->httpStatus());
        }

        try {
            $service->normalizeConversation('Câu hỏi tiếp', [
                ['role' => 'user', 'content' => str_repeat('u', 2001)],
                ['role' => 'assistant', 'content' => 'Câu trả lời.'],
            ]);
            $this->fail('Tin nhắn người dùng trong lịch sử quá dài phải bị từ chối.');
        } catch (AiChatException $exception) {
            $this->assertSame(400, $exception->httpStatus());
        }

        try {
            $service->normalizeConversation('Câu hỏi', [
                ['role' => 'assistant', 'content' => 'Sai vai trò đầu tiên.'],
            ]);
            $this->fail('Lịch sử sai thứ tự phải bị từ chối.');
        } catch (AiChatException $exception) {
            $this->assertSame(400, $exception->httpStatus());
        }
    }

    public function testRejectsHistoryBeyondConversationBudget(): void
    {
        $history = [];
        for ($turn = 0; $turn < 5; $turn++) {
            $history[] = ['role' => 'user', 'content' => str_repeat('u', 1000)];
            $history[] = ['role' => 'assistant', 'content' => str_repeat('a', 1000)];
        }

        try {
            (new AiChatService())->normalizeConversation('Câu hỏi mới', $history);
            $this->fail('Lịch sử vượt giới hạn tổng phải bị từ chối.');
        } catch (AiChatException $exception) {
            $this->assertSame(400, $exception->httpStatus());
        }
    }

    public function testMapsRouterCredentialAccessModelAndQuotaErrors(): void
    {
        $service = new AiChatService();
        $providerException = new ReflectionMethod(AiChatService::class, 'providerException');
        $providerException->setAccessible(true);

        $cases = [
            [
                401,
                '{"error":{"message":"Invalid API key."}}',
                'API key 9Router không hợp lệ. Vui lòng kiểm tra cấu hình backend.',
                502,
            ],
            [
                403,
                '{"error":{"message":"Model access denied."}}',
                '9Router từ chối quyền truy cập model hoặc provider đã chọn.',
                502,
            ],
            [
                404,
                '{"error":{"message":"Model not found."}}',
                'Model không được 9Router cung cấp. Vui lòng kiểm tra AI_CHAT_MODEL.',
                502,
            ],
            [
                400,
                '{"error":{"message":"Invalid request."}}',
                '9Router không chấp nhận yêu cầu. Vui lòng kiểm tra model và cấu hình.',
                502,
            ],
            [
                429,
                '{"error":{"status":"RESOURCE_EXHAUSTED"}}',
                '9Router hoặc provider đã hết hạn mức/đang quá tải. Vui lòng thử lại sau.',
                429,
            ],
            [
                503,
                '{"error":{"code":503,"message":"This model is currently experiencing high demand.","status":"UNAVAILABLE"}}',
                'Mô hình AI đang quá tải tạm thời. Vui lòng đợi khoảng 30 giây rồi thử lại.',
                503,
            ],
        ];

        foreach ($cases as [$status, $body, $expectedMessage, $expectedStatus]) {
            $exception = $providerException->invoke($service, $status, $body);
            $this->assertSame($expectedMessage, $exception->getMessage());
            $this->assertSame($expectedStatus, $exception->httpStatus());
        }
    }
}
