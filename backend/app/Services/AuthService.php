<?php

namespace App\Services;

use App\Libraries\LocalStorage;
use App\Models\UserProfileModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Shield\Entities\User;

/**
 * Authentication Service
 *
 * - Đăng ký: lưu đăng ký TẠM + gửi OTP; chỉ tạo user thật sau khi OTP đúng.
 * - Đăng nhập email/username, đăng xuất, token.
 * - Quên mật khẩu (OTP) / đặt lại mật khẩu.
 * - Đặt mật khẩu lần đầu cho tài khoản Google/Facebook.
 */
class AuthService
{
    protected $userProvider;
    protected $identityProvider;
    protected $auth;
    protected OtpService $otp;
    protected CaptchaService $captcha;

    public function __construct()
    {
        $this->userProvider     = model(\CodeIgniter\Shield\Models\UserModel::class);
        $this->identityProvider = model(\CodeIgniter\Shield\Models\UserIdentityModel::class);
        $this->auth             = auth('tokens');
        $this->otp              = new OtpService();
        $this->captcha          = new CaptchaService();
    }

    // ==================== Đăng ký + OTP ====================

    public function register(array $data): array
    {
        $rules = [
            'email'    => 'required|valid_email|max_length[254]',
            'username' => 'required|min_length[3]|max_length[30]|regex_match[/^[a-zA-Z0-9_]+$/]',
            'password' => 'required|min_length[8]|max_length[72]',
        ];

        $messages = [
            'username' => [
                'regex_match' => 'Tên tài khoản chỉ được chứa chữ cái, số và dấu gạch dưới',
                'min_length'  => 'Tên tài khoản phải có ít nhất 3 ký tự',
            ],
            'password' => [
                'min_length' => 'Mật khẩu phải có ít nhất 8 ký tự',
            ],
            'email' => [
                'valid_email' => 'Địa chỉ email không hợp lệ',
            ],
        ];

        $validation = service('validation');
        $validation->setRules($rules, $messages);

        if (! $validation->run($data)) {
            throw new \RuntimeException(implode(', ', $validation->getErrors()));
        }

        $email    = strtolower(trim($data['email']));
        $username = trim($data['username']);

        if ($this->emailExists($email)) {
            throw new \RuntimeException('Địa chỉ email này đã được sử dụng');
        }
        if ($this->usernameExists($username)) {
            throw new \RuntimeException('Tên tài khoản này đã được sử dụng');
        }

        // KHÔNG tạo user ở bước này. Chỉ lưu tạm (mật khẩu đã băm) cùng OTP.
        $otp = $this->otp->issue($email, OtpService::PURPOSE_REGISTER, [
            'username'      => $username,
            'password_hash' => service('passwords')->hash($data['password']),
        ]);

        return [
            'status'      => 'need_verification',
            'email'       => $email,
            'username'    => $username,
            'message'     => 'Mã xác nhận 6 số đã được gửi tới email của bạn',
            'otp_preview' => (ENVIRONMENT !== 'production') ? $otp : null,
        ];
    }

