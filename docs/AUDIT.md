# AUDIT – Đối chiếu schema hiện tại với `docs/SPEC.md`

- **Ngày audit:** 30/11/2026
- **Phạm vi:** chỉ đọc (read-only). Không sửa migration, model, code, DB hay file nào khác.
- **Nguồn sự thật:** `docs/SPEC.md` (277 dòng, cập nhật 28/11/2026).
- **Trạng thái DB live:** **chưa truy vấn được** (Docker Desktop daemon không chạy; service `MySQL80` trên máy đang stop). Vì vậy inventory bên dưới được dựng từ **migration files + Shield vendor migration + `database/init.sql`**, không phải từ `SHOW TABLES` / `SHOW CREATE TABLE`.
- **Bảo mật:** mọi mật khẩu/secret trong `.env` đã được che; báo cáo này không chứa credential.
- **Cập nhật vận hành 14/12/2026:** DB local `travel_planner_db` đã được truy vấn; các migration tới `2026-12-13-110000` đã có trong lịch sử trước lượt này. Hai migration `2026-12-14-100000` và `2026-12-14-101000` sau đó đã chạy thành công; `check:schema` đạt 13/13. Phần audit bên dưới là ảnh chụp lịch sử ngày 30/11/2026, không phải inventory hiện tại.
- **Cập nhật source 21/12/2026:** đã thêm migration `2026-12-21-160000_AddMultiplePlanDestinations` và `2026-12-21-170000_CreateNewbieMissions`; chưa xác nhận chạy trên bất kỳ DB nào. Trước khi triển khai phải snapshot/đối chiếu bảng `migrations`; sau migration địa lý cần chạy lại `Cities5000Seeder` để backfill thành phố/vùng và thành phố gần địa điểm.

---

## 0. Kết luận nhanh (P0)

1. **Migration đang fail lặp lại:** `2026-11-05-000003_CreateAuthIdentitiesAndSubscriptions` cố tạo bảng `auth_identities`, nhưng Shield đã tạo bảng này trước đó. Log `2026-11-05`, `2026-11-07`, `2026-11-27` đều ghi `Table 'auth_identities' already exists`. Hệ quả: `subscriptions` và **toàn bộ migration `000004`–`000009`** (plan social, locations, routes, expense_shares, mini games, affiliate, reports, notifications) nhiều khả năng **chưa được áp dụng** vào DB local.
2. **Không có bảng nào khớp 100% SPEC** vì toàn bộ ID đang là `INT UNSIGNED`, trong khi SPEC yêu cầu `BIGINT UNSIGNED`.
3. **`users` đang mang hình dạng Shield**, không phải hình dạng SPEC: thiếu `email`, `password_hash`, `name`, `avatar_url`, `premium_credits`, `role`. Email/password nằm trong `auth_identities`; tên/avatar nằm trong `user_profiles`; role nằm trong `auth_groups_users`.
4. **9 bảng SPEC chưa hề có:** `verification_codes`, `credit_orders`, `credit_ledger`, `ai_conversations`, `ai_messages`, `ai_proposals`, `ai_drafts`, `ai_usage_daily`, `ai_budget_daily`.
5. **`expense_shares` lệch nặng:** thiếu `plan_id`; sai tên `status`; sai enum (`partial|pays_for_all|free` thay vì `short|covers_other|waived`); `amount_owed` không cho NULL; quan hệ "Bao/Được bao" trỏ sai sang `plan_members` thay vì `expense_shares`.
6. **Không được chạy `php spark migrate` mù** trên DB hiện tại: migration `2026-11-02-143000` còn chứa CHECK mà MySQL đã từ chối (log `2026-11-02`), nên trạng thái `migrations` có thể đã bị sửa tay. Cần snapshot và đối chiếu trước.

---

## 1. Phương pháp & môi trường

### 1.1. Đã đọc

- `docs/SPEC.md` (toàn bộ)
- `README.md`, `compose.yaml`, `.env`, `backend/.env`, `backend/.env.example`, `frontend/.env`
- `backend/composer.json`, `backend/composer.lock`
- `backend/README.md`, `docs/development/team-workflow.md`, `.specify/specs/001-travel-planner-product/quickstart.md`
- `database/init.sql`, `database/create-test-db.sql`
- `docker/php/Dockerfile`, `docker/php/entrypoint.sh`
- Toàn bộ 16 migration trong `backend/app/Database/Migrations/` (15 migration schema + `SeedDefaultAdmin`)
- `backend/app/Database/Seeds/AdminSeeder.php`
- Shield migration `2020-12-28-223112_create_auth_tables.php`
- Các service/model liên quan auth: `AuthService.php`, `OAuthService.php`, `OtpService.php`, `UserProfileModel.php`, `Config/Auth.php`, `Config/AuthGroups.php`
- `Routes.php`, `package.json`, danh sách source frontend
- Log backend: `log-2026-11-02.log`, `log-2026-11-05.log`, `log-2026-11-07.log`, `log-2026-11-27.log`

### 1.2. Phiên bản

| Thành phần | Phiên bản / ghi chú |
|---|---|
| CodeIgniter 4 | `4.7.6` (composer.lock) |
| CodeIgniter Shield | `1.4.1` |
| PHP – Docker | `8.4` (`docker/php/Dockerfile`) |
| PHP – host | `8.5.12` |
| Yêu cầu PHP backend | `^8.2` (`composer.json`) |
| MySQL – Docker | `mysql:8.4` (`compose.yaml`) |
| MySQL – local | `8.0.46` (binary; service đang stop) |
| React / Vite | React 19 / Vite 8 |
| Yêu cầu MySQL của SPEC | `>= 8.0.16` |

**Kết luận version:** cả MySQL 8.4 (Docker) và 8.0.46 (local) đều **đạt yêu cầu >= 8.0.16**, nên CHECK constraint có hiệu lực. Tuy nhiên, MySQL 8.0.16+ có giới hạn: không cho CHECK trên cột đang tham gia FK (xem §6.4), nên một số CHECK trong SPEC cần workaround.

### 1.3. Cách chạy

- `docker compose up --build -d`
- API: `http://localhost:8001`
- MySQL host: `localhost:3308` (container `3306`)
- phpMyAdmin: `http://localhost:8082`
- Mailpit: `http://localhost:8025` (SMTP `1025`)
- Frontend: `cd frontend && npm run dev` → `http://localhost:5173`
- Backend test: `cd backend && composer test`
- Frontend check: `npm run lint`, `npm run build`

**Cấu hình DB (đã che secret):** `backend/.env` trỏ host `db`, database `travel_planner_db`, user `travel_user`, password `***`; `database/init.sql` chỉ tạo bảng `test_connection`. Không dùng `docker compose down -v` vì sẽ xóa volume dữ liệu.

### 1.4. Cơ chế migration hiện tại

- `docker/php/entrypoint.sh` tự chạy `php spark migrate` mỗi lần container PHP khởi động (trừ khi `AUTO_MIGRATE=false`).
- Script retry **15 lần**, mỗi lần cách 3 giây; sau 15 lần vẫn lỗi thì **vẫn khởi động Apache** và bỏ qua migration.
- `README.md` hướng dẫn chạy tay:
  ```powershell
  docker compose exec -T php php spark migrate -n "CodeIgniter\Shield"
  docker compose exec -T php php spark migrate -n App
  ```
- CI4 sắp migration theo timestamp. Shield có migration `2020-12-28-223112`; App có `2026-11-02...` và `2026-11-05...`. Vì vậy **Shield luôn chạy trước App** trên DB mới, kể cả khi chạy `spark migrate` không lọc namespace.

---

## 2. Kiến trúc hiện tại

### 2.1. Backend

- `backend/app/Controllers/Api/`: controller API (hiện có auth, health).
- `backend/app/Services/`: `AuthService`, `OAuthService`, `OtpService`.
- `backend/app/Models/`: model (gồm `UserProfileModel`).
- `backend/app/Filters/`: `TokenAuthFilter` (Bearer token + cookie `access_token`).
- `backend/app/Database/Migrations/`: 16 migration App (15 schema + seed admin).
- `backend/app/Database/Seeds/`: `AdminSeeder`.
- `backend/app/Config/`: `Auth.php`, `AuthGroups.php`, `AuthToken.php`, `Filters.php`, `Migrations.php`, `Session.php`.
- Session driver: file (`FileHandler`), không phải DB.
- API prefix thực tế: `/api` (README), trong khi SPEC §11 ghi `/api/v1/...`. Đây là lệch hợp đồng API, ngoài phạm vi schema nhưng cần ghi nhận.

### 2.2. Frontend

- React 19 + Vite 8, JavaScript.
- Hiện chỉ có màn hình auth/health; chưa có màn hình nghiệp vụ plan/expense/AI.
- Chưa thấy file `src/constants/enums.js` như SPEC §11 yêu cầu.

### 2.3. Database

- MySQL 8.4, InnoDB, utf8mb4.
- `database/init.sql` tạo `test_connection` – bảng kiểm tra kết nối, **không có trong SPEC**.
- Không có file SQL schema đầy đủ; schema nghiệp vụ đến từ migration.

---

## 3. Inventory bảng (dựng từ migration, chưa phải `SHOW TABLES`)

### 3.1. Bảng theo nguồn

| # | Bảng | Nguồn | Có trong SPEC? | Ghi chú |
|---:|---|---|---|---|
| 1 | `users` | Shield `2020-12-28-223112` | Có | Hình dạng Shield, lệch SPEC |
| 2 | `auth_identities` | Shield + App `2026-11-05-000003` | Có | **Xung đột tên** |
| 3 | `auth_logins` | Shield | Không | Giữ |
| 4 | `auth_token_logins` | Shield | Không | Giữ |
| 5 | `auth_remember_tokens` | Shield | Không | Giữ |
| 6 | `auth_groups_users` | Shield | Không | Chứa role admin |
| 7 | `auth_permissions_users` | Shield | Không | Giữ |
| 8 | `plans` | App `2026-11-02-142500` + `000001` + `143000` | Có | Lệch nặng |
| 9 | `plan_members` | App `2026-11-02-142500` + `000002` | Có | Lệch |
| 10 | `plan_locations` | App `2026-11-02-142500` | Không | Legacy, giữ |
| 11 | `itinerary_activities` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 12 | `expenses` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 13 | `expense_allocations` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 14 | `minigame_genres` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 15 | `minigame_posts` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 16 | `minigame_post_genres` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 17 | `minigame_post_tags` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 18 | `minigame_post_likes` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 19 | `minigame_post_favorites` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 20 | `minigame_post_comments` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 21 | `minigame_post_reports` | App `2026-11-02-143000` | Không | Legacy, giữ |
| 22 | `admin_audit_events` | App `2026-11-02-145000` | Không | Giữ |
| 23 | `user_profiles` | App `2026-11-02-150000` | Không | Chứa name/avatar |
| 24 | `email_otps` | App `2026-11-02-151000` | Không | Thay thế `verification_codes` |
| 25 | `subscriptions` | App `2026-11-05-000003` | Không | Mô hình gói tài khoản, khác SPEC |
| 26 | `plan_likes` | App `2026-11-05-000004` | Có | Lệch nhẹ |
| 27 | `plan_saves` | App `2026-11-05-000004` | Có | Lệch nhẹ |
| 28 | `plan_comments` | App `2026-11-05-000004` | Có | Lệch nhẹ |
| 29 | `plan_shares` | App `2026-11-05-000004` | Có | Lệch nhẹ |
| 30 | `locations` | App `2026-11-05-000005` | Có | Lệch |
| 31 | `location_reviews` | App `2026-11-05-000005` | Có | Lệch nhẹ |
| 32 | `routes` | App `2026-11-05-000006` | Có | Thiếu `anchor_item_id` |
| 33 | `location_items` | App `2026-11-05-000006` | Có | Sai tên cột khoảng cách |
| 34 | `expense_shares` | App `2026-11-05-000006` | Có | Lệch nặng |
| 35 | `mini_games` | App `2026-11-05-000007` | Có | Thiếu `rules` |
| 36 | `mini_game_tags` | App `2026-11-05-000007` | Có | Thiếu `created_at` |
| 37 | `mini_game_rule_steps` | App `2026-11-05-000007` | Không | Thay `rules`, giữ |
| 38 | `affiliate_links` | App `2026-11-05-000008` | Có | Thiếu CHECK |
| 39 | `reports` | App `2026-11-05-000009` | Có | Thiếu CHECK, unique sai |
| 40 | `notifications` | App `2026-11-05-000009` | Có | Thiếu 4 enum, thừa 1 |
| 41 | `test_connection` | `database/init.sql` | Không | Giữ |
| — | `migrations` | CI4 MigrationRunner | Không | Bảng bookkeeping của framework |

**Tổng:** 41 bảng nghiệp vụ/hạ tầng + `migrations`. Trong đó **18 bảng có tên trong SPEC** và **23 bảng không có trong SPEC**.

### 3.2. Bảng SPEC chưa có (9)

`verification_codes`, `credit_orders`, `credit_ledger`, `ai_conversations`, `ai_messages`, `ai_proposals`, `ai_drafts`, `ai_usage_daily`, `ai_budget_daily`.

### 3.3. Cảnh báo: schema trong repo ≠ schema đang chạy

Đây là điểm quan trọng nhất của audit:

- Log `2026-11-05 06:38:15`, `2026-11-07 10:21:16`, `2026-11-27 06:31:46` đều có:
  `ERROR --> Table 'auth_identities' already exists`
  stack trỏ tới `2026-11-05-000003_CreateAuthIdentitiesAndSubscriptions.php(31)`.
