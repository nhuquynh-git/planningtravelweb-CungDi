<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Nghiệp vụ thông báo trong ứng dụng (SPEC §6 "Thông báo").
 *
 * - Mọi thông báo đều đi qua service này để thống nhất format `data`,
 *   `group_key` và cách gộp thông báo cùng loại.
 * - Không thông báo cho chính người thực hiện hành động.
 * - Thông báo có `group_key` sẽ gộp vào dòng cũ (tăng `count`, làm mới thời gian).
 * - `data` lưu tên plan/người thực hiện để thông báo vẫn đọc được khi plan bị xóa.
 */
class NotificationService
{
    private const CATEGORY_TYPES = [
        'interaction' => ['plan_like', 'plan_comment', 'comment_reply'],
        'member'      => [
            'join_request', 'join_accepted', 'join_rejected', 'member_removed',
            'member_left', 'plan_upgraded', 'plan_deleted',
        ],
        'cost'        => ['cost_updated'],
        'system'      => [
            'saved_plan_unavailable', 'credit_refunded', 'credit_purchased',
            'plan_hidden', 'plan_updated',
            'location_submission_pending', 'location_submission_approved', 'location_submission_rejected',
            'location_review_pending', 'location_review_approved', 'location_review_rejected',
        ],
    ];

    private const TYPE_CATEGORY = [
        'plan_like'             => 'interaction',
        'plan_comment'          => 'interaction',
        'comment_reply'         => 'interaction',
        'join_request'          => 'member',
        'join_accepted'         => 'member',
        'join_rejected'         => 'member',
        'member_removed'        => 'member',
        'member_left'           => 'member',
        'plan_upgraded'         => 'member',
        'plan_deleted'          => 'member',
        'cost_updated'          => 'cost',
        'saved_plan_unavailable'=> 'system',
        'credit_refunded'       => 'system',
        'credit_purchased'      => 'system',
        'plan_hidden'           => 'system',
        'plan_updated'          => 'system',
        'location_submission_pending' => 'system',
        'location_submission_approved' => 'system',
        'location_submission_rejected' => 'system',
        'location_review_pending' => 'system',
        'location_review_approved' => 'system',
        'location_review_rejected' => 'system',
    ];

    private const ACTION_BY_TYPE = [
        'join_request'          => 'join_request',
        'join_accepted'         => 'open_plan',
        'plan_upgraded'         => 'open_plan',
        'plan_hidden'           => 'open_plan',
        'credit_refunded'       => 'open_plan',
        'cost_updated'          => 'view_cost',
        'saved_plan_unavailable'=> 'unsave',
        'credit_purchased'      => 'open_premium',
        'location_submission_pending' => 'open_moderation',
        'location_review_pending' => 'open_moderation',
    ];

    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    // ------------------------------------------------------------------ actions

    /** Người dùng thích plan (gộp nhiều người thích cùng plan). */
    public function notifyPlanLiked(int $planId, int $ownerId, int $actorId, string $planTitle): void
    {
        if ($ownerId === $actorId) {
            return;
        }

        $likes = $this->db->table('plan_likes pl')
            ->select('u.id, u.name, u.username, u.avatar_url')
            ->join('users u', 'u.id = pl.user_id', 'left')
            ->where('pl.plan_id', $planId)
            ->orderBy('pl.created_at', 'desc')->orderBy('pl.user_id', 'desc')
            ->limit(5)->get()->getResultArray();
        $total = $this->db->table('plan_likes')->where('plan_id', $planId)->countAllResults();
        $actorNames = [];
        foreach ($likes as $like) {
            $actorNames[] = $this->displayName($like);
        }

        $this->push($ownerId, [
            'actor_id'  => $actorId,
            'type'      => 'plan_like',
            'plan_id'   => $planId,
            'data'      => [
                'plan_title' => $planTitle,
                'actors'     => $actorNames,
                'actor_count'=> $total,
            ],
            'group_key' => 'plan_like:' . $planId,
            'count'     => max(1, $total),
        ]);
    }

    /** Bình luận mới trong plan. */
    public function notifyPlanComment(
        int $planId,
        int $ownerId,
        int $actorId,
        string $planTitle,
        int $commentId,
        string $content
    ): void {
        if ($ownerId === $actorId) {
            return;
        }

        $this->push($ownerId, [
            'actor_id'   => $actorId,
            'type'       => 'plan_comment',
            'plan_id'    => $planId,
            'comment_id' => $commentId,
            'data'       => [
                'plan_title'      => $planTitle,
                'comment_excerpt' => mb_substr($content, 0, 240),
            ],
        ]);
    }

