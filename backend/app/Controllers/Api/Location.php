<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\LocationService;
use App\Services\LocationDirectoryService;
use CodeIgniter\HTTP\ResponseInterface;

/** Tìm OSM và cung cấp danh bạ địa điểm cộng đồng. */
class Location extends BaseApiController
{
    private AuthService $auth;
    private LocationDirectoryService $directory;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->directory = new LocationDirectoryService();
    }

    public function search(): ResponseInterface
    {
        return $this->handle(function () {
            $query = $this->request->getGet('q') ?? '';
            if (! is_string($query)) {
                throw new \RuntimeException('Từ khóa tìm kiếm không hợp lệ', 422);
            }
            $query = trim($query);
            if ($query === '') {
                throw new \RuntimeException('Vui lòng nhập từ khóa tìm kiếm', 422);
            }

            $locations = (new LocationService())->search($query);
            $directory = $this->directory->directory([
                'q' => $query,
                'sort' => 'name',
                'provider_class' => '',
                'page' => 1,
                'per_page' => 8,
            ]);

            return $this->success([
                'locations' => $locations,
                'public_locations' => $directory['locations'],
            ]);
        });
    }

    public function index(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->directory->directory([
            'q' => $this->request->getGet('q'),
            'sort' => $this->request->getGet('sort'),
            'provider_class' => $this->request->getGet('provider_class'),
            'page' => $this->request->getGet('page'),
            'per_page' => $this->request->getGet('per_page'),
            'city_ids' => $this->cityIdsFromQuery(),
        ])));
    }

    /** @return list<int> */
    private function cityIdsFromQuery(): array
    {
        $raw = $this->request->getGet('city_ids');
        if ($raw === null || $raw === '') {
            return [];
        }
        if (! is_string($raw)) {
            throw new \RuntimeException('Danh sách điểm đến không hợp lệ', 422);
        }
        $parts = explode(',', $raw);
        if (count($parts) > 20) {
            throw new \RuntimeException('Chỉ được lọc tối đa 20 điểm đến', 422);
        }
        $ids = [];
        foreach ($parts as $part) {
            if (! ctype_digit($part) || (int) $part < 1) {
                throw new \RuntimeException('Danh sách điểm đến không hợp lệ', 422);
            }
            $ids[] = (int) $part;
        }

        return array_values(array_unique($ids));
    }

    public function show($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->directory->detail((int) $id)));
    }

    public function reviews($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->directory->reviews((int) $id, [
            'rating' => $this->request->getGet('rating'),
            'sort' => $this->request->getGet('sort'),
            'page' => $this->request->getGet('page'),
            'per_page' => $this->request->getGet('per_page'),
        ])));
    }

    public function myReview($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->directory->myReview((int) $id, $this->uid())));
    }

    public function mySubmissions(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(['submissions' => $this->directory->mySubmissions($this->uid())]));
    }

    public function suggestionContext($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->directory->suggestionContext((int) $id, $this->uid())));
    }

    public function submit(): ResponseInterface
    {
        return $this->handle(function () {
            $data = $this->request->getPost();
            $locationId = $data['location_id'] ?? null;
            $locationSource = $data['location_source'] ?? 'osm';
            $proposedName = $data['proposed_name'] ?? null;
            $description = $data['description'] ?? '';
            $removePhoto = $data['remove_photo'] ?? '';
            if (! is_string($locationSource) || ! in_array($locationSource, ['osm', 'manual'], true)) {
                throw new \RuntimeException('Nguồn vị trí không hợp lệ', 422);
            }
            if ($locationId !== null && $locationId !== ''
                && ((! is_int($locationId) && ! is_string($locationId))
                    || ! ctype_digit((string) $locationId) || (int) $locationId < 1)) {
                throw new \RuntimeException('Địa điểm đề xuất không hợp lệ', 422);
            }
            if ($locationSource === 'osm' && ($locationId === null || $locationId === '')) {
                throw new \RuntimeException('Vui lòng chọn vị trí từ OpenStreetMap', 422);
            }
            if (! is_string($proposedName) || ! is_string($description) || ! is_string($removePhoto)) {
                throw new \RuntimeException('Thông tin đề xuất không hợp lệ', 422);
            }
            $manualLocation = null;
            if ($locationSource === 'manual') {
                $latitude = $data['lat'] ?? null;
                $longitude = $data['lng'] ?? null;
                $address = $data['address'] ?? '';
                if ((! is_string($latitude) && ! is_int($latitude) && ! is_float($latitude))
                    || (! is_string($longitude) && ! is_int($longitude) && ! is_float($longitude))
                    || ! is_numeric($latitude) || ! is_numeric($longitude)
                    || ! is_string($address)) {
                    throw new \RuntimeException('Vui lòng nhập tọa độ hợp lệ', 422);
                }
                $manualLocation = [
                    'lat' => $latitude,
                    'lng' => $longitude,
                    'address' => $address,
                ];
            }

            $photo = $this->request->getFile('photo');
            if ($photo !== null && $photo->getError() === UPLOAD_ERR_NO_FILE) {
                $photo = null;
            }

            return $this->success($this->directory->submit(
                $locationId === null || $locationId === '' ? null : (int) $locationId,
                $this->uid(),
                $proposedName,
                $description,
                $photo,
                in_array(strtolower($removePhoto), ['1', 'true'], true),
                $manualLocation
            ), 'Đã gửi đề xuất chờ duyệt', 201);
        });
    }

    public function submissionPhoto($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $user = $this->auth->getCurrentUser();
            if ($user === null) {
                throw new \RuntimeException('Vui lòng đăng nhập', 401);
            }

            $photo = $this->directory->submissionPhoto(
                (int) $id,
                (int) $user['id'],
                in_array('admin', $user['groups'] ?? [], true)
            );
            $contents = file_get_contents($photo['path']);
            if ($contents === false) {
                throw new \RuntimeException('Không thể đọc ảnh đề xuất', 500);
            }

            return $this->response
                ->setHeader('Content-Type', $photo['mime'])
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($contents);
        });
    }

    public function reviewSubmissionPhoto($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $user = $this->auth->getCurrentUser();
            if ($user === null) {
                throw new \RuntimeException('Vui lòng đăng nhập', 401);
            }
            if (! in_array('admin', $user['groups'] ?? [], true)) {
                throw new \RuntimeException('Bạn không có quyền xem ảnh đánh giá chờ duyệt', 403);
            }

            $photo = $this->directory->pendingReviewPhoto((int) $id);
            $contents = file_get_contents($photo['path']);
            if ($contents === false) {
                throw new \RuntimeException('Không thể đọc ảnh đánh giá chờ duyệt', 500);
            }

            return $this->response
                ->setHeader('Content-Type', $photo['mime'])
                ->setHeader('X-Content-Type-Options', 'nosniff')
                ->setHeader('Cache-Control', 'private, no-store')
                ->setBody($contents);
        });
    }

    public function saveReview($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $data = $this->request->getPost();
            $rating = $data['rating'] ?? null;
            $comment = $data['comment'] ?? '';
            $removePhoto = $data['remove_photo'] ?? '';
            if ((! is_int($rating) && ! is_string($rating)) || ! ctype_digit((string) $rating)) {
                throw new \RuntimeException('Vui lòng chọn số sao', 422);
            }
            if (! is_string($comment) || ! is_string($removePhoto)) {
                throw new \RuntimeException('Nội dung đánh giá không hợp lệ', 422);
            }

            $photo = $this->request->getFile('photo');
            if ($photo !== null && $photo->getError() === UPLOAD_ERR_NO_FILE) {
                $photo = null;
            }

            $review = $this->directory->saveReview(
                (int) $id,
                $this->uid(),
                (int) $rating,
                $comment,
                $photo,
                in_array(strtolower($removePhoto), ['1', 'true'], true)
            );

            return $this->success($review, 'Đã lưu đánh giá');
        });
    }

    public function reportReview($reviewId): ResponseInterface
    {
        return $this->handle(function () use ($reviewId) {
            $body = $this->body();
            $reason = $body['reason'] ?? '';
            $description = $body['description'] ?? '';
            if (! is_string($reason) || ! is_string($description)) {
                throw new \RuntimeException('Nội dung báo cáo không hợp lệ', 422);
            }
            $reportId = $this->directory->reportReview(
                (int) $reviewId,
                $this->uid(),
                $reason,
                trim($description)
            );

            return $this->success(['id' => $reportId], 'Đã gửi báo cáo', 201);
        });
    }

    private function body(): array
    {
        $body = $this->request->getJSON(true);

        return is_array($body) ? $body : [];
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
            if (in_array($code, [401, 403, 404, 409, 422, 500, 502], true)) {
                return $this->error($e->getMessage(), $code);
            }

            log_message('error', 'Location API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu địa điểm', 500);
        } catch (\Throwable $e) {
            log_message('error', 'Location API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu địa điểm', 500);
        }
    }
}
