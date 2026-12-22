-- Xóa / ẩn dữ liệu cá nhân. CHỈ chạy trên database tạm ở máy bạn, KHÔNG chạy trên server.
-- Mật khẩu demo của mọi tài khoản email: Demo@123456
SET NAMES utf8mb4;
SET @hash = '$2y$12$m49aFtsygzHQ.XGDz4rsuO1MKm1FuBzmsU/Q4Dy5rFMHeLAoYJK1C';

START TRANSACTION;

-- 1. Đăng nhập, OTP, token
DELETE FROM auth_logins;
DELETE FROM auth_token_logins;
DELETE FROM auth_remember_tokens;
DELETE FROM email_otps;
DELETE FROM verification_codes;
DELETE FROM auth_identities WHERE type <> 'email_password';

-- Hai bước để không đụng ràng buộc UNIQUE
UPDATE auth_identities SET secret = CONCAT('tmp-', id);
UPDATE auth_identities
SET secret = CONCAT('user', user_id, '@example.com'),
    secret2 = @hash, name = NULL, extra = NULL, last_used_at = NULL;

-- 2. Tài khoản và hồ sơ
UPDATE users SET username = NULL, email = NULL;
UPDATE users
SET username = CONCAT('user', id),
    email = CONCAT('user', id, '@example.com'),
    name = CONCAT('Người dùng ', id),
    password_hash = @hash,
    avatar_url = NULL, status_message = NULL, last_active = NULL;
UPDATE user_profiles
SET display_name = CONCAT('Người dùng ', user_id),
    avatar = NULL, phone = NULL, bio = NULL;

-- 3. Thông báo, AI, tin nhắn, nhật ký
DELETE FROM notifications;
DELETE FROM ai_proposals;
DELETE FROM ai_drafts;
DELETE FROM ai_messages;
DELETE FROM ai_conversations;
DELETE FROM credit_order_messages;
DELETE FROM credit_payment_logs;
DELETE FROM admin_audit_events;

-- 4. Thanh toán
UPDATE credit_orders
SET transaction_ref = CONCAT('DEMO-', id), gateway_payload = NULL, admin_note = NULL;
UPDATE subscriptions SET transaction_ref = CONCAT('DEMO-SUB-', id);

-- 5. Mã mời, mã chứng nhận (mã thật vẫn dùng được trên web)
UPDATE plans
SET invite_code = UPPER(SUBSTR(SHA2(UUID(), 256), 1, 8)), create_idempotency_key = NULL;
UPDATE newbie_mission_accounts SET certificate_code = CONCAT('DEMO-', user_id);

-- 6. Nội dung người dùng tự nhập
UPDATE plan_comments SET content = 'Bình luận mẫu';
UPDATE minigame_post_comments SET content = 'Bình luận mẫu';
UPDATE location_reviews SET comment = 'Đánh giá mẫu' WHERE comment IS NOT NULL;
UPDATE location_reviews SET rejection_reason = NULL;
UPDATE location_submissions SET rejection_reason = NULL;
UPDATE reports SET description = NULL, resolution_note = NULL;
UPDATE minigame_post_reports SET reason = 'Báo cáo mẫu';
UPDATE location_items SET note = NULL;
UPDATE itinerary_activities SET notes = NULL, instructions = NULL;
UPDATE expenses SET note = NULL;
UPDATE achievement_events SET metadata = NULL;

COMMIT;

-- Danh sách tài khoản admin để đăng nhập thử
SELECT u.id, u.email, u.role, g.`group`
FROM users u LEFT JOIN auth_groups_users g ON g.user_id = u.id
WHERE u.role = 'admin' OR g.`group` IN ('admin', 'superadmin');

-- Bảng settings: tự kiểm tra xem có key/mật khẩu nào không
SELECT `class`, `key`, `value` FROM settings;