    /**
     * Xác minh OTP -> tạo tài khoản thật (đã kích hoạt) -> đăng nhập luôn.
     */
    public function verifyOtp(string $email, string $otp): array
    {
        $email = strtolower(trim($email));
        $otp   = trim($otp);

        if ($email === '' || $otp === '') {
            throw new \RuntimeException('Vui lòng nhập đầy đủ email và mã xác nhận');
        }

        $payload = $this->otp->verify($email, OtpService::PURPOSE_REGISTER, $otp);

        if (empty($payload['username']) || empty($payload['password_hash'])) {
            throw new \RuntimeException('Dữ liệu đăng ký không hợp lệ. Vui lòng đăng ký lại.');
        }

        // Kiểm tra lại phòng trường hợp trong 5 phút có người khác lấy mất
        if ($this->emailExists($email)) {
            throw new \RuntimeException('Địa chỉ email này đã được sử dụng');
        }
        if ($this->usernameExists($payload['username'])) {
            throw new \RuntimeException('Tên tài khoản này vừa được người khác sử dụng. Vui lòng đăng ký lại với tên khác.');
        }

        $user = new User([
            'email'    => $email,
            'username' => $payload['username'],
            'password' => bin2hex(random_bytes(16)), // tạm, ghi đè bằng hash đã lưu ngay bên dưới
            'active'   => 1,
        ]);
        $this->userProvider->save($user);

        $user = $this->userProvider->findById($this->userProvider->getInsertID());
        if ($user === null) {
            throw new \RuntimeException('Không thể tạo tài khoản');
        }

        // Dùng đúng mật khẩu người dùng đã nhập lúc đăng ký
        db_connect()->table('auth_identities')
            ->where(['user_id' => $user->id, 'type' => 'email_password'])
            ->update(['secret2' => $payload['password_hash']]);

        $user->addGroup('user');
        $this->markPasswordSet($user->id, true);

        $token = $this->generateToken($user, 7 * 86400);

        return [
            'user'  => $this->formatUser($user),
            'token' => $token,
        ];
    }

    public function resendOtp(string $email): array
    {
        $otp = $this->otp->resend($email, OtpService::PURPOSE_REGISTER);

        return [
            'success'     => true,
            'message'     => 'Mã OTP mới đã được gửi tới email của bạn',
            'otp_preview' => (ENVIRONMENT !== 'production') ? $otp : null,
        ];
    }

    // ==================== Đăng nhập / đăng xuất ====================

    public function login(
        array $credentials,
        ?string $ipAddress = null,
        ?string $userAgent = null
    ): array
    {
        $loginInput = trim($credentials['login'] ?? $credentials['email'] ?? $credentials['username'] ?? '');
        $password   = $credentials['password'] ?? '';
        $remember   = ! empty($credentials['remember_me'] ?? $credentials['remember'] ?? false);
        $ipAddress  = $ipAddress ?: '0.0.0.0';
        $userAgent  = substr($userAgent ?: '', 0, 255);

        if ($loginInput === '') {
            throw new \RuntimeException('Vui lòng nhập email hoặc tên tài khoản');
        }
        if ($password === '') {
            throw new \RuntimeException('Vui lòng nhập mật khẩu');
        }

        $this->captcha->verify((string) ($credentials['captcha_token'] ?? ''), $ipAddress);
        $this->assertLoginNotLocked($loginInput);

        $user = null;

        if (filter_var($loginInput, FILTER_VALIDATE_EMAIL)) {
            $user = $this->findUserByEmail(strtolower($loginInput));
        } else {
            $user = $this->userProvider->where('username', $loginInput)->first();
        }

        if ($user === null) {
            $this->recordLoginAttempt($loginInput, false, $ipAddress, $userAgent);
            throw new \RuntimeException('Tên tài khoản hoặc mật khẩu không chính xác');
        }

        // Tài khoản Google/Facebook chưa đặt mật khẩu lần đầu
        if ($this->needsPasswordSetup($user->id)) {
            throw new \RuntimeException(
                'Tài khoản này được tạo qua Google/Facebook. Hãy đăng nhập bằng Google/Facebook, hoặc dùng "Quên mật khẩu" để tạo mật khẩu.'
            );
        }

        $emailIdentity = $user->getEmailIdentity();
        if ($emailIdentity === null || empty($emailIdentity->secret2)) {
            throw new \RuntimeException('Tên tài khoản hoặc mật khẩu không chính xác');
        }

        if (! service('passwords')->verify($password, $emailIdentity->secret2)) {
            $this->recordLoginAttempt($loginInput, false, $ipAddress, $userAgent, (int) $user->id);
            throw new \RuntimeException('Tên tài khoản hoặc mật khẩu không chính xác');
        }

        // Chặn hẳn tài khoản chưa kích hoạt (dữ liệu cũ từ luồng đăng ký trước đây)
        if (! $user->isActivated()) {
            throw new \RuntimeException(
                'Tài khoản chưa được xác minh email. Hãy dùng "Quên mật khẩu" để xác minh qua email, hoặc đăng ký lại.'
            );
        }
        if ($user->isBanned()) {
            throw new \RuntimeException($user->getBanMessage() ?: 'Tài khoản đang bị khóa');
        }

        $lifetime = $remember ? (30 * 86400) : (7 * 86400);
        $token    = $this->generateToken($user, $lifetime);
        $this->recordLoginAttempt($loginInput, true, $ipAddress, $userAgent, (int) $user->id);

        return [
            'status' => 'success',
            'user'   => $this->formatUser($user),
            'token'  => $token,
        ];
    }

