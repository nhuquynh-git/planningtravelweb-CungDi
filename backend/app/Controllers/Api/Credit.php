<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\CreditService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * API lượt Premium: xem gói, số dư, tạo đơn chuyển khoản, theo dõi trạng thái
 * đơn, hủy đơn, báo đã chuyển khoản và lịch sử mua/dùng lượt.
 *
 * Bấm mua KHÔNG cộng lượt ngay; lượt chỉ được cộng khi webhook ngân hàng
 * hoặc admin đối soát xác nhận (quy-trinh-thanh-toan.md).
 */
class Credit extends BaseApiController
{
    private CreditService $service;
    private AuthService $auth;

    public function __construct()
    {
        $this->service = new CreditService();
        $this->auth    = new AuthService();
    }

    /** GET /api/credits/packages - công khai để trang Premium hiển thị giá. */
    public function packages(): ResponseInterface
    {
        return $this->success([
            'packages'                => $this->service->packages(),
            'enabled_payment_methods' => $this->service->enabledPaymentMethods(),
        ]);
    }

    /** GET /api/credits/balance - số dư lượt Premium hiện tại của người dùng. */
    public function balance(): ResponseInterface
    {
        return $this->handle(fn () => $this->success([
            'balance' => $this->service->balance($this->uid()),
        ]));
    }

    /** GET /api/credits/history - số dư và lịch sử mua/dùng/hoàn lượt có phân trang. */
    public function history(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            $userId  = $this->uid();
            $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
            $perPage = min(50, max(1, (int) ($this->request->getGet('per_page') ?? 20)));

            return $this->success($this->service->history($userId, $page, $perPage));
        });
    }

    /** GET /api/credits/orders - lịch sử đơn mua và trạng thái. */
    public function orders(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            $page = max(1, (int) ($this->request->getGet('page') ?? 1));
            $perPage = min(50, max(1, (int) ($this->request->getGet('per_page') ?? 20)));
            return $this->success($this->service->orderHistory($this->uid(), $page, $perPage));
        });
    }

    /** GET /api/credits/orders/active - khôi phục đơn chờ thanh toán sau reload. */
    public function active(): ResponseInterface
    {
        return $this->handle(fn (): ResponseInterface =>
            $this->success(['order' => $this->service->activeOrder($this->uid())])
        );
    }

    /** POST /api/credits/purchase - tạo đơn chờ thanh toán (không cộng lượt). */
    public function purchase(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            $body    = $this->request->getJSON(true) ?? [];
            $package = trim((string) ($body['package'] ?? ''));
            $method  = (string) ($body['payment_method'] ?? 'bank');

            $result = $this->service->createOrder($this->uid(), $package, $method);

            return $this->success(
                $result,
                ($result['reused'] ?? false)
                    ? 'Bạn đang có một đơn chờ thanh toán. Vui lòng hoàn tất hoặc hủy đơn đó.'
                    : 'Đã tạo đơn. Vui lòng chuyển khoản đúng số tiền và nội dung trong 15 phút.',
                201
            );
        });
    }

    /** GET /api/credits/orders/{id} - kiểm tra trạng thái đơn (dùng để polling). */
    public function order($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $user = $this->currentUser();

            return $this->success($this->service->getOrder(
                (int) $id,
                (int) $user['id'],
                in_array('admin', $user['groups'] ?? [], true)
            ));
        });
    }

    /** POST /api/credits/orders/{id}/cancel - hủy đơn đang chờ. */
    public function cancel($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->cancelOrder((int) $id, $this->uid()),
            'Đã hủy đơn'
        ));
    }

    /**
     * POST /api/credits/orders/{id}/claim - khách báo đã chuyển khoản.
     * Không cộng lượt; chỉ ghi nhận để admin đối soát khi webhook chưa về.
     */
    public function claim($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->reportTransferClaim((int) $id, $this->uid()),
            'Đã ghi nhận báo chuyển khoản. Hệ thống sẽ cộng lượt ngay khi nhận được tiền.'
        ));
    }

    /** POST /api/credits/orders/{id}/report - báo đơn đã thanh toán nhưng lỗi lượt. */
    public function report($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->reportPaidOrderIssue((int) $id, $this->uid(), (string) ($this->body()['description'] ?? '')),
            'Đã gửi báo lỗi. Đơn đã chuyển sang chờ admin duyệt.'
        ));
    }

    /** GET/POST chat trong đơn mua. */
    public function messages($id): ResponseInterface
    {
        if ($this->request->getMethod() === 'post') {
            return $this->handle(fn () => $this->success([
                'messages' => $this->service->sendOrderMessage(
                    (int) $id, $this->uid(), (string) ($this->body()['message'] ?? '')
                )['messages'],
            ], 'Đã gửi tin nhắn'));
        }
        return $this->handle(fn () => $this->success([
            'messages' => $this->service->orderMessages((int) $id, $this->uid()),
        ]));
    }

    private function uid(): int
    {
        return (int) $this->currentUser()['id'];
    }

    /** @return array<string,mixed> */
    private function body(): array
    {
        $body = $this->request->getJSON(true);
        return is_array($body) ? $body : [];
    }

    /** @return array<string,mixed> */
    private function currentUser(): array
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Vui lòng đăng nhập', 401);
        }

        return $user;
    }

    private function handle(callable $fn): ResponseInterface
    {
        try {
            return $fn();
        } catch (\RuntimeException $e) {
            $code   = $e->getCode();
            $status = in_array($code, [401, 403, 404, 409, 422], true) ? $code : 400;

            return $this->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            log_message('error', 'Credit API error: ' . $e->getMessage());

            return $this->error('Có lỗi xảy ra. Vui lòng thử lại.', 500);
        }
    }
}