    /** Trả lời bình luận của người dùng. */
    public function notifyCommentReply(
        int $planId,
        int $recipientId,
        int $actorId,
        string $planTitle,
        int $commentId,
        string $content
    ): void {
        if ($recipientId === $actorId) {
            return;
        }

        $this->push($recipientId, [
            'actor_id'   => $actorId,
            'type'       => 'comment_reply',
            'plan_id'    => $planId,
            'comment_id' => $commentId,
            'data'       => [
                'plan_title'      => $planTitle,
                'comment_excerpt' => mb_substr($content, 0, 240),
            ],
        ]);
    }

    /** Có người xin vào plan; kèm member_id để TN duyệt/từ chối ngay trên thông báo. */
    public function notifyJoinRequest(
        int $planId,
        int $ownerId,
        int $actorId,
        string $planTitle,
        int $memberId
    ): void {
        if ($ownerId === $actorId) {
            return;
        }

        $this->push($ownerId, [
            'actor_id'  => $actorId,
            'type'      => 'join_request',
            'plan_id'   => $planId,
            'data'      => [
                'plan_title' => $planTitle,
                'member_id'  => $memberId,
            ],
            'group_key' => 'join_request:' . $planId . ':' . $memberId,
        ]);
    }

    public function notifyJoinAccepted(int $planId, int $recipientId, int $ownerId, string $planTitle): void
    {
        $this->push($recipientId, [
            'actor_id'  => $ownerId,
            'type'      => 'join_accepted',
            'plan_id'   => $planId,
            'data'      => ['plan_title' => $planTitle],
            'group_key' => 'join_accepted:' . $planId . ':' . $recipientId,
        ]);
    }

    public function notifyJoinRejected(int $planId, int $recipientId, int $ownerId, string $planTitle): void
    {
        $this->push($recipientId, [
            'actor_id'  => $ownerId,
            'type'      => 'join_rejected',
            'plan_id'   => $planId,
            'data'      => ['plan_title' => $planTitle],
            'group_key' => 'join_rejected:' . $planId . ':' . $recipientId,
        ]);
    }

    /** Thành viên rời plan; Premium kèm số tiền chưa tất toán. */
    public function notifyMemberLeft(
        int $planId,
        int $ownerId,
        int $actorId,
        string $planTitle,
        string $planTier,
        int $outstandingAmount
    ): void {
        if ($ownerId === $actorId) {
            return;
        }

        $this->push($ownerId, [
            'actor_id'  => $actorId,
            'type'      => 'member_left',
            'plan_id'   => $planId,
            'data'      => [
                'plan_title'        => $planTitle,
                'plan_tier'         => $planTier,
                'outstanding_amount'=> $outstandingAmount,
            ],
            'group_key' => 'member_left:' . $planId . ':' . $actorId,
        ]);
    }

    public function notifyMemberRemoved(int $planId, int $recipientId, int $ownerId, string $planTitle): void
    {
        if ($recipientId === $ownerId) {
            return;
        }

        $this->push($recipientId, [
            'actor_id'  => $ownerId,
            'type'      => 'member_removed',
            'plan_id'   => $planId,
            'data'      => ['plan_title' => $planTitle],
            'group_key' => 'member_removed:' . $planId . ':' . $recipientId,
        ]);
    }

    public function notifyPlanUpgraded(int $planId, int $ownerId, string $planTitle): void
    {
        $members = $this->db->table('plan_members')->select('user_id')
            ->where('plan_id', $planId)->where('status', 'active')
            ->where('user_id !=', $ownerId)->get()->getResultArray();

        foreach ($members as $member) {
            $recipientId = (int) $member['user_id'];
            $this->push($recipientId, [
                'actor_id'  => $ownerId,
                'type'      => 'plan_upgraded',
                'plan_id'   => $planId,
                'data'      => ['plan_title' => $planTitle],
                'group_key' => 'plan_upgraded:' . $planId . ':' . $recipientId,
            ]);
        }
    }

