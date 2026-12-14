<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\CityCatalogService;
use CodeIgniter\HTTP\ResponseInterface;

class City extends BaseApiController
{
    public function show($id): ResponseInterface
    {
        $city = (new CityCatalogService())->findById((int) $id);
        if ($city === null) {
            return $this->error('Không tìm thấy thành phố', 404);
        }

        return $this->success(['city' => $city]);
    }

    public function index(): ResponseInterface
    {
        try {
            $query = $this->request->getGet('q') ?? '';
            if (! is_string($query)) {
                throw new \RuntimeException('Từ khóa thành phố không hợp lệ', 422);
            }

            return $this->success([
                'cities' => (new CityCatalogService())->search($query),
            ]);
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            if (in_array($code, [422], true)) {
                return $this->error($e->getMessage(), $code);
            }
            log_message('error', 'City catalog API error: ' . $e->getMessage());

            return $this->error('Không thể tìm thành phố', 500);
        } catch (\Throwable $e) {
            log_message('error', 'City catalog API error: ' . $e->getMessage());

            return $this->error('Không thể tìm thành phố', 500);
        }
    }
}
