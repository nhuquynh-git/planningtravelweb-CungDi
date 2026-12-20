<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\AuthService;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Models\UserModel;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\DatabaseTestCase;

final class AuthSecurityTest extends DatabaseTestCase
{
    use FeatureTestTrait;

    protected $namespace = ['CodeIgniter\Settings', 'CodeIgniter\Shield', 'App'];

    protected function setUp(): void
    {
        ob_start();
        try {
            parent::setUp();
            service('cache')->clean();
        } finally {
            ob_end_clean();
        }
    }

    public function testLoginIsRateLimitedPerIpAndEndpoint(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->withBodyFormat('json')->post('/api/auth/login', [
                'login' => 'missing@example.test',
                'password' => 'wrong-password',
            ])->assertStatus(401);
        }

        $response = $this->withBodyFormat('json')->post('/api/auth/login', [
            'login' => 'missing@example.test',
            'password' => 'wrong-password',
        ]);
        $response->assertStatus(429);
        $response->assertHeader('Retry-After');
    }

    public function testFiveFailedPasswordsLockTheAccountForTheCurrentWindow(): void
    {
        $user = $this->createUser('locked_user');
        $service = new AuthService();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            try {
                $service->login([
                    'login' => $user->username,
                    'password' => 'wrong-password',
                ], '198.51.100.20');
                $this->fail('Sai mật khẩu phải bị từ chối');
            } catch (\RuntimeException $e) {
                $this->assertSame('Tên tài khoản hoặc mật khẩu không chính xác', $e->getMessage());
            }
        }

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Tài khoản tạm khóa');
        $service->login([
            'login' => $user->username,
            'password' => 'wrong-password',
        ], '198.51.100.20');
    }

    private function createUser(string $username): User
    {
        $user = new User([
            'username' => $username,
            'email'    => $username . '@example.test',
            'password' => 'current-password-123',
            'active'   => 1,
        ]);
        $model = new UserModel();
        $model->save($user);
        $row = $this->db->table('users')->select('id')->where('username', $username)->get()->getRowArray();
        $this->assertNotNull($row);
        $user->id = (int) $row['id'];

        return $user;
    }
}
