<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\CreditService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * API admin đối soát đơn mua lượt: xem danh sách/chi tiết, xác nhận thủ công
 * theo sao kê (khi webhook chậm/mất/nội dung sai) và hoàn tiền.
 */
class AdminCredit extends BaseApiController
{
    private AuthService $auth;
    private CreditService $credits;

    public function __construct()
    {
        $this->auth    = new AuthService();
        $this->credits = new CreditService();
    }

    public function index(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            $this->adminId();

            return $this->success($this->credits->adminOrders([
                'status'   => $this->request->getGet('status'),
                'q'        => $this->request->getGet('q'),
                'page'     => $this->request->getGet('page'),
                'per_page' => $this->request->getGet('per_page'),
            ]));
        });
    }

    public function show($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $this->adminId();

            return $this->success($this->credits->adminOrder((int) $id));
        });
    }

    public function confirm($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            $body    = $this->body();
            $amount  = (int) ($body['received_amount'] ?? 0);
            $note    = (string) ($body['note'] ?? '');

            return $this->success(
                $this->credits->adminConfirm((int) $id, $adminId, $amount, $note),
                'Đã xác nhận thanh toán và cộng lượt'
            );
        });
    }

    public function refund($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            $note    = (string) ($this->body()['note'] ?? '');

            return $this->success(
                $this->credits->adminRefund((int) $id, $adminId, $note),
                'Đã hoàn tiền và thu hồi lượt'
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
            throw new \RuntimeException('Bạn không có quyền đối soát thanh toán', 403);
        }

        return (int) $user['id'];
    }

    /** @return array<string,mixed> */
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

            log_message('error', 'Admin credit API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu đối soát', 500);
        } catch (\Throwable $e) {
            log_message('error', 'Admin credit API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu đối soát', 500);
        }
    }
}
