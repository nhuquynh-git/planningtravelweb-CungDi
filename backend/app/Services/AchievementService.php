<?php

declare(strict_types=1);

namespace App\Services;

class AchievementService
{
    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    public function summary(int $userId): array
    {
        if (! $this->db->tableExists('user_achievement_accounts')
            || ! $this->db->tableExists('achievement_events')) {
            return [
                'stars' => 0,
                'approved_location_count' => 0,
                'progress' => [
                    'plan_milestones' => 0,
                    'location_stars' => 0,
                    'purchase_stars' => 0,
                    'redeemed_stars' => 0,
                    'credit_milestones' => 0,
                ],
                'events' => [],
            ];
        }

        $account = $this->db->table('user_achievement_accounts')
            ->select('stars, approved_location_count, updated_at')
            ->where('user_id', $userId)->get()->getRowArray();
        $events = $this->db->table('achievement_events')
            ->select('event_type, reference_key, stars_delta, metadata, created_at')
            ->where('user_id', $userId)
            ->orderBy('created_at', 'desc')->orderBy('id', 'desc')
            ->limit(20)->get()->getResultArray();
        $creditMilestones = (int) $this->db->table('achievement_events')
            ->where('user_id', $userId)->where('event_type', 'credit_milestone')
            ->countAllResults();

        $planMilestones = 0;
        $locationStars = 0;
        $purchaseStars = 0;
        $redeemedStars = 0;
        foreach ($events as &$event) {
            $event['metadata'] = $event['metadata'] !== null
                ? json_decode((string) $event['metadata'], true)
                : null;
            $delta = (int) $event['stars_delta'];
            match ((string) $event['event_type']) {
                'plan_milestone' => $planMilestones++,
                'location_milestone' => $locationStars += $delta,
                'credit_purchase' => $purchaseStars += $delta,
                'star_redemption' => $redeemedStars -= $delta,
                default => null,
            };
        }
        unset($event);

        return [
            'stars' => (int) ($account['stars'] ?? 0),
            'approved_location_count' => (int) ($account['approved_location_count'] ?? 0),
            'progress' => [
                'plan_milestones' => $planMilestones,
                'location_stars' => $locationStars,
                'purchase_stars' => $purchaseStars,
                'redeemed_stars' => $redeemedStars,
                'credit_milestones' => $creditMilestones,
            ],
            'events' => $events,
        ];
    }

