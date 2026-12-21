<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\AdminAuditService;
use App\Services\LocationDirectoryService;
use CodeIgniter\HTTP\ResponseInterface;

class AdminLocation extends BaseApiController
{
    private AuthService $auth;
    private LocationDirectoryService $directory;
    private AdminAuditService $audit;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->directory = new LocationDirectoryService();
        $this->audit = new AdminAuditService();
    }

    public function submissions(): ResponseInterface
    {
        return $this->handle(function () {
            $this->adminId();

            return $this->success(['submissions' => $this->directory->pendingSubmissions()]);
        });
    }

    public function pendingCounts(): ResponseInterface
    {
        return $this->handle(function () {
            $this->adminId();

            return $this->success($this->directory->pendingQueueCounts());
        });
    }

    public function approve($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $data = $this->request->getPost();
            $photo = $this->request->getFile('photo');
            if ($photo !== null && $photo->getError() === UPLOAD_ERR_NO_FILE) {
                $photo = null;
            }
            $this->directory->moderateSubmission((int) $id, $adminId, true, '', $data, $photo);
            $this->audit->record($adminId, 'approve', 'location_submission', (int) $id);

            return $this->success(null, 'Đã công khai địa điểm');
        });
    }

    public function reject($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $reason = $this->body()['reason'] ?? '';
            if (! is_string($reason)) {
                throw new \RuntimeException('Lý do từ chối không hợp lệ', 422);
            }
            $reason = trim($reason);
            $this->directory->moderateSubmission((int) $id, $adminId, false, $reason);
            $this->audit->record($adminId, 'reject', 'location_submission', (int) $id, ['reason' => $reason]);

            return $this->success(null, 'Đã từ chối đề xuất');
        });
    }

    public function bulkSubmissions(): ResponseInterface
    {
        return $this->handle(function () {
            $adminId = $this->adminId();
            $body = $this->body();
            $ids = $this->bulkIds($body['ids'] ?? []);
            $action = (string) ($body['action'] ?? '');
            if ($action !== 'approve') {
                throw new \RuntimeException('Thao tác hàng loạt đề xuất không hợp lệ', 422);
            }
            $this->directory->bulkModerateSubmissions($ids, $adminId);
            $this->audit->record($adminId, 'bulk_approve', 'location_submission', 0, ['ids' => $ids]);

            return $this->success(null, 'Đã duyệt tất cả đề xuất đã chọn');
        });
    }

    public function pendingReviews(): ResponseInterface
    {
        return $this->handle(function () {
            $this->adminId();

            return $this->success(['reviews' => $this->directory->pendingReviews()]);
        });
    }

    public function approveReview($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $this->directory->moderateReviewPhoto((int) $id, $adminId, true);
            $this->audit->record($adminId, 'approve', 'location_review', (int) $id);

            return $this->success(null, 'Đã duyệt đánh giá và ảnh');
        });
    }

    public function rejectReview($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $reason = $this->body()['reason'] ?? '';
            if (! is_string($reason)) {
                throw new \RuntimeException('Lý do từ chối không hợp lệ', 422);
            }
            $reason = trim($reason);
            $this->directory->moderateReviewPhoto((int) $id, $adminId, false, $reason);
            $this->audit->record($adminId, 'reject', 'location_review', (int) $id, ['reason' => $reason]);

            return $this->success(null, 'Đã từ chối đánh giá');
        });
    }

    public function bulkReviews(): ResponseInterface
    {
        return $this->handle(function () {
            $adminId = $this->adminId();
            $body = $this->body();
            $ids = $this->bulkIds($body['ids'] ?? []);
            $action = (string) ($body['action'] ?? '');
            if ($action !== 'approve') {
                throw new \RuntimeException('Thao tác hàng loạt đánh giá không hợp lệ', 422);
            }
            $this->directory->bulkModerateReviewPhotos($ids, $adminId);
            $this->audit->record($adminId, 'bulk_approve', 'location_review', 0, ['ids' => $ids]);

            return $this->success(null, 'Đã duyệt tất cả đánh giá có ảnh đã chọn');
        });
    }

    public function reviewReports(): ResponseInterface
    {
        return $this->handle(function () {
            $this->adminId();

            return $this->success(['reports' => $this->directory->pendingReviewReports()]);
        });
    }

    public function resolveReviewReport($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $body = $this->body();
            $action = $body['action'] ?? '';
            $note = $body['note'] ?? '';
            if (! is_string($action) || ! is_string($note)) {
                throw new \RuntimeException('Nội dung kiểm duyệt không hợp lệ', 422);
            }
            if (! in_array($action, ['hide', 'dismiss'], true)) {
                throw new \RuntimeException('Thao tác kiểm duyệt không hợp lệ', 422);
            }
            $this->directory->moderateReviewReport(
                (int) $id,
                $adminId,
                $action === 'hide',
                trim($note)
            );
            $this->audit->record($adminId, $action === 'hide' ? 'resolve' : 'dismiss', 'report', (int) $id, [
                'target_type' => 'review',
                'note' => trim($note),
            ]);

            return $this->success(null, $action === 'hide' ? 'Đã ẩn đánh giá' : 'Đã bỏ qua báo cáo');
        });
    }

    public function bulkReviewReports(): ResponseInterface
    {
        return $this->handle(function () {
            $adminId = $this->adminId();
            $body = $this->body();
            $ids = $this->bulkIds($body['ids'] ?? []);
            $action = (string) ($body['action'] ?? '');
            if (! in_array($action, ['hide', 'dismiss'], true)) {
                throw new \RuntimeException('Thao tác hàng loạt báo cáo không hợp lệ', 422);
            }
            $this->directory->bulkModerateReviewReports($ids, $adminId, $action === 'hide');
            $this->audit->record($adminId, 'bulk_' . $action, 'report', 0, ['ids' => $ids]);

            return $this->success(null, $action === 'hide' ? 'Đã ẩn tất cả đánh giá đã chọn' : 'Đã bỏ qua tất cả báo cáo đã chọn');
        });
    }

    public function updateLocation($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $this->directory->updatePublicLocation((int) $id, $adminId, $this->body());

            return $this->success(null, 'Đã cập nhật địa điểm công khai');
        });
    }

    public function chooseCover($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $this->adminId();
            $reviewId = $this->body()['review_id'] ?? null;
            if ((! is_int($reviewId) && ! is_string($reviewId))
                || ! ctype_digit((string) $reviewId) || (int) $reviewId < 1) {
                throw new \RuntimeException('Ảnh bìa không hợp lệ', 422);
            }
            $adminId = $this->adminId();
            $this->directory->chooseCover((int) $id, (int) $reviewId);
            $this->audit->record($adminId, 'cover', 'location', (int) $id, ['review_id' => (int) $reviewId]);

            return $this->success(null, 'Đã chọn ảnh bìa');
        });
    }

    public function uploadCover($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $adminId = $this->adminId();
            $photo = $this->request->getFile('photo');
            if ($photo !== null && $photo->getError() === UPLOAD_ERR_NO_FILE) {
                $photo = null;
            }
            $path = $this->directory->updatePublicLocationPhoto((int) $id, $adminId, $photo);

            return $this->success(['cover_url' => $path], 'Đã cập nhật ảnh địa điểm');
        });
    }

    private function adminId(): int
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Vui lòng đăng nhập', 401);
        }
        if (! in_array('admin', $user['groups'] ?? [], true)
            && ! in_array('superadmin', $user['groups'] ?? [], true)) {
            throw new \RuntimeException('Bạn không có quyền quản trị địa điểm', 403);
        }

        return (int) $user['id'];
    }

    /** @return list<int> */
    private function bulkIds($ids): array
    {
        if (! is_array($ids)) {
            throw new \RuntimeException('Danh sách địa điểm không hợp lệ', 422);
        }
        $normalized = array_values(array_unique(array_filter(array_map(
            static fn ($id) => is_numeric($id) && (int) $id > 0 ? (int) $id : null,
            $ids
        ))));
        if ($normalized === []) {
            throw new \RuntimeException('Vui lòng chọn ít nhất một mục', 422);
        }

        return $normalized;
    }

    private function body(): array
    {
        $body = $this->request->getJSON(true);

        return is_array($body) ? $body : [];
    }

    private function handle(callable $fn): ResponseInterface
    {
        try {
            return $fn();
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            if (in_array($code, [401, 403, 404, 409, 422, 500], true)) {
                return $this->error($e->getMessage(), $code);
            }

            log_message('error', 'Admin location API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu kiểm duyệt địa điểm', 500);
        } catch (\Throwable $e) {
            log_message('error', 'Admin location API error: ' . $e->getMessage());

            return $this->error('Không thể xử lý yêu cầu kiểm duyệt địa điểm', 500);
        }
    }
}
