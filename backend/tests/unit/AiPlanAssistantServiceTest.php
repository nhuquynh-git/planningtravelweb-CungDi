<?php

use App\Libraries\AiGatewayInterface;
use App\Services\AiPlanAssistantService;
use App\Services\AiServiceException;
use App\Services\PlanService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AiPlanAssistantServiceTest extends CIUnitTestCase
{
    public function testValidatesProposalAgainstExistingStopsAndApprovedCatalog(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(string $model, array $messages, int $maxTokens, string $modelSetting): string
            {
                return '';
            }
        });

        $proposal = $service->validateProposal([
            'days' => [[
                'day_number' => 1,
                'items' => [
                    [
                        'item_id' => 100,
                        'location_id' => 10,
                        'category' => 'an_uong',
                        'estimated_cost' => 80000,
                        'time' => '12:00',
                        'note' => null,
                    ],
                    [
                        'item_id' => null,
                        'location_id' => 20,
                        'category' => 'vui_choi',
                        'estimated_cost' => 50000,
                        'time' => '14:00',
                        'note' => 'Gợi ý tham khảo',
                    ],
                ],
            ]],
            'removed_item_ids' => [101],
        ], [
            'routes' => [[
                'id' => 1,
                'day_number' => 1,
                'items' => [
                    [
                        'id' => 100,
                        'location_id' => 10,
                        'category' => 'an_uong',
                        'estimated_cost' => 60000,
                        'scheduled_time' => '2026-12-20 11:00:00',
                        'note' => null,
                    ],
                    [
                        'id' => 101,
                        'location_id' => 11,
                        'category' => 'ca_phe',
                        'estimated_cost' => 30000,
                        'scheduled_time' => null,
                        'note' => null,
                    ],
                ],
            ]],
        ], [
            ['id' => 20, 'name' => 'Vườn hoa', 'address' => 'Đà Lạt'],
        ]);

        $this->assertSame([101], $proposal['removed_item_ids']);
        $this->assertSame(100, $proposal['days'][0]['items'][0]['item_id']);
        $this->assertSame(20, $proposal['days'][0]['items'][1]['location_id']);
    }

    public function testRejectsUnapprovedLocationIdsAndUnaccountedExistingStops(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(string $model, array $messages, int $maxTokens, string $modelSetting): string
            {
                return '';
            }
        });
        $context = [
            'routes' => [[
                'id' => 1,
                'day_number' => 1,
                'items' => [[
                    'id' => 100,
                    'location_id' => 10,
                    'category' => 'an_uong',
                    'estimated_cost' => 60000,
                    'scheduled_time' => null,
                    'note' => null,
                ]],
            ]],
        ];
        $baseProposal = [
            'days' => [[
                'day_number' => 1,
                'items' => [[
                    'item_id' => null,
                    'location_id' => 99,
                    'category' => 'vui_choi',
                    'estimated_cost' => 0,
                    'time' => null,
                    'note' => null,
                ]],
            ]],
            'removed_item_ids' => [],
        ];

        try {
            $service->validateProposal($baseProposal, $context, []);
            $this->fail('AI không được chọn địa điểm ngoài danh bạ đã duyệt.');
        } catch (AiServiceException $exception) {
            $this->assertSame(502, $exception->httpStatus());
        }

        $baseProposal['days'][0]['items'] = [];
        try {
            $service->validateProposal($baseProposal, $context, []);
            $this->fail('AI phải nêu rõ giữ hoặc xóa mọi địa điểm hiện có.');
        } catch (AiServiceException $exception) {
            $this->assertSame(502, $exception->httpStatus());
        }
    }

    public function testRejectsPlanAssistantAccessWhenUserCannotEditPlan(): void
    {
        $plans = $this->createMock(PlanService::class);
        $plans->method('detail')->willReturn(['id' => 5, 'can_edit' => false]);
        $service = new AiPlanAssistantService(
            null,
            null,
            null,
            null,
            $plans
        );

        try {
            $service->load(5, 12);
            $this->fail('Thành viên không phải Trưởng nhóm không được mở trợ lý chỉnh plan.');
        } catch (AiServiceException $exception) {
            $this->assertSame(403, $exception->httpStatus());
        }
    }
}
