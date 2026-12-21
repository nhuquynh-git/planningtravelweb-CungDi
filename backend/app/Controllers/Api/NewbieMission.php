<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\NewbieMissionService;
use CodeIgniter\HTTP\ResponseInterface;

class NewbieMission extends BaseApiController
{
    public function summary(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            (new NewbieMissionService())->summary($this->uid())
        ));
    }

    public function recordMinigameView($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            (new NewbieMissionService())->recordMinigameView($this->uid(), (int) $id);

            return $this->success(['recorded' => true]);
        });
    }

    private function uid(): int
    {
        $user = (new AuthService())->getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Vui lòng đăng nhập', 401);
        }

        return (int) $user['id'];
    }

    private function handle(callable $fn): ResponseInterface
    {
        try {
            return $fn();
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            $status = in_array($code, [401, 403, 404, 409, 422], true) ? $code : 400;

            return $this->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            log_message('error', 'Newbie mission API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý nhiệm vụ tân thủ', 500);
        }
    }
}
