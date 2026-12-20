<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\MiniGameService;
use CodeIgniter\HTTP\ResponseInterface;

/** Mini game & affiliate API (GĐ3) - read-only + random. */
class MiniGame extends BaseApiController
{
    private MiniGameService $service;

    public function __construct()
    {
        $this->service = new MiniGameService();
    }

    public function index(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->pagedList($this->filters())));
    }

    public function random(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(['game' => $this->service->random($this->filters())]));
    }

    public function show($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->service->detail((int) $id)));
    }

    public function affiliates(): ResponseInterface
    {
        return $this->handle(fn () => $this->success([
            'affiliates' => $this->service->affiliates($this->filters()),
        ]));
    }

    /** @return array<string,mixed> */
    private function filters(): array
    {
        $out = [];
        foreach (['q', 'players', 'duration', 'equipment', 'setting', 'mini_game_id', 'location_id', 'page', 'per_page'] as $key) {
            $value = $this->request->getGet($key);
            if ($value !== null && $value !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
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
            log_message('error', 'MiniGame API error: ' . $e->getMessage());

            return $this->error('Có lỗi xảy ra. Vui lòng thử lại.', 500);
        }
    }
}
