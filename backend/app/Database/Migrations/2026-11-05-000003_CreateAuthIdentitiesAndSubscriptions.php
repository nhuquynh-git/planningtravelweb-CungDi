<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * - subscriptions: gói Premium tháng/năm/trọn đời (ER: SUBSCRIPTION, màn hình Premium)
 * - auth_identities: do Shield tạo; xem migration bổ sung 2026-11-30-100000.
 *
 * PASSWORD_RESET_CODE của ER được thay bằng bảng `email_otps` đã có (purpose = reset),
 * vì bảng đó còn phục vụ đăng ký khi user chưa được tạo.
 */
class CreateAuthIdentitiesAndSubscriptions extends Migration
{
    public function up(): void
    {
        // auth_identities DOES NOT belong to this migration: Shield already creates it
        // (2020-12-28-223112). Creating it here failed with "table already exists" and
        // aborted the whole chain. Its SPEC compatibility columns are added later by
        // 2026-11-30-100000_CreateGroup1AuthSchema.php (generated provider columns).

        $this->forge->addField([
            'id'              => ['type' => 'int', 'constraint' => 11, 'unsigned' => true, 'auto_increment' => true],
            'user_id'         => ['type' => 'int', 'constraint' => 11, 'unsigned' => true],
            'plan_type'       => ['type' => 'varchar', 'constraint' => 16],
            'amount_paid'     => ['type' => 'bigint', 'constraint' => 20, 'unsigned' => true], // VND
            'payment_method'  => ['type' => 'varchar', 'constraint' => 16],
            'transaction_ref' => ['type' => 'varchar', 'constraint' => 100],
            'status'          => ['type' => 'varchar', 'constraint' => 16, 'default' => 'pending'],
            'started_at'      => ['type' => 'datetime', 'null' => true],
            'expires_at'      => ['type' => 'datetime', 'null' => true], // NULL nếu lifetime
            'created_at'      => ['type' => 'datetime', 'null' => true],
            'updated_at'      => ['type' => 'datetime', 'null' => true],
        ]);
        $this->forge->addKey('id', true);
        $this->forge->addUniqueKey('transaction_ref', 'uq_subscriptions_transaction_ref');
        // Tra "gói còn hạn của user" và đếm suất trọn đời (còn 143/200).
        $this->forge->addKey(['user_id', 'status', 'expires_at'], false, false, 'idx_subscriptions_user_active');
        $this->forge->addKey(['plan_type', 'status'], false, false, 'idx_subscriptions_plan_status');
        $this->forge->addForeignKey('user_id', 'users', 'id', 'RESTRICT', 'RESTRICT', 'fk_subscriptions_user');
        $this->forge->createTable('subscriptions', false, ['ENGINE' => 'InnoDB']);
        $this->db->query(
            'ALTER TABLE subscriptions
             ADD CONSTRAINT chk_subscriptions_plan_type CHECK (plan_type IN (\'monthly\', \'yearly\', \'lifetime\')),
             ADD CONSTRAINT chk_subscriptions_method CHECK (payment_method IN (\'momo\', \'bank\', \'zalopay\')),
             ADD CONSTRAINT chk_subscriptions_status CHECK (status IN (\'pending\', \'success\', \'failed\', \'refunded\')),
             ADD CONSTRAINT chk_subscriptions_period CHECK (
                 status <> \'success\'
                 OR (plan_type = \'lifetime\' AND started_at IS NOT NULL AND expires_at IS NULL)
                 OR (plan_type <> \'lifetime\' AND started_at IS NOT NULL AND expires_at IS NOT NULL AND expires_at > started_at)
             )'
        );
    }

    public function down(): void
    {
        // Không drop auth_identities: bảng thuộc Shield, giữ nguyên dữ liệu đăng nhập.
        $this->forge->dropTable('subscriptions');
    }
}