    public function notifyPlanDeleted(int $planId, int $ownerId, string $planTitle): void
    {
        $members = $this->db->table('plan_members')->select('user_id, status')
            ->where('plan_id', $planId)->whereIn('status', ['active', 'pending'])
            ->get()->getResultArray();

        foreach ($members as $member) {
            $recipientId = (int) $member['user_id'];
            if ($recipientId === $ownerId) {
                continue;
            }
            $this->push($recipientId, [
                'actor_id'  => $ownerId,
                'type'      => 'plan_deleted',
                'plan_id'   => $planId,
                'data'      => ['plan_title' => $planTitle],
                'group_key' => 'plan_deleted:' . $planId . ':' . $recipientId,
            ]);
        }
    }

    /** Plan đã lưu không còn công khai (private / bị ẩn / bị xóa). */
    public function notifySavedPlanUnavailable(int $planId, string $planTitle): int
    {
        $saved = $this->db->table('plan_saves')->select('user_id')
            ->where('plan_id', $planId)->get()->getResultArray();

        foreach ($saved as $row) {
            $recipientId = (int) $row['user_id'];
            $this->push($recipientId, [
                'actor_id'  => null,
                'type'      => 'saved_plan_unavailable',
                'plan_id'   => $planId,
                'data'      => ['plan_title' => $planTitle],
                'group_key' => 'saved_plan_unavailable:' . $planId . ':' . $recipientId,
            ]);
        }

        return count($saved);
    }

    /** TN cập nhật chi phí thực tế của plan Premium (gộp theo plan + người nhận). */
    public function notifyCostUpdated(int $planId, int $ownerId, string $planTitle): void
    {
        $members = $this->db->table('plan_members pm')
            ->select('pm.id, pm.user_id')
            ->where('pm.plan_id', $planId)->where('pm.status', 'active')
            ->where('pm.user_id !=', $ownerId)->get()->getResultArray();

        foreach ($members as $member) {
            $recipientId = (int) $member['user_id'];
            $this->push($recipientId, [
                'actor_id'  => $ownerId,
                'type'      => 'cost_updated',
                'plan_id'   => $planId,
                'data'      => [
                    'plan_title'        => $planTitle,
                    'outstanding_amount'=> $this->outstandingForMember((int) $member['id']),
                ],
                'group_key' => 'cost_updated:' . $planId . ':' . $recipientId,
            ]);
        }
    }

    public function notifyPlanUpdated(int $planId, int $ownerId, string $planTitle): void
    {
        $members = $this->db->table('plan_members')
            ->select('user_id')
            ->where('plan_id', $planId)
            ->where('status', 'active')
            ->where('user_id !=', $ownerId)
            ->get()->getResultArray();

        foreach ($members as $member) {
            $recipientId = (int) $member['user_id'];
            $this->push($recipientId, [
                'actor_id' => $ownerId,
                'type' => 'plan_updated',
                'plan_id' => $planId,
                'data' => ['plan_title' => $planTitle],
                'group_key' => 'plan_updated:' . $planId . ':' . $recipientId,
            ]);
        }
    }

    public function notifyCreditPurchased(int $userId, int $orderId, int $credits, int $balance, int $amountPaid, string $package): void
    {
        $this->push($userId, [
            'actor_id'  => null,
            'type'      => 'credit_purchased',
            'plan_id'   => null,
            'data'      => [
                'credits'    => $credits,
                'balance'    => $balance,
                'amount_paid'=> $amountPaid,
                'package'    => $package,
            ],
            'group_key' => 'credit_purchased:' . $orderId,
        ]);
    }

    /** Báo quản trị viên có đơn mua cần đối soát và cho chat trực tiếp. */
    public function notifyCreditOrderReview(int $orderId, int $customerId): void
    {
        $admins = $this->db->table('users')
            ->select('id')
            ->where('role', 'admin')
            ->get()->getResultArray();
        foreach ($admins as $admin) {
            $this->push((int) $admin['id'], [
                'actor_id' => $customerId,
                'type'     => 'credit_purchased',
                'plan_id'  => null,
                'data'     => [
                    'order_review' => true,
                    'order_id'     => $orderId,
                ],
                'group_key' => 'credit_order_review:' . $orderId,
            ]);
        }
    }

    public function notifyLocationSubmissionPending(
        int $submissionId,
        int $locationId,
        int $submitterId,
        string $locationName
    ): void {
        $this->notifyAdmins(
            $submitterId,
            'location_submission_pending',
            [
                'submission_id' => $submissionId,
                'location_id' => $locationId,
                'location_name' => $locationName,
                'moderation_path' => '/admin/locations?tab=submissions',
            ],
            'location_submission_pending:' . $submissionId
        );
    }

