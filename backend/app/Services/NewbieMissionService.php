<?php

declare(strict_types=1);

namespace App\Services;

use CodeIgniter\Database\BaseConnection;

class NewbieMissionService
{
    private BaseConnection $db;
    private CreditService $credits;

    public function __construct(?BaseConnection $db = null, ?CreditService $credits = null)
    {
        $this->db = $db ?? \Config\Database::connect();
        $this->credits = $credits ?? new CreditService();
    }

    /** @return array<string,mixed> */
    public function summary(int $userId): array
    {
        $this->assertSchema();
        $startAt = $this->campaignStartAt();
        $account = $this->db->table('newbie_mission_accounts')
            ->where('user_id', $userId)->get()->getRowArray();
        $progress = $account === null
            ? $this->progress($userId, $startAt)
            : $this->completedProgress();

        if ($account === null && $this->allComplete($progress)) {
            $this->issueCertificate($userId);
            $account = $this->db->table('newbie_mission_accounts')
                ->where('user_id', $userId)->get()->getRowArray();
            $progress = $this->completedProgress();
        }

        $user = $this->db->table('users u')
            ->select("COALESCE(NULLIF(up.display_name, ''), NULLIF(u.name, ''), u.username) AS display_name", false)
            ->join('user_profiles up', 'up.user_id = u.id', 'left')
            ->where('u.id', $userId)->get()->getRowArray();

        return [
            'campaign_started_at' => $startAt,
            'missions' => $progress,
            'completed' => $account !== null,
            'certificate' => $account === null ? null : [
                'code' => $account['certificate_code'],
                'completed_at' => $account['completed_at'],
                'display_name' => (string) ($user['display_name'] ?? 'Người dùng'),
            ],
            'verification_status' => $account['verification_status'] ?? null,
            'reviewed_at' => $account['reviewed_at'] ?? null,
            'rewarded_at' => $account['rewarded_at'] ?? null,
            'google_form_url' => $this->googleFormUrl(),
        ];
    }

    public function recordAvatarUpdate(int $userId): void
    {
        $this->assertSchema();
        if ($this->hasCertificate($userId)) {
            return;
        }
        $this->recordEvent($userId, 'avatar_updated', bin2hex(random_bytes(16)));
    }