    private function assertLoginNotLocked(string $identifier): void
    {
        $identifier = strtolower(trim($identifier));
        $db = db_connect();
        $windowStart = date('Y-m-d H:i:s', time() - 900);
        $lastSuccess = $db->table('auth_logins')
            ->where(['identifier' => $identifier, 'success' => 1])
            ->orderBy('date', 'DESC')
            ->get()
            ->getRowArray();

        $builder = $db->table('auth_logins')
            ->where(['identifier' => $identifier, 'success' => 0])
            ->where('date >=', $windowStart);

        if ($lastSuccess !== null) {
            $builder->where('date >', $lastSuccess['date']);
        }

        if ($builder->countAllResults() >= 5) {
            throw new \RuntimeException('Tài khoản tạm khóa do nhập sai mật khẩu nhiều lần. Vui lòng thử lại sau 15 phút.');
        }
    }

    private function recordLoginAttempt(
        string $identifier,
        bool $success,
        string $ipAddress,
        string $userAgent,
        ?int $userId = null
    ): void {
        db_connect()->table('auth_logins')->insert([
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'id_type'    => filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email_password' : 'username',
            'identifier' => strtolower(trim($identifier)),
            'user_id'    => $userId,
            'date'       => date('Y-m-d H:i:s'),
            'success'    => $success ? 1 : 0,
        ]);
    }

    public function logout(?string $token = null): bool
    {
        if ($token) {
            $this->identityProvider->where('type', 'access_token')
                ->where('secret', hash('sha256', $token))
                ->delete();
        }

        $this->auth->logout();
        return true;
    }

    public function getCurrentUser(): ?array
    {
        if (! $this->auth->loggedIn()) {
            return null;
        }

        $user = $this->auth->user();
        if ($user === null || ! $user->isActivated() || $user->isBanned()) {
            return null;
        }

        return $this->formatUser($user);
    }

    public function validateToken(string $token): ?User
    {
        $identity = $this->identityProvider->where('type', 'access_token')
            ->where('secret', hash('sha256', $token))
            ->first();

        if ($identity === null) {
            return null;
        }

        if (! empty($identity->expires) && strtotime($identity->expires) < time()) {
            $this->identityProvider->where('id', $identity->id)->delete();
            return null;
        }

        $user = $this->userProvider->findById($identity->user_id);
        if ($user === null || ! $user->isActivated() || $user->isBanned()) {
            return null;
        }

        $this->auth->setUser($user);
        return $user;
    }

    // ==================== Quên mật khẩu ====================

    /**
     * Luôn trả cùng một thông báo để không lộ email nào đã đăng ký.
     */
    public function forgotPassword(string $email): array
    {
        $email = strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('Địa chỉ email không hợp lệ');
        }

        $result = [
            'message'     => 'Nếu email tồn tại trong hệ thống, mã xác nhận đã được gửi tới hộp thư của bạn.',
            'otp_preview' => null,
        ];

