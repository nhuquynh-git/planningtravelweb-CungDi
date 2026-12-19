<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\AdminAuditService;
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
    private AdminAuditService $audit;

    public function __construct()
    {
        $this->auth    = new AuthService();
        $this->credits = new CreditService();
        $this->audit   = new AdminAuditService();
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

            $result = $this->credits->adminConfirm((int) $id, $adminId, $amount, $note);
            $this->audit->record($adminId, 'confirm', 'credit_order', (int) $id, ['received_amount' => $amount]);
            return $this->success($result, 'Đã xác nhận thanh toán và cộng lượt');
        });
    }

    public function refund($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            $note    = (string) ($this->body()['note'] ?? '');

            $result = $this->credits->adminRefund((int) $id, $adminId, $note);
            $this->audit->record($adminId, 'refund', 'credit_order', (int) $id, ['note' => $note]);
            return $this->success($result, 'Đã hoàn tiền và thu hồi lượt');
        });
    }

    public function approveReview($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            $body = $this->body();
            $result = $this->credits->adminApproveReview(
                (int) $id,
                $adminId,
                (int) ($body['received_amount'] ?? 0),
                (string) ($body['note'] ?? '')
            );
            $this->audit->record($adminId, 'confirm', 'credit_order', (int) $id);
            return $this->success(
                $result,
                'Đã duyệt và cộng lượt Premium'
            );
        });
    }

    public function rejectReview($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            $result = $this->credits->adminRejectReview((int) $id, $adminId, (string) ($this->body()['note'] ?? ''));
            $this->audit->record($adminId, 'reject', 'credit_order', (int) $id);
            return $this->success(
                $result,
                'Đã không duyệt; đơn chuyển sang trạng thái Hủy'
            );
        });
    }

    public function grantSelf(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            $adminId = $this->adminId();
            $body = $this->body();
            $package = (string) ($body['package'] ?? '');
            $result = $this->credits->grantAdminSelf(
                $adminId,
                $package,
                (string) ($body['note'] ?? '')
            );
            $this->audit->record($adminId, 'update', 'user', $adminId, ['credit_package' => $package]);
            return $this->success(
                $result,
                'Đã cộng lượt cho tài khoản admin'
            );
        });
    }

    public function grantUser($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            $body = $this->body();
            $package = $body['package'] ?? null;
            $note = $body['note'] ?? '';
            if (! is_string($package) || ! is_string($note)) {
                throw new \RuntimeException('Thông tin cộng lượt không hợp lệ', 422);
            }
            $result = $this->credits->grantUserCredits((int) $id, $package, trim($note));
            $this->audit->record($adminId, 'update', 'user', (int) $id, [
                'credit_package' => $package,
                'note' => trim($note),
            ]);

            return $this->success($result, 'Đã cộng lượt cho người dùng');
        });
    }

    public function messages($id): ResponseInterface
    {
        if (strtolower($this->request->getMethod()) === 'post') {
            return $this->handle(function () use ($id): ResponseInterface {
                $adminId = $this->adminId();
                $result = $this->credits->sendOrderMessage(
                    (int) $id, $adminId, (string) ($this->body()['message'] ?? ''), true
                );
                $this->audit->record($adminId, 'update', 'credit_order', (int) $id, ['admin_message_sent' => true]);
                return $this->success($result, 'Đã gửi tin nhắn');
            });
        }
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            return $this->success([
                'messages' => $this->credits->orderMessages((int) $id, $adminId, true),
            ]);
        });
    }

    private function adminId(): int
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Vui lòng đăng nhập', 401);
        }
        if (! array_intersect(['admin', 'superadmin'], $user['groups'] ?? [])) {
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
