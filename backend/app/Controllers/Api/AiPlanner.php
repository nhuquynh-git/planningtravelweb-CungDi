<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AiDraftException;
use App\Services\AiDraftService;
use App\Services\AiPlannerService;
use App\Services\AiServiceException;
use App\Services\AuthService;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

class AiPlanner extends BaseApiController
{
    private AuthService $auth;

    public function __construct()
    {
        $this->auth = new AuthService();
    }

    public function generate(): ResponseInterface
    {
        $origin = $this->request->getHeaderLine('Origin');
        $allowedOrigins = config('Cors')->default['allowedOrigins'];
        if ($origin !== '' && ! in_array($origin, $allowedOrigins, true)) {
            return $this->plannerError('Origin không hợp lệ.', 403);
        }

        try {
            $user = $this->auth->getCurrentUser();
            if ($user === null) {
                throw new AiServiceException('Vui lòng đăng nhập để sử dụng Smart Plan.', 401);
            }

            $data = $this->jsonBody();
            $groups = is_array($user['groups'] ?? null) ? $user['groups'] : [];
            $isAdmin = in_array('admin', $groups, true) || in_array('superadmin', $groups, true);
            $result = (new AiPlannerService())->plan($data, (int) $user['id'], $isAdmin);

            return $this->response->setJSON([
                'success' => true,
                ...$result,
            ]);
        } catch (AiServiceException $exception) {
            if ($exception->httpStatus() === 429) {
                $this->response->setHeader('Retry-After', '60');
            } elseif ($exception->httpStatus() === 503) {
                $this->response->setHeader('Retry-After', '30');
            }

            return $this->plannerError($exception->getMessage(), $exception->httpStatus());
        } catch (Throwable $exception) {
            log_message('error', 'AI planner request failed with {type} at {file}:{line}.', [
                'type' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return $this->plannerError('Đã xảy ra lỗi khi tạo lịch trình. Vui lòng thử lại sau.', 500);
        }
    }

    public function methodNotAllowed(): ResponseInterface
    {
        return $this->plannerError('Method không được hỗ trợ.', 405);
    }

    public function drafts(): ResponseInterface
    {
        return $this->handleDraft(fn () => $this->success([
            'drafts' => (new AiDraftService())->listForUser($this->userId()),
        ]));
    }

    public function showDraft(int $draftId): ResponseInterface
    {
        return $this->handleDraft(fn () => $this->success(
            (new AiDraftService())->show($this->userId(), $draftId)
        ));
    }

    public function draftConversionPreview(int $draftId): ResponseInterface
    {
        return $this->handleDraft(fn () => $this->success(
            (new AiDraftService())->conversionPreview($this->userId(), $draftId)
        ));
    }

    public function createPlanFromDraft(int $draftId): ResponseInterface
    {
        return $this->handleDraft(function () use ($draftId) {
            $data = $this->jsonBody();
            if (! is_array($data)) {
                throw new AiServiceException('Dữ liệu ghép địa điểm không hợp lệ.', 400);
            }

            return $this->success(
                (new AiDraftService())->convertToPlan(
                    $this->userId(),
                    $draftId,
                    $data['locations'] ?? null
                ),
                'Đã tạo plan từ bản nháp.',
                201
            );
        });
    }

    public function saveDraft(): ResponseInterface
    {
        return $this->handleDraft(function () {
            $data = $this->jsonBody();
            if (! is_array($data)) {
                throw new AiServiceException('Dữ liệu lịch trình không hợp lệ.', 400);
            }

            return $this->success(
                (new AiDraftService())->create(
                    $this->userId(),
                    $data['trip'] ?? null,
                    $data['itinerary'] ?? null
                ),
                'Đã lưu lịch trình.',
                201
            );
        });
    }

    public function updateDraft(int $draftId): ResponseInterface
    {
        return $this->handleDraft(function () use ($draftId) {
            $data = $this->jsonBody();
            if (! is_array($data)) {
                throw new AiServiceException('Dữ liệu lịch trình không hợp lệ.', 400);
            }

            return $this->success(
                (new AiDraftService())->update(
                    $this->userId(),
                    $draftId,
                    $data['trip'] ?? null,
                    $data['itinerary'] ?? null
                ),
                'Đã cập nhật lịch trình.'
            );
        });
    }

    public function discardDraft(int $draftId): ResponseInterface
    {
        return $this->handleDraft(function () use ($draftId) {
            (new AiDraftService())->discard($this->userId(), $draftId);

            return $this->success(null, 'Đã xóa lịch trình đã lưu.');
        });
    }

    private function userId(): int
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new AiDraftException('Vui lòng đăng nhập để quản lý lịch trình đã lưu.', 401);
        }

        return (int) $user['id'];
    }

    private function jsonBody(): mixed
    {
        try {
            return $this->request->getJSON(true);
        } catch (Throwable) {
            throw new AiServiceException('Dữ liệu JSON không hợp lệ.', 400);
        }
    }

    private function handleDraft(callable $callback): ResponseInterface
    {
        try {
            return $callback();
        } catch (AiDraftException|AiServiceException $exception) {
            return $this->error($exception->getMessage(), $exception->httpStatus());
        } catch (\RuntimeException $exception) {
            $status = (int) $exception->getCode();
            if (in_array($status, [403, 404, 409, 422], true)) {
                return $this->error($exception->getMessage(), $status);
            }

            log_message('error', 'AI planner draft request failed with {type} at {file}:{line}.', [
                'type' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return $this->error('Không thể xử lý lịch trình đã lưu. Vui lòng thử lại sau.', 500);
        } catch (Throwable $exception) {
            log_message('error', 'AI planner draft request failed with {type} at {file}:{line}.', [
                'type' => get_class($exception),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            return $this->error('Không thể xử lý lịch trình đã lưu. Vui lòng thử lại sau.', 500);
        }
    }

    private function plannerError(string $message, int $statusCode): ResponseInterface
    {
        return $this->response
            ->setStatusCode($statusCode)
            ->setJSON([
                'success' => false,
                'message' => $message,
            ]);
    }
}
