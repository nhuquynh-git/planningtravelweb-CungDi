<?php

declare(strict_types=1);

namespace App\Services;

class AdminDashboardService
{
    private $db;

    public function __construct()
    {
        $this->db = \Config\Database::connect();
    }

    /** @return array<string,mixed> */
    public function dashboard(array $filters): array
    {
        [$from, $to, $start, $end] = $this->dateRange($filters);
        $groupBy = (string) ($filters['group_by'] ?? 'day');
        if (! in_array($groupBy, ['day', 'month', 'year'], true)) {
            throw new \RuntimeException('Cách nhóm thời gian không hợp lệ', 422);
        }
        $format = ['day' => '%Y-%m-%d', 'month' => '%Y-%m', 'year' => '%Y'][$groupBy];

        $paidAmount = $this->db->fieldExists('received_amount', 'credit_orders')
            ? 'COALESCE(received_amount, amount_paid)'
            : 'amount_paid';
        $summary = [
            'plans_created'       => $this->countInRange('plans', 'created_at', $start, $end),
            'users_created'       => $this->countInRange('users', 'created_at', $start, $end),
            'locations_contributed' => $this->countInRange('location_submissions', 'created_at', $start, $end),
            'minigame_posts'      => $this->countInRange('minigame_posts', 'created_at', $start, $end),
            'likes_received'      => $this->countInRange('plan_likes', 'created_at', $start, $end),
            'paid_orders'         => (int) ($this->db->query(
                'SELECT COUNT(*) AS total FROM credit_orders
                 WHERE status = \'success\' AND paid_at >= ? AND paid_at < ?',
                [$start, $end]
            )->getRowArray()['total'] ?? 0),
            'credit_revenue'      => (int) ($this->db->query(
                'SELECT COALESCE(SUM(' . $paidAmount . '), 0) AS total FROM credit_orders
                 WHERE status = \'success\' AND paid_at >= ? AND paid_at < ?',
                [$start, $end]
            )->getRowArray()['total'] ?? 0),
            'ai_requests'         => (int) ($this->db->query(
                'SELECT COALESCE(SUM(count), 0) AS total FROM ai_usage_daily
                 WHERE usage_date >= ? AND usage_date < ?',
                [$from, $to->modify('+1 day')->format('Y-m-d')]
            )->getRowArray()['total'] ?? 0),
            'pending_reports'     => $this->countWhere('reports', 'status', 'pending'),
            'pending_submissions' => $this->countWhere('location_submissions', 'status', 'pending'),
            'pending_reviews'     => $this->countWhere('location_reviews', 'status', 'pending'),
            'pending_minigames'   => $this->countWhere('minigame_posts', 'status', 'pending'),
        ];

        $planTrend = $this->groupedCount('plans', 'created_at', $start, $end, $format);
        $userTrend = $this->groupedCount('users', 'created_at', $start, $end, $format);
        $creditTrend = $this->db->query(
            'SELECT DATE_FORMAT(paid_at, ?) AS period, COALESCE(SUM(' . $paidAmount . '), 0) AS total
             FROM credit_orders
             WHERE status = \'success\' AND paid_at >= ? AND paid_at < ?
             GROUP BY period ORDER BY period ASC',
            [$format, $start, $end]
        )->getResultArray();

        return [
            'filters' => [
                'from'     => $from,
                'to'       => $to->format('Y-m-d'),
                'group_by' => $groupBy,
            ],
            'summary'        => $summary,
            'plan_trend'     => $planTrend,
            'user_trend'     => $userTrend,
            'credit_trend'   => $creditTrend,
            'top_plans'      => $this->topPlans($start, $end),
            'destinations'   => $this->destinations($start, $end),
            'contributors'   => $this->contributors($start, $end),
            'ai_usage'       => $this->aiUsage($from, $to->modify('+1 day')->format('Y-m-d')),
            'ai_messages'    => $this->aiMessageTotals($start, $end),
        ];
    }

    /** @return array{0:string,1:\DateTimeImmutable,2:string,3:string} */
    private function dateRange(array $filters): array
    {
        $today = new \DateTimeImmutable('today');
        $from = $this->parseDate((string) ($filters['from'] ?? $today->modify('-6 days')->format('Y-m-d')));
        $to = $this->parseDate((string) ($filters['to'] ?? $today->format('Y-m-d')));
        if ($from > $to) {
            throw new \RuntimeException('Ngày bắt đầu phải trước hoặc bằng ngày kết thúc', 422);
        }

        return [
            $from->format('Y-m-d'),
            $to,
            $from->format('Y-m-d 00:00:00'),
            $to->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];
    }

