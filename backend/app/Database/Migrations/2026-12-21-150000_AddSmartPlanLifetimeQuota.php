<?php

declare(strict_types=1);

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

class AddSmartPlanLifetimeQuota extends Migration
{
    public function up()
    {
        if (! $this->db->tableExists('users')) {
            throw new \RuntimeException('Không tìm thấy bảng users để thêm hạn mức Smart Plan.');
        }

        if (! $this->db->fieldExists('smart_plan_uses', 'users')) {
            $this->forge->addColumn('users', [
                'smart_plan_uses' => [
                    'type'       => 'INT',
                    'constraint' => 10,
                    'unsigned'   => true,
                    'default'    => 0,
                    'null'       => false,
                ],
            ]);
        }
    }

    public function down()
    {
        if ($this->db->fieldExists('smart_plan_uses', 'users')) {
            $used = (int) $this->db->table('users')
                ->where('smart_plan_uses >', 0)
                ->countAllResults();
            if ($used > 0) {
                throw new \RuntimeException('Không thể gỡ hạn mức Smart Plan khi đã có tài khoản sử dụng lượt.');
            }

            $this->forge->dropColumn('users', 'smart_plan_uses');
        }
    }
}