        // Email giả của Facebook (không có email thật) thì không gửi được
        if (str_ends_with($email, '@facebook.local') || ! $this->emailExists($email)) {
            return $result;
        }

        try {
            $otp = $this->otp->issue($email, OtpService::PURPOSE_RESET);
            if (ENVIRONMENT !== 'production') {
                $result['otp_preview'] = $otp;
            }
        } catch (\RuntimeException $e) {
            // Đang trong thời gian chờ gửi lại: vẫn trả thông báo chung
            log_message('info', 'forgotPassword: ' . $e->getMessage());
        }

        return $result;
    }

    /**
     * Bước 2 của quên mật khẩu: chỉ kiểm tra mã, KHÔNG tiêu thụ mã.
     * Mã vẫn dùng được ở bước đặt mật khẩu (resetPassword).
     */
    public function verifyResetOtp(string $email, string $otp): void
    {
        $this->otp->verify(strtolower(trim($email)), OtpService::PURPOSE_RESET, $otp, false);
    }

    public function resetPassword(string $email, string $otp, string $newPassword): array
    {
        $email = strtolower(trim($email));

        // Kiểm tra mật khẩu TRƯỚC để không đốt OTP khi mật khẩu không hợp lệ
        $this->assertValidPassword($newPassword);

        $this->otp->verify($email, OtpService::PURPOSE_RESET, $otp);

        $user = $this->findUserByEmail($email);
        if ($user === null) {
            throw new \RuntimeException('Không tìm thấy tài khoản với email này');
        }

        $user->password = $newPassword;
        $user->active   = 1; // đã chứng minh sở hữu email qua OTP
        $this->userProvider->save($user);

        $this->markPasswordSet($user->id, true);

        // Đăng xuất mọi thiết bị
        $user->revokeAllAccessTokens();

        return ['message' => 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.'];
    }

    // ==================== Mật khẩu lần đầu (Google/Facebook) ====================

    public function setInitialPassword(int $userId, string $password): void
    {
        $this->assertValidPassword($password);

        if (! $this->needsPasswordSetup($userId)) {
            throw new \RuntimeException('Tài khoản đã có mật khẩu. Hãy dùng "Quên mật khẩu" nếu muốn đổi.');
        }

        $user = $this->userProvider->findById($userId);
        if ($user === null) {
            throw new \RuntimeException('Không tìm thấy người dùng');
        }

        $user->password = $password;
        $this->userProvider->save($user);

        $this->markPasswordSet($userId, true);
    }

    public function changePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword
    ): void {
        if ($currentPassword === '') {
            throw new \RuntimeException('Vui lòng nhập mật khẩu hiện tại');
        }

        $this->assertValidPassword($newPassword);
        if ($newPassword !== $confirmPassword) {
            throw new \RuntimeException('Mật khẩu nhập lại không khớp');
        }

        $user = $this->userProvider->findById($userId);
        if ($user === null) {
            throw new \RuntimeException('Không tìm thấy người dùng');
        }

        $identity = $user->getEmailIdentity();
        if ($identity === null || empty($identity->secret2)) {
            throw new \RuntimeException('Tài khoản chưa có mật khẩu để xác thực');
        }
        if (! service('passwords')->verify($currentPassword, $identity->secret2)) {
            throw new \RuntimeException('Mật khẩu hiện tại không chính xác');
        }

        $user->password = $newPassword;
        $this->userProvider->save($user);
    }

    public function needsPasswordSetup(int $userId): bool
    {
        $row = db_connect()->table('user_profiles')
            ->select('password_set')
            ->where('user_id', $userId)
            ->get()->getRowArray();

        return $row !== null && (int) $row['password_set'] === 0;
    }

    public function markPasswordSet(int $userId, bool $isSet): void
    {
        $db  = db_connect();
        $now = date('Y-m-d H:i:s');

        $exists = $db->table('user_profiles')->where('user_id', $userId)->countAllResults() > 0;

        if ($exists) {
            $db->table('user_profiles')->where('user_id', $userId)
                ->update(['password_set' => $isSet ? 1 : 0, 'updated_at' => $now]);
        } else {
            $db->table('user_profiles')->insert([
                'user_id'      => $userId,
                'password_set' => $isSet ? 1 : 0,
                'created_at'   => $now,
                'updated_at'   => $now,
            ]);
        }
    }

    // ==================== Helpers ====================

    protected function assertValidPassword(string $password): void
    {
        if (strlen($password) < 8) {
            throw new \RuntimeException('Mật khẩu phải có ít nhất 8 ký tự');
        }
        if (strlen($password) > 72) {
            throw new \RuntimeException('Mật khẩu tối đa 72 ký tự');
        }
    }

    protected function emailExists(string $email): bool
    {
        return $this->identityProvider
            ->where('type', 'email_password')
            ->where('secret', $email)
            ->first() !== null;
    }

    protected function usernameExists(string $username): bool
    {
        return $this->userProvider->where('username', $username)->first() !== null;
    }

    protected function findUserByEmail(string $email): ?User
    {
        $identity = $this->identityProvider
            ->where('type', 'email_password')
            ->where('secret', $email)
            ->first();

        return $identity === null ? null : $this->userProvider->findById($identity->user_id);
    }

    protected function generateToken(User $user, int $lifetime = 604800): string
    {
        $accessToken = $user->generateAccessToken('api-token');

        $this->identityProvider->update($accessToken->id, [
            'expires' => date('Y-m-d H:i:s', time() + $lifetime),
        ]);

        return $accessToken->raw_token;
    }

    /**
     * public: OAuthService dùng lại để trả cùng định dạng.
     */
    public function formatUser(User $user): array
    {
        $account = \Config\Database::connect()->table('users')
            ->select('avatar_url')
            ->where('id', $user->id)
            ->get()
            ->getRowArray();

        return [
            'id'                   => $user->id,
            'email'                => $user->email,
            'username'             => $user->username ?? '',
            'avatar_url'           => $account['avatar_url'] ?? null,
            'groups'               => $user->getGroups(),
            'permissions'          => array_keys($user->getPermissions()),
            'created_at'           => $user->created_at?->format('Y-m-d H:i:s'),
            'is_active'            => $user->isActivated(),
            'needs_password_setup' => $this->needsPasswordSetup((int) $user->id),
        ];
    }

    // ==================== Profile ====================

    /**
     * Số liệu hồ sơ lấy trực tiếp từ DB (không bịa). Dùng cho màn Hồ sơ.
     *
     * @return array<string,mixed>
     */
    public function getAccountStats(int $userId): array
    {
        $db = \Config\Database::connect();
        $user = $db->table('users')->select('premium_credits, name, avatar_url, role, created_at')
            ->where('id', $userId)->get()->getRowArray() ?? [];

        return [
            'premium_credits' => (int) ($user['premium_credits'] ?? 0),
            'achievement_stars' => (new AchievementService())->identitiesForUsers([$userId])[$userId]['achievement_stars'] ?? 0,
            'name'            => (string) ($user['name'] ?? ''),
            'avatar_url'      => (string) ($user['avatar_url'] ?? ''),
            'role'            => (string) ($user['role'] ?? 'user'),
            'member_since'    => (string) ($user['created_at'] ?? ''),
            'plans_created'   => $db->table('plans')->where('owner_user_id', $userId)
                ->where('status !=', 'deleted')->countAllResults(),
            'plans_joined'    => $db->table('plan_members')->where('user_id', $userId)
                ->where('status', 'active')->countAllResults(),
            'public_plans'    => $db->table('plans')->where('owner_user_id', $userId)
                ->where('visibility', 'public')->where('status', 'active')->countAllResults(),
        ];
    }

    /**
     * Upload avatar: lưu file local và cập nhật cả users.avatar_url + user_profiles.avatar.
     * Không xóa file cũ (tránh mất ảnh khi thay đổi).
     *
     * @return array<string,string>
     */
    public function saveAvatar(int $userId, ?UploadedFile $file): array
    {
        if ($file === null) {
            throw new \RuntimeException('Vui lòng chọn ảnh đại diện', 422);
        }
        $path = (new LocalStorage('public/uploads/avatars', '/uploads/avatars'))->save($file);

        $db = \Config\Database::connect();
        $db->table('users')->where('id', $userId)->update(['avatar_url' => $path]);
        $profile = $db->table('user_profiles')->where('user_id', $userId)->get()->getRowArray();
        if ($profile === null) {
            $db->table('user_profiles')->insert([
                'user_id'    => $userId,
                'avatar'     => $path,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
        } else {
            $db->table('user_profiles')->where('user_id', $userId)->update(['avatar' => $path]);
        }
        (new NewbieMissionService())->recordAvatarUpdate($userId);

        return ['avatar_url' => $path];
    }

    public function getUserProfile(int $userId): ?array
    {
        $profileModel = new UserProfileModel();
        $profile      = $profileModel->find($userId);

        if ($profile === null) {
            return null;
        }

        $profile = is_array($profile) ? $profile : $profile->toArray();

        return [
            'display_name' => $profile['display_name'] ?? '',
            'avatar'       => $profile['avatar'] ?? '',
            'phone'        => $profile['phone'] ?? '',
            'bio'          => $profile['bio'] ?? '',
        ];
    }

    public function updateProfile(int $userId, array $data): bool
    {
        $profileModel = new UserProfileModel();
        $profileData  = ['user_id' => $userId];

        if (array_key_exists('username', $data)) {
            $username = trim((string) $data['username']);
            $validation = service('validation');
            $validation->setRules([
                'username' => 'required|min_length[3]|max_length[30]|regex_match[/^[a-zA-Z0-9_]+$/]',
            ], [
                'username' => [
                    'required'   => 'Vui lòng nhập tên tài khoản',
                    'min_length' => 'Tên tài khoản phải có ít nhất 3 ký tự',
                    'regex_match' => 'Tên tài khoản chỉ được chứa chữ cái, số và dấu gạch dưới',
                ],
            ]);
            if (! $validation->run(['username' => $username])) {
                throw new \RuntimeException(implode(', ', $validation->getErrors()));
            }

            $duplicate = db_connect()->table('users')
                ->where('username', $username)
                ->where('id !=', $userId)
                ->countAllResults() > 0;
            if ($duplicate) {
                throw new \RuntimeException('Tên tài khoản này đã được sử dụng');
            }

            $user = $this->userProvider->findById($userId);
            if ($user === null) {
                throw new \RuntimeException('Không tìm thấy người dùng');
            }
            $user->username = $username;
            $this->userProvider->save($user);
        }

        foreach (['display_name', 'avatar', 'phone', 'bio'] as $field) {
            if (isset($data[$field])) {
                $profileData[$field] = $data[$field];
            }
        }

        $existing = $profileModel->find($userId);
        $db = \Config\Database::connect();
        $db->transBegin();
        try {
            $saved = $existing === null
                ? (bool) $profileModel->insert($profileData)
                : (bool) $profileModel->update($userId, $profileData);
            if (! $saved) {
                throw new \RuntimeException('Không thể cập nhật hồ sơ');
            }

            if (isset($data['display_name'])) {
                $nameUpdated = $db->table('users')->where('id', $userId)->update([
                    'name' => trim((string) $data['display_name']),
                ]);
                if (! $nameUpdated) {
                    throw new \RuntimeException('Không thể đồng bộ tên tài khoản');
                }
            }

            $db->transCommit();
            return true;
        } catch (\Throwable $e) {
            $db->transRollback();
            throw $e;
        }
    }
}
