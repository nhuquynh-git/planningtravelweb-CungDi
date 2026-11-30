<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\LocationService;
use CodeIgniter\HTTP\ResponseInterface;

/** Tìm địa điểm (Google Places hoặc mock) và cache vào bảng locations. */
class Location extends BaseApiController
{
    public function search(): ResponseInterface
    {
        try {
            $query = trim((string) ($this->request->getGet('q') ?? ''));
            if ($query === '') {
                return $this->error('Vui lòng nhập từ khóa tìm kiếm', 422);
            }

            return $this->success(['locations' => (new LocationService())->search($query)]);
        } catch (\Throwable $e) {
            log_message('error', 'Location search error: ' . $e->getMessage());

            return $this->error('Không thể tìm địa điểm', 500);
        }
    }
}