- Migration `000003` tạo `auth_identities` **trước**, rồi mới tạo `subscriptions`. Vì `createTable('auth_identities')` ném lỗi, `subscriptions` **không được tạo**, và migration không được ghi nhận là đã chạy.
- CI4 dừng chuỗi migration tại lỗi. Do đó các migration `000004`–`000009` **không chạy**.
- `entrypoint.sh` retry 15 lần rồi vẫn khởi động Apache, nên API có thể "sống" với schema thiếu.
- Log `2026-11-02` còn cho thấy migration `2026-11-02-143000` từng fail ở CHECK `chk_minigame_post_reports_review_state` (xem §6.4). Nếu migration này chưa được ghi nhận, việc chạy lại sẽ fail sớm hơn cả `000003`.
- Vì vậy **không thể kết luận bảng nào đang thực sự tồn tại** nếu không có `SHOW TABLES` + `SELECT * FROM migrations`. Bảng inventory §3.1 là "schema theo code", không phải "schema live".

**Việc cần làm ngay khi có DB:** chạy các lệnh ở §9.1 và đối chiếu cột "Live" trước khi lập kế hoạch migration cuối cùng.

---

## 4. Đối chiếu từng bảng SPEC §4

> **Quy ước trạng thái:**
> - **Chưa có:** không có bảng/cột trong migration.
> - **Đã có nhưng lệch:** có bảng, nhưng thiếu/thừa/sai tên/sai kiểu/sai enum/FK/index.
> - **Đã có và khớp:** khớp hoàn toàn. Trong audit này **không có bảng nào đạt mức này**, vì toàn bộ ID là `INT UNSIGNED` thay vì `BIGINT UNSIGNED`.
>
> Các bảng từ `000004` trở đi có thể **chưa tồn tại live** (xem §3.3), dù migration file đã định nghĩa.

### 4.1. Tài khoản & thanh toán

#### `users` – **đã có nhưng lệch (nặng)**

**Thực tế (Shield):**

| Cột | Kiểu | Ghi chú |
|---|---|---|
| `id` | `INT UNSIGNED AI` | Sai SPEC (`BIGINT`) |
| `username` | `VARCHAR(30) NULL`, UNIQUE | SPEC: username UK; thực tế cho NULL |
| `status` | `VARCHAR(255) NULL` | Thừa |
| `status_message` | `VARCHAR(255) NULL` | Thừa |
| `active` | `TINYINT(1) NOT NULL DEFAULT 0` | Thừa |
| `last_active` | `DATETIME NULL` | Thừa |
| `created_at`, `updated_at` | `DATETIME NULL` | Có |
| `deleted_at` | `DATETIME NULL` | Thừa (soft delete Shield) |

**Thiếu so với SPEC:** `email` (UK), `password_hash` (NULL), `name`, `avatar_url` (NULL), `premium_credits` (`INT UNSIGNED NOT NULL DEFAULT 0`, CHECK ≥ 0), `role` (`ENUM NOT NULL DEFAULT 'user'`).

**Thực tế đang chia dữ liệu như sau:**

- Email + password: `auth_identities` với `type='email_password'`, `secret=email`, `secret2=password_hash` (xác nhận trong `AuthService.php` dòng 126–128, 187–191, 399–413).
- Tên/avatar: `user_profiles.display_name`, `user_profiles.avatar` (và `phone`, `bio`, `password_set`).
- Role: `auth_groups_users.group` (`admin`), kiểm tra bằng `$user->inGroup('admin')` trong `AdminSeeder.php`.
- `users` không có `email`; đăng nhập email dùng identity, không dùng cột `users.email`.

**Hệ quả:** mọi query/API viết theo SPEC (`SELECT email, role, premium_credits FROM users`) sẽ **fail**. Đây là lệch hợp đồng schema, không chỉ là lệch kiểu.

**Ghi chú:** `username` UNIQUE nhưng nullable; SPEC không nói rõ NOT NULL, nhưng nếu coi username là định danh bắt buộc thì cần siết. SPEC ghi `email UK` nhưng không ghi NULL; nếu bắt buộc NOT NULL, cần xử lý user OAuth không có email. `deleted_at` của Shield dùng soft delete; FK từ các bảng khác đang `RESTRICT`/`CASCADE` tùy bảng, nên xóa cứng user có thể bị chặn hoặc cascade mất dữ liệu.

---

#### `auth_identities` – **đã có nhưng lệch + xung đột tên (P0)**

Có **hai định nghĩa** cho cùng một tên bảng:

**(A) Shield `2020-12-28-223112` – bảng đang được code dùng:**

| Cột | Kiểu |
|---|---|
| `id` | `INT UNSIGNED AI` |
| `user_id` | `INT UNSIGNED`, FK `users.id`, ON DELETE CASCADE |
| `type` | `VARCHAR(255)` |
| `name` | `VARCHAR(255) NULL` |
| `secret` | `VARCHAR(255)` |
| `secret2` | `VARCHAR(255) NULL` |
| `expires` | `DATETIME NULL` |
| `extra` | `TEXT NULL` |
| `force_reset` | `TINYINT(1) DEFAULT 0` |
| `last_used_at` | `DATETIME NULL` |
| `created_at`, `updated_at` | `DATETIME NULL` |

UNIQUE(`type`, `secret`).

**(B) App `2026-11-05-000003` – migration cố tạo bảng mới:**

`id`, `user_id`, `provider VARCHAR(16)`, `provider_user_id VARCHAR(191)`, `created_at`; UNIQUE(`provider`, `provider_user_id`), UNIQUE(`user_id`, `provider`), CHECK `provider IN ('google','facebook')`.

**Xung đột:** cả hai cùng tên `auth_identities`. Vì Shield chạy trước, migration (B) fail `Table 'auth_identities' already exists` (log 11-05, 11-07, 11-27). Nếu đảo thứ tự để (B) chạy trước, migration Shield sẽ fail thay vào đó. **Không có thứ tự nào chạy sạch nếu cả hai cùng tồn tại.**

**SPEC yêu cầu:** `id`, `user_id`, `provider`, `provider_user_id`, `created_at`; UNIQUE(`provider`, `provider_user_id`). Thực tế (A) **không có** `provider`/`provider_user_id`; provider được mã hóa trong `type`:

- `type='oauth_google'`, `secret=provider_user_id` (Google `sub`).
- `type='oauth_facebook'`, `secret=provider_user_id` (Facebook `id`).
- `type='email_password'`, `secret=email`, `secret2=password_hash`.
- `type='access_token'`, `secret=sha256(token)`.

**Kết luận:** SPEC §3 enum `auth_identities.provider = google|facebook` **chưa được implement**; giá trị thực là tiền tố `oauth_` trong `type`. Cần lớp tương thích (cột thật hoặc generated column) hoặc sửa SPEC/code, không được đổi bảng Shield một cách mù quáng.

---

#### `verification_codes` – **chưa có**

Không có bảng này trong migration. Bảng thay thế hiện tại là `email_otps`:

| Cột `email_otps` | Kiểu | So với SPEC |
|---|---|---|
| `id` | `INT UNSIGNED AI` | Sai kiểu |
| `email` | `VARCHAR(254)` | SPEC có `email` |
| `purpose` | `VARCHAR(16)` – `register`/`reset` | SPEC: `reset_password`/`verify_email`; **sai enum** |
| `code_hash` | `VARCHAR(255)` | Có |
| `payload` | `TEXT NULL` – JSON chứa `username`, `password_hash` | SPEC không có; **chứa password_hash** |
| `attempts` | `TINYINT(3) UNSIGNED DEFAULT 0` | Có |
| `expires_at` | `DATETIME` | Có |
| `last_sent_at` | `DATETIME` | SPEC không có; dùng rate limit |
| `created_at` | `DATETIME NULL` | Có |

**Thiếu so với SPEC:** `user_id` (nullable khi đăng ký), `used_at` (one-time), enum purpose đúng, FK `user_id`.
**Khác biệt nghiệp vụ:** UNIQUE(`email`, `purpose`) chỉ cho **một** mã active/email/purpose; SPEC không cấm nhiều mã cũ nhưng yêu cầu mã reset dùng 1 lần. `payload` đang lưu cả `password_hash` của tài khoản chưa tạo — rủi ro bảo mật nếu log/backup bị lộ.

---

#### `credit_orders` – **chưa có**

Không có bảng. Bảng gần nhất là `subscriptions` (từ migration `000003`, nhưng migration này fail nên có thể chưa tồn tại):

| Cột `subscriptions` | Kiểu | Ghi chú |
|---|---|---|
| `id` | `INT UNSIGNED AI` | |
| `user_id` | `INT UNSIGNED` FK users | |
| `plan_type` | `VARCHAR(16)` – `monthly|yearly|lifetime` | **Không phải** `package` credits_1/10/20 |
| `amount_paid` | `BIGINT UNSIGNED` | |
| `payment_method` | `VARCHAR(16)` – `momo|bank|zalopay` | Khớp một phần |
| `transaction_ref` | `VARCHAR(100)` UK | Khớp |
| `status` | `VARCHAR(16)` – `pending|success|failed|refunded` | Khớp |
| `started_at`, `expires_at` | `DATETIME NULL` | `expires_at` khác nghĩa |
| `created_at`, `updated_at` | `DATETIME NULL` | |

**Kết luận:** `subscriptions` là mô hình **gói Premium theo tài khoản/tháng/năm/trọn đời**, **trái với quyết định §2.1 SPEC**: Premium gắn với **plan**, không gắn tài khoản. Nó **không thay thế** `credit_orders`.
**Thiếu so với SPEC:** `package` (`credits_1|credits_10|credits_20`), `credits INT`, `paid_at`, `gateway_payload JSON NULL`, `expires_at` đúng nghĩa đơn hàng. `amount_paid` có, `transaction_ref` có, `status` có.

---

#### `credit_ledger` – **chưa có**

Không có bảng. SPEC yêu cầu:

- `id`, `user_id` FK, `order_id` FK NULL, `plan_id` FK NULL, `type` (`purchase|consume_create|consume_upgrade|refund|adjust`), `delta INT`, `balance_after INT`, `created_at`.
- Cột sinh `refund_plan_key BIGINT UNSIGNED GENERATED ALWAYS AS (IF(type='refund', plan_id, NULL)) STORED` + UNIQUE, để mỗi plan tối đa 1 refund.

**Hệ quả:** chưa có nguồn sự thật cho số dư credit; `users.premium_credits` cũng chưa có. Toàn bộ §7 SPEC (CreditService, transaction, idempotency) chưa thể implement đúng.

---

#### `reports` – **đã có nhưng lệch**

**Thực tế (migration `000009`, có thể chưa áp dụng live):**

`id INT`, `reporter_id INT`, `reported_plan_id INT NULL`, `reported_comment_id INT NULL`, `reported_review_id INT NULL`, `reason VARCHAR(24)`, `description TEXT NULL`, `status VARCHAR(16) DEFAULT 'pending'`, `handled_by INT NULL`, `resolution_note TEXT NULL`, `handled_at DATETIME NULL`, `created_at`, `updated_at`.

**Khớp:** tên cột, `reason` enum (`spam|offensive|inappropriate_photo|other`), `status` enum (`pending|resolved|dismissed`), CHECK trạng thái xử lý (pending ↔ handled_by/handled_at NULL; resolved/dismissed ↔ NOT NULL).

**Lệch:**

1. **Thiếu CHECK "đúng một trong ba `reported_*` khác NULL"**. Hiện chỉ kiểm soát ở service (comment trong migration nói vậy). Có thể tạo report 0 đối tượng hoặc 2 đối tượng.
2. **Unique sai nghiệp vụ:** `UNIQUE(reporter_id, reported_plan_id)`, `UNIQUE(reporter_id, reported_comment_id)`, `UNIQUE(reporter_id, reported_review_id)` chặn **mọi** lần báo cáo lại, kể cả sau khi report cũ đã `resolved`/`dismissed`. SPEC chỉ cấm trùng khi bản cũ **còn pending**.
3. `id` `INT` thay vì `BIGINT`.
4. `created_at`/`updated_at` nullable.
5. `reported_*` FK đều `ON DELETE CASCADE`; nếu xóa plan/comment/review thì report biến mất — có thể mất lịch sử kiểm duyệt. SPEC không quy định hành vi xóa; cần chốt.
6. Index `idx_reports_queue(status, created_at)` có, khớp gợi ý §4.5.

**Ghi chú MySQL:** không thể đặt CHECK trực tiếp lên cột đang có FK (bằng chứng log `2026-11-02`: `Column 'reviewed_by_user_id' cannot be used in a check constraint ... needed in a foreign key constraint ... referential action`). Vì vậy CHECK "đúng một đối tượng" cần **generated column + CHECK/UNIQUE** hoặc trigger, không đặt trực tiếp lên 3 cột FK.

### 4.2. Plan & cộng đồng

#### `plans` – **đã có nhưng lệch (nặng)**

**Thực tế (sau `2026-11-02-142500`, `000001`, `2026-11-02-143000`):**

`id INT`, `owner_user_id INT`, `title VARCHAR(255)`, `description TEXT NULL`, `start_date DATE NULL`, `end_date DATE NULL`, `destination_source_kind VARCHAR(16)`, `destination_source_key VARCHAR(100) NULL`, `destination_source_reference VARCHAR(255) NULL`, `destination_name VARCHAR(255)`, `destination_address VARCHAR(500) NULL`, `destination_latitude DECIMAL(10,7) NULL`, `destination_longitude DECIMAL(10,7) NULL`, `created_at`, `updated_at`, `itinerary_sort_mode VARCHAR(16) DEFAULT 'chronological'`, `invite_code VARCHAR(16) NOT NULL UK`, `type VARCHAR(24) DEFAULT 'resort'`, `plan_photo_url VARCHAR(500) NULL`, `status VARCHAR(16) DEFAULT 'active'`, `visibility VARCHAR(16) DEFAULT 'private'`, `duration_days SMALLINT UNSIGNED NULL`, `estimated_total_cost BIGINT UNSIGNED NULL`, `actual_total_cost BIGINT UNSIGNED NULL`, `est_cost_per_person_day BIGINT UNSIGNED NULL`, `copied_from_plan_id INT NULL`, `like_count`, `comment_count`, `share_count`, `save_count` (`INT UNSIGNED DEFAULT 0`).

