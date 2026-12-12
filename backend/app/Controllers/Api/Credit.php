<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\CreditService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * API lượt Premium: xem gói, tạo đơn chuyển khoản, theo dõi trạng thái đơn,
 * hủy đơn và lịch sử mua/dùng lượt.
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
        return $this->handle(function () {
            $userId  = $this->uid();
            $page    = max(1, (int) ($this->request->getGet('page') ?? 1));
            $perPage = min(50, max(1, (int) ($this->request->getGet('per_page') ?? 20)));

            return $this->success($this->service->history($userId, $page, $perPage));
        });
    }

    /** POST /api/credits/purchase - mua lượt (mock: cộng lượt ngay). */
    public function purchase(): ResponseInterface
    {
        return $this->handle(function () {
            $userId  = $this->uid();
            $body    = $this->request->getJSON(true) ?? [];
            $package = trim((string) ($body['package'] ?? ''));
            $method  = (string) ($body['payment_method'] ?? 'bank');

            $result = $this->service->createOrder((int) $user['id'], $package, $method);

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

            return $this->success(
                $this->service->purchase($userId, $package, $method),
                'Mua lượt thành công',
                201
            );
        });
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
            $status = in_array($code, [401, 403, 404, 409, 422], true) ? $code : 400;

            return $this->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            log_message('error', 'Credit API error: ' . $e->getMessage());

            return $this->error('Có lỗi xảy ra. Vui lòng thử lại.', 500);
        }
    }
}
