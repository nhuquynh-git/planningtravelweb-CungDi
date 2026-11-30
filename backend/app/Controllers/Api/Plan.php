<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\PlanService;
use CodeIgniter\HTTP\ResponseInterface;

/** Plan/route/địa điểm API - chỉ điều phối, nghiệp vụ nằm ở PlanService. */
class Plan extends BaseApiController
{
    private PlanService $service;
    private AuthService $auth;

    public function __construct()
    {
        $this->service = new PlanService();
        $this->auth    = new AuthService();
    }

    public function create(): ResponseInterface
    {
        return $this->handle(function () {
            return $this->success($this->service->create($this->uid(), $this->body()), 'Tạo plan thành công', 201);
        });
    }

    public function index(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(['plans' => $this->service->explore()]));
    }

    public function mine(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(['plans' => $this->service->mine($this->uid())]));
    }

    public function show($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->detail((int) $id, $this->optionalUid())));
    }

    public function update($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->update((int) $id, $this->uid(), $this->body()), 'Cập nhật plan thành công'));
    }

    public function delete($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $this->service->softDelete((int) $id, $this->uid());

            return $this->success(null, 'Đã xóa plan');
        });
    }

    public function photo($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $path = $this->service->savePhoto((int) $id, $this->uid(), $this->request->getFile('photo'));

            return $this->success($path, 'Đã cập nhật ảnh bìa');
        });
    }

    public function visibility($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $visibility = (string) ($this->body()['visibility'] ?? '');

            return $this->success($this->service->setVisibility((int) $id, $this->uid(), $visibility), 'Đổi chế độ hiển thị thành công');
        });
    }

    public function cost($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->costSummary((int) $id, $this->optionalUid())));
    }

    public function addRoute($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->addRoute((int) $id, $this->uid(), $this->body()), 'Thêm route thành công', 201));
    }

    public function updateRoute($routeId): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->updateRoute((int) $routeId, $this->uid(), $this->body()), 'Cập nhật route thành công'));
    }

    public function deleteRoute($routeId): ResponseInterface
    {
        return $this->handle(function () use ($routeId) {
            $this->service->deleteRoute((int) $routeId, $this->uid());

            return $this->success(null, 'Đã xóa route');
        });
    }

    public function addItem($routeId): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->addItem((int) $routeId, $this->uid(), $this->body()), 'Thêm địa điểm thành công', 201));
    }

    public function updateItem($itemId): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->updateItem((int) $itemId, $this->uid(), $this->body()), 'Cập nhật địa điểm thành công'));
    }

    public function deleteItem($itemId): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->deleteItem((int) $itemId, $this->uid())));
    }

    public function reorder($routeId): ResponseInterface
    {
        return $this->handle(fn () => $this->success([
            'items' => $this->service->reorderItems((int) $routeId, $this->uid(), (array) ($this->body()['ids'] ?? [])),
        ], 'Đã sắp xếp lại'));
    }

    // ---------------------------------------------------------------- helpers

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

    private function optionalUid(): ?int
    {
        $user = $this->auth->getCurrentUser();

        return $user === null ? null : (int) $user['id'];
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
            log_message('error', 'Plan API error: ' . $e->getMessage());

            return $this->error('Có lỗi xảy ra. Vui lòng thử lại.', 500);
        }
    }
}
