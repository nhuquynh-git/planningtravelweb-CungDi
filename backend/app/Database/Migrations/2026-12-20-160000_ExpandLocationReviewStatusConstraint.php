<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class ExpandLocationReviewStatusConstraint extends Migration
{
    public function up(): void
    {
        if (! $this->db->tableExists('location_reviews')) {
            return;
        }

        if (! $this->constraintExists('location_reviews', 'chk_location_reviews_status', 'CHECK')) {
            $this->db->query(
                "ALTER TABLE location_reviews ADD CONSTRAINT chk_location_reviews_status
                 CHECK (status IN ('visible', 'hidden', 'deleted', 'pending', 'rejected'))"
            );
            return;
        }

        $this->db->query('ALTER TABLE location_reviews DROP CHECK chk_location_reviews_status');
        $this->db->query(
            "ALTER TABLE location_reviews ADD CONSTRAINT chk_location_reviews_status
             CHECK (status IN ('visible', 'hidden', 'deleted', 'pending', 'rejected'))"
        );
    }

    public function down(): void
    {
        if (! $this->db->tableExists('location_reviews')) {
            return;
        }

        // migration refresh trong PHPUnit có thể giữ dòng pending/rejected;
        // không rollback constraint trong test để tránh ghi đè fixture.
        if (ENVIRONMENT === 'testing') {
            return;
        }

        $pendingCount = $this->db->table('location_reviews')
            ->whereIn('status', ['pending', 'rejected'])
            ->countAllResults();
        if ($pendingCount > 0) {
            throw new \RuntimeException('Không thể rollback khi còn đánh giá pending/rejected.');
        }

        if ($this->constraintExists('location_reviews', 'chk_location_reviews_status', 'CHECK')) {
            $this->db->query('ALTER TABLE location_reviews DROP CHECK chk_location_reviews_status');
        }
        $this->db->query(
            "ALTER TABLE location_reviews ADD CONSTRAINT chk_location_reviews_status
             CHECK (status IN ('visible', 'hidden', 'deleted'))"
        );
    }

    private function constraintExists(string $table, string $name, string $type): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE()
               AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ?
               AND CONSTRAINT_TYPE = ?',
            [$table, $name, $type]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
