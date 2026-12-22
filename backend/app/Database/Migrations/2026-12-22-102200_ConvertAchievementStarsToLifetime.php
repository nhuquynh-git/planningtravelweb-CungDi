<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use App\Services\CreditService;
use CodeIgniter\Database\Migration;

class ConvertAchievementStarsToLifetime extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('user_achievement_accounts')
            || ! $this->db->tableExists('achievement_events')) {
            return;
        }

        $accounts = $this->db->query(
            'SELECT a.user_id, a.stars,
                    COALESCE(SUM(CASE WHEN e.event_type = \'star_redemption\' THEN -e.stars_delta ELSE 0 END), 0) AS redeemed_stars,
                    COALESCE(SUM(CASE WHEN e.event_type = \'star_redemption\' THEN 1 ELSE 0 END), 0) AS redemption_count
             FROM user_achievement_accounts a
             LEFT JOIN achievement_events e ON e.user_id = a.user_id
             GROUP BY a.user_id, a.stars'
        )->getResultArray();
        if ($accounts === []) {
            return;
        }
        $credits = new CreditService();

        foreach ($accounts as $account) {
            $userId = (int) $account['user_id'];
            $redeemedMilestones = (int) $account['redemption_count'];

            $this->db->transBegin();
            try {
                $user = $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', [$userId])->getRowArray();
                if ($user === null) {
                    $this->db->transCommit();
                    continue;
                }
                $this->db->query(
                    'SELECT user_id FROM user_achievement_accounts WHERE user_id = ? FOR UPDATE',
                    [$userId]
                );
                $conversionKey = 'star_conversion:2026-12-22-102200';
                $converted = $this->db->table('achievement_events')
                    ->where('user_id', $userId)->where('reference_key', $conversionKey)
                    ->countAllResults() > 0;
                $lifetimeStars = (int) $account['stars'];
                if (! $converted && (int) $account['redeemed_stars'] > 0) {
                    $lifetimeStars += (int) $account['redeemed_stars'];
                    $inserted = $this->db->table('achievement_events')->insert([
                        'user_id' => $userId,
                        'event_type' => 'star_conversion',
                        'reference_key' => $conversionKey,
                        'stars_delta' => (int) $account['redeemed_stars'],
                        'metadata' => json_encode(['restored_stars' => (int) $account['redeemed_stars']], JSON_UNESCAPED_UNICODE),
                        'created_at' => date('Y-m-d H:i:s'),
                    ]);
                    if (! $inserted) {
                        throw new \RuntimeException('Không thể ghi nhận việc khôi phục sao thành tựu.');
                    }
                    $updated = $this->db->table('user_achievement_accounts')->where('user_id', $userId)->update([
                        'stars' => $lifetimeStars,
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                    if (! $updated) {
                        throw new \RuntimeException('Không thể khôi phục tổng sao thành tựu.');
                    }
                }
                if ($lifetimeStars > 4294967295) {
                    throw new \RuntimeException('Tổng sao thành tựu vượt quá giới hạn lưu trữ.');
                }

                $totalMilestones = intdiv($lifetimeStars, 10);
                for ($milestone = $redeemedMilestones + 1; $milestone <= $totalMilestones; $milestone++) {
                    $credits->grantAchievementMilestoneInTransaction($userId, $milestone);
                }

                $this->db->transCommit();
            } catch (\Throwable $e) {
                $this->db->transRollback();
                throw $e;
            }
        }
    }

    public function down(): void
    {
        // Điểm uy tín tích lũy và lượt đã cấp không được hoàn tác khi rollback source.
    }
}
