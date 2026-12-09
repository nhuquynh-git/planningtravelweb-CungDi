<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AdminPlanService;
use App\Services\AuthService;
use CodeIgniter\HTTP\ResponseInterface;

/** API quản trị viên ẩn/khôi phục plan (hoàn 1 lượt nếu là plan Premium lần đầu bị ẩn). */
class AdminPlan extends BaseApiController
{
    private AuthService $auth;
    private AdminPlanService $service;

    public function __construct()
    {
        $this->auth    = new AuthService();
        $this->service = new AdminPlanService();
    }

    /** POST /api/admin/plans/{id}/hide */
    public function hide($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $reason  = $this->body()['reason'] ?? '';
            if (! is_string($reason)) {
                throw new \RuntimeException('Lý do ẩn plan không hợp lệ', 422);
            }

            $result  = $this->service->hidePlan((int) $id, $adminId, trim($reason));
            $message = $result['refunded']
                ? 'Đã ẩn plan và hoàn 1 lượt Premium cho chủ plan'
                : 'Đã ẩn plan';

            return $this->success($result, $message);
        });
    }

    /** POST /api/admin/plans/{id}/restore */
    public function restore($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $this->adminId();

            return $this->success(
                $this->service->restorePlan((int) $id),
                'Đã khôi phục plan'
            );
        });
    }

    private function adminId(): int
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Vui lòng đăng nhập', 401);
        }
        if (! in_array('admin', $user['groups'] ?? [], true)) {
            throw new \RuntimeException('Bạn không có quyền quản trị plan', 403);
        }

        return (int) $user['id'];
    }

    private function body(): array
    {
        $body = $this->request->getJSON(true);

        return is_array($body) ? $body : [];
    }

    private function handle(callable $fn): ResponseInterface
    {
        try {
            return $fn();
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            if (in_array($code, [401, 403, 404, 409, 422, 500], true)) {
                return $this->error($e->getMessage(), $code);
            }

            log_message('error', 'Admin plan API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu quản trị plan', 500);
        } catch (\Throwable $e) {
            log_message('error', 'Admin plan API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu quản trị plan', 500);
        }
    }
}