    public function notifyLocationReviewPending(
        int $reviewId,
        int $locationId,
        int $reviewerId,
        string $locationName,
        string $comment
    ): void {
        $this->notifyAdmins(
            $reviewerId,
            'location_review_pending',
            [
                'review_id' => $reviewId,
                'location_id' => $locationId,
                'location_name' => $locationName,
                'comment_excerpt' => mb_substr($comment, 0, 240),
                'moderation_path' => '/admin/locations?tab=reviews',
            ],
            'location_review_pending:' . $reviewId
        );
    }

    public function notifyLocationSubmissionResult(
        int $recipientId,
        int $locationId,
        string $locationName,
        bool $approved,
        string $reason = ''
    ): void {
        $type = $approved ? 'location_submission_approved' : 'location_submission_rejected';
        $this->push($recipientId, [
            'actor_id' => null,
            'type' => $type,
            'data' => [
                'location_id' => $locationId,
                'location_name' => $locationName,
                'reason' => $reason,
            ],
            'group_key' => $type . ':' . $locationId . ':' . date('YmdHis'),
        ]);
    }

    public function notifyLocationReviewResult(
        int $recipientId,
        int $locationId,
        string $locationName,
        bool $approved,
        string $reason = ''
    ): void {
        $type = $approved ? 'location_review_approved' : 'location_review_rejected';
        $this->push($recipientId, [
            'actor_id' => null,
            'type' => $type,
            'data' => [
                'location_id' => $locationId,
                'location_name' => $locationName,
                'reason' => $reason,
            ],
            'group_key' => $type . ':' . $locationId . ':' . date('YmdHis'),
        ]);
    }

    /**
     * Hoàn tiền một đơn mua lượt: dùng lại type `credit_refunded` (không thêm enum),
     * phân biệt bằng cờ `order_refund` trong `data`.
     */
    public function notifyCreditOrderRefunded(
        int $userId,
        int $orderId,
        int $credits,
        int $amountPaid,
        string $note = ''
    ): void {
        $this->push($userId, [
            'actor_id'  => null,
            'type'      => 'credit_refunded',
            'plan_id'   => null,
            'data'      => [
                'credits'      => $credits,
                'amount_paid'  => $amountPaid,
                'note'         => $note,
                'order_refund' => true,
            ],
            'group_key' => 'credit_refunded_order:' . $orderId,
        ]);
    }

    /**
     * Admin ẩn plan. Premium được hoàn 1 lượt (nếu chưa hoàn lần nào) nên dùng
     * type `credit_refunded`; plan Standard dùng type `plan_hidden`.
     */
    public function notifyPlanHidden(
        int $planId,
        int $ownerId,
        string $planTitle,
        bool $refunded,
        string $reason = ''
    ): void {
        $this->push($ownerId, [
            'actor_id'  => null,
            'type'      => $refunded ? 'credit_refunded' : 'plan_hidden',
            'plan_id'   => $planId,
            'data'      => [
                'plan_title'    => $planTitle,
                'reason'        => $reason,
                'refund_credits'=> $refunded ? 1 : 0,
            ],
            'group_key' => 'plan_hidden:' . $planId,
        ]);
    }

    // ------------------------------------------------------------------ inbox

    /** @return array{notifications:list<array<string,mixed>>,pagination:array<string,int>,counts:array<string,int>} */
    public function list(int $userId, array $filters): array
    {
        $filter = (string) ($filters['filter'] ?? 'all');
        if (! in_array($filter, ['all', 'unread', 'interaction', 'member', 'cost', 'system'], true)) {
            throw new \RuntimeException('Bộ lọc thông báo không hợp lệ', 422);
        }
        $pageValue = $filters['page'] ?? 1;
        $perPageValue = $filters['per_page'] ?? 20;
        if ((! is_int($pageValue) && ! is_string($pageValue)) || ! ctype_digit((string) $pageValue) || (int) $pageValue < 1
            || (! is_int($perPageValue) && ! is_string($perPageValue)) || ! ctype_digit((string) $perPageValue) || (int) $perPageValue < 1) {
            throw new \RuntimeException('Phân trang thông báo không hợp lệ', 422);
        }
        $page = (int) $pageValue;
        $perPage = min(50, (int) $perPageValue);

        $builder = $this->baseQuery($userId);
        $countBuilder = $this->baseQuery($userId);
        if ($filter === 'unread') {
            $builder->where('n.is_read', 0);
            $countBuilder->where('n.is_read', 0);
        } elseif ($filter !== 'all') {
            $builder->whereIn('n.type', self::CATEGORY_TYPES[$filter]);
            $countBuilder->whereIn('n.type', self::CATEGORY_TYPES[$filter]);
        }

        $total = $countBuilder->countAllResults();
        $rows = $builder->orderBy('n.created_at', 'desc')->orderBy('n.id', 'desc')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        $notifications = array_map(fn (array $row): array => $this->format($row), $rows);

        return [
            'notifications' => $notifications,
            'pagination'    => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
            'counts' => $this->counts($userId),
        ];
    }

