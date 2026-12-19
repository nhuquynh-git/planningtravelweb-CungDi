<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\AdminAuditService;
use App\Services\PlanService;
use CodeIgniter\HTTP\ResponseInterface;

/** API admin kiểm duyệt plan: ẩn/khôi phục (SPEC §6, §7.3). */
class AdminPlan extends BaseApiController
{
    private AuthService $auth;
    private PlanService $plans;
    private AdminAuditService $audit;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->plans = new PlanService();
        $this->audit = new AdminAuditService();
    }

    public function hide($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $reason = $this->body()['reason'] ?? '';
            if (! is_string($reason) || mb_strlen($reason) > 1000) {
                throw new \RuntimeException('Lý do ẩn plan không hợp lệ', 422);
            }

            $result = $this->plans->adminHide((int) $id, $adminId, trim($reason));
            $this->audit->record($adminId, 'hide', 'plan', (int) $id, [
                'reason' => trim($reason),
                'refunded' => $result['refunded'] ?? false,
            ]);

            return $this->success($result, 'Đã ẩn plan');
        });
    }

    public function restore($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $this->adminId();

            $result = $this->plans->adminRestore((int) $id);
            $this->audit->record($this->adminId(), 'restore', 'plan', (int) $id);

            return $this->success($result, 'Đã khôi phục plan');
        });
    }

    private function adminId(): int
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Vui lòng đăng nhập', 401);
        }
        if (! in_array('admin', $user['groups'] ?? [], true)) {
            throw new \RuntimeException('Bạn không có quyền kiểm duyệt plan', 403);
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
            if (in_array($code, [401, 403, 404, 409, 422], true)) {
                return $this->error($e->getMessage(), $code);
            }

            log_message('error', 'Admin plan API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu kiểm duyệt plan', 500);
        } catch (\Throwable $e) {
            log_message('error', 'Admin plan API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu kiểm duyệt plan', 500);
        }
    }
}
