<?php

declare(strict_types=1);

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Shield\Models\UserModel;
use Config\Database;

class BootstrapSuperadmin extends BaseCommand
{
    protected $group       = 'Admin';
    protected $name        = 'admin:bootstrap-superadmin';
    protected $description = 'Gán quyền superadmin ban đầu cho một tài khoản hiện có.';
    protected $usage       = 'admin:bootstrap-superadmin <email>';

    public function run(array $params): int
    {
        $email = strtolower(trim((string) ($params[0] ?? '')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            CLI::error('Cú pháp: php spark admin:bootstrap-superadmin email@example.com');
            return EXIT_ERROR;
        }

        $db = Database::connect();
        $existing = $db->table('auth_groups_users')
            ->where('group', 'superadmin')
            ->countAllResults();
        if ($existing > 0) {
            CLI::error('Đã có superadmin. Lệnh này chỉ dùng để bootstrap tài khoản đầu tiên.');
            return EXIT_ERROR;
        }

        $identity = $db->table('auth_identities')
            ->select('user_id')
            ->where('type', 'email_password')
            ->where('secret', $email)
            ->get()->getRowArray();
        $userId = (int) ($identity['user_id'] ?? 0);

        if ($userId < 1) {
            $row = $db->table('users')->select('id')->where('email', $email)->get()->getRowArray();
            $userId = (int) ($row['id'] ?? 0);
        }
        if ($userId < 1) {
            CLI::error('Không tìm thấy tài khoản có email này.');
            return EXIT_ERROR;
        }

        $user = model(UserModel::class)->findById($userId);
        if ($user === null) {
            CLI::error('Không thể tải tài khoản cần bootstrap.');
            return EXIT_ERROR;
        }

        $user->addGroup('admin');
        $user->addGroup('superadmin');
        CLI::write('Đã bootstrap superadmin cho user ID ' . $userId . '.', 'green');

        return EXIT_SUCCESS;
    }
}
