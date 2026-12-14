<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddLocationReviewImageModeration extends Migration
{
    private const NOTIFICATION_TYPES = [
        'plan_like', 'plan_comment', 'comment_reply', 'join_request', 'join_accepted',
        'join_rejected', 'member_removed', 'member_left', 'cost_updated',
        'saved_plan_unavailable', 'plan_upgraded', 'plan_deleted', 'credit_refunded',
        'plan_updated', 'plan_hidden', 'credit_purchased', 'premium_expiring',
        'location_submission_pending', 'location_submission_approved', 'location_submission_rejected',
        'location_review_pending', 'location_review_approved', 'location_review_rejected',
    ];

    public function up(): void
    {
        if ($this->db->tableExists('location_reviews')) {
            $columns = [];
            foreach ([
                'pending_photo_key' => ['type' => 'varchar', 'constraint' => 40, 'null' => true],
                'rejection_reason' => ['type' => 'text', 'null' => true],
                'reviewed_by_user_id' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => true],
                'reviewed_at' => ['type' => 'datetime', 'null' => true],
            ] as $name => $definition) {
                if (! $this->db->fieldExists($name, 'location_reviews')) {
                    $columns[$name] = $definition;
                }
            }
            if ($columns !== []) {
                $this->forge->addColumn('location_reviews', $columns);
            }

            if (! $this->indexExists('location_reviews', 'idx_location_reviews_moderation')) {
                $this->db->query(
                    'ALTER TABLE location_reviews ADD KEY idx_location_reviews_moderation (status, pending_photo_key)'
                );
            }
            if (! $this->foreignKeyExists('location_reviews', 'fk_location_reviews_reviewer')) {
                $this->db->query(
                    'ALTER TABLE location_reviews ADD CONSTRAINT fk_location_reviews_reviewer
                     FOREIGN KEY (reviewed_by_user_id) REFERENCES users (id)
                     ON DELETE SET NULL ON UPDATE CASCADE'
                );
            }
            if (! $this->constraintExists('location_reviews', 'chk_location_reviews_status', 'CHECK')) {
                $this->db->query(
                    "ALTER TABLE location_reviews ADD CONSTRAINT chk_location_reviews_status
                     CHECK (status IN ('visible', 'hidden', 'deleted', 'pending', 'rejected'))"
                );
            }
        }

        if ($this->db->tableExists('notifications')) {
            $quoted = implode(', ', array_map(
                static fn (string $type): string => "'" . $type . "'",
                self::NOTIFICATION_TYPES
            ));
            $this->db->query('ALTER TABLE notifications MODIFY type ENUM(' . $quoted . ') NOT NULL');
        }
    }

    public function down(): void
    {
        if ($this->db->tableExists('location_reviews')) {
            $pending = $this->db->table('location_reviews')
                ->whereIn('status', ['pending', 'rejected'])
                ->countAllResults();
            if ($pending > 0) {
                throw new \RuntimeException('Không thể rollback khi còn đánh giá chờ duyệt hoặc bị từ chối.');
            }
        }

        if ($this->db->tableExists('notifications')) {
            $newTypes = array_slice(self::NOTIFICATION_TYPES, 17);
            $placeholders = implode(', ', array_fill(0, count($newTypes), '?'));
            $found = $this->db->query(
                'SELECT COUNT(*) AS total FROM notifications WHERE type IN (' . $placeholders . ')',
                $newTypes
            )->getRowArray();
            if ((int) ($found['total'] ?? 0) > 0) {
                throw new \RuntimeException('Không thể rollback khi còn thông báo kiểm duyệt mới.');
            }
            $legacyTypes = array_slice(self::NOTIFICATION_TYPES, 0, 17);
            $quoted = implode(', ', array_map(
                static fn (string $type): string => "'" . $type . "'",
                $legacyTypes
            ));
            $this->db->query('ALTER TABLE notifications MODIFY type ENUM(' . $quoted . ') NOT NULL');
        }

        if ($this->db->tableExists('location_reviews')) {
            if ($this->constraintExists('location_reviews', 'chk_location_reviews_status', 'CHECK')) {
                $this->db->query('ALTER TABLE location_reviews DROP CHECK chk_location_reviews_status');
            }
            if ($this->foreignKeyExists('location_reviews', 'fk_location_reviews_reviewer')) {
                $this->db->query('ALTER TABLE location_reviews DROP FOREIGN KEY fk_location_reviews_reviewer');
            }
            if ($this->indexExists('location_reviews', 'idx_location_reviews_moderation')) {
                $this->db->query('ALTER TABLE location_reviews DROP INDEX idx_location_reviews_moderation');
            }
            foreach (['reviewed_at', 'reviewed_by_user_id', 'rejection_reason', 'pending_photo_key'] as $column) {
                if ($this->db->fieldExists($column, 'location_reviews')) {
                    $this->forge->dropColumn('location_reviews', $column);
                }
            }
        }
    }

    private function indexExists(string $table, string $index): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.STATISTICS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }

    private function foreignKeyExists(string $table, string $foreignKey): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            [$table, $foreignKey, 'FOREIGN KEY']
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }

    private function constraintExists(string $table, string $constraint, string $type): bool
    {
        $row = $this->db->query(
            'SELECT COUNT(*) AS found FROM information_schema.TABLE_CONSTRAINTS
             WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ? AND CONSTRAINT_TYPE = ?',
            [$table, $constraint, $type]
        )->getRowArray();

        return (int) ($row['found'] ?? 0) > 0;
    }
}
