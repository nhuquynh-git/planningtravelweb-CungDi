<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AdminDashboardService;
use App\Services\AdminGameService;
use App\Services\AdminManagementService;
use App\Services\AuthService;
use App\Services\NewbieMissionService;
use CodeIgniter\HTTP\ResponseInterface;

class AdminConsole extends BaseApiController
{
    private AuthService $auth;
    private AdminDashboardService $dashboard;
    private AdminManagementService $management;
    private AdminGameService $games;
    private NewbieMissionService $newbieMissions;

    public function __construct()
    {
        $this->auth = new AuthService();
        $this->dashboard = new AdminDashboardService();
        $this->management = new AdminManagementService();
        $this->games = new AdminGameService();
        $this->newbieMissions = new NewbieMissionService();
    }

    public function dashboard(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->dashboard->dashboard([
            'from' => $this->request->getGet('from'),
            'to' => $this->request->getGet('to'),
            'group_by' => $this->request->getGet('group_by'),
        ])));
    }

    public function plans(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->management->plans($this->filters())));
    }

    public function bulkPlans(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            [$adminId] = $this->adminContext();
            $body = $this->body();
            $this->management->bulkPlans(
                $this->ids($body),
                (string) ($body['action'] ?? ''),
                (string) ($body['reason'] ?? ''),
                $adminId
            );

            return $this->success(null, 'Đã áp dụng thao tác cho các plan đã chọn');
        });
    }

    public function official($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $adminId = $this->adminId();
            $body = $this->body();
            $value = $body['is_official'] ?? null;
            if (! in_array($value, [true, false, 0, 1, '0', '1'], true)) {
                throw new \RuntimeException('Trạng thái plan mẫu không hợp lệ', 422);
            }
            $official = in_array($value, [true, 1, '1'], true);
            $this->management->setPlanOfficial((int) $id, $adminId, $official);

            return $this->success(null, $official ? 'Đã đánh dấu plan chính thức' : 'Đã bỏ trạng thái plan chính thức');
        });
    }

    public function locations(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->management->locations($this->filters())));
    }

    public function locationDuplicates(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->management->locationDuplicates()));
    }

    public function bulkLocations(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            [$adminId] = $this->adminContext();
            $body = $this->body();
            $this->management->bulkLocations(
                $this->ids($body),
                (string) ($body['action'] ?? ''),
                $adminId
            );

            return $this->success(null, 'Đã áp dụng thao tác cho các địa điểm đã chọn');
        });
    }

    public function users(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->management->users($this->filters())));
    }

    public function newbieMissions(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->newbieMissions->adminList([
            'q' => $this->request->getGet('q'),
            'status' => $this->request->getGet('status'),
            'page' => $this->request->getGet('page'),
            'per_page' => $this->request->getGet('per_page'),
        ])));
    }

    public function reviewNewbieMission($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            $status = $this->body()['status'] ?? '';
            if (! is_string($status)) {
                throw new \RuntimeException('Trạng thái xác minh không hợp lệ', 422);
            }

            return $this->success(
                $this->newbieMissions->review((int) $id, $status),
                $status === 'valid' ? 'Đã xác minh hợp lệ' : 'Đã đánh dấu không hợp lệ'
            );
        });
    }

    public function awardNewbieMissions(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            $emails = $this->body()['emails'] ?? null;
            if (! is_array($emails) || $emails === [] || count($emails) > 100) {
                throw new \RuntimeException('Nhập từ 1 đến 100 Gmail mỗi lần', 422);
            }
            foreach ($emails as $email) {
                if (! is_string($email)) {
                    throw new \RuntimeException('Danh sách Gmail không hợp lệ', 422);
                }
            }

            return $this->success($this->newbieMissions->awardByEmails($emails));
        });
    }

    public function suspendUser($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId, $superadmin] = $this->adminContext();
            $reason = $this->body()['reason'] ?? '';
            if (! is_string($reason)) {
                throw new \RuntimeException('Lý do khóa tài khoản không hợp lệ', 422);
            }
            $this->management->suspendUser((int) $id, $adminId, $reason, $superadmin);

            return $this->success(null, 'Đã khóa tài khoản');
        });
    }

    public function restoreUser($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId, $superadmin] = $this->adminContext();
            $this->management->restoreUser((int) $id, $adminId, $superadmin);

            return $this->success(null, 'Đã mở khóa tài khoản');
        });
    }

    public function bulkUsers(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            [$adminId, $superadmin] = $this->adminContext();
            $body = $this->body();
            $this->management->bulkUsers(
                $this->ids($body),
                (string) ($body['action'] ?? ''),
                (string) ($body['reason'] ?? ''),
                $adminId,
                $superadmin
            );

            return $this->success(null, 'Đã áp dụng thao tác cho các người dùng đã chọn');
        });
    }

    public function userRole($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext(true);
            $grant = $this->body()['grant'] ?? null;
            if (! is_bool($grant)) {
                throw new \RuntimeException('Thao tác quyền admin không hợp lệ', 422);
            }
            $this->management->setAdminRole((int) $id, $adminId, $grant);

            return $this->success(null, $grant ? 'Đã cấp quyền admin' : 'Đã thu hồi quyền admin');
        });
    }

    public function reports(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->management->reports($this->filters())));
    }

    public function resolveReport($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext();
            $body = $this->body();
            $action = $body['action'] ?? '';
            $note = $body['note'] ?? '';
            if (! is_string($action) || ! is_string($note)) {
                throw new \RuntimeException('Nội dung xử lý báo cáo không hợp lệ', 422);
            }
            $this->management->resolveReport((int) $id, $adminId, $action, trim($note));

            return $this->success(null, $action === 'hide' ? 'Đã xử lý báo cáo và ẩn nội dung' : 'Đã bỏ qua báo cáo');
        });
    }

    public function bulkReports(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            [$adminId] = $this->adminContext();
            $body = $this->body();
            $this->management->bulkReports(
                $this->ids($body),
                (string) ($body['action'] ?? ''),
                (string) ($body['note'] ?? ''),
                $adminId
            );

            return $this->success(null, 'Đã xử lý các báo cáo đã chọn');
        });
    }

    public function minigamePosts(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->management->minigamePosts($this->filters())));
    }

    public function moderateMinigamePost($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext();
            $action = $this->body()['action'] ?? '';
            if (! is_string($action)) {
                throw new \RuntimeException('Thao tác bài mini game không hợp lệ', 422);
            }
            $this->management->moderateMinigamePost((int) $id, $adminId, $action);

            return $this->success(null, 'Đã cập nhật trạng thái bài mini game');
        });
    }

    public function catalog(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->games->catalog($this->filters())));
    }

    public function saveCatalog($id = null): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext();
            $gameId = $this->games->saveMiniGame($this->body(), $adminId, $id === null ? null : (int) $id);

            return $this->success(['id' => $gameId], $id === null ? 'Đã tạo mini game' : 'Đã cập nhật mini game', $id === null ? 201 : 200);
        });
    }

    public function uploadCatalogPhoto($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext();
            $data = $this->games->saveMiniGamePhoto((int) $id, $adminId, $this->request->getFile('photo'));

            return $this->success($data, 'Đã cập nhật ảnh bìa mini game');
        });
    }

    public function publishCatalog($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext();
            $value = $this->body()['is_published'] ?? null;
            if (! is_bool($value)) {
                throw new \RuntimeException('Trạng thái mini game không hợp lệ', 422);
            }
            $this->games->setPublished((int) $id, $adminId, $value);

            return $this->success(null, $value ? 'Đã công khai mini game' : 'Đã ẩn mini game');
        });
    }

    public function bulkCatalog(): ResponseInterface
    {
        return $this->handle(function (): ResponseInterface {
            [$adminId] = $this->adminContext();
            $body = $this->body();
            $this->games->bulkCatalog($this->ids($body), (string) ($body['action'] ?? ''), $adminId);

            return $this->success(null, 'Đã áp dụng thao tác cho các mini game đã chọn');
        });
    }

    public function affiliates(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->games->affiliates($this->filters())));
    }

    public function saveAffiliate($id = null): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext();
            $affiliateId = $this->games->saveAffiliate($this->body(), $adminId, $id === null ? null : (int) $id);

            return $this->success(['id' => $affiliateId], $id === null ? 'Đã tạo liên kết affiliate' : 'Đã cập nhật liên kết affiliate', $id === null ? 201 : 200);
        });
    }

    public function activateAffiliate($id): ResponseInterface
    {
        return $this->handle(function () use ($id): ResponseInterface {
            [$adminId] = $this->adminContext();
            $value = $this->body()['active'] ?? null;
            if (! is_bool($value)) {
                throw new \RuntimeException('Trạng thái affiliate không hợp lệ', 422);
            }
            $this->games->setAffiliateActive((int) $id, $adminId, $value);

            return $this->success(null, $value ? 'Đã bật affiliate' : 'Đã tắt affiliate');
        });
    }

    public function audit(): ResponseInterface
    {
        return $this->handle(fn () => $this->success($this->management->auditEvents($this->filters())));
    }

    /** @return array<string,mixed> */
    private function filters(): array
    {
        return [
            'q' => $this->request->getGet('q'),
            'status' => $this->request->getGet('status'),
            'page' => $this->request->getGet('page'),
            'per_page' => $this->request->getGet('per_page'),
        ];
    }

    /** @return list<int> */
    private function ids(array $body): array
    {
        $ids = $body['ids'] ?? [];
        if (! is_array($ids)) {
            throw new \RuntimeException('Danh sách mục đã chọn không hợp lệ', 422);
        }
        $ids = array_values(array_unique(array_filter(array_map(
            static fn ($id) => is_numeric($id) && (int) $id > 0 ? (int) $id : null,
            $ids
        ))));
        if ($ids === []) {
            throw new \RuntimeException('Vui lòng chọn ít nhất một mục', 422);
        }

        return $ids;
    }

    /** @return array<string,mixed> */
    private function body(): array
    {
        $body = $this->request->getJSON(true);

        return is_array($body) ? $body : [];
    }

    /** @return array{0:int,1:bool} */
    private function adminContext(bool $requireSuperadmin = false): array
    {
        $user = $this->auth->getCurrentUser();
        if ($user === null) {
            throw new \RuntimeException('Vui lòng đăng nhập', 401);
        }
        $groups = $user['groups'] ?? [];
        $superadmin = in_array('superadmin', $groups, true);
        if (! $superadmin && ! in_array('admin', $groups, true)) {
            throw new \RuntimeException('Bạn không có quyền truy cập trang quản trị', 403);
        }
        if ($requireSuperadmin && ! $superadmin) {
            throw new \RuntimeException('Chỉ superadmin được quản lý quyền admin', 403);
        }

        return [(int) $user['id'], $superadmin];
    }

    private function adminId(): int
    {
        return $this->adminContext()[0];
    }

    private function handle(callable $fn): ResponseInterface
    {
        try {
            $this->adminId();
            return $fn();
        } catch (\RuntimeException $e) {
            $code = $e->getCode();
            if (in_array($code, [401, 403, 404, 409, 422], true)) {
                return $this->error($e->getMessage(), $code);
            }
            log_message('error', 'Admin console API error: ' . $e->getMessage());
            return $this->error('Không thể xử lý yêu cầu quản trị', 500);
        } catch (\Throwable $e) {
            log_message('error', 'Admin console API error: ' . $e->getMessage());
            return $this->error('Không thể xử lý yêu cầu quản trị', 500);
        }
    }
}
