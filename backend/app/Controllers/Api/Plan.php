<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Services\AuthService;
use App\Services\CreditService;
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
            $userId    = $this->uid();
            $body      = $this->body();
            $headerKey = trim((string) $this->request->getHeaderLine('Idempotency-Key'));
            if ($headerKey !== '') {
                $body['idempotency_key'] = $headerKey;
            }

            $fieldErrors = $this->service->validateCreateInput($body);
            if ($fieldErrors !== []) {
                return $this->error((string) reset($fieldErrors), 422, $fieldErrors);
            }

            return $this->success($this->service->create($userId, $body), 'Tạo plan thành công', 201);
        });
    }

    /** POST /api/plans/{id}/upgrade - nâng cấp plan Standard lên Premium (tốn 1 lượt). */
    public function upgrade(int $planId): ResponseInterface
    {
        return $this->handle(function () use ($planId) {
            $result = $this->service->upgradeToPremium($planId, $this->uid());

            return $this->success($result, 'Nâng cấp plan Premium thành công');
        });
    }

    public function index(): ResponseInterface
    {
        return $this->handle(function () {
            $filters = [];
            $id = $this->request->getGet('id');
            if ($id !== null) {
                if (! ctype_digit((string) $id) || (int) $id < 1) {
                    throw new \RuntimeException('Mã plan phải là một số nguyên dương', 422);
                }
                $filters['id'] = (int) $id;
            }

            $destination = trim((string) $this->request->getGet('destination'));
            if ($destination !== '') {
                $filters['destination'] = mb_substr($destination, 0, 255);
            }

            $type = $this->request->getGet('type');
            if ($type !== null && $type !== '') {
                $filters['type'] = (string) $type;
            }

            $budget = $this->request->getGet('budget');
            if ($budget !== null && $budget !== '') {
                if (! ctype_digit((string) $budget)) {
                    throw new \RuntimeException('Ngân sách phải là số nguyên không âm', 422);
                }
                $filters['budget'] = (int) $budget;
            }

            $duration = $this->request->getGet('duration');
            if ($duration !== null && $duration !== '') {
                if (! in_array($duration, ['2', '3', '7', '14', '30', '3-4', '5+'], true)) {
                    throw new \RuntimeException('Thời lượng plan không hợp lệ', 422);
                }
                $filters['duration'] = $duration;
            }

            $sort = $this->request->getGet('sort');
            if ($sort !== null && $sort !== '') {
                if (! in_array($sort, ['newest', 'likes', 'budget'], true)) {
                    throw new \RuntimeException('Cách sắp xếp không hợp lệ', 422);
                }
                $filters['sort'] = $sort;
            }

            $page = (string) ($this->request->getGet('page') ?? '1');
            $perPage = (string) ($this->request->getGet('per_page') ?? '24');
            if (! ctype_digit($page) || (int) $page < 1 || ! ctype_digit($perPage) || (int) $perPage < 1) {
                throw new \RuntimeException('Thông tin phân trang không hợp lệ', 422);
            }

            return $this->success($this->service->explorePage($filters, (int) $page, (int) $perPage));
        });
    }

    public function mine(): ResponseInterface
    {
        return $this->handle(function () {
            $lists = $this->service->mine($this->uid(), [
                'tab' => $this->request->getGet('tab'),
                'page' => $this->request->getGet('page'),
                'per_page' => $this->request->getGet('per_page'),
            ]);

            return $this->success(['plans' => array_merge($lists['created'], $lists['joined'])] + $lists);
        });
    }

    public function previewInvite(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->previewInvite((string) ($this->body()['invite_code'] ?? ''), $this->uid())
        ));
    }

    public function requestToJoin(): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->requestToJoin((string) ($this->body()['invite_code'] ?? ''), $this->uid()),
            'Đã gửi yêu cầu tham gia'
        ));
    }

    public function cancelJoinRequest($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $this->service->cancelJoinRequest((int) $id, $this->uid());

            return $this->success(null, 'Đã hủy yêu cầu tham gia');
        });
    }

    public function leave($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->leavePlan((int) $id, $this->uid()),
            'Đã rời plan'
        ));
    }

    public function approveMember($id, $memberId): ResponseInterface
    {
        return $this->handle(function () use ($id, $memberId) {
            $this->service->approveMemberRequest((int) $id, (int) $memberId, $this->uid());

            return $this->success(null, 'Đã duyệt thành viên');
        });
    }

    public function rejectMember($id, $memberId): ResponseInterface
    {
        return $this->handle(function () use ($id, $memberId) {
            $this->service->rejectMemberRequest((int) $id, (int) $memberId, $this->uid());

            return $this->success(null, 'Đã từ chối yêu cầu tham gia');
        });
    }

    public function members($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->members((int) $id, $this->uid())
        ));
    }

    public function removeMember($id, $memberId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->removeMember((int) $id, (int) $memberId, $this->uid()),
            'Đã xóa thành viên khỏi plan'
        ));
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

    public function comments($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $page = (string) ($this->request->getGet('page') ?? '1');
            if (! ctype_digit($page) || (int) $page < 1) {
                throw new \RuntimeException('Số trang không hợp lệ', 422);
            }

            return $this->success($this->service->comments((int) $id, $this->optionalUid(), (int) $page));
        });
    }

    public function like($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->setInteraction((int) $id, $this->uid(), 'like', true),
            'Đã thích plan'
        ));
    }

    public function unlike($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->setInteraction((int) $id, $this->uid(), 'like', false),
            'Đã bỏ thích plan'
        ));
    }

    public function save($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->setInteraction((int) $id, $this->uid(), 'save', true),
            'Đã lưu plan'
        ));
    }

    public function unsave($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->setInteraction((int) $id, $this->uid(), 'save', false),
            'Đã bỏ lưu plan'
        ));
    }

    public function share($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->recordShare((int) $id, $this->optionalUid()),
            'Đã ghi nhận lượt chia sẻ'
        ));
    }

    public function copy($id): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->copyPublicPlan((int) $id, $this->uid()),
            'Đã sao chép plan',
            201
        ));
    }

    public function createComment($id): ResponseInterface
    {
        return $this->handle(function () use ($id) {
            $body = $this->body();
            $parentId = $body['parent_comment_id'] ?? null;
            if ($parentId !== null
                && ((! is_int($parentId) && ! ctype_digit((string) $parentId)) || (int) $parentId < 1)) {
                throw new \RuntimeException('Bình luận trả lời không hợp lệ', 422);
            }

            return $this->success(
                $this->service->createComment((int) $id, $this->uid(), (string) ($body['content'] ?? ''), $parentId === null ? null : (int) $parentId),
                'Đã gửi bình luận',
                201
            );
        });
    }

    public function deleteComment($commentId): ResponseInterface
    {
        return $this->handle(function () use ($commentId) {
            $this->service->deleteComment((int) $commentId, $this->uid());

            return $this->success(null, 'Đã xóa bình luận');
        });
    }

    public function reportComment($commentId): ResponseInterface
    {
        return $this->handle(function () use ($commentId) {
            $body = $this->body();
            $reportId = $this->service->reportComment(
                (int) $commentId,
                $this->uid(),
                (string) ($body['reason'] ?? ''),
                trim((string) ($body['description'] ?? ''))
            );

            return $this->success(['id' => $reportId], 'Đã gửi báo cáo', 201);
        });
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

    public function moveItem($itemId): ResponseInterface
    {
        $body = $this->body();
        return $this->handle(fn () => $this->success([
            'items' => $this->service->moveItem(
                (int) $itemId,
                (int) ($body['route_id'] ?? 0),
                $this->uid(),
                (array) ($body['source_ids'] ?? []),
                (array) ($body['target_ids'] ?? [])
            ),
        ], 'Đã chuyển địa điểm sang route khác'));
    }

    public function reorder($routeId): ResponseInterface
    {
        return $this->handle(fn () => $this->success([
            'items' => $this->service->reorderItems((int) $routeId, $this->uid(), (array) ($this->body()['ids'] ?? [])),
        ], 'Đã sắp xếp lại'));
    }

    public function reorderRoutes($planId): ResponseInterface
    {
        return $this->handle(fn () => $this->success([
            'routes' => $this->service->reorderRoutes((int) $planId, $this->uid(), (array) ($this->body()['ids'] ?? [])),
        ], 'Đã sắp xếp lại route'));
    }

    /** POST /api/routes/{id}/recalculate-distance - tính lại quãng đường cho route của plan Premium. */
    public function recalculateDistance($routeId): ResponseInterface
    {
        return $this->handle(fn () => $this->success(
            $this->service->recalculateRouteDistance((int) $routeId, $this->uid()),
            'Đã tính lại quãng đường'
        ));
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
            $code   = $e->getCode();
            $status = in_array($code, [401, 403, 404, 409, 422, 500], true) ? $code : 400;
            $errors = null;
            if ($status === 409 && $e->getMessage() === CreditService::NO_CREDITS_MESSAGE) {
                $errors = ['code' => CreditService::ERROR_NO_CREDITS];
            } elseif ($status === 409 && $e->getMessage() === PlanService::ALREADY_PREMIUM_MESSAGE) {
                $errors = ['code' => PlanService::ERROR_ALREADY_PREMIUM];
            } elseif ($status === 403 && $e->getMessage() === PlanService::NOT_LEADER_UPGRADE_MESSAGE) {
                $errors = ['code' => PlanService::ERROR_FORBIDDEN_NOT_LEADER];
            }

            return $this->error($e->getMessage(), $status, $errors);
        } catch (\Throwable $e) {
            log_message('error', 'Plan API error: ' . $e->getMessage());

            return $this->error('Có lỗi xảy ra. Vui lòng thử lại.', 500);
        }
    }
}