**Thiếu so với SPEC:**

| Cột SPEC | Ghi chú |
|---|---|
| `owner_id` | Thực tế tên `owner_user_id` |
| `destination` | Thực tế tách thành `destination_name` + address/lat/lng/source |
| `plan_tier` | **Chưa có**; SPEC default `standard`, enum `standard|premium` |
| `upgraded_at` | **Chưa có** |
| `credit_refunded_at` | **Chưa có** |
| `ai_messages_used` | **Chưa có** (mặc định 0) |
| `is_official` | **Chưa có** (TINYINT(1) default 0) |

**Thừa so với SPEC:** `destination_source_kind`, `destination_source_key`, `destination_source_reference`, `destination_address`, `destination_latitude`, `destination_longitude`, `itinerary_sort_mode`, `duration_days`, `est_cost_per_person_day`, `like_count`, `comment_count`, `share_count`, `save_count`.

**Sai kiểu / sai nghĩa:**

- `id`, `owner_user_id`, `copied_from_plan_id`: `INT` thay vì `BIGINT`.
- `estimated_total_cost`: `BIGINT UNSIGNED NULL` (default NULL); SPEC là `BIGINT DEFAULT 0` **theo đầu người**. Comment migration ghi "cả nhóm" — **ngược nghĩa SPEC**. Đây là lỗi nghiệp vụ, không chỉ lỗi kiểu/default.
- `actual_total_cost`: `BIGINT UNSIGNED NULL`; SPEC `BIGINT NULL` (chỉ thành viên, chỉ Premium). Kiểu unsigned chấp nhận được nếu không âm, nhưng lệch hợp đồng.
- `start_date`/`end_date`: đang NULLable; SPEC không nói rõ, nhưng UI ghi "Tùy chọn" (comment migration), cần chốt.

**Sai enum:**

- `status`: CHECK chỉ `active|hidden_by_admin`; **thiếu `deleted`** (xóa mềm theo SPEC §6).
- `type`: CHECK 8 giá trị `resort|eco|adventure|entertainment|food_shopping|mice|culture|sport`; SPEC yêu cầu 5 giá trị `nghi_duong|sinh_thai|kham_pha|mao_hiem|giai_tri`. **Không có ánh xạ 1-1** cho `mice`, `food_shopping`, `sport`, `culture`.
- `visibility`: khớp `private|public`.
- `plan_tier`: chưa có nên không có CHECK.

**Index/FK:** `invite_code` UNIQUE đúng; index `(visibility,status,created_at)` gần gợi ý §4.5 nhưng SPEC gợi ý `(visibility,status,destination)`; index `owner_user_id` có; `copied_from_plan_id` self-FK `ON DELETE SET NULL`. `owner_user_id` FK `ON UPDATE RESTRICT, ON DELETE RESTRICT` (migration `2026-11-02-144000` đổi từ CASCADE) — không xóa cứng được user khi còn plan; cần cân nhắc policy soft delete của Shield.

---

#### `plan_members` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `plan_id INT`, `user_id INT`, `added_by_user_id INT`, `joined_at DATETIME NULL`, `role VARCHAR(16) DEFAULT 'thanh_vien'`, `status VARCHAR(16) DEFAULT 'active'`, `requested_at DATETIME NULL`, `left_at DATETIME NULL`.

**Thiếu:** `created_at` (SPEC §4: tất cả bảng có `created_at`). Không có `updated_at` (bảng sửa được, có thể cần).

**Thừa:** `added_by_user_id`, `requested_at`.

**Sai enum `status`:** thực tế `active|inactive|pending`; SPEC `pending|active|left|removed|rejected|cancelled`. **Thiếu** `left`, `removed`, `rejected`, `cancelled`; **thừa** `inactive`.

**CHECK `chk_plan_members_joined`:** `(status='pending' AND joined_at IS NULL) OR (status<>'pending' AND joined_at IS NOT NULL)`. Vì `rejected`/`cancelled` là trạng thái **chưa từng join**, chúng bắt buộc `joined_at NULL`, nhưng CHECK lại bắt `joined_at NOT NULL` cho mọi status khác `pending`. **Không thể lưu rejected/cancelled đúng nghĩa** nếu không gán `joined_at` giả.

**Default `status='active'`:** SPEC §6.2 quy định yêu cầu tham gia bắt đầu ở `pending` rồi TN duyệt mới `active`. Default `active` có thể khiến member được duyệt ngay nếu service quên set status; nên chốt default `pending` (hoặc bắt buộc service luôn set tường minh).

**Khớp:** `role` enum `truong_nhom|thanh_vien`; UNIQUE(`plan_id`,`user_id`) tương đương UNIQUE(`user_id`,`plan_id`); `left_at` có; FK plan `ON UPDATE CASCADE, ON DELETE CASCADE`; user/added_by `ON UPDATE RESTRICT, ON DELETE RESTRICT`.

---

#### `plan_likes`, `plan_saves` – **đã có nhưng lệch nhẹ**

Cả hai: `id INT`, `user_id INT`, `plan_id INT`, `created_at DATETIME NULL`; UNIQUE(`user_id`,`plan_id`); FK user RESTRICT, plan CASCADE; index `(plan_id, created_at)`.

**Khớp:** cấu trúc cột, unique, FK.
**Lệch:** `id` `INT` thay vì `BIGINT`; `created_at` nullable (SPEC chỉ nói "có", không nói NOT NULL).

---

#### `plan_comments` – **đã có nhưng lệch nhẹ**

**Thực tế:** `id INT`, `plan_id INT`, `user_id INT`, `parent_comment_id INT NULL`, `content TEXT`, `status VARCHAR(16) DEFAULT 'visible'`, `created_at`, `updated_at`.

**Khớp:** đủ cột SPEC; `status` enum `visible|hidden|deleted` đúng; FK plan `ON DELETE CASCADE`, user `ON DELETE RESTRICT`; parent FK ghép `(parent_comment_id, plan_id)` → `(id, plan_id)` CASCADE, đảm bảo reply cùng plan.

**Thừa:** UNIQUE(`id`,`plan_id`) — phục vụ FK ghép, không sai; index `(plan_id,parent_comment_id,created_at)`.
**Lệch:** `id` `INT`; timestamp nullable.

---

#### `plan_shares` – **đã có nhưng lệch nhẹ**

**Thực tế:** `id INT`, `plan_id INT`, `user_id INT NULL` (khách), `channel VARCHAR(16)`, `created_at DATETIME NULL`.

**Khớp:** đủ cột SPEC; `channel` enum `copy_link|facebook|zalo|other` đúng; `user_id` NULL cho khách đúng; FK plan `ON DELETE CASCADE`, user `ON DELETE RESTRICT`; index `(plan_id, created_at)`.

**Lệch:** `id` `INT`; `created_at` nullable.

#### `routes` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `plan_id INT`, `name VARCHAR(255)`, `day_number TINYINT UNSIGNED NULL`, `order_index INT UNSIGNED`, `total_distance DECIMAL(8,2) UNSIGNED DEFAULT 0` (km), `total_duration_minutes INT UNSIGNED DEFAULT 0`, `created_at`, `updated_at`.

**Thiếu:** `anchor_item_id BIGINT UNSIGNED NULL` FK → `location_items.id`, `ON DELETE SET NULL` (SPEC thêm sau khi có bảng `location_items`). Hiện tại điểm mốc được lưu bằng `location_items.is_anchor` thay vì FK trên route.

**Lệch khác:**

- `id`/`plan_id` `INT` thay vì `BIGINT`.
- `day_number` cho phép NULL; SPEC ghi `TINYINT` (không nói NULL) và quy ước "1 route = 1 ngày". Nên có `UNIQUE(plan_id, day_number)` hoặc CHECK `day_number BETWEEN 1 AND plans.duration_days` (không thể CHECK xuyên bảng; cần service/trigger).
- `total_distance` là km `DECIMAL(8,2)`; SPEC không chốt kiểu, nhưng cần thống nhất đơn vị với `location_items.distance_from_anchor_m` (mét).
- Index `(plan_id, order_index)` có; không có index `(plan_id, day_number)`.

---

#### `location_items` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `route_id INT`, `location_id INT`, `category VARCHAR(16)`, `order_index INT UNSIGNED`, `is_anchor TINYINT(1) DEFAULT 0`, `estimated_cost BIGINT UNSIGNED DEFAULT 0`, `actual_cost BIGINT UNSIGNED NULL`, `scheduled_time DATETIME NULL`, `note TEXT NULL`, `travel_mode VARCHAR(16) DEFAULT 'motorbike'`, `distance_from_anchor DECIMAL(8,2) UNSIGNED NULL` (km), `duration_from_anchor_minutes INT UNSIGNED NULL`, `created_at`, `updated_at`.

**Thiếu / sai tên so với SPEC:**

| SPEC | Thực tế | Vấn đề |
|---|---|---|
| `distance_from_anchor_m INT NULL` | `distance_from_anchor DECIMAL(8,2) NULL` | **Sai tên + sai đơn vị** (km vs mét) |
| `duration_from_anchor_min INT NULL` | `duration_from_anchor_minutes INT NULL` | Sai tên |
| — | `is_anchor TINYINT(1)` | Thừa; SPEC dùng `routes.anchor_item_id` |

**Khớp:** `category` enum 6 giá trị đúng; `travel_mode` enum `motorbike|car|walking` đúng; `estimated_cost`/`actual_cost` kiểu BIGINT; `scheduled_time`, `note` có; FK route `ON DELETE CASCADE`; location `ON UPDATE CASCADE, ON DELETE RESTRICT`; index `(route_id, order_index)`.

**Cần chốt:** `scheduled_time` nên là `TIME` hay `DATETIME`? SPEC chỉ ghi tên, không ghi kiểu. Hiện tại `DATETIME`.

---

#### `locations` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `provider VARCHAR(16) NOT NULL`, `provider_place_id VARCHAR(191)`, `name VARCHAR(255)`, `address VARCHAR(500) NULL`, `description TEXT NULL`, `lat DECIMAL(10,7) NULL`, `lng DECIMAL(10,7) NULL`, `coords_cached_at DATETIME NULL`, `rating_avg DECIMAL(3,2) UNSIGNED DEFAULT 0`, `rating_count INT UNSIGNED DEFAULT 0`, `created_at`, `updated_at`.

**Thiếu:** `DEFAULT 'google'` cho `provider`; CHECK `provider IN ('google','goong')`. Hiện tại không có default và không có CHECK, nên có thể lưu provider tùy ý.

**Thừa:** `rating_avg`, `rating_count` (SPEC không có; có thể giữ làm cache, nhưng phải ghi rõ ngoài SPEC).

**Khớp:** UNIQUE(`provider`,`provider_place_id`); lat/lng CHECK; index `name`; `coords_cached_at` có.

**Lệch:** `id INT`; `provider_place_id` 191 ký tự (đủ cho Google place_id hiện tại); `provider` NOT NULL (SPEC default google, có thể NULL? không rõ).

---

#### `location_reviews` – **đã có nhưng lệch nhẹ**

**Thực tế:** `id INT`, `user_id INT`, `location_id INT`, `rating TINYINT(3) UNSIGNED`, `comment TEXT NULL`, `photo_url VARCHAR(500) NULL`, `status VARCHAR(16) DEFAULT 'visible'`, `created_at`, `updated_at`.

**Khớp:** đủ cột SPEC; `rating` CHECK 1..5; UNIQUE(`user_id`,`location_id`); `photo_url` 1 ảnh; FK user RESTRICT, location CASCADE.

**Thừa:** `status` (`visible|hidden|deleted`) — SPEC không có cột này. Có thể giữ để kiểm duyệt, nhưng phải ghi nhận ngoài SPEC.
**Lệch:** `id INT`; timestamp nullable. Giới hạn 10 ảnh/địa điểm là business rule, chưa có DB constraint (đúng như SPEC yêu cầu transaction + khóa).

---

#### `affiliate_links` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `location_id INT NULL`, `mini_game_id INT NULL`, `provider VARCHAR(50)`, `link_type VARCHAR(16)`, `title VARCHAR(255)`, `image_url VARCHAR(500) NULL`, `price BIGINT UNSIGNED NULL`, `url VARCHAR(1000)`, `active TINYINT(1) DEFAULT 1`, `created_at`, `updated_at`.

**Thiếu:** CHECK "đúng một trong `location_id` / `mini_game_id` khác NULL". Migration comment nói MySQL không cho CHECK trên cột FK CASCADE; log `2026-11-02` xác nhận MySQL từ chối CHECK trên cột FK (xem §6.4). Cần generated column + CHECK/UNIQUE hoặc trigger.

**Khớp:** `link_type` enum `hotel|ticket|transport|product`; `active` có; FK location/mini_game CASCADE; index `(location_id, active)`, `(mini_game_id, active)`.

**Lệch:** `id`/FK `INT`; `updated_at` thừa (chấp nhận được); không có CHECK `active IN (0,1)`.

---

#### `mini_games` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `name VARCHAR(255)`, `description TEXT NULL`, `min_players INT UNSIGNED`, `max_players INT UNSIGNED`, `min_minutes INT UNSIGNED`, `max_minutes INT UNSIGNED`, `cover_url VARCHAR(500) NULL`, `tips JSON NULL`, `role_suggestions JSON NULL`, `is_published TINYINT(1) DEFAULT 1`, `created_at`, `updated_at`.

**Thiếu:** `rules` (SPEC yêu cầu cột text). Luật chơi hiện được chuẩn hóa vào bảng **`mini_game_rule_steps`** (`id`, `mini_game_id`, `order_index`, `title`, `content`) — bảng này **không có trong SPEC**.