    /** @return array<string,int> */
    public function counts(int $userId): array
    {
        $counts = [
            'all'    => $this->db->table('notifications')->where('recipient_id', $userId)->countAllResults(),
            'unread' => $this->db->table('notifications')->where('recipient_id', $userId)->where('is_read', 0)->countAllResults(),
        ];
        foreach (self::CATEGORY_TYPES as $category => $types) {
            $counts[$category] = $this->db->table('notifications')
                ->where('recipient_id', $userId)->whereIn('type', $types)->countAllResults();
        }

        return $counts;
    }

    public function unreadCount(int $userId): int
    {
        return $this->db->table('notifications')
            ->where('recipient_id', $userId)->where('is_read', 0)->countAllResults();
    }

    public function markRead(int $userId, int $notificationId): void
    {
        $updated = $this->db->table('notifications')
            ->where('id', $notificationId)->where('recipient_id', $userId)
            ->update(['is_read' => 1, 'updated_at' => date('Y-m-d H:i:s')]);
        if (! $updated) {
            throw new \RuntimeException('Không tìm thấy thông báo', 404);
        }
        if ($this->db->affectedRows() < 1) {
            // Đã đọc rồi cũng coi như thành công, nhưng vẫn phải đúng chủ sở hữu.
            $exists = $this->db->table('notifications')->where('id', $notificationId)
                ->where('recipient_id', $userId)->countAllResults();
            if ($exists === 0) {
                throw new \RuntimeException('Không tìm thấy thông báo', 404);
            }
        }
    }

    public function markAllRead(int $userId): int
    {
        $this->db->table('notifications')
            ->where('recipient_id', $userId)->where('is_read', 0)
            ->update(['is_read' => 1, 'updated_at' => date('Y-m-d H:i:s')]);

        return $this->db->affectedRows();
    }

    // ------------------------------------------------------------------ helpers

    /** Số tiền còn nợ của một thành viên trong plan (dùng cho rời plan / cập nhật chi phí). */
    public function outstandingForMember(int $memberId): int
    {
        $row = $this->db->query(
            'SELECT COALESCE(SUM(GREATEST(COALESCE(amount_owed, 0) - COALESCE(amount_paid, 0), 0)), 0) AS due
             FROM expense_shares
             WHERE plan_member_id = ? AND status IN (?, ?, ?)',
            [$memberId, 'unpaid', 'short', 'partial']
        )->getRowArray();

        return max(0, (int) ($row['due'] ?? 0));
    }

    /** @return \CodeIgniter\Database\BaseBuilder */
    private function baseQuery(int $userId): \CodeIgniter\Database\BaseBuilder
    {
        $query = $this->db->table('notifications n')
            ->select(
                'n.id, n.recipient_id, n.actor_id, n.type, n.plan_id, n.comment_id, n.data, n.group_key, n.count, n.is_read, n.created_at',
                false
            )
            ->join('users u', 'u.id = n.actor_id', 'left')
            ->join('user_profiles up', 'up.user_id = n.actor_id', 'left')
            ->join('plans p', 'p.id = n.plan_id', 'left')
            ->select(
                "COALESCE(NULLIF(up.display_name, ''), NULLIF(u.name, ''), u.username) AS actor_name,
                 u.username AS actor_username, COALESCE(NULLIF(up.avatar, ''), u.avatar_url) AS actor_avatar,
                 p.title AS plan_title, p.status AS plan_status",
                false
            )
            ->where('n.recipient_id', $userId);
        if ($this->db->tableExists('user_achievement_accounts')) {
            $query->select('COALESCE(uaa.stars, 0) AS actor_achievement_stars', false)
                ->join('user_achievement_accounts uaa', 'uaa.user_id = n.actor_id', 'left');
        } else {
            $query->select('0 AS actor_achievement_stars', false);
        }

        return $query;
    }

