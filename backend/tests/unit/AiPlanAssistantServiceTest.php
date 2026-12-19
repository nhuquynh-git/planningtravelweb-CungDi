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
    public function testPromptUsesValidJsonForNullableProposal(): void
    {
        $prompt = (new ReflectionClass(AiPlanAssistantService::class))
            ->getReflectionConstant('SYSTEM_INSTRUCTION')
            ->getValue();

        $this->assertStringNotContainsString('"proposal": null | {', $prompt);
        $this->assertStringContainsString('"proposal": {', $prompt);
        $this->assertStringContainsString('đặt proposal thành null', $prompt);
        $this->assertStringContainsString('Với yêu cầu tối ưu chung', $prompt);
        $this->assertStringContainsString('Nêu tên từng địa điểm và lý do trong reply', $prompt);
    }

    public function testStructuredResponseSchemaRequiresAssistantEnvelope(): void
    {
        $format = (new ReflectionClass(AiPlanAssistantService::class))
            ->getReflectionConstant('RESPONSE_FORMAT')
            ->getValue();
        $schema = $format['json_schema']['schema'];

        $this->assertSame('json_schema', $format['type']);
        $this->assertSame(['reply', 'proposal'], $schema['required']);
        $this->assertFalse($schema['additionalProperties']);
    }

    public function testStructuredResponseSchemaRequiresExactlyThePlansDays(): void
    {
        $service = new AiPlanAssistantService();
        $formatForDays = new ReflectionMethod(AiPlanAssistantService::class, 'responseFormatForDays');
        $format = $formatForDays->invoke($service, [1, 3]);
        $days = $format['json_schema']['schema']['properties']['proposal']['anyOf'][1]['properties']['days'];

        $this->assertSame(2, $days['minItems']);
        $this->assertSame(2, $days['maxItems']);
        $this->assertSame([1, 3], $days['items']['properties']['day_number']['enum']);
    }

    public function testApprovedCandidatesIncludeLocationsExplicitlyNamedInUserRequest(): void
    {
        $database = new class {
            public string $sql = '';
            public array $params = [];

            public function query(string $sql, array $params): object
            {
                $this->sql = $sql;
                $this->params = $params;

                return new class {
                    public function getResultArray(): array
                    {
                        return [[
                            'id' => '987',
                            'name' => 'Nhà Quảo ngo',
                            'address' => 'Địa chỉ mẫu',
                        ]];
                    }
                };
            }
        };
        $service = new AiPlanAssistantService();
        $databaseProperty = new ReflectionProperty(AiPlanAssistantService::class, 'db');
        $databaseProperty->setValue($service, $database);
        $approvedCandidates = new ReflectionMethod(AiPlanAssistantService::class, 'approvedCandidates');

        $candidates = $approvedCandidates->invoke(
            $service,
            'Vũng Tàu',
            'Chuyển Tháp Tam Thắng xuống cuối ngày và thêm Nhà Quảo ngo.'
        );

        $this->assertSame(987, $candidates[0]['id']);
        $this->assertSame('Nhà Quảo ngo', $candidates[0]['name']);
        $this->assertStringContainsString('LOCATE(LOWER(l.name), LOWER(?))', $database->sql);
        $this->assertSame(
            'Chuyển Tháp Tam Thắng xuống cuối ngày và thêm Nhà Quảo ngo.',
            $database->params[0]
        );
        $this->assertSame('approved', $database->params[4]);
    }

    public function testDecoderAcceptsJsonWrappedInMarkdownAndIntroText(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string
            {
                return '';
            }
        });
        $decoder = new ReflectionMethod(AiPlanAssistantService::class, 'decodeAiResponse');

        $decoded = $decoder->invoke(
            $service,
            "Đây là đề xuất:\n```json\n{\"reply\":\"Đã sắp xếp lại.\",\"proposal\":null}\n```"
        );

        $this->assertSame('Đã sắp xếp lại.', $decoded['reply']);
        $this->assertNull($decoded['proposal']);
    }

    public function testDecoderReportsMalformedModelJsonAsBadGateway(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string
            {
                return '';
            }
        });
        $decoder = new ReflectionMethod(AiPlanAssistantService::class, 'decodeAiResponse');

        try {
            $decoder->invoke($service, '{"reply":"Đề xuất chưa hoàn tất"');
            $this->fail('JSON không hoàn chỉnh phải bị từ chối.');
        } catch (AiServiceException $exception) {
            $this->assertSame(502, $exception->httpStatus());
            $this->assertSame(
                'AI trả về đề xuất không đúng định dạng. Vui lòng thử lại.',
                $exception->getMessage()
            );
        }
    }

    public function testDecoderRejectsValidJsonWithoutRequiredFields(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string {
                return '';
            }
        });
        $decoder = new ReflectionMethod(AiPlanAssistantService::class, 'decodeAiResponse');

        try {
            $decoder->invoke($service, '{"answer":"Đã cập nhật."}');
            $this->fail('JSON thiếu reply và proposal phải bị từ chối.');
        } catch (AiServiceException $exception) {
            $this->assertSame(502, $exception->httpStatus());
            $this->assertSame('AI trả về đề xuất chưa đầy đủ. Vui lòng thử lại.', $exception->getMessage());
        }
    }

    public function testRetriesOnceWhenModelReturnsNonJson(): void
    {
        $gateway = new class implements AiGatewayInterface {
            public array $responses = [
                'I can help plan your itinerary.',
                '{"reply":"Đã sắp xếp lại lịch trình.","proposal":null}',
            ];
            public array $requests = [];

            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string {
                $this->requests[] = compact('model', 'messages', 'maxTokens', 'modelSetting', 'responseFormat');

                return array_shift($this->responses);
            }
        };
        $service = new AiPlanAssistantService($gateway);
        $request = new ReflectionMethod(AiPlanAssistantService::class, 'completeStructuredResponse');

        $decoded = $request->invoke($service, 'planner-test', [
            ['role' => 'system', 'content' => 'Chỉ trả về JSON.'],
            ['role' => 'user', 'content' => 'Sắp xếp lịch trình.'],
        ], [1]);

        $this->assertSame('Đã sắp xếp lại lịch trình.', $decoded['reply']);
        $this->assertNull($decoded['proposal']);
        $this->assertCount(2, $gateway->requests);
        $this->assertSame('planner-test', $gateway->requests[1]['model']);
        $this->assertSame('AI_PLANNER_MODEL', $gateway->requests[1]['modelSetting']);
        $this->assertSame('json_schema', $gateway->requests[1]['responseFormat']['type']);
        $this->assertSame('I can help plan your itinerary.', $gateway->requests[1]['messages'][2]['content']);
    }

    public function testRetriesOnceWhenModelReturnsJsonWithWrongTopLevelFields(): void
    {
        $gateway = new class implements AiGatewayInterface {
            public array $responses = [
                '{"title":"Lịch trình"}',
                '{"reply":"Đã cập nhật.","proposal":null}',
            ];
            public int $calls = 0;

            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string {
                $this->calls++;

                return array_shift($this->responses);
            }
        };
        $service = new AiPlanAssistantService($gateway);
        $request = new ReflectionMethod(AiPlanAssistantService::class, 'completeStructuredResponse');

        $decoded = $request->invoke($service, 'planner-test', [
            ['role' => 'system', 'content' => 'Chỉ trả về JSON schema.'],
            ['role' => 'user', 'content' => 'Sắp xếp lịch trình.'],
        ], [1]);

        $this->assertSame('Đã cập nhật.', $decoded['reply']);
        $this->assertNull($decoded['proposal']);
        $this->assertSame(2, $gateway->calls);
    }

    public function testDoesNotRetryMoreThanOnceForNonJsonOutput(): void
    {
        $gateway = new class implements AiGatewayInterface {
            public array $responses = ['First plain response.', 'Second plain response.'];
            public int $calls = 0;

            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string {
                $this->calls++;

                return array_shift($this->responses);
            }
        };
        $service = new AiPlanAssistantService($gateway);
        $request = new ReflectionMethod(AiPlanAssistantService::class, 'completeStructuredResponse');

        try {
            $request->invoke($service, 'planner-test', [
                ['role' => 'system', 'content' => 'Chỉ trả về JSON.'],
                ['role' => 'user', 'content' => 'Sắp xếp lịch trình.'],
            ], [1]);
            $this->fail('Phản hồi không hợp lệ sau một lần sửa phải bị từ chối.');
        } catch (AiServiceException $exception) {
            $this->assertSame(502, $exception->httpStatus());
            $this->assertSame(2, $gateway->calls);
        }
    }

    public function testValidatesProposalAgainstExistingStopsAndApprovedCatalog(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string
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

    public function testTreatsMissingRemovedItemIdsAsNoRemovalsWhenAllStopsAreKept(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string {
                return '';
            }
        });

        $proposal = $service->validateProposal([
            'days' => [[
                'day_number' => 1,
                'items' => [[
                    'item_id' => 100,
                    'location_id' => 10,
                    'category' => 'ca_phe',
                    'estimated_cost' => 30000,
                    'time' => null,
                    'note' => null,
                ]],
            ]],
        ], [
            'routes' => [[
                'id' => 1,
                'day_number' => 1,
                'items' => [[
                    'id' => 100,
                    'location_id' => 10,
                    'category' => 'ca_phe',
                    'estimated_cost' => 30000,
                    'scheduled_time' => null,
                    'note' => null,
                ]],
            ]],
        ], []);

        $this->assertSame([], $proposal['removed_item_ids']);
        $this->assertSame(100, $proposal['days'][0]['items'][0]['item_id']);
    }

    public function testRejectsUnapprovedLocationIdsAndUnaccountedExistingStops(): void
    {
        $service = new AiPlanAssistantService(new class implements AiGatewayInterface {
            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string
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
        unset($baseProposal['removed_item_ids']);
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