**Thừa:** `tips`, `role_suggestions`, `is_published`, `updated_at` (đều phục vụ UI, ngoài SPEC).

**Khớp:** `name`, `description`, `min_players`, `max_players`, `min_minutes`, `max_minutes`, `cover_url`; CHECK players/minutes hợp lệ; index filter.

**Lệch:** `id INT`; `rules` thiếu.

---

#### `mini_game_tags` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `mini_game_id INT`, `tag_type VARCHAR(16)`, `value VARCHAR(16)`. **Không có `created_at`**.

**Thiếu:** `created_at` (SPEC §4: tất cả bảng có).
**Enum:** không có CHECK riêng trên `tag_type`, nhưng CHECK tổng hợp `(tag_type='equipment' AND value IN (...)) OR (tag_type='setting' AND value IN (...))` giới hạn đúng `equipment|setting`. Về hiệu lực là đúng, nhưng khó đọc.
**Thừa:** UNIQUE(`mini_game_id`,`tag_type`,`value`) — hợp lý; index filter.
**Lệch:** `id`/FK `INT`.

---

#### `notifications` – **đã có nhưng lệch**

**Thực tế:** `id INT`, `recipient_id INT`, `actor_id INT NULL`, `type VARCHAR(32)`, `plan_id INT NULL`, `comment_id INT NULL`, `data JSON NULL`, `group_key VARCHAR(100) NULL`, `count INT UNSIGNED DEFAULT 1`, `is_read TINYINT(1) DEFAULT 0`, `created_at`, `updated_at`.

**Sai enum `type`:**

- **Thiếu:** `plan_upgraded`, `plan_deleted`, `credit_refunded`, `plan_updated`.
- **Thừa:** `premium_expiring` (không có trong SPEC §3).

**Khớp:** các cột còn lại; CHECK `count >= 1`; FK recipient RESTRICT, actor RESTRICT, plan CASCADE/SET NULL, comment CASCADE/SET NULL; index inbox `(recipient_id,is_read,created_at)` và group `(recipient_id,group_key)` đúng gợi ý §4.5.
**Lệch:** `id`/FK `INT`; `updated_at` thừa; chưa có job xóa sau 90 ngày (SPEC yêu cầu CLI/cron, không phải DB).

### 4.3. Chi phí

#### `expense_shares` – **đã có nhưng lệch (nặng)**

**Thực tế:** `id INT`, `location_item_id INT`, `plan_member_id INT`, `amount_owed BIGINT UNSIGNED NOT NULL DEFAULT 0`, `amount_paid BIGINT UNSIGNED NOT NULL DEFAULT 0`, `is_paid TINYINT(1) DEFAULT 0`, `payment_status VARCHAR(16) DEFAULT 'unpaid'`, `covered_by_plan_member_id INT NULL`, `paid_at DATETIME NULL`, `created_at`, `updated_at`.

**Thiếu so với SPEC:**

| Cột SPEC | Ghi chú |
|---|---|
| `plan_id` | **Không có**; không thể index/FK/validate trực tiếp theo plan |
| `status` | Thực tế tên `payment_status` |
| `covered_by_share_id` | Thực tế dùng `covered_by_plan_member_id` (trỏ member, không trỏ share) |
| `amount_owed NULL` | Thực tế `NOT NULL DEFAULT 0`; không phân biệt "0 đồng" và "chưa nhập" |

**Thừa:** `is_paid` (trùng nghĩa một phần với `payment_status`), `covered_by_plan_member_id`, `updated_at`.

**Sai enum `payment_status`:**

- Thực tế: `unpaid|paid|partial|pays_for_all|advanced|covered|free`.
- SPEC: `unpaid|paid|covers_other|covered|advanced|short|waived`.
- **Thiếu:** `short`, `waived`, `covers_other`.
- **Thừa:** `partial`, `pays_for_all`, `free`.
- Ánh xạ có thể đoán: `partial → short`, `pays_for_all → covers_other`, `free → waived`. **Không được tự áp dụng khi chưa xác nhận dữ liệu**, vì có thể có row `partial` với amount_paid = 0 hoặc `free` với amount_owed > 0.

**Sai quan hệ "Bao/Được bao":**

- SPEC: `covered_by_share_id` là **self-FK** tới `expense_shares.id`, dùng cho ô `covered` trỏ tới ô `covers_other` **cùng `location_item_id`**.
- Thực tế: `covered_by_plan_member_id` chỉ trỏ tới **thành viên**, nên không biết thành viên đó "bao" ô nào nếu họ có nhiều ô trong cùng địa điểm; cũng không đảm bảo cùng `location_item_id`.
- Đây là lệch **mô hình dữ liệu**, không thể chỉ rename cột.

**Khác:**

- UNIQUE(`location_item_id`,`plan_member_id`) tương đương UNIQUE(`plan_member_id`,`location_item_id`) của SPEC.
- FK `location_item_id` CASCADE, `plan_member_id` CASCADE, `covered_by_plan_member_id` SET NULL.
- Không có index `plan_id` (vì không có cột).
- Không có CHECK `amount_owed >= 0`, `amount_paid >= 0`, hay quan hệ `status` ↔ `amount_paid`.
- `paid_at` có.
- `id`/FK `INT`.

**Hệ quả:** `ExpenseCalculator` §8 không thể tính đúng "Bao/Được bao" nếu chỉ dùng schema hiện tại; `plan_id` thiếu làm query theo plan phải join 3 bảng (`expense_shares → location_items → routes`), dễ sai và chậm.

---

### 4.4. AI

Cả **6 bảng đều chưa có**:

| Bảng | Cột SPEC | Ghi chú |
|---|---|---|
| `ai_conversations` | `id`, `user_id` FK, `plan_id` FK NULL, `kind` (`draft_plan|plan_assistant`), `created_at` | Chưa có |
| `ai_messages` | `id`, `conversation_id` FK, `role` (`user|assistant|tool`), `content`, `model`, `input_tokens`, `output_tokens`, `status` (`ok|error|blocked`), `created_at` | Chưa có; **không** lưu bảng đóng tiền/thành viên |
| `ai_proposals` | `id`, `message_id` FK, `plan_id` FK, `payload JSON`, `status` (`pending|applied|dismissed`), `applied_at NULL` | Chưa có |
| `ai_drafts` | `id`, `user_id` FK, `conversation_id` FK, `payload JSON`, `status` (`draft|saved|discarded`), `saved_plan_id` FK NULL, `created_at` | Chưa có |
| `ai_usage_daily` | `id`, `user_id` FK, `plan_id` FK NULL, `usage_date DATE`, `kind` (`draft|assistant`), `count INT`; generated `plan_key = IFNULL(plan_id,0)` + UNIQUE(`user_id`,`plan_key`,`usage_date`,`kind`) | Chưa có |
| `ai_budget_daily` | `id`, `usage_date` UK, `total_tokens BIGINT`, `estimated_cost`, `disabled TINYINT(1) DEFAULT 0` | Chưa có |

**Hệ quả:** toàn bộ §10 SPEC (quota 3/ngày, 20/tháng, 5/40 tin/plan, 15/ngày, budget toàn hệ thống, proposal apply, draft → plan) chưa có nền tảng dữ liệu. Đây là khối lượng lớn nhất còn thiếu, nhưng **không có rủi ro mất dữ liệu** vì là bảng mới.

---

## 5. Bảng không có trong SPEC (giữ nguyên, không drop)

SPEC §4 và §14 cấm drop/ghi đè bảng đã có. Các bảng dưới đây **không được xóa**; chỉ được map/archive sau khi có quyết định của team.

### 5.1. Shield auth (5 bảng)

| Bảng | Mục đích | Khuyến nghị |
|---|---|---|
| `auth_logins` | Lịch sử đăng nhập (IP, user agent, thành công/thất bại) | Giữ; Shield ghi tự động. Không có FK user (chủ ý để audit). |
| `auth_token_logins` | Lịch sử đăng nhập bằng Bearer token | Giữ. |
| `auth_remember_tokens` | Remember-me token | Giữ. |
| `auth_groups_users` | Gán user vào group (`admin`, `user`...) | **Quan trọng**: đây là nguồn role thực tế. Nếu thêm `users.role`, phải sync hoặc coi đây là source of truth. |
| `auth_permissions_users` | Permission trực tiếp cho user | Giữ; hiện chưa dùng nhiều. |

### 5.2. Legacy plan/expense (4 bảng)

| Bảng | Mục đích | Khuyến nghị |
|---|---|---|
| `plan_locations` | Địa điểm thuộc plan (bản cũ) | Có thể có dữ liệu; map sang `routes`/`location_items` sau khi xác nhận; **không drop**. |
| `itinerary_activities` | Hoạt động theo ngày (bản cũ) | Map sang `location_items`/`routes`; giữ làm archive. |
| `expenses` | Khoản chi thực tế (bản cũ) | Map sang `location_items.actual_cost`/`expense_shares`; giữ. |
| `expense_allocations` | Phân bổ khoản chi (bản cũ) | Map sang `expense_shares`; giữ. |

### 5.3. Legacy mini game (8 bảng)

`minigame_genres`, `minigame_posts`, `minigame_post_genres`, `minigame_post_tags`, `minigame_post_likes`, `minigame_post_favorites`, `minigame_post_comments`, `minigame_post_reports`.

Đây là hệ **bài đăng mini game do người dùng gửi**, khác với **catalog mini game do admin quản lý** (`mini_games`). SPEC chỉ có catalog + affiliate. Có thể có dữ liệu người dùng; **giữ nguyên**, không drop, không đổi tên. Nếu muốn giảm phạm vi, archive sau khi team xác nhận không dùng.

### 5.4. Bảng phụ trợ (3 bảng)

| Bảng | Mục đích | Khuyến nghị |
|---|---|---|
| `admin_audit_events` | Audit thao tác admin trên plan, user, địa điểm, báo cáo, mini game, affiliate và đơn credit; dùng `occurred_at` | Giữ; không có `created_at`. Migration `2026-12-16-120000_ExpandAdminAuditEvents` mở rộng action/target và target id lên BIGINT, giữ dữ liệu cũ. |
| `user_profiles` | `display_name`, `avatar`, `phone`, `bio`, `password_set` | Giữ; là nguồn `name`/`avatar_url` tạm thời. Map sang `users` nếu thêm cột. |
| `email_otps` | OTP đăng ký/reset, rate limit | Giữ; là nguồn `verification_codes` tạm thời. **Không log `payload`** vì chứa `password_hash`. |

### 5.5. Bảng thay thế / mở rộng (3 bảng)

| Bảng | Mục đích | Khuyến nghị |
|---|---|---|
| `subscriptions` | Gói Premium theo tài khoản (`monthly|yearly|lifetime`) | **Không thay thế** `credit_orders`. Giữ read-only; nếu có giao dịch thật, cần map sang credit/refund trước khi archive. |
| `mini_game_rule_steps` | Luật chơi theo bước (thay `mini_games.rules`) | Giữ; quyết định giữ normalized hay thêm cột `rules` compatibility. |
| `test_connection` | Kiểm tra kết nối MySQL từ `init.sql` | Giữ; vô hại. Có thể bỏ khỏi DB production sau này, nhưng không cần. |

### 5.6. Bảng framework

`migrations` – CI4 dùng để ghi migration đã chạy. **Không sửa tay** trừ khi có script review và backup; mọi sửa tay phải ghi log.

---

## 6. Xung đột tên, xung đột ngữ nghĩa & rủi ro mất dữ liệu

### 6.1. Bảng xung đột tên / ngữ nghĩa

| # | Hiện tại | SPEC | Mức độ | Ghi chú |
|---:|---|---|---|---|
| 1 | `auth_identities(type, secret, secret2)` | `auth_identities(provider, provider_user_id)` | **P0** | Hai migration cùng tên; code đang dùng Shield; migration App fail. |
| 2 | `users` (Shield) | `users(email, password_hash, name, avatar_url, role, premium_credits)` | **P0** | Dữ liệu bị chia sang `auth_identities`, `user_profiles`, `auth_groups_users`. |
| 3 | `plans.owner_user_id` | `plans.owner_id` | P1 | Sai tên; code/API đang dùng tên cũ. |
| 4 | `plans.destination_name` (+ address/lat/lng/source) | `plans.destination` | P1 | SPEC chỉ có 1 cột; thực tế tách nhiều cột. |
| 5 | `plans.estimated_total_cost` = "cả nhóm" (comment migration) | "theo đầu người" | **P1** | Sai nghĩa dữ liệu, ảnh hưởng tính chi phí. |
| 6 | `plan_members.status` có `inactive` | `left|removed|rejected|cancelled` | **P1** | Không phân biệt rời/bị xóa/từ chối/hủy; CHECK `joined_at` chặn rejected/cancelled. |
| 7 | `expense_shares.payment_status` | `expense_shares.status` | P1 | Sai tên + sai enum. |
| 8 | `expense_shares.covered_by_plan_member_id` | `covered_by_share_id` | **P1** | Trỏ member thay vì share; không đảm bảo cùng location_item. |
| 9 | `location_items.distance_from_anchor` (km, DECIMAL) | `distance_from_anchor_m` (m, INT) | **P1** | Sai tên + sai đơn vị. |
| 10 | `location_items.duration_from_anchor_minutes` | `duration_from_anchor_min` | P2 | Sai tên. |
| 11 | `routes` không có `anchor_item_id`; dùng `location_items.is_anchor` | `routes.anchor_item_id` FK | P1 | Không đảm bảo mỗi route tối đa 1 mốc ở DB. |
| 12 | `mini_games` không có `rules`; dùng `mini_game_rule_steps` | `mini_games.rules` | P1 | Khác mô hình; cần chốt normalized hay cột. |
| 13 | `subscriptions.plan_type` (`monthly|yearly|lifetime`) | `credit_orders.package` (`credits_1|10|20`) | **P1** | Mô hình tài khoản vs mô hình credit theo plan; không thay thế nhau. |
| 14 | `email_otps.purpose` (`register|reset`) | `verification_codes.purpose` (`reset_password|verify_email`) | P1 | Sai enum + thiếu `user_id`, `used_at`. |
| 15 | `notifications.type` thiếu 4, thừa `premium_expiring` | 14 giá trị SPEC | P1 | CHECK sẽ chặn thông báo hợp lệ. |
| 16 | `reports` unique theo reporter+target | Chỉ cấm trùng khi pending | P1 | Không thể báo cáo lại sau resolved/dismissed. |
| 17 | API prefix `/api` | `/api/v1` | P2 | Ngoài schema nhưng lệch hợp đồng §11. |

