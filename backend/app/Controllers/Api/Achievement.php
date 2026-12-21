<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AchievementService;
use App\Services\CreditService;
use CodeIgniter\HTTP\ResponseInterface;

class Achievement extends BaseApiController
{
    public function summary(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            (new AchievementService())->summary((int) $this->uid())
        ));
    }

    public function redeem(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            $result = (new CreditService())->redeemAchievementStars((int) $this->uid());

            return $this->success($result, 'Đã đổi 10 sao lấy 1 lượt Premium');
        });
    }

    private function uid(): int
    {
        $user = (new \App\Services\AuthService())->getCurrentUser();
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
            log_message('error', 'Achievement API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý thành tựu', 500);
        }
    }
}
