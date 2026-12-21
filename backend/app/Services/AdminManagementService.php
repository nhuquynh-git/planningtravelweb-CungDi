<?php

declare(strict_types=1);

namespace App\Services;

class AdminManagementService
{
    private $db;
    private AdminAuditService $audit;

    public function __construct(?AdminAuditService $audit = null)
    {
        $this->db = \Config\Database::connect();
        $this->audit = $audit ?? new AdminAuditService();
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function plans(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $query = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');
        $where = ' WHERE 1=1';
        $params = [];
        if ($query !== '') {
            $where .= ' AND (p.title LIKE ? OR p.destination LIKE ? OR p.destination_name LIKE ? OR u.username LIKE ?)';
            $like = '%' . $query . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if (in_array($status, ['active', 'hidden_by_admin', 'deleted'], true)) {
            $where .= ' AND p.status = ?';
            $params[] = $status;
        }

        $total = (int) $this->db->query(
            'SELECT COUNT(*) AS total FROM plans p
             LEFT JOIN users u ON u.id = COALESCE(p.owner_user_id, p.owner_id)' . $where,
            $params
        )->getRowArray()['total'];
        $rows = $this->db->query(
            'SELECT p.id, p.title, COALESCE(p.destination, p.destination_name, c.name_vi, c.name) AS destination,
                    p.visibility, p.status, p.plan_tier, p.is_official, p.created_at,
                    COALESCE(NULLIF(up.display_name, \'\'), u.username, \'Người dùng\') AS owner_name,
                    COALESCE(likes.total, 0) AS likes
             FROM plans p
             LEFT JOIN users u ON u.id = COALESCE(p.owner_user_id, p.owner_id)
             LEFT JOIN user_profiles up ON up.user_id = u.id
             LEFT JOIN cities c ON c.geoname_id = p.destination_city_id
             LEFT JOIN (
                 SELECT plan_id, COUNT(*) AS total FROM plan_likes GROUP BY plan_id
             ) likes ON likes.plan_id = p.id' . $where . '
             ORDER BY p.created_at DESC, p.id DESC LIMIT ? OFFSET ?',
            array_merge($params, [$perPage, ($page - 1) * $perPage])
        )->getResultArray();

        return ['items' => $rows, 'pagination' => $this->paginationResult($page, $perPage, $total)];
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function locations(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $query = trim((string) ($filters['q'] ?? ''));
        $builder = $this->db->table('locations l');
        $builder->join('location_submissions ls', 'ls.location_id = l.id')
            ->whereIn('ls.status', ['pending', 'approved', 'rejected']);
        if ($query !== '') {
            $builder->groupStart()
                ->like('l.name', $query)
                ->orLike('l.address', $query)
                ->orLike('ls.proposed_name', $query)
                ->orLike('ls.proposed_address', $query)
                ->orLike('l.provider_place_id', $query)
                ->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $rows = $builder
            ->select('l.id, COALESCE(NULLIF(ls.proposed_name, \'\'), l.name) AS name,
                COALESCE(ls.proposed_address, l.address) AS address,
                l.provider, l.provider_place_id, l.created_at, l.cover_review_id,
                ls.status AS submission_status, ls.rejection_reason,
                COALESCE(l.initial_photo_url, lr.photo_url) AS cover_url', false)
            ->join('location_reviews lr', 'lr.id = l.cover_review_id', 'left')
            ->orderBy('l.created_at', 'desc')
            ->orderBy('l.id', 'desc')
            ->limit($perPage, ($page - 1) * $perPage)
            ->get()->getResultArray();

        return ['items' => $rows, 'pagination' => $this->paginationResult($page, $perPage, (int) $total)];
    }

    /** @return array{name_duplicates:list<array<string,mixed>>,position_duplicates:list<array<string,mixed>>,total:int} */
    public function locationDuplicates(): array
    {
        $rows = $this->db->table('locations l')
            ->select('l.id, l.name, l.address, l.lat, l.lng,
                ls.status AS submission_status,
                COALESCE(l.initial_photo_url, lr.photo_url) AS cover_url', false)
            ->join('location_submissions ls', 'ls.location_id = l.id')
            ->join('location_reviews lr', 'lr.id = l.cover_review_id', 'left')
            ->where('ls.status', 'approved')
            ->orderBy('l.name', 'asc')
            ->orderBy('l.id', 'asc')
            ->get()->getResultArray();

        $nameGroups = [];
        foreach ($rows as $row) {
            $key = $this->normalizeLocationName((string) ($row['name'] ?? ''));
            if ($key === '') continue;
            $nameGroups[$key][] = $row;
        }

        $nameDuplicates = [];
        foreach ($nameGroups as $locations) {
            if (count($locations) > 1) {
                $nameDuplicates[] = [
                    'name' => (string) ($locations[0]['name'] ?? ''),
                    'locations' => array_map(fn (array $location) => [
                        'id' => (int) $location['id'],
                        'name' => (string) $location['name'],
                        'address' => $location['address'],
                        'lat' => $location['lat'],
                        'lng' => $location['lng'],
                    ], $locations),
                ];
            }
        }

        $positionDuplicates = [];
        $count = count($rows);
        for ($i = 0; $i < $count; $i++) {
            $from = $rows[$i];
            if (! is_numeric($from['lat'] ?? null) || ! is_numeric($from['lng'] ?? null)) continue;
            for ($j = $i + 1; $j < $count; $j++) {
                $to = $rows[$j];
                if (! is_numeric($to['lat'] ?? null) || ! is_numeric($to['lng'] ?? null)) continue;
                $distance = $this->distanceMeters(
                    (float) $from['lat'],
                    (float) $from['lng'],
                    (float) $to['lat'],
                    (float) $to['lng']
                );
                if ($distance <= 300) {
                    $positionDuplicates[] = [
                        'distance_m' => (int) round($distance),
                        'locations' => [
                            ['id' => (int) $from['id'], 'name' => (string) $from['name'], 'address' => $from['address'], 'lat' => $from['lat'], 'lng' => $from['lng']],
                            ['id' => (int) $to['id'], 'name' => (string) $to['name'], 'address' => $to['address'], 'lat' => $to['lat'], 'lng' => $to['lng']],
                        ],
                    ];
                }
            }
        }

        return [
            'name_duplicates' => $nameDuplicates,
            'position_duplicates' => $positionDuplicates,
            'total' => count($nameDuplicates) + count($positionDuplicates),
        ];
    }

    private function normalizeLocationName(string $name): string
    {
        $name = mb_strtolower(trim($name), 'UTF-8');
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name);
        if ($ascii !== false) $name = $ascii;
        $name = preg_replace('/[^a-z0-9]+/', ' ', $name) ?? '';
        return trim(preg_replace('/\s+/', ' ', $name) ?? '');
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

    public function bulkPlans(array $ids, string $action, string $reason, int $adminId): void
    {
        if (! in_array($action, ['hide', 'restore', 'hard_delete'], true)) {
            throw new \RuntimeException('Thao tác plan không hợp lệ', 422);
        }
        $adminPlans = new AdminPlanService();
        foreach ($ids as $id) {
            if ($action === 'hide') {
                $plan = $this->db->table('plans')->select('id,status')->where('id', $id)->get()->getRowArray();
                if ($plan === null || $plan['status'] === 'deleted' || $plan['status'] === 'hidden_by_admin') continue;
                $adminPlans->hidePlan($id, $adminId, trim($reason));
                $this->audit->record($adminId, 'hide', 'plan', $id, ['bulk' => true]);
            } elseif ($action === 'restore') {
                $plan = $this->db->table('plans')->select('id,status')->where('id', $id)->get()->getRowArray();
                if ($plan === null || $plan['status'] === 'deleted' || $plan['status'] !== 'hidden_by_admin') continue;
                $adminPlans->restorePlan($id);
            } else {
                $plan = $this->db->table('plans')->select('id,title')->where('id', $id)->get()->getRowArray();
                if ($plan === null) continue;
                $this->db->transBegin();
                try {
                    $this->db->table('plans')->where('id', $id)->delete();
                    $this->audit->record($adminId, 'delete', 'plan', $id, ['title' => $plan['title'], 'bulk' => true]);
                    $this->db->transCommit();
                } catch (\Throwable $e) {
                    $this->db->transRollback();
                    if (stripos($e->getMessage(), 'foreign key') !== false
                        || stripos($e->getMessage(), 'constraint') !== false) {
                        throw new \RuntimeException('Plan còn dữ liệu liên quan, không thể xóa cứng', 409);
                    }
                    throw $e;
                }
            }
        }
    }

    public function bulkLocations(array $ids, string $action, int $adminId): void
    {
        if (! in_array($action, ['soft_hide', 'restore', 'hard_delete'], true)) {
            throw new \RuntimeException('Thao tác địa điểm không hợp lệ', 422);
        }
        foreach ($ids as $id) {
            $location = $this->db->table('locations')->select('id,name')->where('id', $id)->get()->getRowArray();
            if ($location === null) continue;
            $this->db->transBegin();
            try {
                if ($action === 'soft_hide') {
                    $this->db->table('location_submissions')->where('location_id', $id)
                        ->where('status', 'approved')->update([
                            'status' => 'rejected',
                            'reviewed_by_user_id' => $adminId,
                            'reviewed_at' => date('Y-m-d H:i:s'),
                            'rejection_reason' => 'Ẩn bởi quản trị viên',
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    $this->audit->record($adminId, 'hide', 'location', $id, ['name' => $location['name'], 'bulk' => true, 'mode' => 'soft']);
                } elseif ($action === 'restore') {
                    $this->db->table('location_submissions')->where('location_id', $id)
                        ->where('status', 'rejected')->update([
                            'status' => 'approved',
                            'reviewed_by_user_id' => $adminId,
                            'reviewed_at' => date('Y-m-d H:i:s'),
                            'rejection_reason' => null,
                            'updated_at' => date('Y-m-d H:i:s'),
                        ]);
                    $this->audit->record($adminId, 'restore', 'location', $id, ['name' => $location['name'], 'bulk' => true]);
                } else {
                    $this->deleteLocationRelatedRows($id);
                    $deleted = $this->db->table('locations')->where('id', $id)->delete();
                    if (! $deleted) {
                        throw new \RuntimeException('Không thể xóa địa điểm khỏi cơ sở dữ liệu', 409);
                    }
                    $remaining = $this->db->table('locations')->select('id')->where('id', $id)->get()->getRowArray();
                    if ($remaining !== null) {
                        throw new \RuntimeException('Địa điểm vẫn còn trong cơ sở dữ liệu sau khi xóa', 409);
                    }
                    $this->audit->record($adminId, 'delete', 'location', $id, ['name' => $location['name'], 'bulk' => true]);
                }
                $this->db->transCommit();
            } catch (\Throwable $e) {
                $this->db->transRollback();
                if (stripos($e->getMessage(), 'foreign key') !== false
                    || stripos($e->getMessage(), 'constraint') !== false) {
                    throw new \RuntimeException('Địa điểm còn dữ liệu liên quan, không thể xóa cứng', 409);
                }
                throw $e;
            }
        }
    }

    public function setPlanOfficial(int $planId, int $adminId, bool $official): void
    {
        $this->db->transBegin();
        try {
            $plan = $this->db->query(
                'SELECT id, title, status, is_official FROM plans WHERE id = ? FOR UPDATE',
                [$planId]
            )->getRowArray();
            if ($plan === null || $plan['status'] === 'deleted') {
                throw new \RuntimeException('Không tìm thấy plan', 404);
            }
            if ((bool) $plan['is_official'] === $official) {
                throw new \RuntimeException('Plan đã ở trạng thái yêu cầu', 409);
            }
            $this->db->table('plans')->where('id', $planId)->update([
                'is_official' => $official ? 1 : 0,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);
            $this->audit->record($adminId, 'update', 'plan', $planId, [
                'field' => 'is_official',
                'value' => $official,
                'title' => $plan['title'],
            ]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function users(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $query = trim((string) ($filters['q'] ?? ''));
        $count = $this->db->table('users u')->where('u.deleted_at', null);
        if ($query !== '') {
            $count->groupStart()
                ->like('u.username', $query)
                ->orLike('u.email', $query)
                ->orLike('ei.email', $query)
                ->orLike('up.display_name', $query)
                ->groupEnd();
        }
        $count->join(
            '(SELECT user_id, MAX(secret) AS email FROM auth_identities
              WHERE type = \'email_password\' GROUP BY user_id) ei',
            'ei.user_id = u.id',
            'left',
            false
        )->join('user_profiles up', 'up.user_id = u.id', 'left');
        $total = $count->countAllResults();

        $where = ' WHERE u.deleted_at IS NULL';
        $params = [];
        if ($query !== '') {
            $where .= ' AND (u.username LIKE ? OR u.email LIKE ? OR ei.email LIKE ? OR up.display_name LIKE ?)';
            $like = '%' . $query . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $rows = $this->db->query(
            'SELECT u.id, u.username, u.premium_credits, COALESCE(u.email, ei.email) AS email,
                   up.display_name, u.created_at, u.status, u.status_message,
                   nma.completed_at AS newbie_mission_completed_at,
                   nma.verification_status AS newbie_mission_status,
                    COALESCE(gu.user_groups, \'\') AS user_groups,
                    COALESCE(pc.total, 0) AS plans_created,
                    COALESCE(lc.total, 0) AS locations_contributed,
                    COALESCE(mc.total, 0) AS minigames_contributed
             FROM users u
             LEFT JOIN user_profiles up ON up.user_id = u.id
             LEFT JOIN newbie_mission_accounts nma ON nma.user_id = u.id
             LEFT JOIN (
                 SELECT user_id, MAX(secret) AS email FROM auth_identities
                 WHERE type = \'email_password\' GROUP BY user_id
             ) ei ON ei.user_id = u.id
             LEFT JOIN (
                 SELECT user_id, GROUP_CONCAT(`group` ORDER BY `group` SEPARATOR \',\') AS user_groups
                 FROM auth_groups_users GROUP BY user_id
             ) gu ON gu.user_id = u.id
             LEFT JOIN (
                 SELECT COALESCE(owner_user_id, owner_id) AS user_id, COUNT(*) AS total
                 FROM plans WHERE status <> \'deleted\' GROUP BY COALESCE(owner_user_id, owner_id)
             ) pc ON pc.user_id = u.id
             LEFT JOIN (
                 SELECT submitted_by_user_id AS user_id, COUNT(*) AS total
                 FROM location_submissions GROUP BY submitted_by_user_id
             ) lc ON lc.user_id = u.id
             LEFT JOIN (
                 SELECT author_user_id AS user_id, COUNT(*) AS total
                 FROM minigame_posts WHERE status <> \'deleted\' GROUP BY author_user_id
             ) mc ON mc.user_id = u.id' . $where . '
             ORDER BY u.created_at DESC, u.id DESC LIMIT ? OFFSET ?',
            array_merge($params, [$perPage, ($page - 1) * $perPage])
        )->getResultArray();
        foreach ($rows as &$row) {
            $row['groups'] = $row['user_groups'] === '' ? [] : explode(',', $row['user_groups']);
            unset($row['user_groups']);
            $row['is_banned'] = $row['status'] === 'banned';
        }
        unset($row);

        return ['items' => $rows, 'pagination' => $this->paginationResult($page, $perPage, (int) $total)];
    }

    public function suspendUser(int $userId, int $actorId, string $reason, bool $actorIsSuperadmin): void
    {
        $reason = trim($reason);
        if ($userId < 1 || mb_strlen($reason) > 1000) {
            throw new \RuntimeException('Lý do khóa tài khoản tối đa 1.000 ký tự', 422);
        }
        if ($userId === $actorId) {
            throw new \RuntimeException('Không thể tự khóa tài khoản quản trị đang sử dụng', 409);
        }

        $user = $this->findUser($userId);
        if ($user->inGroup('superadmin')) {
            throw new \RuntimeException('Không thể khóa tài khoản superadmin', 403);
        }
        if ($user->inGroup('admin') && ! $actorIsSuperadmin) {
            throw new \RuntimeException('Chỉ superadmin được khóa tài khoản quản trị viên', 403);
        }
        if ($user->isBanned()) {
            throw new \RuntimeException('Tài khoản này đã bị khóa', 409);
        }

        $this->db->transBegin();
        try {
            $user->ban($reason === '' ? 'Tài khoản bị tạm khóa bởi quản trị viên.' : $reason);
            $user->revokeAllAccessTokens();
            $this->audit->record($actorId, 'suspend', 'user', $userId, ['reason' => $reason]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function restoreUser(int $userId, int $actorId, bool $actorIsSuperadmin): void
    {
        $user = $this->findUser($userId);
        if ($user->inGroup('superadmin')) {
            throw new \RuntimeException('Không thể thay đổi trạng thái tài khoản superadmin', 403);
        }
        if ($user->inGroup('admin') && ! $actorIsSuperadmin) {
            throw new \RuntimeException('Chỉ superadmin được mở khóa tài khoản quản trị viên', 403);
        }
        if (! $user->isBanned()) {
            throw new \RuntimeException('Tài khoản này không bị khóa', 409);
        }

        $this->db->transBegin();
        try {
            $user->unBan();
            $this->audit->record($actorId, 'reinstate', 'user', $userId);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function setAdminRole(int $userId, int $actorId, bool $grant): void
    {
        $user = $this->findUser($userId);
        if ($user->inGroup('superadmin')) {
            throw new \RuntimeException('Không thể thay đổi quyền của tài khoản superadmin tại đây', 403);
        }
        if ($user->inGroup('admin') === $grant) {
            throw new \RuntimeException($grant ? 'Tài khoản đã là admin' : 'Tài khoản hiện không có quyền admin', 409);
        }

        $this->db->transBegin();
        try {
            if ($grant) {
                $user->addGroup('admin');
            } else {
                $user->removeGroup('admin');
            }
            $this->audit->record($actorId, $grant ? 'grant_role' : 'revoke_role', 'user', $userId, ['group' => 'admin']);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function reports(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $query = trim((string) ($filters['q'] ?? ''));
        $where = ' WHERE r.status = \'pending\'';
        $params = [];
        if ($query !== '') {
            $where .= ' AND (r.description LIKE ? OR p.title LIKE ? OR pc.content LIKE ? OR lr.comment LIKE ? OR l.name LIKE ?)';
            $like = '%' . $query . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $total = (int) $this->db->query(
            'SELECT COUNT(*) AS total FROM reports r
             LEFT JOIN plans p ON p.id = r.reported_plan_id
             LEFT JOIN plan_comments pc ON pc.id = r.reported_comment_id
             LEFT JOIN location_reviews lr ON lr.id = r.reported_review_id
             LEFT JOIN locations l ON l.id = lr.location_id' . $where,
            $params
        )->getRowArray()['total'];
        $rows = $this->db->query(
            'SELECT r.id, r.reason, r.description, r.created_at, r.reported_plan_id, r.reported_comment_id, r.reported_review_id,
                    COALESCE(NULLIF(up.display_name, \'\'), u.username, \'Người dùng\') AS reporter_name,
                    CASE WHEN r.reported_plan_id IS NOT NULL THEN \'plan\'
                         WHEN r.reported_comment_id IS NOT NULL THEN \'comment\'
                         ELSE \'review\' END AS target_type,
                    COALESCE(r.reported_plan_id, r.reported_comment_id, r.reported_review_id) AS target_id,
                    COALESCE(p.title, pc.content, lr.comment, \'Nội dung không còn khả dụng\') AS target_summary,
                    l.name AS location_name
             FROM reports r
             JOIN users u ON u.id = r.reporter_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             LEFT JOIN plans p ON p.id = r.reported_plan_id
             LEFT JOIN plan_comments pc ON pc.id = r.reported_comment_id
             LEFT JOIN location_reviews lr ON lr.id = r.reported_review_id
             LEFT JOIN locations l ON l.id = lr.location_id' . $where . '
             ORDER BY r.created_at ASC, r.id ASC LIMIT ? OFFSET ?',
            array_merge($params, [$perPage, ($page - 1) * $perPage])
        )->getResultArray();
        foreach ($rows as &$row) {
            $row['target_summary'] = mb_substr((string) $row['target_summary'], 0, 240);
        }
        unset($row);

        return ['items' => $rows, 'pagination' => $this->paginationResult($page, $perPage, $total)];
    }

    public function resolveReport(int $reportId, int $adminId, string $action, string $note): void
    {
        if (! in_array($action, ['hide', 'dismiss'], true) || mb_strlen($note) > 1000) {
            throw new \RuntimeException('Thao tác hoặc ghi chú xử lý báo cáo không hợp lệ', 422);
        }

        $this->db->transBegin();
        try {
            $report = $this->db->query(
                'SELECT * FROM reports WHERE id = ? FOR UPDATE',
                [$reportId]
            )->getRowArray();
            if ($report === null || $report['status'] !== 'pending') {
                throw new \RuntimeException('Không tìm thấy báo cáo đang chờ xử lý', 404);
            }

            if ($report['reported_plan_id'] !== null && $action === 'hide') {
                $plan = $this->db->table('plans')->select('status')->where('id', (int) $report['reported_plan_id'])->get()->getRowArray();
                if ($plan !== null && $plan['status'] !== 'deleted' && $plan['status'] !== 'hidden_by_admin') {
                    (new PlanService())->adminHide((int) $report['reported_plan_id'], $adminId, $note);
                }
            } elseif ($report['reported_comment_id'] !== null && $action === 'hide') {
                $comment = $this->db->table('plan_comments')
                    ->where('id', (int) $report['reported_comment_id'])
                    ->get()->getRowArray();
                if ($comment === null || $comment['status'] === 'deleted') {
                    throw new \RuntimeException('Bình luận không còn khả dụng để ẩn', 409);
                }
                $this->db->table('plan_comments')->where('id', (int) $report['reported_comment_id'])->update([
                    'status'     => 'hidden',
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);
            } elseif ($report['reported_review_id'] !== null) {
                (new LocationDirectoryService())->moderateReviewReport(
                    $reportId,
                    $adminId,
                    $action === 'hide',
                    $note
                );
            }

            if ($report['reported_review_id'] === null) {
                $this->db->table('reports')->where('id', $reportId)->update([
                    'status'          => $action === 'hide' ? 'resolved' : 'dismissed',
                    'handled_by'      => $adminId,
                    'resolution_note' => $note === '' ? null : $note,
                    'handled_at'      => date('Y-m-d H:i:s'),
                    'updated_at'      => date('Y-m-d H:i:s'),
                ]);
            }

            $this->audit->record($adminId, $action === 'hide' ? 'resolve' : 'dismiss', 'report', $reportId, [
                'target_type' => $report['reported_plan_id'] !== null ? 'plan' : ($report['reported_comment_id'] !== null ? 'comment' : 'review'),
                'note'        => $note,
            ]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function minigamePosts(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters);
        $query = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');
        $builder = $this->db->table('minigame_posts p')
            ->join('users u', 'u.id = p.author_user_id')
            ->join('user_profiles up', 'up.user_id = u.id', 'left');
        if (in_array($status, ['pending', 'approved', 'hidden', 'deleted'], true)) {
            $builder->where('p.status', $status);
        }
        if ($query !== '') {
            $builder->groupStart()->like('p.title', $query)->orLike('p.rules', $query)->orLike('u.username', $query)->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $items = $builder->select('p.id, p.title, p.description, p.status, p.min_players, p.max_players, p.duration_minutes,
                p.created_at, p.published_at, u.username, COALESCE(up.display_name, u.username) AS author_name', false)
            ->orderBy('p.created_at', 'desc')->orderBy('p.id', 'desc')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();

        return ['items' => $items, 'pagination' => $this->paginationResult($page, $perPage, (int) $total)];
    }

    public function moderateMinigamePost(int $postId, int $adminId, string $action): void
    {
        if (! in_array($action, ['approve', 'hide', 'delete', 'restore'], true)) {
            throw new \RuntimeException('Thao tác bài mini game không hợp lệ', 422);
        }

        $this->db->transBegin();
        try {
            $post = $this->db->query('SELECT id, status, published_at FROM minigame_posts WHERE id = ? FOR UPDATE', [$postId])->getRowArray();
            if ($post === null) {
                throw new \RuntimeException('Không tìm thấy bài mini game', 404);
            }
            $now = date('Y-m-d H:i:s');
            if ($action === 'restore' && $post['status'] !== 'deleted') {
                throw new \RuntimeException('Bài mini game không ở trạng thái đã xóa', 409);
            }
            if ($action !== 'restore' && $post['status'] === 'deleted') {
                throw new \RuntimeException('Bài mini game đã bị xóa mềm', 409);
            }
            if (($action === 'approve' && $post['status'] === 'approved')
                || ($action === 'hide' && $post['status'] === 'hidden')) {
                throw new \RuntimeException('Bài mini game đã ở trạng thái yêu cầu', 409);
            }

            $data = ['updated_at' => $now];
            if ($action === 'approve' || $action === 'restore') {
                $data += [
                    'status'               => 'approved',
                    'moderated_by_user_id' => $adminId,
                    'moderated_at'         => $now,
                    'published_at'         => $post['published_at'] ?: $now,
                    'deleted_by_user_id'   => null,
                    'deleted_at'           => null,
                ];
            } elseif ($action === 'hide') {
                $data += [
                    'status'               => 'hidden',
                    'moderated_by_user_id' => $adminId,
                    'moderated_at'         => $now,
                ];
            } else {
                $data += [
                    'status'               => 'deleted',
                    'moderated_by_user_id' => $adminId,
                    'moderated_at'         => $now,
                    'deleted_by_user_id'   => $adminId,
                    'deleted_at'           => $now,
                ];
            }
            $this->db->table('minigame_posts')->where('id', $postId)->update($data);
            $auditAction = ['approve' => 'approve', 'hide' => 'hide', 'delete' => 'delete', 'restore' => 'restore'][$action];
            $this->audit->record($adminId, $auditAction, 'minigame_post', $postId, ['from' => $post['status'], 'to' => $data['status']]);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();
            throw $e;
        }
    }

    public function bulkReports(array $ids, string $action, string $note, int $adminId): void
    {
        if (! in_array($action, ['hide', 'dismiss', 'hard_delete'], true)) {
            throw new \RuntimeException('Thao tác báo cáo không hợp lệ', 422);
        }
        foreach ($ids as $id) {
            if ($action === 'hard_delete') {
                if (! $this->db->table('reports')->select('id')->where('id', $id)->get()->getRowArray()) continue;
                $this->db->table('reports')->where('id', $id)->delete();
                $this->audit->record($adminId, 'delete', 'report', $id, ['bulk' => true]);
            } else {
                $report = $this->db->table('reports')->select('id,status')->where('id', $id)->get()->getRowArray();
                if ($report === null || $report['status'] !== 'pending') continue;
                $this->resolveReport($id, $adminId, $action, trim($note));
            }
        }
    }

    public function bulkUsers(array $ids, string $action, string $reason, int $adminId, bool $actorIsSuperadmin): void
    {
        if (! in_array($action, ['suspend', 'restore', 'hard_delete'], true)) {
            throw new \RuntimeException('Thao tác người dùng không hợp lệ', 422);
        }
        foreach ($ids as $id) {
            if ($action === 'suspend') {
                if ($id === $adminId) continue;
                $user = $this->findUserOrNull($id);
                if ($user === null || $user->inGroup('superadmin') || ($user->inGroup('admin') && ! $actorIsSuperadmin) || $user->isBanned()) continue;
                $this->suspendUser($id, $adminId, trim($reason), $actorIsSuperadmin);
            } elseif ($action === 'restore') {
                $user = $this->findUserOrNull($id);
                if ($user === null || $user->inGroup('superadmin') || ($user->inGroup('admin') && ! $actorIsSuperadmin) || ! $user->isBanned()) continue;
                $this->restoreUser($id, $adminId, $actorIsSuperadmin);
            } else {
                $user = $this->findUserOrNull($id);
                if ($user === null) continue;
                if ($user->inGroup('superadmin') || ($user->inGroup('admin') && ! $actorIsSuperadmin)) {
                    continue;
                }
                $this->db->transBegin();
                try {
                    $this->audit->record($adminId, 'delete', 'user', $id, ['bulk' => true]);
                    $this->deleteUserRelatedRows($id);
                    if (! $this->db->table('users')->where('id', $id)->delete()) {
                        throw new \RuntimeException('Không thể xóa tài khoản khỏi cơ sở dữ liệu', 409);
                    }
                    $this->db->transCommit();
                } catch (\Throwable $e) {
                    $this->db->transRollback();
                    if (stripos($e->getMessage(), 'foreign key') !== false
                        || stripos($e->getMessage(), 'constraint') !== false) {
                        throw new \RuntimeException('Tài khoản còn dữ liệu liên quan, không thể xóa cứng', 409);
                    }
                    throw $e;
                }
            }
        }
    }

    /** @return array{items:list<array<string,mixed>>,pagination:array<string,int>} */
    public function auditEvents(array $filters): array
    {
        [$page, $perPage] = $this->pagination($filters, 100);
        $query = trim((string) ($filters['q'] ?? ''));
        $builder = $this->db->table('admin_audit_events a')
            ->join('users u', 'u.id = a.actor_admin_user_id')
            ->join('user_profiles up', 'up.user_id = u.id', 'left');
        if ($query !== '') {
            $builder->groupStart()
                ->like('u.username', $query)
                ->orLike('a.action', $query)
                ->orLike('a.target_type', $query)
                ->orLike('a.metadata', $query)
                ->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $items = $builder->select('a.id, a.action, a.target_type, a.target_id, a.occurred_at, a.metadata,
                a.actor_admin_user_id, COALESCE(up.display_name, u.username) AS actor_name', false)
            ->orderBy('a.occurred_at', 'desc')->orderBy('a.id', 'desc')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        foreach ($items as &$item) {
            $item['metadata'] = $item['metadata'] === null ? null : json_decode((string) $item['metadata'], true);
        }
        unset($item);

        return ['items' => $items, 'pagination' => $this->paginationResult($page, $perPage, (int) $total)];
    }

    private function findUser(int $userId): \CodeIgniter\Shield\Entities\User
    {
        $user = model(\CodeIgniter\Shield\Models\UserModel::class)->findById($userId);
        if ($user === null) {
            throw new \RuntimeException('Không tìm thấy người dùng', 404);
        }

        return $user;
    }

    private function findUserOrNull(int $userId): ?\CodeIgniter\Shield\Entities\User
    {
        return model(\CodeIgniter\Shield\Models\UserModel::class)->findById($userId);
    }

    private function deleteLocationRelatedRows(int $locationId): void
    {
        foreach (['location_items', 'location_reviews', 'location_submissions', 'affiliate_links'] as $table) {
            if (! $this->db->tableExists($table) || ! $this->db->fieldExists('location_id', $table)) continue;
            $this->db->table($table)->where('location_id', $locationId)->delete();
        }

        $rows = $this->db->query(
            "SELECT kcu.TABLE_NAME AS table_name, kcu.COLUMN_NAME AS column_name, rc.DELETE_RULE AS delete_rule
             FROM information_schema.REFERENTIAL_CONSTRAINTS rc
             JOIN information_schema.KEY_COLUMN_USAGE kcu
               ON kcu.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
              AND kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
             WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
               AND kcu.REFERENCED_TABLE_NAME = 'locations'
               AND kcu.REFERENCED_COLUMN_NAME = 'id'"
        )->getResultArray();

        foreach ($rows as $row) {
            $table = (string) $row['table_name'];
            $column = (string) $row['column_name'];
            $deleteRule = strtoupper((string) $row['delete_rule']);
            if ($table === 'locations' || ! $this->db->tableExists($table) || ! $this->db->fieldExists($column, $table)) continue;

            if ($deleteRule === 'SET NULL') {
                $this->db->table($table)->where($column, $locationId)->update([$column => null]);
            } else {
                $this->db->table($table)->where($column, $locationId)->delete();
            }
        }
    }

    private function deleteUserRelatedRows(int $userId): void
    {
        $rows = $this->db->query(
            "SELECT kcu.TABLE_NAME AS table_name, kcu.COLUMN_NAME AS column_name, rc.DELETE_RULE AS delete_rule
             FROM information_schema.REFERENTIAL_CONSTRAINTS rc
             JOIN information_schema.KEY_COLUMN_USAGE kcu
               ON kcu.CONSTRAINT_SCHEMA = rc.CONSTRAINT_SCHEMA
              AND kcu.CONSTRAINT_NAME = rc.CONSTRAINT_NAME
             WHERE rc.CONSTRAINT_SCHEMA = DATABASE()
               AND kcu.REFERENCED_TABLE_NAME = 'users'
               AND kcu.REFERENCED_COLUMN_NAME = 'id'"
        )->getResultArray();

        foreach ($rows as $row) {
            $table = (string) $row['table_name'];
            $column = (string) $row['column_name'];
            $deleteRule = strtoupper((string) $row['delete_rule']);

            if (! $this->db->tableExists($table) || ! $this->db->fieldExists($column, $table)) continue;

            if ($deleteRule === 'SET NULL') {
                $this->db->table($table)->where($column, $userId)->update([$column => null]);
            } elseif ($deleteRule !== 'CASCADE') {
                $this->db->table($table)->where($column, $userId)->delete();
            }
        }
    }

    /** @return array{0:int,1:int} */
    private function pagination(array $filters, int $max = 100): array
    {
        $page = max(1, (int) ($filters['page'] ?? 1));
        $perPage = min($max, max(1, (int) ($filters['per_page'] ?? 20)));

        return [$page, $perPage];
    }

    /** @return array{page:int,per_page:int,total:int,total_pages:int} */
    private function paginationResult(int $page, int $perPage, int $total): array
    {
        return [
            'page'        => $page,
            'per_page'    => $perPage,
            'total'       => $total,
            'total_pages' => (int) ceil($total / $perPage),
        ];
    }
}
