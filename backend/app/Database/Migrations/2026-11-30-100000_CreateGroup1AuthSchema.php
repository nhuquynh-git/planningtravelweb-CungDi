<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Nhóm 1 - users & auth_identities.
 *
 * Giữ nguyên cấu trúc Shield (nguồn đăng nhập hiện tại), chỉ THÊM cột tương thích SPEC.
 * Không drop cột/bảng, không đổi id, không đụng identity type/secret/secret2.
 *
 * Deviation đã được chấp thuận: cột FK mới dùng INT UNSIGNED để khớp users.id hiện tại.
 * SPEC §4 muốn BIGINT UNSIGNED cho mọi id; việc mở rộng ID làm riêng (downtime, rủi ro auth).
 */
class CreateGroup1AuthSchema extends Migration
{
    public function up(): void
    {
        $this->db->resetDataCache();
        $this->addUsersColumns();
        $this->backfillUsers();
        $this->addAuthIdentityCompatibility();
    }

    public function down(): void
    {
        $this->db->resetDataCache();
        // Chỉ tháo CHECK/UNIQUE. Giữ lại cột tương thích để lần migrate lại (refresh
        // trong PHPUnit) luôn idempotent và không phá dữ liệu đăng nhập Shield.
        foreach ([
            ['users', 'chk_users_premium_credits', 'CHECK'],
            ['auth_identities', 'chk_auth_identities_provider', 'CHECK'],
        ] as [$table, $constraint, $type]) {
            if ($this->constraintExists($table, $constraint, $type)) {
                $this->tryQuery('ALTER TABLE ' . $table . ' DROP CHECK ' . $constraint);
            }
        }
        foreach ([
            ['users', 'uq_users_email'],
            ['auth_identities', 'uq_auth_identities_provider_user'],
        ] as [$table, $index]) {
            if ($this->indexExists($table, $index)) {
                $this->tryQuery('ALTER TABLE ' . $table . ' DROP INDEX ' . $index);
            }
        }
    }

    private function tryQuery(string $sql): void
    {
        try {
            $this->db->query($sql);
        } catch (\Throwable $e) {
            // Đối tượng đã bị tháo trong lần rollback trước.
        }
    }

    private function addUsersColumns(): void
    {
        if (! $this->db->tableExists('users')) {
            return;
        }

        $definitions = [
            // email/password_hash có thể NULL: user OAuth-only không có mật khẩu (SPEC §4.1).
            'email'           => ['type' => 'varchar', 'constraint' => 254, 'null' => true],
            'password_hash'   => ['type' => 'varchar', 'constraint' => 255, 'null' => true],
            'name'            => ['type' => 'varchar', 'constraint' => 255, 'null' => true],
            'avatar_url'      => ['type' => 'varchar', 'constraint' => 500, 'null' => true],
            'premium_credits' => ['type' => 'int', 'constraint' => 10, 'unsigned' => true, 'null' => false, 'default' => 0],
            'role'            => ['type' => 'enum', 'constraint' => ['user', 'admin'], 'null' => false, 'default' => 'user'],
        ];

        $missing = [];
        foreach ($definitions as $name => $definition) {
            if (! $this->db->fieldExists($name, 'users')) {
                $missing[$name] = $definition;
            }
        }
        if ($missing !== []) {
            $this->forge->addColumn('users', $missing);
        }

        if (! $this->indexExists('users', 'uq_users_email')) {
            // Nhiều user OAuth không có email -> nhiều NULL được phép trong UNIQUE của MySQL.
            $this->db->query('ALTER TABLE users ADD UNIQUE KEY uq_users_email (email)');
        }
        if (! $this->constraintExists('users', 'chk_users_premium_credits', 'CHECK')) {
            $this->db->query('ALTER TABLE users ADD CONSTRAINT chk_users_premium_credits CHECK (premium_credits >= 0)');
        }
    }

    private function backfillUsers(): void
    {
        if (! $this->db->tableExists('users') || ! $this->db->tableExists('auth_identities')) {
            return;
        }

        // Nguồn cũ: email/password nằm ở identity email_password của Shield.
        $this->db->query(
            'UPDATE users u
             INNER JOIN auth_identities ai
                ON ai.user_id = u.id AND ai.type = \'email_password\'
             SET u.email = ai.secret, u.password_hash = ai.secret2
             WHERE u.email IS NULL'
        );

        if ($this->db->tableExists('user_profiles')) {
            $this->db->query(
                'UPDATE users u
                 INNER JOIN user_profiles up ON up.user_id = u.id
                 SET u.name = up.display_name, u.avatar_url = up.avatar
                 WHERE u.name IS NULL'
            );
        }

        if ($this->db->tableExists('auth_groups_users')) {
            $this->db->query(
                'UPDATE users u
                 INNER JOIN auth_groups_users agu
                    ON agu.user_id = u.id AND agu.group = \'admin\'
                 SET u.role = \'admin\''
            );
        }
    }

    private function addAuthIdentityCompatibility(): void
    {
        if (! $this->db->tableExists('auth_identities')) {
            return;
        }

        // Cột sinh (stored) để không làm thay đổi cách Shield đọc/ghi type + secret.
        // 'oauth_google' -> provider='google', provider_user_id=secret; các type khác -> NULL.
        $adds = [];
        if (! $this->db->fieldExists('provider', 'auth_identities')) {
            $adds[] = 'ADD COLUMN provider VARCHAR(16) GENERATED ALWAYS AS (
                CASE WHEN LEFT(type, 6) = \'oauth_\' THEN SUBSTRING(type, 7) ELSE NULL END
            ) STORED';
        }
        if (! $this->db->fieldExists('provider_user_id', 'auth_identities')) {
            $adds[] = 'ADD COLUMN provider_user_id VARCHAR(191) GENERATED ALWAYS AS (
                CASE WHEN LEFT(type, 6) = \'oauth_\' THEN secret ELSE NULL END
            ) STORED';
        }
        if ($adds !== []) {
            $this->db->query('ALTER TABLE auth_identities ' . implode(', ', $adds));
        }

        if (! $this->indexExists('auth_identities', 'uq_auth_identities_provider_user')) {
            $this->db->query(
                'ALTER TABLE auth_identities
                 ADD UNIQUE KEY uq_auth_identities_provider_user (provider, provider_user_id)'
            );
        }
        if (! $this->constraintExists('auth_identities', 'chk_auth_identities_provider', 'CHECK')) {
            $this->db->query(
                'ALTER TABLE auth_identities
                 ADD CONSTRAINT chk_auth_identities_provider
                 CHECK (provider IS NULL OR provider IN (\'google\', \'facebook\'))'
            );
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
