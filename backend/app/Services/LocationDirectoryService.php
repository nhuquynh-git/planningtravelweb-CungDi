<?php

declare(strict_types=1);

namespace App\Services;

use App\Libraries\LocationSubmissionPhotoStorage;
use App\Libraries\LocationReviewPhotoStorage;
use App\Libraries\LocalStorage;
use CodeIgniter\HTTP\Files\UploadedFile;

class LocationDirectoryService
{
    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /** @return array<string,mixed> */
    public function directory(array $filters): array
    {
        $pageValue = $filters['page'] ?? 1;
        $perPageValue = $filters['per_page'] ?? 12;
        $queryValue = $filters['q'] ?? '';
        $sort = $filters['sort'] ?? 'newest';
        $providerClass = $filters['provider_class'] ?? '';
        $cityIds = $filters['city_ids'] ?? [];
        if ((! is_int($pageValue) && ! is_string($pageValue)) || ! ctype_digit((string) $pageValue) || (int) $pageValue < 1
            || (! is_int($perPageValue) && ! is_string($perPageValue)) || ! ctype_digit((string) $perPageValue) || (int) $perPageValue < 1
            || ! is_string($queryValue) || ! is_string($sort) || ! is_string($providerClass) || ! is_array($cityIds)) {
            throw new \RuntimeException('Bộ lọc địa điểm không hợp lệ', 422);
        }
        $page = (int) $pageValue;
        $perPage = min(24, (int) $perPageValue);
        $query = trim($queryValue);
        if (mb_strlen($query) > 255) {
            throw new \RuntimeException('Từ khóa tìm kiếm quá dài', 422);
        }
        if (! in_array($sort, ['newest', 'rating', 'name'], true)) {
            throw new \RuntimeException('Cách sắp xếp địa điểm không hợp lệ', 422);
        }
        if (mb_strlen($providerClass) > 64) {
            throw new \RuntimeException('Loại địa điểm không hợp lệ', 422);
        }
        $cityIds = array_values(array_unique(array_map(static function ($id): int {
            if ((! is_int($id) && ! is_string($id)) || ! ctype_digit((string) $id) || (int) $id < 1) {
                throw new \RuntimeException('Điểm đến lọc không hợp lệ', 422);
            }
            return (int) $id;
        }, $cityIds)));
        if (count($cityIds) > 20) {
            throw new \RuntimeException('Chỉ được lọc tối đa 20 điểm đến', 422);
        }
        if ($cityIds !== []) {
            $destinations = $this->db->table('cities')
                ->select('geoname_id, feature_type')
                ->whereIn('geoname_id', $cityIds)
                ->get()->getResultArray();
            if (count($destinations) !== count($cityIds)) {
                throw new \RuntimeException('Không tìm thấy một hoặc nhiều điểm đến đã chọn', 422);
            }
            $cityDestinationIds = [];
            $regionDestinationIds = [];
            foreach ($destinations as $destination) {
                if ($destination['feature_type'] === 'region') {
                    $regionDestinationIds[] = (int) $destination['geoname_id'];
                } else {
                    $cityDestinationIds[] = (int) $destination['geoname_id'];
                }
            }
        } else {
            $cityDestinationIds = [];
            $regionDestinationIds = [];
        }

        $builder = $this->publicLocations();
        $countBuilder = $this->publicLocations();
        foreach ([$builder, $countBuilder] as $locationBuilder) {
            if ($query !== '') {
                $locationBuilder->groupStart()
                    ->like('l.name', $query)
                    ->orLike('l.address', $query)
                    ->groupEnd();
            }
            if ($providerClass !== '') {
                $locationBuilder->where('l.provider_class', $providerClass);
            }
            if ($cityIds !== []) {
                $locationBuilder->groupStart();
                if ($cityDestinationIds !== []) {
                    $locationBuilder->whereIn('l.city_geoname_id', $cityDestinationIds);
                }
                if ($regionDestinationIds !== []) {
                    $regionCities = $this->db->table('cities')
                        ->select('geoname_id')
                        ->whereIn('admin1_geoname_id', $regionDestinationIds)
                        ->where('feature_type', 'city');
                    if ($cityDestinationIds !== []) {
                        $locationBuilder->orWhereIn('l.city_geoname_id', $regionCities);
                    } else {
                        $locationBuilder->whereIn('l.city_geoname_id', $regionCities);
                    }
                }
                $locationBuilder->groupEnd();
            }
        }

        $total = $countBuilder->countAllResults();
        $order = match ($sort) {
            'rating' => ['l.rating_avg' => 'DESC', 'l.rating_count' => 'DESC', 'l.name' => 'ASC'],
            'name' => ['l.name' => 'ASC'],
            default => ['ls.reviewed_at' => 'DESC', 'l.name' => 'ASC'],
        };
        foreach ($order as $column => $direction) {
            $builder->orderBy($column, $direction);
        }

        return [
            'locations' => $builder->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    /** @return array<string,mixed> */
    public function detail(int $locationId): array
    {
        $location = $this->publicLocations()
            ->where('l.id', $locationId)
            ->get()->getRowArray();
        if ($location === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm', 404);
        }
        $submitterId = (int) ($location['submitted_by_user_id'] ?? 0);
        $location['contributor'] = (new AchievementService())->identitiesForUsers([$submitterId])[$submitterId] ?? null;

        $ratingCounts = array_fill(1, 5, 0);
        foreach ($this->db->table('location_reviews')
            ->select('rating, COUNT(*) AS count', false)
            ->where('location_id', $locationId)
            ->where('status', 'visible')
            ->groupBy('rating')
            ->get()->getResultArray() as $row) {
            $ratingCounts[(int) $row['rating']] = (int) $row['count'];
        }
        $distribution = [];
        for ($rating = 5; $rating >= 1; $rating--) {
            $distribution[] = ['rating' => $rating, 'count' => $ratingCounts[$rating]];
        }

        $location['rating_distribution'] = $distribution;
        $location['review_photos'] = $this->db->table('location_reviews')
            ->select('id, photo_url, rating, created_at')
            ->where('location_id', $locationId)
            ->where('status', 'visible')
            ->where('photo_url IS NOT NULL', null, false)
            ->orderBy('created_at', 'desc')
            ->limit(12)
            ->get()->getResultArray();
        $location['affiliate_links'] = $this->db->table('affiliate_links')
            ->select('id, provider, link_type, title, image_url, price, url')
            ->where('location_id', $locationId)
            ->where('active', 1)
            ->orderBy('id', 'desc')
            ->get()->getResultArray();

        return $location;
    }

    /** @return array<string,mixed> */
    public function reviews(int $locationId, array $filters): array
    {
        $this->assertPublicLocation($locationId);
        $pageValue = $filters['page'] ?? 1;
        $perPageValue = $filters['per_page'] ?? 10;
        $ratingValue = $filters['rating'] ?? 0;
        $sort = $filters['sort'] ?? 'newest';
        if ((! is_int($pageValue) && ! is_string($pageValue)) || ! ctype_digit((string) $pageValue) || (int) $pageValue < 1
            || (! is_int($perPageValue) && ! is_string($perPageValue)) || ! ctype_digit((string) $perPageValue) || (int) $perPageValue < 1
            || (! is_int($ratingValue) && ! is_string($ratingValue)) || ! ctype_digit((string) $ratingValue)
            || ! is_string($sort)) {
            throw new \RuntimeException('Bộ lọc đánh giá không hợp lệ', 422);
        }
        $page = (int) $pageValue;
        $perPage = min(20, (int) $perPageValue);
        $rating = (int) $ratingValue;
        if ($rating !== 0 && ($rating < 1 || $rating > 5)) {
            throw new \RuntimeException('Bộ lọc số sao không hợp lệ', 422);
        }
        if (! in_array($sort, ['newest', 'highest'], true)) {
            throw new \RuntimeException('Cách sắp xếp đánh giá không hợp lệ', 422);
        }

        $builder = $this->reviewBuilder($locationId, $rating);
        $countBuilder = $this->reviewBuilder($locationId, $rating);
        $total = $countBuilder->countAllResults();
        $builder->orderBy($sort === 'highest' ? 'lr.rating' : 'lr.created_at', 'DESC')
            ->orderBy('lr.id', 'DESC');

        $reviewRows = $builder->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        $reviewIdentities = (new AchievementService())->identitiesForUsers(
            array_map(static fn (array $review): int => (int) $review['user_id'], $reviewRows)
        );
        foreach ($reviewRows as &$review) {
            $identity = $reviewIdentities[(int) $review['user_id']] ?? null;
            $review['reviewer_name'] = $identity['name'] ?? $review['reviewer_name'];
            $review['reviewer_avatar'] = $identity['avatar_url'] ?? $review['reviewer_avatar'];
            $review['reviewer_achievement_stars'] = $identity['achievement_stars'] ?? 0;
        }
        unset($review);

        return [
            'reviews' => $reviewRows,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    /** @return array<string,mixed>|null */
    public function myReview(int $locationId, int $userId): ?array
    {
        $this->assertPublicLocation($locationId);

        return $this->db->table('location_reviews')
            ->select(
                'id, user_id, location_id, rating, comment, photo_url, status, rejection_reason, '
                . 'pending_photo_key IS NOT NULL AS has_pending_photo, created_at, updated_at',
                false
            )
            ->where('location_id', $locationId)
            ->where('user_id', $userId)
            ->whereIn('status', ['visible', 'hidden', 'pending', 'rejected'])
            ->get()->getRowArray();
    }

    /** @return array<string,mixed> */
    public function saveReview(int $locationId, int $userId, int $rating, string $comment, ?UploadedFile $photo, bool $removePhoto): array
    {
        $this->assertPublicLocation($locationId);
        $comment = trim($comment);
        if ($rating < 1 || $rating > 5 || mb_strlen($comment) > 2000) {
            throw new \RuntimeException('Đánh giá cần có số sao hợp lệ và bình luận không quá 2.000 ký tự', 422);
        }

        $storage = new LocationReviewPhotoStorage();
        $newPhotoKey = $photo === null ? null : $storage->save($photo);
        $oldPhotoPath = null;
        $oldPendingPhotoKey = null;
        $pendingPhotoKey = null;
        $reviewId = 0;
        $location = $this->db->table('locations')->select('name')->where('id', $locationId)->get()->getRowArray();
        if ($location === null) {
            if ($newPhotoKey !== null) {
                $this->deletePendingReviewPhoto($storage, $newPhotoKey);
            }
            throw new \RuntimeException('Không tìm thấy địa điểm', 404);
        }
        $this->db->transBegin();

        try {
            $lockedLocation = $this->db->query(
                'SELECT id FROM locations WHERE id = ? FOR UPDATE',
                [$locationId]
            )->getRowArray();
            if ($lockedLocation === null) {
                throw new \RuntimeException('Không tìm thấy địa điểm', 404);
            }
            $existing = $this->db->query(
                'SELECT * FROM location_reviews WHERE location_id = ? AND user_id = ? FOR UPDATE',
                [$locationId, $userId]
            )->getRowArray();
            $oldPhotoPath = $existing['photo_url'] ?? null;
            $oldPendingPhotoKey = $existing['pending_photo_key'] ?? null;
            $pendingPhotoKey = $newPhotoKey ?? ($removePhoto ? null : $oldPendingPhotoKey);
            $hasPendingPhoto = $pendingPhotoKey !== null;
            $existingHasPhotoSlot = $existing !== null && (
                (($existing['status'] ?? '') === 'visible' && $oldPhotoPath !== null)
                || (($existing['status'] ?? '') === 'pending' && $oldPendingPhotoKey !== null)
            );
            if ($hasPendingPhoto && ! $existingHasPhotoSlot) {
                $photoCount = $this->db->table('location_reviews')
                    ->where('location_id', $locationId)
                    ->groupStart()
                    ->groupStart()->where('status', 'visible')->where('photo_url IS NOT NULL', null, false)->groupEnd()
                    ->orGroupStart()->where('status', 'pending')->where('pending_photo_key IS NOT NULL', null, false)->groupEnd()
                    ->groupEnd()
                    ->countAllResults();
                if ($photoCount >= 10) {
                    throw new \RuntimeException('Địa điểm đã đạt giới hạn 10 ảnh đánh giá', 422);
                }
            }
            $photoPath = $hasPendingPhoto ? null : ($removePhoto ? null : $oldPhotoPath);
            $wasHidden = ($existing['status'] ?? '') === 'hidden';
            $status = $hasPendingPhoto ? 'pending' : ($wasHidden ? 'hidden' : 'visible');
            $now = date('Y-m-d H:i:s');
            $values = [
                'rating' => $rating,
                'comment' => $comment === '' ? null : $comment,
                'photo_url' => $photoPath,
                'pending_photo_key' => $pendingPhotoKey,
                'status' => $status,
                'rejection_reason' => null,
                'reviewed_by_user_id' => null,
                'reviewed_at' => null,
                'updated_at' => $now,
            ];

            if ($existing === null) {
                $values += [
                    'user_id' => $userId,
                    'location_id' => $locationId,
                    'created_at' => $now,
                ];
                $this->db->table('location_reviews')->insert($values);
                $reviewId = (int) $this->db->insertID();
            } else {
                $this->db->table('location_reviews')->where('id', $existing['id'])->update($values);
                $reviewId = (int) $existing['id'];
            }
            if ($hasPendingPhoto) {
                (new NotificationService())->notifyLocationReviewPending(
                    $reviewId,
                    $locationId,
                    $userId,
                    (string) $location['name'],
                    $comment
                );
            }
            $this->refreshRating($locationId);
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể lưu đánh giá', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            if ($newPhotoKey !== null) {
                $this->deletePendingReviewPhoto($storage, $newPhotoKey);
            }
            throw $e;
        }

        if ($oldPhotoPath !== null && $oldPhotoPath !== $photoPath) {
            $this->deletePublishedReviewPhoto($storage, $oldPhotoPath);
        }
        if ($oldPendingPhotoKey !== null && $oldPendingPhotoKey !== $pendingPhotoKey) {
            $this->deletePendingReviewPhoto($storage, $oldPendingPhotoKey);
        }

        return $this->myReview($locationId, $userId) ?? [];
    }

    public function suggestionContext(int $locationId, int $userId): array
    {
        $location = $this->db->table('locations')
            ->where('id', $locationId)
            ->get()->getRowArray();
        if ($location === null || ! in_array($location['provider'], ['osm', 'manual'], true)) {
            throw new \RuntimeException('Nguồn vị trí đề xuất không hợp lệ', 404);
        }

        $existing = $this->db->table('location_submissions')
            ->where('location_id', $locationId)
            ->get()->getRowArray();
        if ($location['provider'] === 'manual' && $existing === null) {
            throw new \RuntimeException('Không tìm thấy đề xuất tọa độ riêng tư', 404);
        }
        if ($existing !== null) {
            $this->assertSubmissionCanBeEdited($existing, $userId);
        }

        return [
            'location' => $location,
            'submission' => $existing === null ? null : [
                'id' => (int) $existing['id'],
                'proposed_name' => $existing['proposed_name'],
                'description' => $existing['description'],
                'proposed_address' => $existing['proposed_address'],
                'has_initial_photo' => $existing['initial_photo_key'] !== null,
                'rejection_reason' => $existing['rejection_reason'],
            ],
        ];
    }

    public function submit(
        ?int $locationId,
        int $userId,
        string $proposedName,
        string $description,
        ?UploadedFile $photo,
        bool $removePhoto = false,
        ?array $manualLocation = null
    ): array {
        $proposedName = trim($proposedName);
        $description = trim($description);
        if ($proposedName === '' || mb_strlen($proposedName) > 150 || mb_strlen($description) > 2000) {
            throw new \RuntimeException('Tên địa điểm bắt buộc và mô tả tối đa 2.000 ký tự', 422);
        }

        if ($manualLocation === null && ($locationId === null || $locationId < 1)) {
            throw new \RuntimeException('Vui lòng chọn vị trí OSM hoặc nhập tọa độ', 422);
        }
        if ($manualLocation !== null) {
            $latitude = $manualLocation['lat'] ?? null;
            $longitude = $manualLocation['lng'] ?? null;
            $address = $manualLocation['address'] ?? '';
            if ((! is_int($latitude) && ! is_float($latitude) && ! is_string($latitude))
                || (! is_int($longitude) && ! is_float($longitude) && ! is_string($longitude))
                || ! is_numeric($latitude) || ! is_numeric($longitude)
                || ! is_finite((float) $latitude) || ! is_finite((float) $longitude)
                || (float) $latitude < -90 || (float) $latitude > 90
                || (float) $longitude < -180 || (float) $longitude > 180
                || ! is_string($address) || mb_strlen(trim($address)) > 500) {
                throw new \RuntimeException('Tọa độ hoặc địa chỉ nhập thủ công không hợp lệ', 422);
            }
            $manualLocation = [
                'lat' => round((float) $latitude, 7),
                'lng' => round((float) $longitude, 7),
                'address' => trim($address),
            ];
        }

        $location = null;
        if ($locationId !== null) {
            $location = $this->db->table('locations')->where('id', $locationId)->get()->getRowArray();
            if ($location === null
                || ($manualLocation === null && $location['provider'] !== 'osm')
                || ($manualLocation !== null && $location['provider'] !== 'manual')) {
                throw new \RuntimeException('Nguồn hoặc vị trí đề xuất không hợp lệ', 404);
            }
            $approved = $this->db->table('location_submissions')
                ->where('location_id', $locationId)
                ->where('status', 'approved')
                ->countAllResults();
            if ($approved > 0) {
                throw new \RuntimeException('Địa điểm này đã công khai trên website. Vui lòng xem địa điểm thay vì đề xuất lại', 409);
            }
            if ($manualLocation !== null
                && (number_format((float) $location['lat'], 7, '.', '') !== number_format($manualLocation['lat'], 7, '.', '')
                    || number_format((float) $location['lng'], 7, '.', '') !== number_format($manualLocation['lng'], 7, '.', ''))) {
                throw new \RuntimeException('Không thể thay đổi tọa độ của đề xuất đã tạo', 422);
            }
        }
        if ($manualLocation !== null) {
            $approvedNearby = $this->db->table('locations l')
                ->select('l.id,l.name,l.lat,l.lng', false)
                ->join('location_submissions ls', 'ls.location_id = l.id')
                ->where('ls.status', 'approved')
                ->where('l.lat IS NOT NULL', null, false)
                ->where('l.lng IS NOT NULL', null, false)
                ->get()->getResultArray();
            foreach ($approvedNearby as $approvedLocation) {
                $distance = $this->distanceMeters(
                    (float) $manualLocation['lat'],
                    (float) $manualLocation['lng'],
                    (float) $approvedLocation['lat'],
                    (float) $approvedLocation['lng']
                );
                if ($distance <= 300) {
                    throw new \RuntimeException('Đã có địa điểm công khai gần tọa độ này. Vui lòng xem địa điểm thay vì đề xuất lại', 409);
                }
            }
        }

        $photoStorage = new LocationSubmissionPhotoStorage();
        $newPhotoKey = null;
        $oldPhotoKey = null;
        $submissionId = 0;
        $this->db->transBegin();

        try {
            if ($locationId === null && $manualLocation !== null) {
                $providerPlaceId = 'coords:' . number_format($manualLocation['lat'], 7, '.', '')
                    . ',' . number_format($manualLocation['lng'], 7, '.', '');
                $location = $this->db->query(
                    'SELECT * FROM locations WHERE provider = ? AND provider_place_id = ? FOR UPDATE',
                    ['manual', $providerPlaceId]
                )->getRowArray();
                if ($location === null) {
                    $now = date('Y-m-d H:i:s');
                    $this->db->table('locations')->insert([
                        'provider' => 'manual',
                        'provider_place_id' => $providerPlaceId,
                        'name' => 'Địa điểm đang chờ duyệt',
                        'address' => null,
                        'lat' => $manualLocation['lat'],
                        'lng' => $manualLocation['lng'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                    $locationId = (int) $this->db->insertID();
                } else {
                    $locationId = (int) $location['id'];
                }
            }

            $existing = $this->db->query(
                'SELECT * FROM location_submissions WHERE location_id = ? FOR UPDATE',
                [$locationId]
            )->getRowArray();
            if ($existing !== null) {
                $this->assertSubmissionCanBeEdited($existing, $userId);
                $oldPhotoKey = $existing['initial_photo_key'];
            }

            if ($photo !== null) {
                $newPhotoKey = $photoStorage->save($photo);
            }
            $photoKey = $newPhotoKey ?? ($removePhoto ? null : $oldPhotoKey);
            $values = [
                'proposed_name' => $proposedName,
                'description' => $description === '' ? null : $description,
                'proposed_address' => $manualLocation === null || $manualLocation['address'] === ''
                    ? null
                    : $manualLocation['address'],
                'initial_photo_key' => $photoKey,
                'status' => 'pending',
                'reviewed_by_user_id' => null,
                'reviewed_at' => null,
                'rejection_reason' => null,
                'updated_at' => date('Y-m-d H:i:s'),
            ];

            if ($existing === null) {
                $values += [
                    'location_id' => $locationId,
                    'submitted_by_user_id' => $userId,
                    'created_at' => date('Y-m-d H:i:s'),
                ];
                $this->db->table('location_submissions')->insert($values);
                $submissionId = (int) $this->db->insertID();
            } else {
                $this->db->table('location_submissions')->where('id', $existing['id'])->update($values);
                $submissionId = (int) $existing['id'];
            }
            (new NotificationService())->notifyLocationSubmissionPending(
                $submissionId,
                (int) $locationId,
                $userId,
                $proposedName
            );

            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể gửi đề xuất địa điểm', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            if ($newPhotoKey !== null) {
                $this->deleteSubmissionPhoto($photoStorage, $newPhotoKey);
            }
            throw $e;
        }

        if ($oldPhotoKey !== null && ($removePhoto || $newPhotoKey !== null) && $oldPhotoKey !== $newPhotoKey) {
            $this->deleteSubmissionPhoto($photoStorage, $oldPhotoKey);
        }

        return ['id' => $locationId, 'submission_id' => $submissionId, 'status' => 'pending'];
    }

    /** @return list<array<string,mixed>> */
    public function mySubmissions(int $userId): array
    {
        return $this->db->table('location_submissions ls')
            ->select(
                "ls.id AS submission_id, ls.status, ls.rejection_reason, ls.created_at, ls.reviewed_at,
                 ls.proposed_name AS name, ls.description,
                 (ls.initial_photo_key IS NOT NULL) AS has_private_photo, l.initial_photo_url,
                 l.id AS location_id, COALESCE(ls.proposed_address, l.address) AS address,
                 l.provider_class, l.provider_type, l.rating_avg, l.rating_count",
                false
            )
            ->join('locations l', 'l.id = ls.location_id')
            ->where('ls.submitted_by_user_id', $userId)
            ->orderBy('ls.created_at', 'desc')
            ->get()->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    public function pendingSubmissions(): array
    {
        return $this->db->table('location_submissions ls')
            ->select(
                'ls.id AS submission_id, ls.created_at AS submitted_at, ls.proposed_name, ls.description, l.provider,
                 (ls.initial_photo_key IS NOT NULL) AS has_initial_photo, l.name AS osm_name, l.id AS location_id,
                 COALESCE(ls.proposed_address, l.address) AS address,
                 l.provider_class, l.provider_type, l.lat, l.lng',
                false
            )
            ->join('locations l', 'l.id = ls.location_id')
            ->join('users u', 'u.id = ls.submitted_by_user_id')
            ->join('user_profiles up', 'up.user_id = ls.submitted_by_user_id', 'left')
            ->select("COALESCE(NULLIF(up.display_name, ''), u.username, 'Người dùng') AS submitter_name", false)
            ->where('ls.status', 'pending')
            ->orderBy('ls.created_at', 'asc')
            ->get()->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    public function pendingReviews(): array
    {
        return $this->db->table('location_reviews lr')
            ->select(
                "lr.id AS review_id, lr.location_id, lr.rating, lr.comment, lr.created_at,
                 l.name AS location_name,
                 COALESCE(NULLIF(up.display_name, ''), u.username, 'Người dùng') AS reviewer_name",
                false
            )
            ->join('locations l', 'l.id = lr.location_id')
            ->join('users u', 'u.id = lr.user_id')
            ->join('user_profiles up', 'up.user_id = lr.user_id', 'left')
            ->where('lr.status', 'pending')
            ->where('lr.pending_photo_key IS NOT NULL', null, false)
            ->orderBy('lr.created_at', 'asc')
            ->get()->getResultArray();
    }

    /** @return array{submissions:int,reviews:int} */
    public function pendingQueueCounts(): array
    {
        return [
            'submissions' => (int) $this->db->table('location_submissions')
                ->where('status', 'pending')->countAllResults(),
            'reviews' => (int) $this->db->table('location_reviews')
                ->where('status', 'pending')
                ->where('pending_photo_key IS NOT NULL', null, false)
                ->countAllResults(),
        ];
    }

    /** @param list<int> $submissionIds */
    public function bulkModerateSubmissions(array $submissionIds, int $adminId): void
    {
        foreach ($submissionIds as $submissionId) {
            $this->moderateSubmission($submissionId, $adminId, true);
        }
    }

    /** @param list<int> $reviewIds */
    public function bulkModerateReviewPhotos(array $reviewIds, int $adminId): void
    {
        foreach ($reviewIds as $reviewId) {
            $this->moderateReviewPhoto($reviewId, $adminId, true);
        }
    }

    /** @param list<int> $reportIds */
    public function bulkModerateReviewReports(array $reportIds, int $adminId, bool $hide): void
    {
        foreach ($reportIds as $reportId) {
            $this->moderateReviewReport($reportId, $adminId, $hide);
        }
    }

    /** @param array<string,mixed> $input */
    public function updatePublicLocation(int $locationId, int $adminId, array $input): void
    {
        $this->assertPublicLocation($locationId);
        $name = trim((string) ($input['name'] ?? ''));
        $address = trim((string) ($input['address'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150
            || mb_strlen($address) > 500 || mb_strlen($description) > 2000) {
            throw new \RuntimeException('Tên, địa chỉ hoặc mô tả địa điểm không hợp lệ', 422);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $this->db->table('locations')->where('id', $locationId)->update([
                'name' => $name,
                'address' => $address === '' ? null : $address,
                'description' => $description === '' ? null : $description,
                'updated_at' => $now,
            ]);
            $this->db->table('location_submissions')
                ->where('location_id', $locationId)
                ->where('status', 'approved')
                ->update([
                    'proposed_name' => $name,
                    'proposed_address' => $address === '' ? null : $address,
                    'description' => $description === '' ? null : $description,
                    'updated_at' => $now,
                ]);
            (new AdminAuditService())->record($adminId, 'update', 'location', $locationId, ['name' => $name]);
            $this->db->transComplete();
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể cập nhật địa điểm', 500);
            }
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function updatePublicLocationPhoto(int $locationId, int $adminId, ?UploadedFile $photo): string
    {
        $this->assertPublicLocation($locationId);
        if ($photo === null) {
            throw new \RuntimeException('Vui lòng chọn ảnh địa điểm', 422);
        }
        $location = $this->db->table('locations')
            ->select('initial_photo_url')
            ->where('id', $locationId)
            ->get()->getRowArray();
        if ($location === null) {
            throw new \RuntimeException('Không tìm thấy địa điểm công khai', 404);
        }

        $storage = new LocalStorage('public/uploads/location-covers', '/uploads/location-covers');
        $path = $storage->save($photo);
        $this->db->transBegin();
        try {
            $this->db->table('locations')->where('id', $locationId)->update([
                'initial_photo_url' => $path,
                'cover_review_id' => null,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            (new AdminAuditService())->record($adminId, 'update', 'location', $locationId, [
                'cover_url' => $path,
            ]);
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể cập nhật ảnh địa điểm', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            try {
                $storage->delete($path);
            } catch (\RuntimeException $cleanupError) {
                log_message('warning', 'Không thể xóa ảnh địa điểm tải lên chưa được lưu: ' . $cleanupError->getMessage());
            }
            throw $e;
        }

        $oldPath = (string) ($location['initial_photo_url'] ?? '');
        if ($oldPath !== '' && $oldPath !== $path) {
            $this->deletePublishedLocationPhoto($oldPath, $storage);
        }

        return $path;
    }

    /** @return array{path:string,mime:string} */
    public function pendingReviewPhoto(int $reviewId): array
    {
        $review = $this->db->table('location_reviews')
            ->select('pending_photo_key')
            ->where('id', $reviewId)
            ->where('status', 'pending')
            ->get()->getRowArray();
        if ($review === null || $review['pending_photo_key'] === null) {
            throw new \RuntimeException('Không tìm thấy ảnh đánh giá đang chờ duyệt', 404);
        }

        return (new LocationReviewPhotoStorage())->file($review['pending_photo_key']);
    }

    public function moderateReviewPhoto(int $reviewId, int $adminId, bool $approve, string $reason = ''): void
    {
        $reason = trim($reason);
        if (! $approve && mb_strlen($reason) > 1000) {
            throw new \RuntimeException('Lý do từ chối tối đa 1.000 ký tự', 422);
        }

        $storage = new LocationReviewPhotoStorage();
        $publishedPhotoUrl = null;
        $photoKey = null;
        $locationId = 0;
        $userId = 0;
        $locationName = '';
        $this->db->transBegin();
        try {
            $review = $this->db->query(
                'SELECT * FROM location_reviews WHERE id = ? FOR UPDATE',
                [$reviewId]
            )->getRowArray();
            if ($review === null || $review['status'] !== 'pending' || $review['pending_photo_key'] === null) {
                throw new \RuntimeException('Không tìm thấy đánh giá đang chờ duyệt', 404);
            }

            $photoKey = $review['pending_photo_key'];
            $locationId = (int) $review['location_id'];
            $userId = (int) $review['user_id'];
            $location = $this->db->table('locations')->select('name')->where('id', $locationId)->get()->getRowArray();
            if ($location === null) {
                throw new \RuntimeException('Không tìm thấy địa điểm', 404);
            }
            $locationName = (string) $location['name'];
            if ($approve) {
                $publishedPhotoUrl = $storage->publish($photoKey);
            }

            $this->db->table('location_reviews')->where('id', $reviewId)->update([
                'status' => $approve ? 'visible' : 'rejected',
                'photo_url' => $publishedPhotoUrl,
                'pending_photo_key' => $approve ? null : $photoKey,
                'rejection_reason' => $approve ? null : ($reason === '' ? null : $reason),
                'reviewed_by_user_id' => $adminId,
                'reviewed_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->refreshRating($locationId);
            (new NotificationService())->notifyLocationReviewResult(
                $userId,
                $locationId,
                $locationName,
                $approve,
                $reason
            );
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể cập nhật trạng thái đánh giá', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            if ($publishedPhotoUrl !== null) {
                $this->deletePublishedReviewPhoto($storage, $publishedPhotoUrl);
            }
            throw $e;
        }

        if ($approve && $photoKey !== null) {
            $this->deletePendingReviewPhoto($storage, $photoKey);
        }
    }

    /** @return array{path:string,mime:string} */
    public function submissionPhoto(int $submissionId, int $userId, bool $isAdmin): array
    {
        $submission = $this->db->table('location_submissions')
            ->select('submitted_by_user_id, initial_photo_key')
            ->where('id', $submissionId)
            ->get()->getRowArray();
        if ($submission === null || (! $isAdmin && (int) $submission['submitted_by_user_id'] !== $userId)) {
            throw new \RuntimeException('Không tìm thấy ảnh đề xuất', 404);
        }
        if ($submission['initial_photo_key'] === null) {
            throw new \RuntimeException('Đề xuất này không có ảnh riêng tư', 404);
        }

        return (new LocationSubmissionPhotoStorage())->file($submission['initial_photo_key']);
    }

    public function moderateSubmission(
        int $submissionId,
        int $adminId,
        bool $approve,
        string $reason = '',
        array $edits = [],
        ?UploadedFile $photo = null
    ): void
    {
        $reason = trim($reason);
        if (! $approve && mb_strlen($reason) > 1000) {
            throw new \RuntimeException('Lý do từ chối tối đa 1.000 ký tự', 422);
        }
        foreach (['proposed_name', 'proposed_address', 'description'] as $field) {
            if (isset($edits[$field]) && ! is_string($edits[$field])) {
                throw new \RuntimeException('Thông tin chỉnh sửa địa điểm không hợp lệ', 422);
            }
        }

        $photoStorage = new LocationSubmissionPhotoStorage();
        $publishedPhotoUrl = null;
        $newPhotoKey = $approve && $photo !== null ? $photoStorage->save($photo) : null;
        $privatePhotoKey = null;
        $oldPhotoKey = null;
        $submitterId = 0;
        $locationId = 0;
        $name = '';
        $address = '';
        $description = '';
        $this->db->transBegin();
        try {
            $submission = $this->db->query(
                'SELECT * FROM location_submissions WHERE id = ? FOR UPDATE',
                [$submissionId]
            )->getRowArray();
            if ($submission === null) {
                throw new \RuntimeException('Không tìm thấy đề xuất', 404);
            }
            if ($submission['status'] !== 'pending') {
                throw new \RuntimeException('Đề xuất này đã được xử lý', 409);
            }
            $submitterId = (int) $submission['submitted_by_user_id'];
            $locationId = (int) $submission['location_id'];
            $name = trim($edits['proposed_name'] ?? (string) $submission['proposed_name']);
            $address = trim($edits['proposed_address'] ?? (string) ($submission['proposed_address'] ?? ''));
            $description = trim($edits['description'] ?? (string) ($submission['description'] ?? ''));
            if ($approve && ($name === '' || mb_strlen($name) > 150
                || mb_strlen($address) > 500 || mb_strlen($description) > 2000)) {
                throw new \RuntimeException('Tên, địa chỉ hoặc mô tả địa điểm không hợp lệ', 422);
            }
            $oldPhotoKey = $submission['initial_photo_key'];
            $privatePhotoKey = $newPhotoKey ?? $oldPhotoKey;
            if ($approve && $privatePhotoKey !== null) {
                $publishedPhotoUrl = $photoStorage->publish($privatePhotoKey);
            }
            $submissionValues = [
                'status' => $approve ? 'approved' : 'rejected',
                'reviewed_by_user_id' => $adminId,
                'reviewed_at' => date('Y-m-d H:i:s'),
                'rejection_reason' => $approve ? null : $reason,
                'initial_photo_key' => $approve ? null : $privatePhotoKey,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
            if ($approve) {
                $submissionValues['proposed_name'] = $name;
                $submissionValues['proposed_address'] = $address === '' ? null : $address;
                $submissionValues['description'] = $description === '' ? null : $description;
                $location = $this->db->table('locations')
                    ->select('lat, lng')
                    ->where('id', $locationId)
                    ->get()->getRowArray();
                $locationValues = [
                    'name' => $name,
                    'description' => $description === '' ? null : $description,
                    'address' => $address === '' ? null : $address,
                ];
                if ($location !== null && is_numeric($location['lat']) && is_numeric($location['lng'])) {
                    $city = (new CityCatalogService())->nearest((float) $location['lat'], (float) $location['lng']);
                    if ($city !== null) {
                        $locationValues['city_geoname_id'] = (int) $city['id'];
                    }
                }
                if ($publishedPhotoUrl !== null) {
                    $locationValues['initial_photo_url'] = $publishedPhotoUrl;
                }
                $this->db->table('locations')->where('id', $locationId)->update($locationValues);
            }
            $this->db->table('location_submissions')->where('id', $submissionId)->update($submissionValues);
            (new NotificationService())->notifyLocationSubmissionResult(
                $submitterId,
                $locationId,
                $approve ? $name : (string) $submission['proposed_name'],
                $approve,
                $reason
            );
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể cập nhật trạng thái đề xuất', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            if ($publishedPhotoUrl !== null) {
                $this->deletePublishedSubmissionPhoto($photoStorage, $publishedPhotoUrl);
            }
            if ($newPhotoKey !== null) {
                $this->deleteSubmissionPhoto($photoStorage, $newPhotoKey);
            }
            throw $e;
        }
        if ($approve) {
            (new AchievementService())->recordApprovedLocation($submissionId, $submitterId);
        }
        if ($approve && $privatePhotoKey !== null) {
            $this->deleteSubmissionPhoto($photoStorage, $privatePhotoKey);
        }
        if ($approve && $oldPhotoKey !== null && $oldPhotoKey !== $privatePhotoKey) {
            $this->deleteSubmissionPhoto($photoStorage, $oldPhotoKey);
        }
        if (! $approve && $newPhotoKey !== null && $oldPhotoKey !== null) {
            $this->deleteSubmissionPhoto($photoStorage, $oldPhotoKey);
        }
    }

    /** @return list<array<string,mixed>> */
    public function pendingReviewReports(): array
    {
        return $this->db->table('reports r')
            ->select('r.id AS report_id, r.reason, r.description, r.created_at AS reported_at, lr.id AS review_id, lr.location_id, lr.rating, lr.comment, lr.photo_url, l.name AS location_name, up.display_name AS reviewer_name')
            ->join('location_reviews lr', 'lr.id = r.reported_review_id')
            ->join('locations l', 'l.id = lr.location_id')
            ->join('user_profiles up', 'up.user_id = lr.user_id', 'left')
            ->where('r.reported_review_id IS NOT NULL', null, false)
            ->where('r.status', 'pending')
            ->orderBy('r.created_at', 'asc')
            ->get()->getResultArray();
    }

    public function reportReview(int $reviewId, int $reporterId, string $reason, string $description): int
    {
        $allowedReasons = ['spam', 'offensive', 'inappropriate_photo', 'other'];
        if (! in_array($reason, $allowedReasons, true) || mb_strlen($description) > 1000) {
            throw new \RuntimeException('Nội dung báo cáo không hợp lệ', 422);
        }
        $review = $this->db->table('location_reviews')->where('id', $reviewId)->get()->getRowArray();
        if ($review === null || $review['status'] !== 'visible') {
            throw new \RuntimeException('Không tìm thấy đánh giá để báo cáo', 404);
        }
        $this->assertPublicLocation((int) $review['location_id']);
        if ((int) $review['user_id'] === $reporterId) {
            throw new \RuntimeException('Bạn không thể báo cáo đánh giá của chính mình', 422);
        }
        if ($this->db->table('reports')
            ->where('reporter_id', $reporterId)
            ->where('reported_review_id', $reviewId)
            ->countAllResults() > 0) {
            throw new \RuntimeException('Bạn đã báo cáo đánh giá này', 409);
        }

        $this->db->table('reports')->insert([
            'reporter_id' => $reporterId,
            'reported_review_id' => $reviewId,
            'reason' => $reason,
            'description' => $description === '' ? null : $description,
            'status' => 'pending',
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        return (int) $this->db->insertID();
    }

    public function moderateReviewReport(int $reportId, int $adminId, bool $hide, string $note = ''): void
    {
        $this->db->transBegin();
        try {
            $report = $this->db->query(
                'SELECT * FROM reports WHERE id = ? AND reported_review_id IS NOT NULL FOR UPDATE',
                [$reportId]
            )->getRowArray();
            if ($report === null || $report['status'] !== 'pending') {
                throw new \RuntimeException('Không tìm thấy báo cáo đang chờ xử lý', 404);
            }
            $reviewId = (int) $report['reported_review_id'];
            $review = $this->db->table('location_reviews')->where('id', $reviewId)->get()->getRowArray();
            if ($review === null) {
                throw new \RuntimeException('Đánh giá không còn tồn tại', 404);
            }

            if ($hide) {
                $this->db->table('location_reviews')->where('id', $reviewId)->update([
                    'status' => 'hidden',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
                $this->db->table('locations')
                    ->where('id', $review['location_id'])
                    ->where('cover_review_id', $reviewId)
                    ->update(['cover_review_id' => null]);
                $this->refreshRating((int) $review['location_id']);
                $this->db->table('reports')
                    ->where('reported_review_id', $reviewId)
                    ->where('status', 'pending')
                    ->update([
                        'status' => 'resolved',
                        'handled_by' => $adminId,
                        'resolution_note' => $note === '' ? null : $note,
                        'handled_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
            } else {
                $this->db->table('reports')->where('id', $reportId)->update([
                    'status' => 'dismissed',
                    'handled_by' => $adminId,
                    'resolution_note' => $note === '' ? null : $note,
                    'handled_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            }
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể xử lý báo cáo', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function chooseCover(int $locationId, int $reviewId): void
    {
        $this->assertPublicLocation($locationId);
        $review = $this->db->table('location_reviews')
            ->where('id', $reviewId)
            ->where('location_id', $locationId)
            ->where('status', 'visible')
            ->where('photo_url IS NOT NULL', null, false)
            ->get()->getRowArray();
        if ($review === null) {
            throw new \RuntimeException('Chỉ được chọn ảnh từ đánh giá công khai của địa điểm này', 422);
        }

        $this->db->table('locations')->where('id', $locationId)->update(['cover_review_id' => $reviewId]);
    }

    private function assertSubmissionCanBeEdited(array $submission, int $userId): void
    {
        if ($submission['status'] === 'approved') {
            throw new \RuntimeException('Địa điểm này đã được công khai', 409);
        }
        if ($submission['status'] === 'pending') {
            throw new \RuntimeException('Đề xuất địa điểm này đang chờ admin duyệt', 409);
        }
        if ((int) $submission['submitted_by_user_id'] !== $userId) {
            throw new \RuntimeException('Địa điểm này đã được người khác đề xuất và từ chối', 409);
        }
    }

    private function deleteSubmissionPhoto(LocationSubmissionPhotoStorage $storage, string $key): void
    {
        try {
            $storage->delete($key);
        } catch (\RuntimeException $e) {
            log_message('warning', 'Không thể xóa ảnh đề xuất riêng tư: ' . $e->getMessage());
        }
    }

    private function deletePublishedSubmissionPhoto(LocationSubmissionPhotoStorage $storage, string $url): void
    {
        try {
            $storage->deletePublished($url);
        } catch (\RuntimeException $e) {
            log_message('warning', 'Không thể xóa ảnh địa điểm đã phát hành: ' . $e->getMessage());
        }
    }

    private function deletePublishedLocationPhoto(string $url, LocalStorage $storage): void
    {
        try {
            if (str_starts_with($url, '/uploads/location-submissions/')) {
                (new LocationSubmissionPhotoStorage())->deletePublished($url);
            } elseif (str_starts_with($url, '/uploads/location-covers/')) {
                $storage->delete($url);
            }
        } catch (\RuntimeException $e) {
            log_message('warning', 'Không thể xóa ảnh địa điểm đã thay thế: ' . $e->getMessage());
        }
    }

    private function distanceMeters(float $latA, float $lngA, float $latB, float $lngB): float
    {
        $earthRadius = 6371000.0;
        $latDelta = deg2rad($latB - $latA);
        $lngDelta = deg2rad($lngB - $lngA);
        $a = sin($latDelta / 2) ** 2
            + cos(deg2rad($latA)) * cos(deg2rad($latB)) * sin($lngDelta / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(max(0.0, 1 - $a)));
    }

    private function publicLocations(): \CodeIgniter\Database\BaseBuilder
    {
        return $this->db->table('locations l')
            ->select(
                "l.id, l.name, l.address, l.description, l.lat, l.lng, l.provider, l.provider_class, l.provider_type,
                 l.city_geoname_id, COALESCE(c.name_vi, c.name) AS city_name,
                 ls.submitted_by_user_id,
                 l.rating_avg, l.rating_count, l.cover_review_id, ls.reviewed_at AS published_at,
                 COALESCE((SELECT lr.photo_url FROM location_reviews lr
                  WHERE lr.id = l.cover_review_id AND lr.location_id = l.id
                    AND lr.status = 'visible' AND lr.photo_url IS NOT NULL), l.initial_photo_url) AS cover_photo_url",
                false
            )
            ->join('location_submissions ls', 'ls.location_id = l.id')
            ->join('cities c', 'c.geoname_id = l.city_geoname_id', 'left')
            ->where('ls.status', 'approved');
    }

    private function assertPublicLocation(int $locationId): void
    {
        $exists = $this->db->table('location_submissions')
            ->where('location_id', $locationId)
            ->where('status', 'approved')
            ->countAllResults();
        if ($exists === 0) {
            throw new \RuntimeException('Không tìm thấy địa điểm công khai', 404);
        }
    }

    private function reviewBuilder(int $locationId, int $rating): \CodeIgniter\Database\BaseBuilder
    {
        $builder = $this->db->table('location_reviews lr')
            ->select(
                "lr.id, lr.user_id, lr.rating, lr.comment, lr.photo_url, lr.created_at, lr.updated_at,
                 COALESCE(NULLIF(up.display_name, ''), u.username, 'Người dùng') AS reviewer_name, up.avatar AS reviewer_avatar",
                false
            )
            ->join('users u', 'u.id = lr.user_id')
            ->join('user_profiles up', 'up.user_id = lr.user_id', 'left')
            ->where('lr.location_id', $locationId)
            ->where('lr.status', 'visible');
        if ($rating > 0) {
            $builder->where('lr.rating', $rating);
        }

        return $builder;
    }

    private function refreshRating(int $locationId): void
    {
        $rating = $this->db->table('location_reviews')
            ->select('COUNT(*) AS total, COALESCE(AVG(rating), 0) AS average', false)
            ->where('location_id', $locationId)
            ->where('status', 'visible')
            ->get()->getRowArray();
        $this->db->table('locations')->where('id', $locationId)->update([
            'rating_count' => (int) ($rating['total'] ?? 0),
            'rating_avg' => round((float) ($rating['average'] ?? 0), 2),
        ]);
    }

    private function deletePendingReviewPhoto(LocationReviewPhotoStorage $storage, string $key): void
    {
        try {
            $storage->delete($key);
        } catch (\RuntimeException $e) {
            log_message('warning', 'Không thể xóa ảnh đánh giá chờ duyệt: ' . $e->getMessage());
        }
    }

    private function deletePublishedReviewPhoto(LocationReviewPhotoStorage $storage, string $url): void
    {
        try {
            $storage->deletePublished($url);
        } catch (\RuntimeException $e) {
            log_message('warning', 'Không thể xóa ảnh đánh giá đã phát hành: ' . $e->getMessage());
        }
    }
}
