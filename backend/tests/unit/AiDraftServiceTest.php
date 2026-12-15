<?php

use App\Models\AiConversationModel;
use App\Models\AiDraftModel;
use App\Services\AiDraftException;
use App\Services\AiDraftService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AiDraftServiceTest extends CIUnitTestCase
{
    public function testUserCannotReadAnotherUsersSavedDraft(): void
    {
        $drafts = $this->getMockBuilder(AiDraftModel::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['find'])
            ->getMock();
        $drafts->expects($this->once())
            ->method('find')
            ->with(17)
            ->willReturn([
                'id' => 17,
                'user_id' => 2,
                'status' => 'saved',
            ]);

        $service = new AiDraftService(
            $drafts,
            $this->getMockBuilder(AiConversationModel::class)->disableOriginalConstructor()->getMock()
        );

        try {
            $service->show(1, 17);
            $this->fail('Người dùng khác không được đọc lịch trình đã lưu.');
        } catch (AiDraftException $exception) {
            $this->assertSame(404, $exception->httpStatus());
        }
    }
}