    /** @param list<int> $userIds
     *  @return array<int,array{id:int,name:string,username:string,avatar_url:?string,achievement_stars:int}>
     */
    public function identitiesForUsers(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn (int $userId): bool => $userId > 0
        )));
        if ($userIds === []) {
            return [];
        }

        $query = $this->db->table('users u')
            ->select(
                "u.id, u.username,
                 COALESCE(NULLIF(up.display_name, ''), NULLIF(u.name, ''), u.username) AS name,
                 COALESCE(NULLIF(up.avatar, ''), u.avatar_url) AS avatar_url",
                false
            )
            ->join('user_profiles up', 'up.user_id = u.id', 'left');
        if ($this->db->tableExists('user_achievement_accounts')) {
            $query->select('COALESCE(uaa.stars, 0) AS achievement_stars', false)
                ->join('user_achievement_accounts uaa', 'uaa.user_id = u.id', 'left');
        } else {
            $query->select('0 AS achievement_stars', false);
        }

        $identities = [];
        foreach ($query->whereIn('u.id', $userIds)->get()->getResultArray() as $row) {
            $id = (int) $row['id'];
            $identities[$id] = [
                'id' => $id,
                'name' => (string) $row['name'],
                'username' => (string) $row['username'],
                'avatar_url' => $row['avatar_url'],
                'achievement_stars' => (int) $row['achievement_stars'],
            ];
        }

        return $identities;
    }

    public function checkPlanMilestone(int $planId): void
    {
        if (! $this->db->tableExists('user_achievement_accounts')
            || ! $this->db->tableExists('achievement_events')) {
            return;
        }
        $plan = $this->db->table('plans')
            ->select('owner_user_id, owner_id, title')
            ->where('id', $planId)->get()->getRowArray();
        if ($plan === null) return;
        $ownerId = (int) ($plan['owner_user_id'] ?? $plan['owner_id'] ?? 0);
        if ($ownerId < 1) return;

        $likes = (int) $this->db->table('plan_likes')->where('plan_id', $planId)->countAllResults();
        $comments = (int) $this->db->table('plan_comments')
            ->where('plan_id', $planId)->where('status', 'visible')->countAllResults();
        if ($likes < 100 || $comments < 25) return;

        $this->awardUnique(
            $ownerId,
            'plan_milestone',
            'plan:' . $planId,
            1,
            ['plan_id' => $planId, 'title' => (string) ($plan['title'] ?? '')]
        );
    }

    /** Gọi sau khi một đề xuất địa điểm mới được duyệt. */
    public function recordApprovedLocation(int $submissionId, int $userId): void
    {
        if (! $this->db->tableExists('user_achievement_accounts')
            || ! $this->db->tableExists('achievement_events')) {
            return;
        }
        $this->db->transBegin();
        try {
            $this->ensureAccountLocked($userId);
            $inserted = $this->db->query(
                'INSERT IGNORE INTO achievement_events
                 (user_id, event_type, reference_key, stars_delta, metadata, created_at)
                 VALUES (?, ?, ?, 0, ?, ?)',
                [
                    $userId,
                    'approved_location',
                    'location_approved:' . $submissionId,
                    json_encode(['submission_id' => $submissionId], JSON_UNESCAPED_UNICODE),
                    date('Y-m-d H:i:s'),
                ]
            );
            if ($inserted && $this->db->affectedRows() === 1) {
                $this->db->query(
                    'UPDATE user_achievement_accounts
                     SET approved_location_count = approved_location_count + 1,
                         updated_at = ?
                     WHERE user_id = ?',
                    [date('Y-m-d H:i:s'), $userId]
                );
                $account = $this->db->table('user_achievement_accounts')
                    ->select('approved_location_count')->where('user_id', $userId)
                    ->get()->getRowArray();
                $milestone = intdiv((int) ($account['approved_location_count'] ?? 0), 10);
                if ($milestone > 0) {
                    $latest = intdiv(max(0, (int) ($account['approved_location_count'] ?? 0) - 1), 10);
                    if ($milestone > $latest) {
                        $this->awardUniqueLocked(
                            $userId,
                            'location_milestone',
                            'location_milestone:' . $milestone,
                            1,
                            ['approved_location_count' => (int) $account['approved_location_count']]
                        );
                    }
                }
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function recordCreditPurchase(int $orderId, int $userId, int $credits): void
    {
        if (! $this->db->tableExists('user_achievement_accounts')
            || ! $this->db->tableExists('achievement_events')) {
            return;
        }
        $this->awardUnique(
            $userId,
            'credit_purchase',
            'credit_purchase:' . $orderId,
            max(0, $credits),
            ['order_id' => $orderId, 'credits' => $credits]
        );
    }

    /** Dùng trong transaction xác nhận đơn mua lượt để tránh cộng sao rời rạc. */
    public function recordCreditPurchaseInTransaction(int $orderId, int $userId, int $credits): void
    {
        if (! $this->db->tableExists('user_achievement_accounts')
            || ! $this->db->tableExists('achievement_events')) {
            return;
        }
        $this->ensureAccountLocked($userId);
        $this->awardUniqueLocked(
            $userId,
            'credit_purchase',
            'credit_purchase:' . $orderId,
            max(0, $credits),
            ['order_id' => $orderId, 'credits' => $credits]
        );
    }

    public function awardUnique(int $userId, string $eventType, string $referenceKey, int $starsDelta, array $metadata = []): void
    {
        $this->db->transBegin();
        try {
            $this->ensureAccountLocked($userId);
            $this->awardUniqueLocked($userId, $eventType, $referenceKey, $starsDelta, $metadata);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function awardUniqueLocked(int $userId, string $eventType, string $referenceKey, int $starsDelta, array $metadata): void
    {
        if ($starsDelta <= 0) return;
        $now = date('Y-m-d H:i:s');
        $account = $this->db->query(
            'SELECT stars FROM user_achievement_accounts WHERE user_id = ? FOR UPDATE',
            [$userId]
        )->getRowArray();
        $previousStars = (int) ($account['stars'] ?? 0);
        if ($previousStars > 4294967295 - $starsDelta) {
            throw new \RuntimeException('Số sao thành tựu đã đạt giới hạn lưu trữ.', 500);
        }
        $inserted = $this->db->query(
            'INSERT IGNORE INTO achievement_events
             (user_id, event_type, reference_key, stars_delta, metadata, created_at)
             VALUES (?, ?, ?, ?, ?, ?)',
            [
                $userId,
                $eventType,
                $referenceKey,
                $starsDelta,
                $metadata === [] ? null : json_encode($metadata, JSON_UNESCAPED_UNICODE),
                $now,
            ]
        );
        if (! $inserted) {
            throw new \RuntimeException('Không thể ghi nhận sao thành tựu.', 500);
        }
        if ($this->db->affectedRows() === 1) {
            $updated = $this->db->query(
                'UPDATE user_achievement_accounts
                 SET stars = stars + ?, updated_at = ?
                 WHERE user_id = ?',
                [$starsDelta, $now, $userId]
            );
            if (! $updated || $this->db->affectedRows() !== 1) {
                throw new \RuntimeException('Không thể cập nhật tổng sao thành tựu.', 500);
            }
            $lastMilestone = intdiv($previousStars + $starsDelta, 10);
            for ($milestone = intdiv($previousStars, 10) + 1; $milestone <= $lastMilestone; $milestone++) {
                (new CreditService())->grantAchievementMilestoneInTransaction($userId, $milestone);
            }
        }
    }

    private function ensureAccountLocked(int $userId): void
    {
        $now = date('Y-m-d H:i:s');
        $user = $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId])->getRowArray();
        if ($user === null) {
            throw new \RuntimeException('Không tìm thấy người dùng', 404);
        }
        $this->db->query(
            'INSERT IGNORE INTO user_achievement_accounts (user_id, stars, approved_location_count, created_at, updated_at)
             VALUES (?, 0, 0, ?, ?)',
            [$userId, $now, $now]
        );
        $this->db->query(
            'SELECT user_id FROM user_achievement_accounts WHERE user_id = ? FOR UPDATE',
            [$userId]
        );
    }
}