    /** @param array<string,mixed> $row */
    private function format(array $row): array
    {
        $data = [];
        if (is_string($row['data'] ?? null) && $row['data'] !== '') {
            $decoded = json_decode($row['data'], true);
            $data = is_array($decoded) ? $decoded : [];
        } elseif (is_array($row['data'] ?? null)) {
            $data = $row['data'];
        }

        $type = (string) $row['type'];
        $planTitle = trim((string) ($data['plan_title'] ?? $row['plan_title'] ?? '')) ?: 'plan này';
        $actorName = $this->displayName([
            'name'     => $row['actor_name'] ?? null,
            'username' => $row['actor_username'] ?? null,
        ]);

        return [
            'id'            => (int) $row['id'],
            'type'          => $type,
            'category'      => self::TYPE_CATEGORY[$type] ?? 'system',
            'action'        => self::ACTION_BY_TYPE[$type] ?? null,
            'plan_id'       => $row['plan_id'] !== null ? (int) $row['plan_id'] : null,
            'plan_status'   => $row['plan_status'] ?? null,
            'comment_id'    => $row['comment_id'] !== null ? (int) $row['comment_id'] : null,
            'member_id'     => isset($data['member_id']) ? (int) $data['member_id'] : null,
            'count'         => (int) $row['count'],
            'is_read'       => (int) $row['is_read'] === 1,
            'created_at'    => $row['created_at'],
            'actor'         => $row['actor_id'] !== null ? [
                'id'         => (int) $row['actor_id'],
                'name'       => $actorName,
                'avatar_url' => $row['actor_avatar'] ?? null,
                'achievement_stars' => (int) ($row['actor_achievement_stars'] ?? 0),
            ] : null,
            'data'          => $data,
            'text'          => $this->text($type, $actorName, $planTitle, $data, (int) $row['count']),
            'excerpt'       => $data['comment_excerpt'] ?? null,
        ];
    }

    /** @param array<string,mixed> $data */
    private function text(string $type, string $actor, string $planTitle, array $data, int $count): string
    {
        $amount = (int) ($data['outstanding_amount'] ?? 0);
        $money = number_format($amount, 0, ',', '.') . 'đ';

        return match ($type) {
            'plan_like' => $count > 1
                ? $actor . ' và ' . ($count - 1) . ' người khác đã thích plan ' . $planTitle
                : $actor . ' đã thích plan ' . $planTitle,
            'plan_comment' => $actor . ' đã bình luận trong plan ' . $planTitle,
            'comment_reply' => $actor . ' đã trả lời bình luận của bạn trong plan ' . $planTitle,
            'join_request' => $actor . ' xin tham gia plan ' . $planTitle,
            'join_accepted' => 'Yêu cầu tham gia plan ' . $planTitle . ' của bạn đã được chấp nhận. Bạn đã là thành viên của plan.',
            'join_rejected' => 'Yêu cầu tham gia plan ' . $planTitle . ' của bạn đã bị từ chối.',
            'member_removed' => 'Bạn đã bị xóa khỏi plan ' . $planTitle,
            'member_left' => $actor . ' đã rời plan ' . $planTitle
                . ($amount > 0 ? '. Khoản còn lại của bạn ấy chưa tất toán: ' . $money : ''),
            'cost_updated' => 'Trưởng nhóm đã cập nhật chi phí plan ' . $planTitle
                . ($amount > 0 ? '. Bạn còn thiếu ' . $money : ''),
            'saved_plan_unavailable' => 'Plan ' . $planTitle . ' đã lưu không còn công khai.',
            'plan_upgraded' => 'Plan ' . $planTitle . ' đã được nâng cấp lên Premium.',
            'plan_deleted' => 'Plan ' . $planTitle . ' đã bị xóa.',
            'credit_refunded' => ! empty($data['order_refund'])
                ? 'Đơn mua ' . (int) ($data['credits'] ?? 0) . ' lượt Premium đã được hoàn tiền. Hệ thống thu hồi ' . (int) ($data['credits'] ?? 0) . ' lượt.'
                : 'Plan ' . $planTitle . ' đã bị ẩn bởi quản trị viên. Bạn được hoàn 1 lượt Premium.',
            'credit_purchased' => ! empty($data['order_review'])
                ? $actor . ' báo lỗi đơn mua #' . (int) ($data['order_id'] ?? 0) . ' và yêu cầu admin đối soát.'
                : 'Bạn đã mua thành công ' . (int) ($data['credits'] ?? 0) . ' lượt Premium.',
            'plan_hidden' => 'Plan ' . $planTitle . ' đã bị ẩn bởi quản trị viên.',
            'plan_updated' => 'Plan ' . $planTitle . ' vừa được cập nhật.',
            'location_submission_pending' => $actor . ' đề xuất địa điểm mới: ' . ($data['location_name'] ?? 'địa điểm mới'),
            'location_review_pending' => $actor . ' gửi đánh giá có ảnh tại ' . ($data['location_name'] ?? 'địa điểm') . ' cần duyệt.',
            'location_submission_approved' => 'Đề xuất địa điểm ' . ($data['location_name'] ?? '') . ' đã được duyệt.',
            'location_submission_rejected' => 'Đề xuất địa điểm ' . ($data['location_name'] ?? '') . ' bị từ chối.'
                . (! empty($data['reason']) ? ' Lý do: ' . $data['reason'] : ''),
            'location_review_approved' => 'Đánh giá có ảnh của bạn tại ' . ($data['location_name'] ?? 'địa điểm') . ' đã được duyệt.',
            'location_review_rejected' => 'Đánh giá có ảnh của bạn tại ' . ($data['location_name'] ?? 'địa điểm') . ' bị từ chối.'
                . (! empty($data['reason']) ? ' Lý do: ' . $data['reason'] : ''),
            default => 'Bạn có thông báo mới.',
        };
    }