    public function recordMinigameView(int $userId, int $minigameId): void
    {
        $this->assertSchema();
        if ($minigameId < 1 || $this->db->table('mini_games')
            ->where('id', $minigameId)->where('is_published', 1)->countAllResults() === 0) {
            throw new \RuntimeException('Không tìm thấy mini game đang được đăng', 404);
        }
        if ($this->hasCertificate($userId)) {
            return;
        }
        $this->recordEvent($userId, 'minigame_view', (string) $minigameId);
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function adminList(array $filters): array
    {
        $this->assertSchema();
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min(100, max(1, (int) ($filters['per_page'] ?? 20)));
        $query = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');
        if ($status !== '' && ! in_array($status, ['pending', 'valid', 'invalid', 'rewarded'], true)) {
            throw new \RuntimeException('Trạng thái nhiệm vụ không hợp lệ', 422);
        }

        $conditions = ['u.deleted_at IS NULL'];
        $params = [];
        if ($status !== '') {
            $conditions[] = 'nma.verification_status = ?';
            $params[] = $status;
        }
        if ($query !== '') {
            $conditions[] = '(u.username LIKE ? OR u.name LIKE ? OR up.display_name LIKE ? OR COALESCE(ep.email, gu.email) LIKE ?)';
            $like = '%' . $query . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $joins = $this->adminIdentityJoins();
        $total = (int) $this->db->query(
            'SELECT COUNT(*) AS total FROM newbie_mission_accounts nma
             JOIN users u ON u.id = nma.user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id ' . $joins . $where,
            $params
        )->getRowArray()['total'];
        $rows = $this->db->query(
            'SELECT nma.user_id, nma.certificate_code, nma.verification_status, nma.completed_at,
                    nma.reviewed_at, nma.rewarded_at, u.username,
                    COALESCE(NULLIF(up.display_name, \'\'), NULLIF(u.name, \'\'), u.username) AS display_name,
                    COALESCE(ep.email, gu.email) AS verified_email
             FROM newbie_mission_accounts nma
             JOIN users u ON u.id = nma.user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id ' . $joins . $where . '
             ORDER BY nma.completed_at DESC, nma.user_id DESC
             LIMIT ? OFFSET ?',
            array_merge($params, [$perPage, ($page - 1) * $perPage])
        )->getResultArray();

        return [
            'items' => $rows,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function review(int $userId, string $status): array
    {
        $this->assertSchema();
        if (! in_array($status, ['valid', 'invalid'], true)) {
            throw new \RuntimeException('Chọn trạng thái Hợp lệ hoặc Không hợp lệ', 422);
        }

        $this->db->transBegin();
        try {
            $account = $this->db->query(
                'SELECT verification_status FROM newbie_mission_accounts WHERE user_id = ? FOR UPDATE',
                [$userId]
            )->getRowArray();
            if ($account === null) {
                throw new \RuntimeException('Người dùng chưa hoàn thành nhiệm vụ tân thủ', 404);
            }
            if ($account['verification_status'] === 'rewarded') {
                throw new \RuntimeException('Tài khoản đã được cộng lượt, không thể đổi trạng thái', 409);
            }
            $this->db->table('newbie_mission_accounts')->where('user_id', $userId)->update([
                'verification_status' => $status,
                'reviewed_at' => gmdate('Y-m-d H:i:s'),
                'updated_at' => gmdate('Y-m-d H:i:s'),
            ]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }

        return ['user_id' => $userId, 'verification_status' => $status];
    }

    /** @param list<string> $emails */
    public function awardByEmails(array $emails): array
    {
        $this->assertSchema();
        if ($emails === [] || count($emails) > 100) {
            throw new \RuntimeException('Nhập từ 1 đến 100 Gmail mỗi lần', 422);
        }

        $results = [];
        $seen = [];
        foreach ($emails as $rawEmail) {
            $email = mb_strtolower(trim($rawEmail));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)
                || ! preg_match('/^[a-z0-9._%+-]+@gmail\.com$/', $email)) {
                $results[] = ['email' => $rawEmail, 'status' => 'skipped', 'reason' => 'Gmail không hợp lệ'];
                continue;
            }
            if (isset($seen[$email])) {
                $results[] = ['email' => $email, 'status' => 'skipped', 'reason' => 'Gmail bị lặp trong danh sách'];
                continue;
            }
            $seen[$email] = true;

            $userIds = $this->verifiedUserIdsForEmail($email);
            if (count($userIds) !== 1) {
                $results[] = [
                    'email' => $email,
                    'status' => 'skipped',
                    'reason' => $userIds === [] ? 'Không tìm thấy Gmail đã xác minh' : 'Gmail khớp nhiều tài khoản',
                ];
                continue;
            }

            $userId = $userIds[0];
            $this->db->transBegin();
            try {
                $account = $this->db->query(
                    'SELECT verification_status FROM newbie_mission_accounts WHERE user_id = ? FOR UPDATE',
                    [$userId]
                )->getRowArray();
                if ($account === null) {
                    $this->db->transRollback();
                    $results[] = ['email' => $email, 'status' => 'skipped', 'reason' => 'Chưa hoàn thành nhiệm vụ tân thủ'];
                    continue;
                }
                if ($account['verification_status'] === 'rewarded') {
                    $this->db->transRollback();
                    $results[] = ['email' => $email, 'status' => 'skipped', 'reason' => 'Đã được cộng lượt trước đó'];
                    continue;
                }
                if ($account['verification_status'] !== 'valid') {
                    $this->db->transRollback();
                    $results[] = ['email' => $email, 'status' => 'skipped', 'reason' => 'Chưa được admin xác minh hợp lệ'];
                    continue;
                }

                $credit = $this->credits->grantUserCredits($userId, 'credits_1', 'Thưởng hoàn thành nhiệm vụ tân thủ');
                $now = gmdate('Y-m-d H:i:s');
                $this->db->table('newbie_mission_accounts')->where('user_id', $userId)->update([
                    'verification_status' => 'rewarded',
                    'rewarded_at' => $now,
                    'updated_at' => $now,
                ]);
                if ($this->db->transStatus() === false) {
                    throw new \RuntimeException('Không thể ghi nhận lượt thưởng nhiệm vụ tân thủ', 500);
                }
                $this->db->transCommit();
                $results[] = [
                    'email' => $email,
                    'status' => 'awarded',
                    'user_id' => $userId,
                    'credits' => $credit['credits'],
                    'balance' => $credit['balance'],
                ];
            } catch (\Throwable $e) {
                $this->db->transRollback();
                throw $e;
            }
        }

        return ['results' => $results];
    }

    /** @return list<array{id:string,title:string,current:int,target:int,completed:bool}> */
    private function progress(int $userId, string $startAt): array
    {
        $avatar = (int) $this->db->query(
            'SELECT COUNT(*) AS total FROM users u
             WHERE u.id = ? AND u.avatar_url IS NOT NULL AND u.avatar_url <> \'\'
               AND EXISTS (
                   SELECT 1 FROM newbie_mission_events e
                   WHERE e.user_id = u.id AND e.event_type = \'avatar_updated\' AND e.created_at >= ?
               )',
            [$userId, $startAt]
        )->getRowArray()['total'];
        $fiveStarReviews = $this->countRows(
            'SELECT COUNT(DISTINCT location_id) AS total FROM location_reviews
             WHERE user_id = ? AND rating = 5 AND status = \'visible\'
               AND COALESCE(updated_at, created_at) >= ?',
            [$userId, $startAt]
        );
        $reviewComments = $this->countRows(
            'SELECT COUNT(DISTINCT location_id) AS total FROM location_reviews
             WHERE user_id = ? AND status = \'visible\' AND TRIM(COALESCE(comment, \'\')) <> \'\'
               AND COALESCE(updated_at, created_at) >= ?',
            [$userId, $startAt]
        );
        $minigames = $this->countRows(
            'SELECT COUNT(DISTINCT reference_key) AS total FROM newbie_mission_events
             WHERE user_id = ? AND event_type = \'minigame_view\' AND created_at >= ?',
            [$userId, $startAt]
        );
        $likes = $this->countRows(
            'SELECT COUNT(DISTINCT pl.plan_id) AS total FROM plan_likes pl
             JOIN plans p ON p.id = pl.plan_id
             WHERE pl.user_id = ? AND pl.created_at >= ? AND p.visibility = \'public\'
               AND p.status = \'active\' AND COALESCE(p.owner_user_id, p.owner_id) <> ?',
            [$userId, $startAt, $userId]
        );
        $saves = $this->countRows(
            'SELECT COUNT(DISTINCT ps.plan_id) AS total FROM plan_saves ps
             JOIN plans p ON p.id = ps.plan_id
             WHERE ps.user_id = ? AND ps.created_at >= ? AND p.visibility = \'public\'
               AND p.status = \'active\' AND COALESCE(p.owner_user_id, p.owner_id) <> ?',
            [$userId, $startAt, $userId]
        );
        $planComments = $this->countRows(
            'SELECT COUNT(DISTINCT pc.plan_id) AS total FROM plan_comments pc
             JOIN plans p ON p.id = pc.plan_id
             WHERE pc.user_id = ? AND pc.created_at >= ? AND pc.status = \'visible\'
               AND TRIM(pc.content) <> \'\' AND p.visibility = \'public\' AND p.status = \'active\'
               AND COALESCE(p.owner_user_id, p.owner_id) <> ?',
            [$userId, $startAt, $userId]
        );
        $publicPlan = $this->hasQualifiedPublicPlan($userId, $startAt) ? 1 : 0;

        return $this->missionRows([
            'avatar' => [$avatar, 1],
            'location_reviews' => [$fiveStarReviews, 10],
            'location_comments' => [$reviewComments, 5],
            'minigame_views' => [$minigames, 5],
            'plan_likes' => [$likes, 10],
            'plan_saves' => [$saves, 1],
            'plan_comments' => [$planComments, 5],
            'public_plan' => [$publicPlan, 1],
        ]);
    }

    /** @return list<array{id:string,title:string,current:int,target:int,completed:bool}> */
    private function completedProgress(): array
    {
        return $this->missionRows([
            'avatar' => [1, 1],
            'location_reviews' => [10, 10],
            'location_comments' => [5, 5],
            'minigame_views' => [5, 5],
            'plan_likes' => [10, 10],
            'plan_saves' => [1, 1],
            'plan_comments' => [5, 5],
            'public_plan' => [1, 1],
        ]);
    }

    /** @param array<string,array{0:int,1:int}> $values
     *  @return list<array{id:string,title:string,current:int,target:int,completed:bool}>
     */
    private function missionRows(array $values): array
    {
        $titles = [
            'avatar' => 'Cập nhật ảnh đại diện',
            'location_reviews' => 'Đánh giá 5 sao cho 10 địa điểm khác nhau',
            'location_comments' => 'Viết bình luận cho 5 địa điểm khác nhau',
            'minigame_views' => 'Mở trang chi tiết 5 mini game khác nhau',
            'plan_likes' => 'Thích 10 plan công khai khác nhau',
            'plan_saves' => 'Lưu 1 plan công khai',
            'plan_comments' => 'Bình luận 5 plan công khai khác nhau',
            'public_plan' => 'Tạo plan công khai có ít nhất 4 địa điểm hợp lệ',
        ];
        $rows = [];
        foreach ($values as $id => [$current, $target]) {
            $rows[] = [
                'id' => $id,
                'title' => $titles[$id],
                'current' => min($target, $current),
                'target' => $target,
                'completed' => $current >= $target,
            ];
        }

        return $rows;
    }

    /** @return list<int> */
    private function planDestinationIds(int $planId): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['city_geoname_id'],
            $this->db->table('plan_destinations')->select('city_geoname_id')
                ->where('plan_id', $planId)->get()->getResultArray()
        );
    }

    private function hasQualifiedPublicPlan(int $userId, string $startAt): bool
    {
        $plans = $this->db->table('plans')
            ->select('id')
            ->groupStart()->where('owner_user_id', $userId)->orWhere('owner_id', $userId)->groupEnd()
            ->where('created_at >=', $startAt)
            ->where('visibility', 'public')
            ->where('status', 'active')
            ->orderBy('id', 'asc')->get()->getResultArray();

        foreach ($plans as $plan) {
            $destinationIds = $this->planDestinationIds((int) $plan['id']);
            if ($destinationIds === []) {
                continue;
            }
            $stops = $this->db->query(
                'SELECT DISTINCT l.id AS location_id, c.geoname_id, c.admin1_geoname_id
                 FROM location_items li
                 JOIN routes r ON r.id = li.route_id
                 JOIN locations l ON l.id = li.location_id
                 LEFT JOIN cities c ON c.geoname_id = COALESCE(li.city_geoname_id, l.city_geoname_id)
                 WHERE r.plan_id = ? AND li.category <> \'di_chuyen\'
                   AND EXISTS (
                       SELECT 1 FROM location_submissions ls
                       WHERE ls.location_id = l.id AND ls.status = \'approved\'
                   )',
                [(int) $plan['id']]
            )->getResultArray();
            if (count($stops) < 4) {
                continue;
            }

            $allInDestination = true;
            foreach ($stops as $stop) {
                if ($stop['geoname_id'] === null) {
                    $allInDestination = false;
                    break;
                }
                $cityId = (int) $stop['geoname_id'];
                $regionId = $stop['admin1_geoname_id'] === null ? 0 : (int) $stop['admin1_geoname_id'];
                if (! in_array($cityId, $destinationIds, true) && ! in_array($regionId, $destinationIds, true)) {
                    $allInDestination = false;
                    break;
                }
            }
            if ($allInDestination) {
                return true;
            }
        }

        return false;
    }

    private function countRows(string $sql, array $params): int
    {
        return (int) $this->db->query($sql, $params)->getRowArray()['total'];
    }

    private function allComplete(array $progress): bool
    {
        foreach ($progress as $mission) {
            if (! $mission['completed']) {
                return false;
            }
        }

        return true;
    }

    private function issueCertificate(int $userId): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $certificateCode = 'CD-NT-' . strtoupper(bin2hex(random_bytes(6)));
        $this->db->transBegin();
        try {
            $this->db->query(
                'INSERT IGNORE INTO newbie_mission_accounts
                    (user_id, certificate_code, verification_status, completed_at, created_at, updated_at)
                 VALUES (?, ?, \'pending\', ?, ?, ?)',
                [$userId, $certificateCode, $now, $now, $now]
            );
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể cấp chứng nhận nhiệm vụ tân thủ', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function hasCertificate(int $userId): bool
    {
        return $this->db->table('newbie_mission_accounts')
            ->where('user_id', $userId)->countAllResults() > 0;
    }

    private function recordEvent(int $userId, string $type, string $referenceKey): void
    {
        $this->db->transBegin();
        try {
            $this->db->query(
                'INSERT IGNORE INTO newbie_mission_events (user_id, event_type, reference_key, created_at)
                 VALUES (?, ?, ?, ?)',
                [$userId, $type, $referenceKey, gmdate('Y-m-d H:i:s')]
            );
            if ($this->db->transStatus() === false) {
                throw new \RuntimeException('Không thể ghi nhận hoạt động nhiệm vụ tân thủ', 500);
            }
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    private function campaignStartAt(): string
    {
        $settings = $this->db->table('newbie_mission_settings')
            ->select('campaign_start_at')->where('id', 1)->get()->getRowArray();
        if ($settings === null) {
            throw new \RuntimeException('Chưa cấu hình thời điểm bắt đầu nhiệm vụ tân thủ', 500);
        }

        return (string) $settings['campaign_start_at'];
    }

    private function googleFormUrl(): ?string
    {
        $url = trim((string) env('NEWBIE_MISSION_FORM_URL', ''));
        if ($url === '') {
            return null;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || ! in_array(strtolower((string) ($parts['host'] ?? '')), ['docs.google.com', 'forms.gle'], true)) {
            throw new \RuntimeException('NEWBIE_MISSION_FORM_URL phải là liên kết Google Form qua HTTPS', 500);
        }

        return $url;
    }

    /** @return list<int> */
    private function verifiedUserIdsForEmail(string $email): array
    {
        $rows = $this->db->query(
            'SELECT DISTINCT ai.user_id FROM auth_identities ai
             JOIN users u ON u.id = ai.user_id
             WHERE ai.type = \'email_password\' AND LOWER(ai.secret) = ? AND u.deleted_at IS NULL
             UNION
             SELECT u.id AS user_id FROM users u
             JOIN auth_identities ai ON ai.user_id = u.id AND ai.type = \'oauth_google\'
             WHERE LOWER(u.email) = ? AND u.deleted_at IS NULL',
            [$email, $email]
        )->getResultArray();

        return array_map(static fn (array $row): int => (int) $row['user_id'], $rows);
    }

    private function adminIdentityJoins(): string
    {
        return 'LEFT JOIN (
                    SELECT user_id, MAX(secret) AS email FROM auth_identities
                    WHERE type = \'email_password\' GROUP BY user_id
                ) ep ON ep.user_id = u.id
                LEFT JOIN (
                    SELECT u2.id AS user_id, MAX(u2.email) AS email
                    FROM users u2 JOIN auth_identities ai2
                      ON ai2.user_id = u2.id AND ai2.type = \'oauth_google\'
                    GROUP BY u2.id
                ) gu ON gu.user_id = u.id';
    }

    private function assertSchema(): void
    {
        foreach (['newbie_mission_settings', 'newbie_mission_accounts', 'newbie_mission_events'] as $table) {
            if (! $this->db->tableExists($table)) {
                throw new \RuntimeException('Nhiệm vụ tân thủ chưa được kích hoạt. Vui lòng chạy migration App.', 409);
            }
        }
    }
}
