<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AiPlanAssistantService;
use App\Services\AiServiceException;
use App\Services\AuthService;
use CodeIgniter\HTTP\ResponseInterface;
use RuntimeException;
use Throwable;

class AiPlanAssistant extends BaseApiController
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    public function show($planId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            (new AiPlanAssistantService())->load((int) $planId, $this->userId())
        ));
    }

    public function send($planId): ResponseInterface
    {
        return $this->handle(function () use ($planId) {
            $data = $this->jsonBody();

            return $this->success(
                (new AiPlanAssistantService())->send(
                    (int) $planId,
                    $this->userId(),
                    $data['conversation_id'] ?? null,
                    $data['message'] ?? null
                )
            );
        });
    }

    public function applyProposal($planId, $proposalId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            (new AiPlanAssistantService())->applyProposal(
                (int) $planId,
                $this->userId(),
                $proposalId
            ),
            'Đã áp dụng thay đổi AI vào plan'
        ));
    }

    public function dismissProposal($planId, $proposalId): ResponseInterface
    {
        return $this->handle(function () use ($planId, $proposalId): ResponseInterface {
            (new AiPlanAssistantService())->dismissProposal(
                (int) $planId,
                $this->userId(),
                $proposalId
            );

            return $this->success(null, 'Đã bỏ đề xuất AI');
        });
    }

    public function undoProposal($planId, $proposalId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            (new AiPlanAssistantService())->undoProposal(
                (int) $planId,
                $this->userId(),
                $proposalId
            ),
            'Đã hoàn tác thay đổi AI'
        ));
    }

    private function userId(): int
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new AiServiceException('Vui lòng đăng nhập để trò chuyện với AI trong plan.', 401);
        }

        return (int) $user['id'];
    }

    private function jsonBody(): mixed
    {
        try {
            $data = $this->request->getJSON(true);
        } catch (Throwable) {
            throw new AiServiceException('Dữ liệu JSON không hợp lệ.', 400);
        }
        if (! is_array($data)) {
            throw new AiServiceException('Dữ liệu trò chuyện với AI không hợp lệ.', 400);
        }

        return $data;
    }

    private function handle(callable $callback): ResponseInterface
    {
        try {
            return $callback();
        } catch (AiServiceException $exception) {
            return $this->error($exception->getMessage(), $exception->httpStatus());
        } catch (RuntimeException $exception) {
            $status = (int) $exception->getCode();
            if (in_array($status, [403, 404, 409, 422], true)) {
                return $this->error($exception->getMessage(), $status);
            }

            log_message('error', 'AI plan assistant failed with {type} at {file}:{line}.', [
                'type' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return $this->error('Không thể xử lý yêu cầu trò chuyện với AI. Vui lòng thử lại sau.', 500);
        } catch (Throwable $exception) {
            log_message('error', 'AI plan assistant failed with {type} at {file}:{line}.', [
                'type' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return $this->error('Không thể xử lý yêu cầu trò chuyện với AI. Vui lòng thử lại sau.', 500);
        }
    }
}
