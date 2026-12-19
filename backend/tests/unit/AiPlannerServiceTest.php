<?php

use App\Libraries\AiGatewayInterface;
use App\Services\AiPlannerService;
use App\Services\AiServiceException;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class AiPlannerServiceTest extends CIUnitTestCase
{
    public function testReadsPlannerModelFromItsOwnEnvironmentSetting(): void
    {
        $gateway = new class implements AiGatewayInterface {
            public array $models = [];

            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string
            {
                $this->models[] = [$model, $modelSetting, $responseFormat];

                return json_encode([
                    'title' => 'Một ngày ở Đà Lạt',
                    'destination' => 'Đà Lạt',
                    'estimated_total_vnd' => 250000,
                    'budget_note' => 'Chi phí tham khảo cho một người.',
                    'days' => [[
                        'day_number' => 1,
                        'focus' => 'Trung tâm thành phố',
                        'activities' => [[
                            'time' => '08:00',
                            'category' => 'an_uong',
                            'name' => 'Ăn sáng',
                            'description' => 'Thưởng thức món địa phương.',
                            'estimated_cost_vnd' => 50000,
                            'cost_note' => 'Ước tính.',
                            'area' => 'Trung tâm',
                            'travel_note' => '',
                        ]],
                    ]],
                    'route_notes' => [],
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
            }
        };

        $previousPlannerEnv = $_ENV['AI_PLANNER_MODEL'] ?? null;
        $previousPlannerServer = $_SERVER['AI_PLANNER_MODEL'] ?? null;
        $previousChatEnv = $_ENV['AI_CHAT_MODEL'] ?? null;
        $previousChatServer = $_SERVER['AI_CHAT_MODEL'] ?? null;
        $hadPlannerEnv = array_key_exists('AI_PLANNER_MODEL', $_ENV);
        $hadPlannerServer = array_key_exists('AI_PLANNER_MODEL', $_SERVER);
        $hadChatEnv = array_key_exists('AI_CHAT_MODEL', $_ENV);
        $hadChatServer = array_key_exists('AI_CHAT_MODEL', $_SERVER);

        try {
            foreach (['planner-first', 'planner-updated'] as $model) {
                putenv('AI_PLANNER_MODEL=' . $model);
                $_ENV['AI_PLANNER_MODEL'] = $model;
                $_SERVER['AI_PLANNER_MODEL'] = $model;
                putenv('AI_CHAT_MODEL=chat-model-unchanged');
                $_ENV['AI_CHAT_MODEL'] = 'chat-model-unchanged';
                $_SERVER['AI_CHAT_MODEL'] = 'chat-model-unchanged';

                $result = (new AiPlannerService($gateway))->plan([
                    'action' => 'generate',
                    'trip' => [
                        'destination' => 'Đà Lạt',
                        'days' => 1,
                        'travelers' => 2,
                        'budget_vnd' => 1000000,
                        'interests' => 'Ẩm thực',
                    ],
                ]);

                $this->assertSame('Đà Lạt', $result['itinerary']['destination']);
            }
        } finally {
            $this->restoreEnvironment('AI_PLANNER_MODEL', $hadPlannerEnv, $previousPlannerEnv, $hadPlannerServer, $previousPlannerServer);
            $this->restoreEnvironment('AI_CHAT_MODEL', $hadChatEnv, $previousChatEnv, $hadChatServer, $previousChatServer);
        }

        $this->assertSame([
            ['planner-first', 'AI_PLANNER_MODEL', ['type' => 'json_object']],
            ['planner-updated', 'AI_PLANNER_MODEL', ['type' => 'json_object']],
        ], $gateway->models);
    }

    public function testRejectsMissingPlannerModelBeforeCallingGateway(): void
    {
        $gateway = new class implements AiGatewayInterface {
            public bool $called = false;

            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string
            {
                $this->called = true;

                return '';
            }
        };

        $hadEnv = array_key_exists('AI_PLANNER_MODEL', $_ENV);
        $hadServer = array_key_exists('AI_PLANNER_MODEL', $_SERVER);
        $previousEnv = $_ENV['AI_PLANNER_MODEL'] ?? null;
        $previousServer = $_SERVER['AI_PLANNER_MODEL'] ?? null;
        putenv('AI_PLANNER_MODEL');
        unset($_ENV['AI_PLANNER_MODEL'], $_SERVER['AI_PLANNER_MODEL']);

        try {
            try {
                (new AiPlannerService($gateway))->plan([
                    'action' => 'generate',
                    'trip' => ['destination' => 'Đà Lạt', 'days' => 1],
                ]);
                $this->fail('Smart Plan phải báo lỗi khi thiếu model.');
            } catch (AiServiceException $exception) {
                $this->assertSame(503, $exception->httpStatus());
                $this->assertSame('AI_PLANNER_MODEL chưa được cấu hình.', $exception->getMessage());
            }
        } finally {
            $this->restoreEnvironment('AI_PLANNER_MODEL', $hadEnv, $previousEnv, $hadServer, $previousServer);
        }

        $this->assertFalse($gateway->called);
    }

    public function testRejectsMalformedPlannerOutputAndInvalidTripLength(): void
    {
        $gateway = new class implements AiGatewayInterface {
            public function complete(
                string $model,
                array $messages,
                int $maxTokens,
                string $modelSetting,
                ?array $responseFormat = null
            ): string
            {
                return '{"title":"broken"}';
            }
        };

        $previousEnv = $_ENV['AI_PLANNER_MODEL'] ?? null;
        $previousServer = $_SERVER['AI_PLANNER_MODEL'] ?? null;
        $hadEnv = array_key_exists('AI_PLANNER_MODEL', $_ENV);
        $hadServer = array_key_exists('AI_PLANNER_MODEL', $_SERVER);
        putenv('AI_PLANNER_MODEL=planner-test');
        $_ENV['AI_PLANNER_MODEL'] = 'planner-test';
        $_SERVER['AI_PLANNER_MODEL'] = 'planner-test';

        try {
            try {
                (new AiPlannerService($gateway))->plan([
                    'action' => 'generate',
                    'trip' => ['destination' => 'Đà Lạt', 'days' => 1],
                ]);
                $this->fail('Smart Plan phải từ chối JSON lịch trình thiếu cấu trúc.');
            } catch (AiServiceException $exception) {
                $this->assertSame(502, $exception->httpStatus());
            }

            try {
                (new AiPlannerService($gateway))->validateTrip([
                    'destination' => 'Đà Lạt',
                    'days' => 15,
                ]);
                $this->fail('Số ngày vượt giới hạn phải bị từ chối.');
            } catch (AiServiceException $exception) {
                $this->assertSame(400, $exception->httpStatus());
            }
        } finally {
            $this->restoreEnvironment('AI_PLANNER_MODEL', $hadEnv, $previousEnv, $hadServer, $previousServer);
        }
    }

    private function restoreEnvironment(
        string $name,
        bool $hadEnv,
        mixed $previousEnv,
        bool $hadServer,
        mixed $previousServer
    ): void {
        putenv($hadEnv ? $name . '=' . $previousEnv : $name);
        if ($hadEnv) {
            $_ENV[$name] = $previousEnv;
        } else {
            unset($_ENV[$name]);
        }
        if ($hadServer) {
            $_SERVER[$name] = $previousServer;
        } else {
            unset($_SERVER[$name]);
        }
    }
}