    /** @param array<string,mixed> $data */
    private function notifyAdmins(int $actorId, string $type, array $data, string $groupKey): void
    {
        $admins = $this->db->table('users')->select('id')->where('role', 'admin')->get()->getResultArray();
        foreach ($admins as $admin) {
            $this->push((int) $admin['id'], [
                'actor_id' => $actorId,
                'type' => $type,
                'data' => $data,
                'group_key' => $groupKey,
            ]);
        }
    }

    /** @param array<string,mixed> $row */
    private function displayName(array $row): string
    {
        $name = trim((string) ($row['name'] ?? ''));

        return $name !== '' ? $name : (trim((string) ($row['username'] ?? '')) ?: 'Người dùng');
    }

    /**
     * Ghi thông báo; nếu có group_key trùng thì gộp vào dòng cũ.
     *
     * @param array<string,mixed> $row
     */
    private function push(int $recipientId, array $row): int
    {
        $now = date('Y-m-d H:i:s');
        $groupKey = $row['group_key'] ?? null;
        $data = json_encode($row['data'] ?? [], JSON_UNESCAPED_UNICODE);

        if (is_string($groupKey) && $groupKey !== '') {
            $existing = $this->db->table('notifications')
                ->select('id, count')
                ->where('recipient_id', $recipientId)->where('group_key', $groupKey)
                ->get()->getRowArray();
            if ($existing !== null) {
                $this->db->table('notifications')->where('id', $existing['id'])->update([
                    'actor_id'   => $row['actor_id'] ?? null,
                    'type'       => $row['type'],
                    'plan_id'    => $row['plan_id'] ?? null,
                    'comment_id' => $row['comment_id'] ?? null,
                    'data'       => $data,
                    'count'      => max(1, (int) ($row['count'] ?? ((int) $existing['count'] + 1))),
                    'is_read'    => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                return (int) $existing['id'];
            }
        }

        $this->db->table('notifications')->insert([
            'recipient_id' => $recipientId,
            'actor_id'     => $row['actor_id'] ?? null,
            'type'         => $row['type'],
            'plan_id'      => $row['plan_id'] ?? null,
            'comment_id'   => $row['comment_id'] ?? null,
            'data'         => $data,
            'group_key'    => $groupKey,
            'count'        => max(1, (int) ($row['count'] ?? 1)),
            'is_read'      => 0,
            'created_at'   => $now,
            'updated_at'   => $now,
        ]);

        return (int) $this->db->insertID();
    }
}
