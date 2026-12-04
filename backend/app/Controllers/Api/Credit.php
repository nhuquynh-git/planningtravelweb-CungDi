<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\CreditService;
use CodeIgniter\HTTP\ResponseInterface;

/** API lượt Premium: xem gói và mua lượt (thanh toán mock ở giai đoạn này). */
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
        return $this->success(['packages' => $this->service->packages()]);
    }

    /** POST /api/credits/purchase - mua lượt (mock: cộng lượt ngay). */
    public function purchase(): ResponseInterface
    {
        try {
            $user = $this->auth->getCurrentUser();
            if ($user === null) {
                return $this->error('Vui lòng đăng nhập', 401);
            }

            $body    = $this->request->getJSON(true) ?? [];
            $package = trim((string) ($body['package'] ?? ''));
            $method  = (string) ($body['payment_method'] ?? 'momo');

            $result = $this->service->purchase((int) $user['id'], $package, $method);

            return $this->success($result, 'Mua lượt thành công', 201);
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
