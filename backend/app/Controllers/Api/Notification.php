<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\NotificationService;
use CodeIgniter\HTTP\ResponseInterface;

/** API hộp thư thông báo trong ứng dụng (SPEC §6 "Thông báo"). */
class Notification extends BaseApiController
{
    private AuthService $auth;
    private NotificationService $service;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->service = new NotificationService();
    }

    public function index(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->list($this->uid(), [
            'filter'   => $this->request->getGet('filter'),
            'page'     => $this->request->getGet('page'),
            'per_page' => $this->request->getGet('per_page'),
        ])));
    }

    public function unreadCount(): ResponseInterface
    {
        return $this->handle(fn () => $this->success([
            'unread' => $this->service->unreadCount($this->uid()),
        ]));
    }

    public function read($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $this->service->markRead($this->uid(), (int) $id);

            return $this->success(null, 'Đã đánh dấu thông báo là đã đọc');
        });
    }

    public function readAll(): ResponseInterface
    {
        return $this->handle(function () {
            $updated = $this->service->markAllRead($this->uid());

            return $this->success(['updated' => $updated], 'Đã đánh dấu tất cả là đã đọc');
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
            $code = $e->getCode();
            $status = in_array($code, [401, 403, 404, 422], true) ? $code : 400;

            return $this->error($e->getMessage(), $status);
        } catch (\Throwable $e) {
            log_message('error', 'Notification API error: ' . $e->getMessage());

            return $this->error('Không thể tải thông báo. Vui lòng thử lại.', 500);
        }
    }
}