### 6.2. Rủi ro mất dữ liệu / mất chức năng

| # | Thao tác nếu làm sai | Rủi ro | Mức độ | Cách giảm thiểu |
|---:|---|---|---|---|
| 1 | Drop/recreate `auth_identities` theo SPEC | Mất toàn bộ identity `email_password`, `access_token`, `oauth_*`; **không đăng nhập được** | **P0** | Không drop. Thêm cột compatibility hoặc view; backup + test login trước/sau. |
| 2 | Đổi `users.id` `INT → BIGINT` khi còn FK | ALTER fail hoặc phải drop FK; nếu làm ẩu có thể mất/không nhất quán dữ liệu con | **P0** | Làm cuối cùng, trên clone, drop/re-add FK theo thứ tự, downtime, backup. |
| 3 | Đổi `auth_identities` shape | Shield ORM (`UserIdentityModel`) và `AuthService`/`OAuthService` gãy | **P0** | Giữ cột Shield; chỉ thêm cột mới; dual-write/trigger; regression test auth. |
| 4 | Rename `payment_status` → `status` + map enum | Row `partial/pays_for_all/free` bị mất nghĩa; báo cáo tiền sai | P1 | Thêm cột mới, backfill có log, kiểm tra tổng tiền trước/sau, chỉ drop cột cũ sau. |
| 5 | Đổi `amount_owed` `0 → NULL` | Không phân biệt "0 đồng" và "chưa nhập"; có thể đổi dữ liệu tài chính | **P1** | Chỉ chuyển khi team xác nhận; giữ cột tạm/audit; không tự đoán. |
| 6 | Map `covered_by_plan_member_id` → `covered_by_share_id` | Một member có nhiều share cùng địa điểm → không biết chọn share nào | **P1** | Query theo `(location_item_id, plan_member_id)`; log các case mơ hồ; cần rule từ team. |
| 7 | Thêm `plan_id` vào `expense_shares` | Backfill sai nếu `location_item`/`route`/`plan` không nhất quán; orphan | P1 | Backfill bằng join, kiểm tra `COUNT(*)` và `COUNT(plan_id)`, thêm FK sau khi sạch. |
| 8 | Đổi unique `reports` | Mất khả năng lưu nhiều report lịch sử; hoặc chặn re-report | P1 | Tạo generated `pending_key` + unique; giữ unique cũ trong giai đoạn chuyển; test. |
| 9 | Map `plans.type` 8 → 5 | Không có ánh xạ 1-1 cho `mice`, `food_shopping`, `sport`, `culture` | **P1** | Team chốt bảng map; lưu giá trị cũ vào cột audit trước khi đổi. |
| 10 | Map `plan_members.inactive` | Không biết là `left`, `removed`, hay `cancelled` | P1 | Đối chiếu `left_at`, audit log, dữ liệu UI; không tự gán. |
| 11 | Xóa `subscriptions` sau khi chuyển credit | Mất lịch sử giao dịch/hoàn tiền | **P1** | Giữ read-only; chỉ archive sau khi đối soát tài chính. |
| 12 | Chạy `down()` trên DB có dữ liệu | `AlignPlansWithDesign::down()` drop nhiều cột; `AlignPlanMembersWithDesign::down()` **xóa member pending**; `CreateRemainingBusinessTables::down()` drop 11 bảng | **P0** | Không chạy `down()` trên production; chỉ dùng trên DB test. |
| 13 | Chạy `spark migrate` khi `AUTO_MIGRATE=true` | Migration mới tự chạy khi container restart, có thể fail giữa chừng | P1 | Đặt `AUTO_MIGRATE=false` trong lúc rollout; chạy migration có kiểm soát. |
| 14 | Drop legacy tables | Mất dữ liệu plan/expense/minigame cũ | **P0** | Giữ nguyên; chỉ archive sau khi team xác nhận và có backup. |
| 15 | Log `email_otps.payload` | Lộ `password_hash` | P1 | Không log payload; mã hóa/che khi debug; xem xét bỏ payload sau khi tạo user. |

### 6.3. Rủi ro trạng thái migration

1. **`000003` fail lặp lại** → `subscriptions` + `000004`–`000009` chưa chạy. Không được coi các bảng đó là "đã có".
2. **`2026-11-02-143000` từng fail** ở CHECK `chk_minigame_post_reports_review_state` (log 11-02). File hiện vẫn giữ CHECK này. Trên MySQL 8.4, khả năng cao **fresh migrate vẫn fail** tại đây. Cần test trên DB trống trước khi triển khai.
3. **Migration không idempotent:** `addColumn('plans', ...)`, `createTable(...)` không có `ifNotExists`. Nếu migration fail sau khi tạo một phần bảng, chạy lại sẽ lỗi "duplicate column/table". Không được rerun mù.
4. **`migrations` table có thể đã bị sửa tay** để bỏ qua lỗi. Phải đọc `SELECT * FROM migrations ORDER BY id` và đối chiếu file trước khi làm bất cứ gì.
5. **`entrypoint.sh` retry 15 lần rồi tiếp tục**, nên lỗi migration bị che; API vẫn lên với schema thiếu. Đây là lý do nhiều màn hình có thể đã lỗi mà không rõ nguyên nhân.
6. **README hướng dẫn Shield trước App**, nhưng điều này **không tránh được xung đột**; nó đảm bảo Shield tạo bảng trước, khiến App `000003` fail. Nếu đảo lại, Shield sẽ fail. Cần sửa migration, không chỉ đổi thứ tự chạy.

### 6.4. Giới hạn CHECK trên cột FK (MySQL 8.0.16+)

Bằng chứng từ `backend/writable/logs/log-2026-11-02.log`:

```text
Column 'reviewed_by_user_id' cannot be used in a check constraint
'chk_minigame_post_reports_review_state':
needed in a foreign key constraint 'fk_minigame_post_reports_reviewer' referential action.
```

Hệ quả:

- Không thể đặt CHECK trực tiếp lên `reported_plan_id` / `reported_comment_id` / `reported_review_id` (đều là FK) để ép "đúng một đối tượng".
- Không thể đặt CHECK trực tiếp lên `location_id` / `mini_game_id` của `affiliate_links`.
- Có thể đặt CHECK trên **cột sinh** (generated column) không tham gia FK, ví dụ:
  ```sql
  reported_target_count TINYINT
    GENERATED ALWAYS AS (
      (reported_plan_id IS NOT NULL) +
      (reported_comment_id IS NOT NULL) +
      (reported_review_id IS NOT NULL)
    ) STORED,
  CHECK (reported_target_count = 1)
  ```
  Cần test trên MySQL 8.4 trước khi đưa vào migration.
- Hoặc dùng trigger `BEFORE INSERT/UPDATE`; hoặc service + unique index trên generated key. SPEC yêu cầu CHECK, nên ưu tiên generated column + CHECK nếu MySQL chấp nhận.
- `expense_shares.covered_by_share_id` là self-FK; nếu cần CHECK quan hệ status/covered_by, cũng phải dùng generated column/trigger.

### 6.5. Rủi ro logic khác

- **`plan_id` thiếu trong `expense_shares`**: service phải join 3 bảng mới biết plan; dễ tạo ô chi phí chéo plan nếu không validate.
- **`routes.anchor_item_id` thiếu**: `location_items.is_anchor` có thể có 2 mốc/route nếu service lỗi; không có FK bảo vệ.
- **`plan_members` không có `created_at`**: không thể sort/audit theo thời gian tạo; chỉ có `joined_at`/`requested_at`.
- **`mini_game_tags` không có `created_at`**: vi phạm quy ước chung; khó audit.
- **`users.username` nullable + UNIQUE**: nhiều NULL được phép; nếu username là bắt buộc, cần NOT NULL.
- **`users.deleted_at` soft delete**: FK `plans.owner_user_id` là `ON UPDATE RESTRICT, ON DELETE RESTRICT`; Shield thường soft delete nên plan vẫn trỏ tới user đã "xóa mềm", còn xóa cứng user sẽ bị FK chặn. Cần policy.
- **`reports` FK CASCADE**: xóa plan/comment/review làm mất report; mất lịch sử kiểm duyệt.
- **`notifications` không có job 90 ngày**: dữ liệu tăng vô hạn; cần CLI command/cron.
- **`plans` counters** (`like_count`, `comment_count`, `share_count`, `save_count`): denormalized, dễ lệch nếu service không cập nhật transaction; SPEC không có các cột này.
- **`locations.rating_avg/rating_count`**: denormalized, dễ lệch; SPEC không có.
- **`subscriptions`** có thể chứa giao dịch thật; không được xóa/ignore khi chuyển sang credit.
- **`email_otps` UNIQUE(email,purpose)**: không cho nhiều mã cùng lúc; nếu user bấm gửi lại, phải update row cũ; cần đảm bảo `code_hash` cũ bị vô hiệu.
- **`auth_identities` UNIQUE(type,secret)**: với `email_password`, `secret` là email; email trùng case có thể bị coi là cùng (collation utf8mb4_general_ci). Cần test.

---

## 7. Kế hoạch migration đề xuất (theo thứ tự phụ thuộc FK)

> **Chưa thực hiện bước nào.** Đây là kế hoạch để team review, không phải migration đã viết.
> Nguyên tắc: **expand → migrate → contract**; không drop cột/bảng ngay; mỗi bước nhỏ, có backup, có kiểm tra row count/tổng tiền trước–sau; không chạy `down()` trên DB có dữ liệu.

### 7.1. Nguyên tắc chung

1. **Dừng auto-migrate** trong lúc rollout: đặt `AUTO_MIGRATE=false`; chỉ chạy migration có kiểm soát.
2. **Backup + snapshot** trước mọi bước: `mysqldump`, `SHOW CREATE TABLE` toàn bộ, `SELECT * FROM migrations`, row count từng bảng.
3. **Không sửa migration đã chạy**; chỉ thêm migration mới. Ngoại lệ: migration `000003` **chưa từng chạy thành công** — có thể sửa, nhưng phải xác nhận trên mọi môi trường.
4. **Không drop** bảng/cột Shield, legacy, `subscriptions`, `email_otps`, `user_profiles`, `mini_game_rule_steps` cho đến khi có quyết định và backup.
5. **Mỗi bước có tiêu chí pass/fail** và **điểm rollback** (restore backup hoặc forward-fix).
6. **Test trên clone** trước; đặc biệt các bước đổi ID, enum, tiền.

### 7.2. Thứ tự phụ thuộc FK (topological)

```text
users (Shield)
├── auth_identities (đã có, Shield)
├── auth_groups_users / auth_permissions_users (đã có)
├── user_profiles (đã có)
├── verification_codes (mới)
├── credit_orders (mới)
│   └── credit_ledger (mới; order_id)
├── plans (đã có)
│   ├── plan_members (đã có)
│   │   └── expense_shares (đã có; plan_member_id)
│   ├── plan_likes / plan_saves / plan_comments / plan_shares (đã có)
│   ├── routes (đã có)
│   │   └── location_items (đã có)
│   │       ├── routes.anchor_item_id (mới, FK vòng)
│   │       └── expense_shares (đã có; location_item_id)
│   ├── credit_ledger (mới; plan_id)
│   └── ai_conversations (mới)
│       └── ai_messages (mới)
│           └── ai_proposals (mới)
├── locations (đã có)
│   ├── location_items (đã có)
│   ├── location_reviews (đã có)
│   └── affiliate_links (đã có)
├── mini_games (đã có)
│   ├── mini_game_tags (đã có)
│   ├── mini_game_rule_steps (đã có)
│   └── affiliate_links (đã có)
├── plan_comments (đã có)
│   ├── reports.reported_comment_id (đã có)
│   └── notifications.comment_id (đã có)
├── location_reviews (đã có)
│   └── reports.reported_review_id (đã có)
├── reports (đã có; sau plans/comments/reviews)
├── notifications (đã có; sau plans/comments)
├── ai_usage_daily (mới; users/plans)
└── ai_budget_daily (mới; độc lập)
```

**Quy tắc:** bảng cha trước, bảng con sau; FK self (`expense_shares.covered_by_share_id`) thêm sau khi bảng đã có dữ liệu và cột đã backfill; FK vòng `routes.anchor_item_id ↔ location_items` thêm sau khi cả hai bảng tồn tại.

### 7.3. Phase 0 – Chặn rủi ro & đối chiếu live

**Bước 0.1 – Freeze**
- Đặt `AUTO_MIGRATE=false` trong `.env`/compose environment.
- Thông báo team không chạy `spark migrate`/`docker compose restart` trong lúc audit migration.

**Bước 0.2 – Backup & snapshot**
```powershell
docker compose exec -T db mysqldump -uroot -p"***" --single-transaction --routines --triggers travel_planner_db > backup_before_audit.sql
docker compose exec -T db mysql -uroot -p"***" -e "SHOW TABLES; SELECT * FROM migrations ORDER BY id;"
```
- Lưu `SHOW CREATE TABLE` từng bảng (xem §9.1).
- Đếm row từng bảng; lưu CSV.

