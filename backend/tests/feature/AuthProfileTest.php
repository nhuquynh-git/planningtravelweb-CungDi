<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use Tests\Support\DatabaseTestCase;

final class AuthProfileTest extends DatabaseTestCase
{
    protected $namespace = ['CodeIgniter\Settings', 'CodeIgniter\Shield', 'App'];

    protected function setUp(): void
    {
        ob_start();
        try {
            parent::setUp();
        } finally {
            ob_end_clean();
        }
    }

    public function testUsernameCanBeChangedAndDuplicatesAreRejected(): void
    {
        $first = $this->createUser('profile_first');
        $second = $this->createUser('profile_second');
        $service = new AuthService();

        $this->assertTrue($service->updateProfile((int) $first->id, ['username' => 'profile_updated']));
        $this->assertSame(
            'profile_updated',
            $this->db->table('users')->select('username')->where('id', $first->id)->get()->getRowArray()['username']
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tên tài khoản này đã được sử dụng');
        $service->updateProfile((int) $first->id, ['username' => $second->username]);
    }

    public function testPasswordChangeVerifiesCurrentPasswordAndConfirmation(): void
    {
        $user = $this->createUser('password_owner');
        $service = new AuthService();

        try {
            $service->changePassword((int) $user->id, 'wrong-password', 'new-password-123', 'new-password-123');
            $this->fail('Mật khẩu hiện tại sai phải bị từ chối');
        } catch (\RuntimeException $e) {
            $this->assertSame('Mật khẩu hiện tại không chính xác', $e->getMessage());
        }

        try {
            $service->changePassword((int) $user->id, 'current-password-123', 'new-password-123', 'different-password');
            $this->fail('Mật khẩu xác nhận không khớp phải bị từ chối');
        } catch (\RuntimeException $e) {
            $this->assertSame('Mật khẩu nhập lại không khớp', $e->getMessage());
        }

        $service->changePassword((int) $user->id, 'current-password-123', 'new-password-123', 'new-password-123');
        $identity = $this->db->table('auth_identities')
            ->where('user_id', $user->id)
            ->where('type', 'email_password')
            ->get()->getRowArray();

        $this->assertTrue(service('passwords')->verify('new-password-123', $identity['secret2']));
    }

    private function createUser(string $username): User
    {
        $user = new User([
            'username' => $username,
            'email'    => $username . '@example.test',
            'password' => 'current-password-123',
            'active'   => 1,
        ]);
        $userModel = new UserModel();
        $userModel->save($user);
        $row = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $this->assertNotNull($row, 'Fixture user should have been inserted');
        $user->id = (int) $row['id'];

        return $user;
    }
}