    private function parseDate(string $value): \DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new \RuntimeException('Ngày lọc phải có định dạng YYYY-MM-DD', 422);
        }

        return $date;
    }

    private function countInRange(string $table, string $dateColumn, string $start, string $end): int
    {
        return (int) $this->db->table($table)
            ->where($dateColumn . ' >=', $start)
            ->where($dateColumn . ' <', $end)
            ->countAllResults();
    }

    private function countWhere(string $table, string $column, string $value): int
    {
        return (int) $this->db->table($table)->where($column, $value)->countAllResults();
    }

    /** @return list<array{period:string,total:int}> */
    private function groupedCount(string $table, string $dateColumn, string $start, string $end, string $format): array
    {
        return $this->db->query(
            'SELECT DATE_FORMAT(' . $dateColumn . ', ?) AS period, COUNT(*) AS total
             FROM ' . $table . ' WHERE ' . $dateColumn . ' >= ? AND ' . $dateColumn . ' < ?
             GROUP BY period ORDER BY period ASC',
            [$format, $start, $end]
        )->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    private function topPlans(string $start, string $end): array
    {
        return $this->db->query(
            'SELECT p.id, p.title,
                    COALESCE(c.name_vi, c.name, p.destination, p.destination_name, \'Chưa chọn\') AS destination,
                    COALESCE(NULLIF(up.display_name, \'\'), u.username, \'Người dùng\') AS owner_name,
                    COUNT(DISTINCT pl.id) AS likes
             FROM plans p
             LEFT JOIN cities c ON c.geoname_id = p.destination_city_id
             LEFT JOIN users u ON u.id = COALESCE(p.owner_user_id, p.owner_id)
             LEFT JOIN user_profiles up ON up.user_id = u.id
             LEFT JOIN plan_likes pl ON pl.plan_id = p.id
             WHERE p.created_at >= ? AND p.created_at < ?
               AND p.status = \'active\' AND p.visibility = \'public\'
             GROUP BY p.id, p.title, c.name_vi, c.name, p.destination, p.destination_name, up.display_name, u.username
             ORDER BY likes DESC, p.created_at DESC LIMIT 10',
            [$start, $end]
        )->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    private function destinations(string $start, string $end): array
    {
        return $this->db->query(
            'SELECT COALESCE(c.geoname_id, 0) AS city_id,
                    COALESCE(c.name_vi, c.name, p.destination, p.destination_name, \'Chưa chọn\') AS destination,
                    COUNT(*) AS plans
             FROM plans p
             LEFT JOIN cities c ON c.geoname_id = p.destination_city_id
             WHERE p.created_at >= ? AND p.created_at < ? AND p.status <> \'deleted\'
             GROUP BY COALESCE(c.geoname_id, 0),
                      COALESCE(c.name_vi, c.name, p.destination, p.destination_name, \'Chưa chọn\')
             ORDER BY plans DESC, destination ASC LIMIT 20',
            [$start, $end]
        )->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    private function contributors(string $start, string $end): array
    {
        return $this->db->query(
            'SELECT u.id, u.username,
                    COALESCE(NULLIF(up.display_name, \'\'), u.username, \'Người dùng\') AS display_name,
                    COALESCE(p.plan_count, 0) AS plans_created,
                    COALESCE(ls.location_count, 0) AS locations_contributed,
                    COALESCE(mp.post_count, 0) AS minigames_contributed
             FROM users u
             LEFT JOIN user_profiles up ON up.user_id = u.id
             LEFT JOIN (
                 SELECT COALESCE(owner_user_id, owner_id) AS user_id, COUNT(*) AS plan_count
                 FROM plans WHERE created_at >= ? AND created_at < ? GROUP BY COALESCE(owner_user_id, owner_id)
             ) p ON p.user_id = u.id
             LEFT JOIN (
                 SELECT submitted_by_user_id AS user_id, COUNT(*) AS location_count
                 FROM location_submissions WHERE created_at >= ? AND created_at < ? GROUP BY submitted_by_user_id
             ) ls ON ls.user_id = u.id
             LEFT JOIN (
                 SELECT author_user_id AS user_id, COUNT(*) AS post_count
                 FROM minigame_posts WHERE created_at >= ? AND created_at < ? GROUP BY author_user_id
             ) mp ON mp.user_id = u.id
             WHERE COALESCE(p.plan_count, 0) + COALESCE(ls.location_count, 0) + COALESCE(mp.post_count, 0) > 0
             ORDER BY plans_created DESC, locations_contributed DESC, minigames_contributed DESC LIMIT 10',
            [$start, $end, $start, $end, $start, $end]
        )->getResultArray();
    }

    /** @return list<array<string,mixed>> */
    private function aiUsage(string $from, string $endExclusive): array
    {
        return $this->db->query(
            'SELECT kind, SUM(count) AS requests
             FROM ai_usage_daily WHERE usage_date >= ? AND usage_date < ?
             GROUP BY kind ORDER BY kind ASC',
            [$from, $endExclusive]
        )->getResultArray();
    }

    /** @return array{messages:int,input_tokens:int,output_tokens:int} */
    private function aiMessageTotals(string $start, string $end): array
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS messages,
                    COALESCE(SUM(input_tokens), 0) AS input_tokens,
                    COALESCE(SUM(output_tokens), 0) AS output_tokens
             FROM ai_messages WHERE created_at >= ? AND created_at < ?',
            [$start, $end]
        )->getRowArray();

        return [
            'messages' => (int) ($row['messages'] ?? 0),
            'input_tokens' => (int) ($row['input_tokens'] ?? 0),
            'output_tokens' => (int) ($row['output_tokens'] ?? 0),
        ];
    }
}