**Bước 0.3 – Reconcile migration state**
- Đối chiếu `migrations` với file.
- Xác định chính xác:
  - `000003` có trong `migrations` không? (dự kiến: không)
  - `000004`–`000009` có bảng nào đã tồn tại dù chưa ghi nhận? (có thể do tạo tay)
  - `2026-11-02-143000` có được ghi nhận không? Nếu có, DB có thể đã được sửa tay để bỏ qua CHECK.
- **Không** xóa row `migrations`/không đánh dấu "đã chạy" khi chưa hiểu vì sao.

**Tiêu chí pass:** có backup, có inventory live, có danh sách migration đã/chưa chạy, không còn nghi ngờ "bảng nào đang tồn tại".

### 7.4. Phase 1 – Sửa xung đột `auth_identities` (P0)

**Bước 1.1 – Sửa migration `000003` (chỉ nếu chưa từng chạy thành công)**
- Bỏ phần `createTable('auth_identities')` khỏi `2026-11-05-000003`.
- Giữ phần tạo `subscriptions`.
- Nếu không muốn sửa file cũ: tạo migration mới thay thế, nhưng phải xử lý thứ tự (không thể chèn trước `000003`). Cách sạch nhất là sửa `000003` vì nó chưa được ghi nhận.

**Bước 1.2 – Thêm lớp tương thích cho `auth_identities`**
- Giữ nguyên cột Shield: `type`, `secret`, `secret2`, ...
- Thêm **generated columns** (khuyến nghị) để có `provider`/`provider_user_id` mà không phá Shield:
  ```sql
  ALTER TABLE auth_identities
    ADD COLUMN provider VARCHAR(16)
      GENERATED ALWAYS AS (
        CASE WHEN type LIKE 'oauth_%' THEN SUBSTRING(type, 7) ELSE NULL END
      ) STORED,
    ADD COLUMN provider_user_id VARCHAR(191)
      GENERATED ALWAYS AS (
        CASE WHEN type LIKE 'oauth_%' THEN secret ELSE NULL END
      ) STORED;
  ```
- Thêm UNIQUE(`provider`,`provider_user_id`) và CHECK `provider IS NULL OR provider IN ('google','facebook')`.
- **Kiểm tra:** generated column + unique + check có được MySQL 8.4 chấp nhận trên bảng có FK hay không; nếu không, dùng cột thật + trigger/dual-write.
- Không drop `type`/`secret`; `AuthService`/`OAuthService` tiếp tục chạy.

**Bước 1.3 – Regression auth**
- Test đăng ký email, đăng nhập email/password, OAuth Google/Facebook (mock), token Bearer, logout.
- Kiểm tra `auth_identities` vẫn có identity cũ; `provider`/`provider_user_id` đúng cho OAuth.
- **Rollback:** drop generated columns/unique/check; Shield không bị ảnh hưởng.

**Tiêu chí pass:** `php spark migrate` không còn lỗi `auth_identities already exists`; `subscriptions` được tạo; auth flows pass.

### 7.5. Phase 2 – Tài khoản & credit

**Bước 2.1 – Thêm cột tương thích vào `users`**
- `email VARCHAR(254) NULL`, UNIQUE; backfill từ `auth_identities` (`type='email_password'`, `secret`).
- `password_hash VARCHAR(255) NULL`; backfill từ `secret2` cùng identity. **Cảnh báo:** duplicate nguồn; phải dual-write hoặc coi `auth_identities` là source.
- `name VARCHAR(255) NULL`; backfill `COALESCE(user_profiles.display_name, users.username)`.
- `avatar_url VARCHAR(500) NULL`; backfill `user_profiles.avatar`.
- `premium_credits INT UNSIGNED NOT NULL DEFAULT 0`; CHECK ≥ 0; **không** backfill từ `subscriptions` nếu chưa đối soát.
- `role ENUM('user','admin') NOT NULL DEFAULT 'user'`; backfill từ `auth_groups_users.group='admin'`; thêm index.
- Giữ nguyên cột Shield; không drop `status`, `active`, `deleted_at`.
- **Kiểm tra:** email unique không bị trùng; user không có email (OAuth-only) được phép NULL; role admin đúng.
- **Rollback:** drop các cột mới (chỉ sau khi code không dùng); backup trước.

**Bước 2.2 – Tạo `verification_codes`**
- Tạo bảng theo SPEC: `id BIGINT`, `user_id BIGINT NULL` FK users, `email`, `purpose` (`reset_password|verify_email`), `code_hash`, `expires_at`, `attempts TINYINT DEFAULT 0`, `used_at NULL`, `created_at`.
- Index `(email, purpose, created_at)`, `(expires_at)`, `(user_id)`.
- **Quyết định cần chốt:** nơi lưu `payload` đăng ký (username/password_hash) — `verification_codes` SPEC không có cột này. Có thể:
  - giữ `email_otps.payload` cho luồng đăng ký; hoặc
  - thêm cột `payload JSON NULL` (ngoài SPEC) và ghi rõ; hoặc
  - đổi luồng đăng ký để lưu tạm trong session/cache.
- Migrate dữ liệu `email_otps` (nếu có) sau khi chốt; map `register→verify_email`, `reset→reset_password`; `used_at` NULL.
- Giữ `email_otps` đến khi cutover xong.

**Bước 2.3 – Tạo `credit_orders`**
- Tạo sau `users`; cột theo SPEC; `package` CHECK; `payment_method` CHECK; `status` CHECK; `credits > 0`; `amount_paid >= 0`; `transaction_ref` UNIQUE; index `(user_id,status,created_at)`.
- `gateway_payload JSON NULL`, `expires_at DATETIME NULL`, `paid_at NULL`.
- **Không** map tự động từ `subscriptions`; nếu có giao dịch thật, lập bảng đối soát riêng.

**Bước 2.4 – Tạo `credit_ledger`**
- Tạo sau `credit_orders` + `plans`; `order_id` FK NULL, `plan_id` FK NULL; `type` CHECK; `delta INT`; `balance_after INT`; generated `refund_plan_key` + UNIQUE.
- Index `(user_id, created_at)`, `(plan_id)`.
- **Opening balance:** nếu `premium_credits` > 0 do backfill, tạo ledger `adjust` tương ứng để `balance_after` khớp; nếu tất cả = 0, không cần.

**Tiêu chí pass:** user cũ đăng nhập được; email/role/credit đọc đúng; tạo đơn + webhook idempotent (test) ghi ledger đúng; không âm credit.

### 7.6. Phase 3 – `plans` & `plan_members`

**Bước 3.1 – Thêm cột `plans`**
- `plan_tier VARCHAR(16) NOT NULL DEFAULT 'standard'` + CHECK `standard|premium`.
- `upgraded_at DATETIME NULL`, `credit_refunded_at DATETIME NULL`.
- `ai_messages_used INT UNSIGNED NOT NULL DEFAULT 0`.
- `is_official TINYINT(1) NOT NULL DEFAULT 0`.
- Backfill: tất cả `standard`, `ai_messages_used=0`, `is_official=0`.
- **Không** tự đặt premium dựa trên `subscriptions` (sai mô hình).

**Bước 3.2 – Sửa `plans.status`**
- Drop CHECK cũ; thêm `deleted`; giữ `active|hidden_by_admin`.
- Kiểm tra code/report/notification đã hiểu `deleted` chưa; nếu chưa, thêm filter trước khi cho phép ghi.

**Bước 3.3 – `plans.type` 8 → 5**
- Tạo bảng mapping tạm (không nhất thiết là bảng DB; có thể file config) do team chốt.
- Thêm cột `type_legacy VARCHAR(24) NULL`; copy `type`.
- **Drop CHECK `chk_plans_type` cũ trước** khi update, nếu không giá trị mới sẽ vi phạm CHECK.
- Backfill `type` theo mapping; nếu giá trị không map được → **dừng**, log, không đoán.
- Thêm CHECK 5 giá trị; đổi default nếu cần (SPEC không chốt default; hiện tại default `resort` không còn hợp lệ).
- Giữ `type_legacy` ít nhất một sprint.
- **Rollback:** restore `type` từ `type_legacy`.

**Bước 3.4 – `plans.owner_id` / `destination` compatibility**
- **`destination`:** có thể dùng generated column `destination VARCHAR(255) GENERATED ALWAYS AS (destination_name) STORED` (read-only). Nếu code cần ghi `destination`, dùng cột thật + dual-write.
- **`owner_id`:** SPEC yêu cầu **FK**, nên generated column không phù hợp làm FK. Chọn một trong hai:
  - **(a) Rename** `owner_user_id` → `owner_id`, cập nhật code/FK (sạch nhất nhưng code-breaking).
  - **(b) Thêm cột thật** `owner_id BIGINT UNSIGNED NULL`, backfill từ `owner_user_id`, thêm FK `users.id`, dual-write; giữ `owner_user_id` đến khi code chuyển xong.
- Thêm index `(owner_id)` và `(visibility,status,destination)` (index trên generated column nếu dùng).
- Sau khi code chuyển hẳn, drop cột cũ; **không làm ngay**.

**Bước 3.5 – `plans.estimated_total_cost` semantics**
- Đây là **quyết định nghiệp vụ**, không phải migration kỹ thuật.
- Nếu giữ nghĩa "cả nhóm": đổi tên thành `estimated_total_cost_group` (ngoài SPEC) và thêm cột per-person; nếu theo SPEC: cần chuyển đổi dữ liệu cũ, nhưng không biết số thành viên lịch sử → **không tự chia**.
- Trước khi chốt, chỉ thêm cột mới `estimated_total_cost_per_person BIGINT NULL` (tạm) và để code mới dùng; không ghi đè dữ liệu cũ.

**Bước 3.6 – `plan_members`**
- Thêm `created_at DATETIME NULL`; backfill `COALESCE(joined_at, requested_at, plans.created_at, NOW())`; sau đó có thể NOT NULL default.
- Drop CHECK status cũ; map `inactive` → `left` hoặc `removed` (cần team chốt; dựa vào `left_at`/audit).
- Thêm `rejected`, `cancelled`; sửa CHECK `joined_at`:
  ```sql
  (status IN ('pending','rejected','cancelled') AND joined_at IS NULL)
  OR (status IN ('active','left','removed') AND joined_at IS NOT NULL)
  ```
- Giữ `added_by_user_id`, `requested_at`; thêm index `(plan_id,status)` đã có.
- **Kiểm tra:** owner luôn `truong_nhom`; không có 2 owner/plan; member active có `joined_at`.

**Tiêu chí pass:** tạo plan standard/premium; mời/duyệt/từ chối/hủy/rời/xóa member; status đúng; plan deleted ẩn khỏi explore nhưng member vẫn xem.

### 7.7. Phase 4 – Bảng social (an toàn, làm sau)

`plan_likes`, `plan_saves`, `plan_comments`, `plan_shares` đã gần khớp; **không cần đổi cấu trúc gấp**.

- Backfill `created_at` nếu NULL (lấy `NOW()` hoặc thời gian plan tạo), sau đó cân nhắc `NOT NULL DEFAULT CURRENT_TIMESTAMP`.
- Không đổi `plan_comments` composite unique/FK; nó đang bảo vệ reply cùng plan.
- Không thêm cột SPEC nào khác.
- Kiểm tra `plan_shares.user_id NULL` cho khách vẫn hoạt động.

### 7.8. Phase 5 – `locations`, `routes`, `location_items`

**Bước 5.1 – `locations.provider`**
- Kiểm tra giá trị hiện có:
  ```sql
  SELECT provider, COUNT(*) FROM locations GROUP BY provider;
  ```
- Nếu có giá trị ngoài `google|goong`: log, team quyết định map; **không tự sửa**.
- `ALTER TABLE locations MODIFY provider VARCHAR(16) NOT NULL DEFAULT 'google';`
- Thêm CHECK `provider IN ('google','goong')`.
- Giữ `rating_avg`, `rating_count` (ngoài SPEC).

**Bước 5.2 – `routes.anchor_item_id`**
- Thêm cột `anchor_item_id BIGINT UNSIGNED NULL` (sau khi `location_items` tồn tại).
- Backfill:
  ```sql
  -- Kiểm tra route có nhiều mốc
  SELECT route_id, COUNT(*) FROM location_items
  WHERE is_anchor = 1 GROUP BY route_id HAVING COUNT(*) > 1;

  UPDATE routes r
  JOIN (
    SELECT route_id, MIN(id) AS anchor_id
    FROM location_items
    WHERE is_anchor = 1
    GROUP BY route_id
  ) a ON a.route_id = r.id
  SET r.anchor_item_id = a.anchor_id
  WHERE r.anchor_item_id IS NULL;
  ```
- Với route có >1 mốc: chọn `MIN(id)` (hoặc `order_index` nhỏ nhất), **log danh sách** để team xử lý; không âm thầm bỏ.
- Thêm FK `anchor_item_id → location_items.id ON DELETE SET NULL`.
- Giữ `location_items.is_anchor` trong giai đoạn chuyển; sau khi code dùng `routes.anchor_item_id`, mới drop `is_anchor` (sau backup).
- Thêm CHECK/trigger đảm bảo mỗi route tối đa 1 mốc (nếu giữ `is_anchor`, dùng unique generated `(route_id, IF(is_anchor=1,1,NULL))`).

**Bước 5.3 – `location_items` khoảng cách/thời gian**
- Thêm cột mới:
  ```sql
  ALTER TABLE location_items
    ADD COLUMN distance_from_anchor_m INT UNSIGNED NULL,
    ADD COLUMN duration_from_anchor_min INT UNSIGNED NULL;
  ```
- Backfill:
  ```sql
  UPDATE location_items
  SET distance_from_anchor_m = ROUND(distance_from_anchor * 1000),
      duration_from_anchor_min = duration_from_anchor_minutes
  WHERE distance_from_anchor IS NOT NULL
     OR duration_from_anchor_minutes IS NOT NULL;
  ```
