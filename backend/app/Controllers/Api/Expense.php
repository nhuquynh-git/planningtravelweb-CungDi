<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\ExpenseService;
use CodeIgniter\HTTP\ResponseInterface;

/** API chi phí thực tế plan Premium - controller mỏng, nghiệp vụ nằm ở ExpenseService. */
class Expense extends BaseApiController
{
    private ExpenseService $service;
    private AuthService $auth;

    public function __construct()
    {
        $this->service = new ExpenseService();
        $this->auth    = new AuthService();
    }

    /** GET /api/plans/{id}/expenses - xem bảng chi phí thực tế (chỉ TN & thành viên active của plan Premium). */
    public function index($planId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->getActualExpenses((int) $planId, $this->uid())
        ));
    }

    /** PUT /api/plans/{id}/expenses/shares/{shareId} - TN cập nhật tiền & trạng thái 1 ô chi phí. */
    public function updateShare($planId, $shareId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->updateShare((int) $planId, (int) $shareId, $this->uid(), $this->body()),
            'Cập nhật chi phí thành công'
        ));
    }

    /** PUT /api/plans/{id}/expenses/items/{itemId} - TN cập nhật tổng chi phí thực tế của 1 địa điểm. */
    public function updateItemActualCost($planId, $itemId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->updateItemActualCost((int) $planId, (int) $itemId, $this->uid(), $this->body()),
            'Cập nhật chi phí thực tế địa điểm thành công'
        ));
    }

    /** POST /api/plans/{id}/expenses/items/{itemId}/split-equal - TN chia đều chi phí địa điểm cho thành viên active. */
    public function splitItemEvenly($planId, $itemId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->splitItemEvenly((int) $planId, (int) $itemId, $this->uid(), $this->body()),
            'Đã chia đều chi phí địa điểm'
        ));
    }

    public function createCustom($planId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->createCustomExpense((int) $planId, $this->uid(), $this->body()),
            'Đã thêm cột chi phí'
        ));
    }

    public function updateCustom($planId, $customId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->updateCustomExpense((int) $planId, (int) $customId, $this->uid(), $this->body()),
            'Đã cập nhật cột chi phí'
        ));
    }

    public function deleteCustom($planId, $customId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->deleteCustomExpense((int) $planId, (int) $customId, $this->uid()),
            'Đã xóa cột chi phí'
        ));
    }

    public function splitCustom($planId, $customId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->splitCustomExpense((int) $planId, (int) $customId, $this->uid(), $this->body()),
            'Đã chia đều cột chi phí'
        ));
    }

    // ---------------------------------------------------------------- helpers

    /** @return array<string,mixed> */
    private function body(): array
    {
        return $this->request->getJSON(true) ?? [];
    }

    private function uid(): int
    {
        $user = $this->auth->getCurrentUser();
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
            $code   = $e->getCode();
            $status = in_array($code, [401, 403, 404, 409, 422, 500], true) ? $code : 400;

            return $this->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            log_message('error', 'Expense API error: ' . $e->getMessage());

            return $this->error('Có lỗi xảy ra. Vui lòng thử lại.', 500);
        }
    }
}
