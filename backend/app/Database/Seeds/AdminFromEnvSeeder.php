<?php

declare(strict_types=1);

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;
use CodeIgniter\Shield\Entities\User;

/**
 * Tạo admin từ biến môi trường: ADMIN_EMAIL, ADMIN_USERNAME, ADMIN_PASSWORD.
 * Không có giá trị mặc định / hard-code; thiếu biến -> dừng và báo lỗi.
 *
 * Chạy: php spark db:seed AdminFromEnvSeeder
 */
class AdminFromEnvSeeder extends Seeder
{
    public function run(): void
    {
        $email    = strtolower(trim((string) env('ADMIN_EMAIL', '')));
        $username = trim((string) env('ADMIN_USERNAME', ''));
        $password = (string) env('ADMIN_PASSWORD', '');

        if ($email === '' || $username === '' || $password === '') {
            throw new \RuntimeException(
                'Cần đặt ADMIN_EMAIL, ADMIN_USERNAME, ADMIN_PASSWORD trong .env trước khi seed admin.'
            );
        }

        if (! array_key_exists('admin', config('AuthGroups')->groups)) {
            throw new \RuntimeException("Nhóm 'admin' chưa được khai báo trong app/Config/AuthGroups.php");
        }

        $users      = model(\CodeIgniter\Shield\Models\UserModel::class);
        $identities = model(\CodeIgniter\Shield\Models\UserIdentityModel::class);

        $existing = $identities->where('type', 'email_password')->where('secret', $email)->first();
        if ($existing !== null) {
            $user = $users->findById($existing->user_id);
            if ($user !== null) {
                if (! $user->isActivated()) {
                    $user->active = 1;
                    $users->save($user);
                }
                if (! $user->inGroup('admin')) {
                    $user->addGroup('admin');
                }
                echo "Admin đã tồn tại ({$email}), đã đảm bảo quyền admin.\n";

                return;
            }
        }

        if ($users->where('username', $username)->first() !== null) {
            throw new \RuntimeException("Username '{$username}' đã được dùng; đặt ADMIN_USERNAME khác trong .env");
        }

        $user = new User([
            'email'    => $email,
            'username' => $username,
            'password' => $password,
            'active'   => 1,
        ]);
        $users->save($user);

        $user = $users->findById($users->getInsertID());
        if ($user === null) {
            throw new \RuntimeException('Không thể tạo tài khoản admin');
        }
        $user->addGroup('admin');

        echo "Đã tạo admin từ .env: {$username}\n";
    }
}