- Kiểm tra overflow/âm: `distance_from_anchor` là `DECIMAL(8,2)` km, tối đa 999,999.99 km → 999,999,990 m, vẫn nằm trong `INT UNSIGNED` (4,294,967,295). Tuy nhiên phải validate dữ liệu thực tế và clamp các giá trị bất thường; nếu muốn an toàn tuyệt đối, dùng `BIGINT`.
- Dual-write trong service; sau khi code chuyển, drop `distance_from_anchor`, `duration_from_anchor_minutes`.
- **Không** đổi `is_anchor`/`anchor_item_id` cùng lúc với bước này; tách để dễ rollback.

**Bước 5.4 – `scheduled_time`**
- Chốt kiểu `TIME` hay `DATETIME`; nếu đổi, thêm cột mới + backfill, không đổi trực tiếp nếu code đang dùng.

### 7.9. Phase 6 – Mini game, affiliate, reports, notifications

**Bước 6.1 – `mini_games.rules`**
- Thêm `rules TEXT NULL`.
- Backfill từ `mini_game_rule_steps` bằng script PHP (không dùng `GROUP_CONCAT` dài):
  ```text
  rules = title + "\n" + content, nối theo order_index
  ```
- Chốt nguồn sự thật: `rules` hay `mini_game_rule_steps`. Khuyến nghị giữ **normalized** làm nguồn, thêm `rules` chỉ để tương thích/read; nếu SPEC bắt buộc `rules`, service ghi cả hai.
- Không drop `mini_game_rule_steps`.

**Bước 6.2 – `mini_game_tags.created_at`**
- Thêm `created_at DATETIME NULL`; backfill `COALESCE(mini_games.created_at, NOW())`; sau đó default/NOT NULL nếu muốn.

**Bước 6.3 – `affiliate_links` CHECK đúng một đối tượng**
- Thêm generated column:
  ```sql
  target_count TINYINT
    GENERATED ALWAYS AS (
      (location_id IS NOT NULL) + (mini_game_id IS NOT NULL)
    ) STORED,
  CHECK (target_count = 1)
  ```
- Thêm CHECK `active IN (0,1)`.
- Nếu MySQL từ chối CHECK trên generated column có FK, dùng trigger `BEFORE INSERT/UPDATE`.
- Test: insert 0 target, 2 target, 1 target; chỉ 1 target pass.

**Bước 6.4 – `reports`**
- Thêm generated `reported_target_count` + CHECK = 1 (như §6.4).
- Tạo unique **chỉ khi pending**:
  ```sql
  pending_plan_key BIGINT UNSIGNED
    GENERATED ALWAYS AS (IF(status='pending', reported_plan_id, NULL)) STORED,
  pending_comment_key BIGINT UNSIGNED
    GENERATED ALWAYS AS (IF(status='pending', reported_comment_id, NULL)) STORED,
  pending_review_key BIGINT UNSIGNED
    GENERATED ALWAYS AS (IF(status='pending', reported_review_id, NULL)) STORED,
  UNIQUE (reporter_id, pending_plan_key),
  UNIQUE (reporter_id, pending_comment_key),
  UNIQUE (reporter_id, pending_review_key)
  ```
- Drop 3 unique cũ **sau khi** unique mới hoạt động và dữ liệu không vi phạm.
- Giữ index `(status,created_at)`, `(reported_*)`.
- Quyết định FK `ON DELETE CASCADE` hay giữ lịch sử: nếu muốn giữ report khi nội dung bị xóa, đổi sang `SET NULL`/`RESTRICT`; cần team chốt.

**Bước 6.5 – `notifications.type`**
- Bước an toàn: mở rộng CHECK tạm thời chứa **cả** 14 giá trị SPEC + `premium_expiring` để không mất row cũ.
- Migrate row `premium_expiring` sang giá trị SPEC (cần team chốt mapping; có thể `plan_updated` nếu thông báo liên quan Premium, nhưng **không tự đoán**).
- Sau khi hết row cũ, thu CHECK về đúng 14 giá trị SPEC.
- Thêm CLI command xóa notification >90 ngày; chạy cron.

### 7.10. Phase 7 – `expense_shares` (P1, làm sau khi plan/member ổn định)

**Bước 7.1 – Thêm `plan_id`**
- Thêm `plan_id BIGINT UNSIGNED NULL`.
- Backfill:
  ```sql
  UPDATE expense_shares es
  JOIN location_items li ON li.id = es.location_item_id
  JOIN routes r ON r.id = li.route_id
  SET es.plan_id = r.plan_id
  WHERE es.plan_id IS NULL;
  ```
- Validate:
  ```sql
  SELECT COUNT(*) FROM expense_shares WHERE plan_id IS NULL;
  -- So khớp plan_id với plan_members.plan_id
  SELECT es.id, es.plan_id, pm.plan_id AS member_plan
  FROM expense_shares es
  JOIN plan_members pm ON pm.id = es.plan_member_id
  WHERE es.plan_id <> pm.plan_id;
  ```
- Nếu có mismatch: **không** tự sửa; log và xử lý thủ công.
- Thêm index `(plan_id)`, FK `plans.id` (chọn RESTRICT để tránh cascade mất chi phí; cần chốt).
- Sau khi sạch, `MODIFY plan_id BIGINT UNSIGNED NOT NULL`.

**Bước 7.2 – `payment_status` → `status`**
- Thêm cột `status VARCHAR(16) NULL`.
- Map:
  ```text
  unpaid     → unpaid
  paid       → paid
  advanced   → advanced
  covered    → covered
  partial    → short      (chỉ khi amount_paid > 0 và < amount_owed; nếu không, log)
  pays_for_all → covers_other
  free       → waived     (chỉ khi amount_owed = 0; nếu không, log)
  ```
- Giữ `payment_status`; dual-write; sau khi code chuyển, drop cột cũ.
- Thêm CHECK enum SPEC; **không** đặt CHECK trên `covered_by_share_id` nếu là FK (xem §6.4).

**Bước 7.3 – `covered_by_share_id`**
- Thêm cột `covered_by_share_id BIGINT UNSIGNED NULL`.
- Backfill:
  ```sql
  UPDATE expense_shares child
  JOIN expense_shares parent
    ON parent.location_item_id = child.location_item_id
   AND parent.plan_member_id = child.covered_by_plan_member_id
   AND parent.status = 'covers_other'
  SET child.covered_by_share_id = parent.id
  WHERE child.covered_by_plan_member_id IS NOT NULL;
  ```
- Validate:
  ```sql
  SELECT COUNT(*) FROM expense_shares
  WHERE covered_by_plan_member_id IS NOT NULL
    AND covered_by_share_id IS NULL;
  ```
- Case mơ hồ (nhiều parent share cùng member/item) thực tế bị UNIQUE(`location_item_id`,`plan_member_id`) chặn, nên thường 1-1; vẫn phải log.
- Thêm self-FK `ON DELETE SET NULL`; giữ `covered_by_plan_member_id` đến khi code chuyển.
- Đảm bảo `covered_by_share_id` cùng `location_item_id` (trigger/service; FK không kiểm tra được).

**Bước 7.4 – `amount_owed` NULL**
- `ALTER TABLE expense_shares MODIFY amount_owed BIGINT NULL;` (không đổi dữ liệu).
- **Không** tự đổi 0 → NULL. Nếu team xác nhận 0 cũ là "chưa nhập", chạy update có log/backup; nếu không, giữ 0.
- Thêm CHECK `amount_owed IS NULL OR amount_owed >= 0`, `amount_paid >= 0`.
- Cân nhắc bỏ `is_paid` sau khi `status` là nguồn sự thật.

**Bước 7.5 – Kiểm tra `ExpenseCalculator`**
- Unit test: chia đều, dư đồng, `short`, `advanced`, `covers_other` + `covered`, `waived`, tổng `collected/outstanding/refund_due_total`.
- So sánh tổng tiền trước/sau migration trên clone.

### 7.11. Phase 8 – AI tables

Tạo theo đúng thứ tự FK:

1. `ai_conversations` (FK `users`, `plans` nullable).
2. `ai_messages` (FK `ai_conversations`).
3. `ai_proposals` (FK `ai_messages`, `plans`).
4. `ai_drafts` (FK `users`, `ai_conversations`, `plans` nullable).
5. `ai_usage_daily` (FK `users`, `plans` nullable; generated `plan_key` + UNIQUE).
6. `ai_budget_daily` (unique `usage_date`; không FK).

- Tất cả `id BIGINT UNSIGNED`; `created_at` NOT NULL default; enum CHECK.
- `ai_usage_daily` unique phải dùng generated `plan_key` vì MySQL cho phép nhiều NULL trong UNIQUE.
- `ai_budget_daily.estimated_cost` kiểu `DECIMAL`/`BIGINT`? SPEC không chốt; chọn `DECIMAL(12,2)` hoặc VND BIGINT; cần team chốt.
- Không có dữ liệu cũ → rủi ro thấp.

### 7.12. Phase 9 – Chuyển toàn bộ ID sang `BIGINT UNSIGNED` (cuối cùng)

**Khuyến nghị:** **trì hoãn** cho đến khi schema nghiệp vụ ổn định; đây là thay đổi rủi ro cao, không mang lại giá trị chức năng ngay. Nếu vẫn làm:

1. Clone DB; chạy toàn bộ trên clone trước.
2. Inventory FK:
   ```sql
   SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME, CONSTRAINT_NAME
   FROM information_schema.KEY_COLUMN_USAGE
   WHERE TABLE_SCHEMA = 'travel_planner_db'
     AND REFERENCED_TABLE_NAME IS NOT NULL;
   ```
3. Drop toàn bộ FK liên quan (theo thứ tự con → cha).
4. `ALTER TABLE ... MODIFY id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT;` cho từng bảng.
5. `ALTER TABLE ... MODIFY <fk> BIGINT UNSIGNED ...;` cho từng cột con.
6. Re-add FK đúng ON DELETE/UPDATE như cũ.
7. Kiểm tra `AUTO_INCREMENT`, row count, `KEY_COLUMN_USAGE`, `REFERENTIAL_CONSTRAINTS`.
8. Test app: PHP int 64-bit; JSON number; frontend không parse int32.
9. Downtime + backup; không chạy trong giờ có người dùng.

**Nếu không làm:** ghi rõ deviation trong `AGENTS.md`/tài liệu; tất cả bảng dùng `INT` là ngoài SPEC.

### 7.13. Phase 10 – Index, timestamp, cleanup, verification

**Index còn thiếu (theo §4.5):**

- `plans(visibility,status,destination)` — nếu `destination` là generated, tạo index trên generated; nếu không, dùng `destination_name`.
- `plans(owner_id)` — sau khi có cột.
- `plan_members(plan_id,status)` — đã có.
- `notifications(recipient_id,is_read,created_at)` — đã có.
- `notifications(recipient_id,group_key)` — đã có.
- `expense_shares(plan_id)` — thêm sau bước 7.1.
- `location_items(route_id,order_index)` — đã có.
- `location_reviews(location_id)` — đã có qua composite `(location_id,status,created_at)`.
- `credit_ledger(user_id,created_at)` — thêm khi tạo bảng.
- `reports(status,created_at)` — đã có.

**Timestamp:**

- Thêm `created_at` cho `plan_members`, `mini_game_tags`.
- Backfill NULL → thời điểm hợp lý; sau đó cân nhắc `NOT NULL DEFAULT CURRENT_TIMESTAMP`.
- Không đổi hàng loạt bảng lớn trong một transaction; chia batch.

**Cleanup:**

- CLI command xóa notification >90 ngày (SPEC §4.2).
- Job dọn `email_otps`/`verification_codes` hết hạn (không bắt buộc DB).
- Job đối soát payment pending (SPEC §7.4).

**Verification cuối:**

1. **Fresh DB:** `docker compose down` (không `-v`), tạo DB trống, chạy `php spark migrate`; phải pass **không lỗi**.
2. **Clone DB hiện tại:** restore backup, chạy migration mới; phải pass, row count không đổi ngoài bảng mới/cột mới.
3. **Schema diff:** so `SHOW CREATE TABLE` với SPEC; chấp nhận các cột extra đã ghi trong AUDIT.
4. **Auth regression:** đăng ký, OTP, login email/password, OAuth, token, logout.
5. **Credit:** tạo Premium, nâng cấp, hết lượt, webhook lặp, refund admin, race 2 tab.
6. **Expense:** unit test `ExpenseCalculator`; kiểm tra tổng tiền trước/sau.
7. **Reports/affiliate:** insert 0/2 target phải fail; re-report sau resolved phải pass (nếu chốt).
8. **Frontend:** `npm run lint`, `npm run build`.
9. **Backend:** `composer test`.

---

## 8. Câu hỏi cần chốt (không tự đoán)

### 8.1. Chặn tiến độ – phải trả lời trước khi viết migration

1. **DB live đang ở trạng thái nào?** Có thể bật Docker Desktop/MySQL và chạy `SHOW TABLES`, `SHOW CREATE TABLE`, `SELECT * FROM migrations` không? Nếu không, có backup gần nhất để đối chiếu không?
2. **`000004`–`000009` có bảng nào đã tồn tại** dù chưa được ghi nhận? Có ai đã tạo bảng/cột tay hoặc sửa `migrations` không?
3. **`2026-11-02-143000` đã được ghi nhận chưa?** Nếu rồi, CHECK `chk_minigame_post_reports_review_state` đã được xử lý thế nào (xóa CHECK, đổi FK, hay MySQL version khác)?
4. **Giữ Shield làm auth backbone hay thay bằng shape SPEC?** Khuyến nghị: giữ Shield, thêm cột tương thích; thay hoàn toàn sẽ rủi ro mất identity và phải viết lại auth.
5. **`auth_identities` compatibility chọn cách nào:** generated columns `provider`/`provider_user_id` (khuyến nghị), cột thật + trigger/dual-write, view, hay sửa SPEC để dùng `type`/`secret`?
6. **`users` chọn cách nào:** thêm `email`, `password_hash`, `name`, `avatar_url`, `role`, `premium_credits` vào bảng Shield (khuyến nghị, có dual-write), hay giữ join sang `auth_identities`/`user_profiles`/`auth_groups_users`? Nếu thêm, đâu là **source of truth** cho email/password/role?
7. **`verification_codes` hay `email_otps`:** tạo bảng mới và migrate, hay sửa `email_otps` cho khớp SPEC? Nếu tạo mới, lưu `payload` đăng ký (username/password_hash) ở đâu?
8. **`email_otps.payload` đang chứa `password_hash`:** có chấp nhận không? Có cần mã hóa/che hoặc bỏ trước khi migrate không?
9. **`plans.type` map 8 → 5 thế nào?** Cần bảng mapping cụ thể cho `resort`, `eco`, `adventure`, `entertainment`, `food_shopping`, `mice`, `culture`, `sport`; không có ánh xạ 1-1.
10. **`plans.estimated_total_cost` là "cả nhóm" hay "theo đầu người"?** Comment migration nói cả nhóm, SPEC nói theo đầu người. Nếu chuyển, lấy số thành viên lịch sử ở đâu?

### 8.2. Cần xác nhận để map dữ liệu

11. **`plan_members.inactive` map sang `left` hay `removed`?** Có phân biệt được bằng `left_at`, audit, hay UI không? Có row `rejected`/`cancelled` nào đang bị lưu sai thành `inactive` không?
12. **`expense_shares.amount_owed = 0` nghĩa là "0 đồng" hay "chưa nhập"?** Có được phép chuyển 0 → NULL không?
13. **`payment_status` mapping** `partial→short`, `pays_for_all→covers_other`, `free→waived` có đúng với dữ liệu thật không? Có row `partial` với `amount_paid=0` hoặc `free` với `amount_owed>0` không?
14. **`covered_by_plan_member_id` → `covered_by_share_id`:** nếu một member "bao" nhiều share trong cùng `location_item`, chọn share nào? (UNIQUE hiện tại thường chặn, nhưng cần xác nhận dữ liệu cũ.)
15. **`subscriptions` có giao dịch thật không?** Nếu có, map sang `credit_orders`/`credit_ledger` thế nào, và xử lý quyền lợi còn hạn ra sao? Nếu không, có thể giữ read-only/archive.
16. **`plans.plan_tier` backfill:** tất cả plan hiện tại là `standard` đúng không? Có plan nào đã được coi là Premium qua `subscriptions` hoặc dữ liệu khác không?
17. **`users.premium_credits` opening balance:** tất cả user bắt đầu 0, hay có user đã có credit từ nguồn khác? Nếu có, cần ledger `adjust` tương ứng.
18. **`reports` có cho báo cáo lại sau `resolved`/`dismissed` không?** Nếu có, dùng unique pending-only; nếu không, giữ unique hiện tại nhưng ghi rõ.
19. **`reports`/`affiliate_links` "đúng một đối tượng":** chấp nhận generated column + CHECK (nếu MySQL cho), trigger, hay chỉ service? SPEC ghi CHECK, nhưng MySQL chặn CHECK trên cột FK.
20. **`notifications.premium_expiring` map sang type nào** trong 14 giá trị SPEC? Nếu không map được, có giữ như legacy value không?

### 8.3. Quyết định kỹ thuật / không chặn ngay

21. **`mini_games.rules`:** giữ normalized `mini_game_rule_steps` làm nguồn, thêm `rules` chỉ để đọc, hay đổi hẳn sang cột `rules`? Có cần sửa SPEC không?
22. **`plans.owner_id` / `plans.destination`:** `destination` dùng generated column tương thích được; `owner_id` cần FK nên chọn rename thật hay thêm cột thật + dual-write? Có chấp nhận code-breaking để rename ngay không?
23. **`location_items.scheduled_time`:** `TIME` hay `DATETIME`?
24. **`locations.rating_avg/rating_count`, `location_reviews.status`, `plans` counters:** giữ như extra (khuyến nghị) hay bỏ để khớp SPEC? Nếu giữ, ghi vào `AGENTS.md`.
25. **ID `BIGINT UNSIGNED`:** làm ngay hay trì hoãn? Nếu làm, có maintenance window/downtime không? Có URL/API nào phụ thuộc ID `INT` không?
26. **Timestamp:** có chuẩn hóa `created_at NOT NULL DEFAULT CURRENT_TIMESTAMP` cho tất cả bảng không, hay giữ nullable như hiện tại?
27. **Legacy tables** (`plan_locations`, `itinerary_activities`, `expenses`, `expense_allocations`, `minigame_*`, `subscriptions`, `email_otps`, `user_profiles`): giữ vĩnh viễn, archive sau migration, hay có kế hoạch map cụ thể?
28. **API prefix:** giữ `/api` hay chuyển `/api/v1` theo SPEC §11? Nếu chuyển, có giữ alias `/api` cho frontend cũ không?
29. **`AUTO_MIGRATE`:** có đặt `false` cố định ở dev/prod và chuyển sang migration có kiểm soát không? Nếu vẫn để `true`, mọi migration mới sẽ tự chạy khi container restart.
30. **`test_connection`:** giữ hay bỏ khỏi DB production? (Không ảnh hưởng chức năng.)

---

## 9. Phụ lục – lệnh kiểm tra khi có DB

### 9.1. Inventory & migration state

```sql
SELECT VERSION();

SHOW TABLES;

SELECT * FROM migrations ORDER BY id;

SELECT TABLE_NAME, ENGINE, TABLE_COLLATION
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'travel_planner_db'
ORDER BY TABLE_NAME;
```

```powershell
# Snapshot schema (không chứa dữ liệu)
docker compose exec -T db mysqldump -uroot -p"***" --no-data --routines --triggers travel_planner_db > schema_snapshot.sql
```

### 9.2. `SHOW CREATE TABLE` từng bảng

```sql
SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = 'travel_planner_db'
ORDER BY TABLE_NAME;
```

Sau đó, với từng bảng:

```sql
SHOW CREATE TABLE `plans`;
SHOW CREATE TABLE `auth_identities`;
SHOW CREATE TABLE `expense_shares`;
-- ...
```

### 9.3. Kiểm tra cột / kiểu / null / default

```sql
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'travel_planner_db'
ORDER BY TABLE_NAME, ORDINAL_POSITION;
```

### 9.4. Kiểm tra FK

```sql
SELECT TABLE_NAME, COLUMN_NAME, CONSTRAINT_NAME,
       REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME
FROM information_schema.KEY_COLUMN_USAGE
WHERE TABLE_SCHEMA = 'travel_planner_db'
  AND REFERENCED_TABLE_NAME IS NOT NULL
ORDER BY TABLE_NAME, CONSTRAINT_NAME;
```

```sql
SELECT CONSTRAINT_NAME, TABLE_NAME, REFERENCED_TABLE_NAME,
       UPDATE_RULE, DELETE_RULE
FROM information_schema.REFERENTIAL_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = 'travel_planner_db';
```

### 9.5. Kiểm tra CHECK

```sql
SELECT CONSTRAINT_NAME, CHECK_CLAUSE
FROM information_schema.CHECK_CONSTRAINTS
WHERE CONSTRAINT_SCHEMA = 'travel_planner_db'
ORDER BY CONSTRAINT_NAME;
```

### 9.6. Kiểm tra dữ liệu trước migration

```sql
-- Bảng nào còn ID INT?
SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = 'travel_planner_db'
  AND COLUMN_NAME IN ('id')
  AND COLUMN_TYPE LIKE 'int%';

-- Bảng nào thiếu created_at?
SELECT t.TABLE_NAME
FROM information_schema.TABLES t
LEFT JOIN information_schema.COLUMNS c
  ON c.TABLE_SCHEMA = t.TABLE_SCHEMA
 AND c.TABLE_NAME = t.TABLE_NAME
 AND c.COLUMN_NAME = 'created_at'
WHERE t.TABLE_SCHEMA = 'travel_planner_db'
  AND t.TABLE_TYPE = 'BASE TABLE'
  AND c.COLUMN_NAME IS NULL;

-- Plan có nhiều mốc?
SELECT route_id, COUNT(*) AS anchors
FROM location_items
WHERE is_anchor = 1
GROUP BY route_id
HAVING COUNT(*) > 1;

-- Expense share lệch plan
SELECT es.id, es.plan_id, pm.plan_id AS member_plan
FROM expense_shares es
JOIN plan_members pm ON pm.id = es.plan_member_id
WHERE es.plan_id <> pm.plan_id;

-- Report trùng pending (nếu có)
SELECT reporter_id, reported_plan_id, COUNT(*)
FROM reports
WHERE status = 'pending' AND reported_plan_id IS NOT NULL
GROUP BY reporter_id, reported_plan_id
HAVING COUNT(*) > 1;
```

### 9.7. Bằng chứng log đã dùng

- `backend/writable/logs/log-2026-11-05.log` dòng 1: `Table 'auth_identities' already exists`, stack `2026-11-05-000003...php(31)`.
- `backend/writable/logs/log-2026-11-07.log` dòng 1: lặp lại cùng lỗi.
- `backend/writable/logs/log-2026-11-27.log` dòng 1: lặp lại cùng lỗi.
- `backend/writable/logs/log-2026-11-02.log`: `Column 'reviewed_by_user_id' cannot be used in a check constraint ... needed in a foreign key constraint ... referential action.`
- `docker/php/entrypoint.sh` dòng 23–31: retry 15 lần rồi tiếp tục khởi động Apache.
- `README.md` dòng 60–61: hướng dẫn chạy Shield trước App.

---

## 10. Ma trận trạng thái 27 bảng SPEC

| # | Bảng SPEC | Trạng thái | Ưu tiên |
|---:|---|---|---|
| 1 | `users` | Đã có nhưng lệch (Shield) | P0 |
| 2 | `auth_identities` | Đã có nhưng lệch + xung đột | P0 |
| 3 | `verification_codes` | Chưa có | P1 |
| 4 | `credit_orders` | Chưa có | P1 |
| 5 | `credit_ledger` | Chưa có | P1 |
| 6 | `reports` | Đã có nhưng lệch | P1 |
| 7 | `plans` | Đã có nhưng lệch | P0 |
| 8 | `plan_members` | Đã có nhưng lệch | P1 |
| 9 | `plan_likes` | Đã có nhưng lệch nhẹ | P2 |
| 10 | `plan_saves` | Đã có nhưng lệch nhẹ | P2 |
| 11 | `plan_comments` | Đã có nhưng lệch nhẹ | P2 |
| 12 | `plan_shares` | Đã có nhưng lệch nhẹ | P2 |
| 13 | `routes` | Đã có nhưng lệch | P1 |
| 14 | `location_items` | Đã có nhưng lệch | P1 |
| 15 | `locations` | Đã có nhưng lệch | P2 |
| 16 | `location_reviews` | Đã có nhưng lệch nhẹ | P2 |
| 17 | `affiliate_links` | Đã có nhưng lệch | P2 |
| 18 | `mini_games` | Đã có nhưng lệch | P1 |
| 19 | `mini_game_tags` | Đã có nhưng lệch | P2 |
| 20 | `notifications` | Đã có nhưng lệch | P1 |
| 21 | `expense_shares` | Đã có nhưng lệch (nặng) | P0 |
| 22 | `ai_conversations` | Chưa có | P2 |
| 23 | `ai_messages` | Chưa có | P2 |
| 24 | `ai_proposals` | Chưa có | P2 |
| 25 | `ai_drafts` | Chưa có | P2 |
| 26 | `ai_usage_daily` | Chưa có | P2 |
| 27 | `ai_budget_daily` | Chưa có | P2 |

**Tổng hợp:** 9 bảng chưa có; 18 bảng đã có nhưng lệch; **0 bảng khớp hoàn toàn**.

---

## 11. Ghi chú cuối

- Audit này **không sửa** file nào ngoài `docs/AUDIT.md`.
- Các kết luận về schema live là **suy luận có bằng chứng từ log**, chưa phải `SHOW CREATE TABLE`; cần xác nhận khi DB sẵn sàng.
- Các đề xuất migration là **phương án**, không phải quyết định cuối cùng; các câu hỏi §8 phải được trả lời trước khi viết migration thật.
- Ưu tiên tuyệt đối: **không làm mất khả năng đăng nhập** và **không làm sai dữ liệu tiền**.

---

## 12. Câu hỏi chốt trước khi triển khai

Chi tiết đầy đủ ở §8. Năm câu **chặn tiến độ**, cần trả lời trước khi viết migration:

1. **DB live hiện có những bảng nào?** Có thể bật Docker/MySQL và chạy các lệnh §9.1 (`SHOW TABLES`, `SHOW CREATE TABLE`, `SELECT * FROM migrations`) không? Nếu không, có backup gần nhất để đối chiếu không?
2. **`000004`–`000009` và `2026-11-02-143000` đã được ghi nhận chưa?** Có ai đã tạo bảng/cột tay hoặc sửa bảng `migrations` để bỏ qua lỗi CHECK không?
3. **Giữ Shield làm auth backbone** (thêm cột tương thích `email`/`password_hash`/`role`/`premium_credits` và `provider`/`provider_user_id`) hay thay bằng đúng shape SPEC? Nếu giữ, đâu là source of truth cho email/password/role?
4. **Map dữ liệu cũ thế nào:** `plans.type` 8 → 5 giá trị, `plan_members.inactive` → `left`/`removed`, `expense_shares.payment_status` (`partial|pays_for_all|free`) → (`short|covers_other|waived`), và `amount_owed = 0` có được chuyển thành `NULL` không?
5. **`expense_shares.covered_by_plan_member_id` → `covered_by_share_id`:** nếu một member "bao" nhiều ô trong cùng `location_item`, chọn ô nào? Có cần giữ lịch sử báo cáo (`reports`) khi plan/comment/review bị xóa không?

