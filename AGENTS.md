# AGENTS – Quy ước chung cho mọi thành viên & coding agent

> Nguồn sự thật: `docs/SPEC.md`. Audit thực tế: `docs/AUDIT.md`. File này áp dụng cho **mọi** thay đổi trong repo.
> Quy ước chung: identifier/tên bảng/cột = tiếng Anh `snake_case`; comment & tài liệu = tiếng Việt.

---

## Trạng thái (cập nhật 16/12/2026)

- **Schema local:** 27 bảng nghiệp vụ SPEC cùng danh mục hỗ trợ `cities`; các migration `2026-11-30-100000` → `100900`, `2026-12-06-100000_AddNotificationActionTypes`, `2026-12-11-100000_AddCreateIdempotencyKeyToPlans`, `2026-12-12-100000_AddBankTransferPaymentFlow`, `2026-12-13-100000_AddCreditOrderCustomerReport`, `2026-12-13-110000_AddCreditOrderReviewAndChat`, `2026-12-14-100000_AddCityCatalogToPlans`, `2026-12-14-101000_AddLocationReviewImageModeration` và `2026-12-14-102000_AddDestinationRegionsAndVietnameseNames` đã chạy thành công trên `travel_planner_db`.
- Kiểm tra gần nhất: `docker compose exec -T php php spark check:schema` → **PASS 13/13**; API health báo database connected. Test hồi quy city catalog/alias đã pass; `composer test` toàn bộ bị timeout sau 300 giây trong phiên gần nhất.
- Seed: `php spark db:seed AdminFromEnvSeeder` (bắt buộc `ADMIN_EMAIL/ADMIN_USERNAME/ADMIN_PASSWORD` trong `.env`), `php spark db:seed MiniGameSampleSeeder` (3 game mẫu + tag; **không seed plan**), `php spark db:seed LocationSampleSeeder` (8 địa điểm mẫu đã duyệt cho dev/demo, idempotent), `php spark db:seed Cities5000Seeder` (nạp danh mục GeoNames, Hokkaido, bí danh tiếng Việt cho 15 thành phố Trung Quốc và gắn điểm dừng cũ cách thành phố gần nhất ≤50 km; cần `backend/data/cities5000.txt`). Gói lượt nằm ở `app/Config/CreditPackages.php` (1/10/20 → 10.000/80.000/140.000đ).
- **Deviation đã chấp thuận** (xem `docs/SPEC.md` §15): FK mới dùng `INT UNSIGNED` (id mới vẫn `BIGINT`); cột sinh dùng `VIRTUAL` (MySQL 8.4 chặn `STORED` trên FK); giữ enum legacy (`plans.type`, `plan_members.inactive`, `expense_shares.*`, `notifications.premium_expiring`); giữ bảng/cột ngoài SPEC theo AUDIT; `amount_owed=0` chưa đổi sang NULL.
- **Địa điểm:** dùng Nominatim/OpenStreetMap, không tích hợp Google Maps API. `locations.provider` có `osm` (mặc định) và `manual` cho tọa độ do người gửi cung cấp; cấu hình `LOCATION_PROVIDER`/`LOCATION_CONTACT_EMAIL` trong `backend/.env`. Nominatim không autocomplete, tối đa 1 request/giây. Người dùng tìm OSM hoặc dán tọa độ, nhập tên/địa chỉ/mô tả/ảnh; đề xuất và ảnh chờ duyệt lưu riêng tư, chỉ cập nhật `locations` sau khi admin duyệt. Đánh giá chỉ chữ công khai ngay; đánh giá có ảnh chờ admin duyệt, ảnh lưu riêng tư tới khi duyệt. Từ chối có lý do tùy chọn và người gửi có thể sửa/gửi lại. Admin có thể thay ảnh bìa của địa điểm đã công khai bằng ảnh JPG/PNG/WebP ≤5 MB tại danh bạ quản trị hoặc trang chi tiết địa điểm; ảnh mới lưu trong `public/uploads/location-covers`, thay ảnh bìa trước và bỏ chọn ảnh đánh giá cũ nhưng không xóa đánh giá.
- **Thành phố/vùng điểm đến:** `cities` là danh mục hỗ trợ ngoài 27 bảng nghiệp vụ, nạp từ `backend/data/cities5000.txt`; tìm kiếm hỗ trợ `name_vi`, tên gốc và `ascii_name`. `feature_type=region` dùng cho vùng như Hokkaido, chỉ `city` được gán làm thành phố gần điểm dừng trong phạm vi 50 km. `cities.admin1_geoname_id` nối thành phố với vùng GeoNames cấp 1; `locations.city_geoname_id` hỗ trợ lọc địa điểm công khai theo OR. Seeder có bí danh tiếng Việt cho 15 thành phố phổ biến của Trung Quốc; danh mục không được dịch toàn bộ. `plans.destination_city_id` giữ điểm đến chính, `plan_destinations` giữ toàn bộ lựa chọn, `location_items.city_geoname_id` giữ thành phố gần điểm dừng. OSRM chỉ đưa cảnh báo đường đi, lỗi dịch vụ không chặn thêm địa điểm.
- **Danh mục thành phố/kiểm duyệt ảnh:** các migration `2026-12-14-100000_AddCityCatalogToPlans`, `2026-12-14-101000_AddLocationReviewImageModeration` và `2026-12-14-102000_AddDestinationRegionsAndVietnameseNames` đã chạy trên DB local `travel_planner_db` ngày 14/12/2026; `Cities5000Seeder` đã nạp/cập nhật 70.222 thành phố, thêm Hokkaido và 15 bí danh Việt, gắn 7 điểm dừng cũ trong phạm vi 50 km. Chưa xác nhận đã chạy trên DB triển khai; cần snapshot/đối chiếu riêng trước khi triển khai.
- **Danh bạ địa điểm:** migrations bổ sung `location_submissions`, thông tin đề xuất riêng tư và ảnh ban đầu (ảnh chờ duyệt nằm trong `writable`, chỉ phát hành sau khi duyệt), metadata OSM và ảnh bìa do admin chọn. Migrations `2026-12-01-220000`, `2026-12-01-223000` và `2026-12-02-143000` mới được thêm trong nhánh làm việc; chưa tuyên bố đã chạy trên DB, cần snapshot/đối chiếu DB theo mục 9 trước khi triển khai.
- **Mua lượt Premium (đã đổi khỏi mock):** chuyển khoản thật tới Vietcombank trong `TKNH.jpg` (VU THI NHU QUYNH – 1049874955). `POST /api/credits/purchase` chỉ tạo đơn `pending` 15 phút + hướng dẫn VietQR, **không cộng lượt**; webhook `POST /api/payments/bank/webhook` (HMAC-SHA256 header `X-Payment-Signature`) hoặc admin xác nhận theo sao kê mới cộng lượt. Cấu hình ở `backend/app/Config/Payment.php` + `backend/.env` (`payment.*`), nhật ký `credit_payment_logs`, command `credits:expire-orders`. Migration `2026-12-12-100000_AddBankTransferPaymentFlow` đã chạy trên `travel_planner_db`; endpoint admin: `GET/POST /api/admin/credit-orders[...]`. Nút "Tôi đã chuyển khoản" gọi `POST /api/credits/orders/{id}/claim` chỉ ghi nhận báo cáo (`credit_orders.customer_reported_at/count` + log `customer_claimed`), không cộng lượt; đơn quá hạn/đã trả trả 409 kèm hướng dẫn. Migration `2026-12-13-100000_AddCreditOrderCustomerReport` bổ sung hai cột này.
- **Quản trị:** trang mới `/admin` có dashboard và quản lý plan, danh bạ, báo cáo, người dùng, mini game/affiliate, thống kê AI và nhật ký. Nguồn quyền là Shield `auth_groups_users`; chỉ superadmin quản lý nhóm admin. Bootstrap superadmin bằng `php spark admin:bootstrap-superadmin <email>` chỉ khi chưa có superadmin. Khóa tài khoản dùng `banned` của Shield; không đổi `users.active`. Migration `2026-12-16-120000_ExpandAdminAuditEvents` đã được thêm vào source nhưng **chưa chạy trên DB local/triển khai**; cần snapshot/đối chiếu bảng `migrations` trước khi migrate.
- **Hạn mức Smart Plan:** mỗi tài khoản có 5 lượt thành công trọn đời, không làm mới và không miễn trừ admin; chỉ ghi nhận sau khi AI trả lịch trình hợp lệ. Migration `2026-12-21-150000_AddSmartPlanLifetimeQuota` thêm `users.smart_plan_uses`, hiện **chưa chạy trên DB local/triển khai**; cần snapshot/đối chiếu bảng `migrations` trước khi migrate.
- **Sao thành tựu/uy tín:** tổng sao là điểm tích lũy, không bị trừ; mỗi mốc 10 sao tự cộng 1 lượt Premium qua `CreditService` và ledger. Migration `2026-12-21-140000_CreateAccountAchievements` tạo sổ sao và `2026-12-22-102200_ConvertAchievementStarsToLifetime` khôi phục sao đã đổi trước đây, đồng thời bù các mốc chưa nhận; cả hai **chưa xác nhận đã chạy trên DB local/triển khai**, cần snapshot/đối chiếu trước khi migrate.
- **Nhiệm vụ tân thủ / nhiều điểm đến:** migration `2026-12-21-160000_AddMultiplePlanDestinations` và `2026-12-21-170000_CreateNewbieMissions` mới được thêm vào source, **chưa chạy trên DB local/triển khai**; cần snapshot/đối chiếu bảng `migrations` trước khi migrate. Sau migration, chạy lại `php spark db:seed Cities5000Seeder` để gắn thành phố với vùng GeoNames cấp 1 và backfill thành phố gần nhất cho địa điểm. Danh bạ trong plan lọc OR theo các thành phố/vùng đã chọn. Widget nổi theo người dùng đã đăng nhập, hiển thị tiến độ trên mọi route và làm mới khi đổi trang, focus cửa sổ hoặc mỗi 60 giây. Nhiệm vụ tân thủ chỉ tính hành động từ `campaign_start_at`, tiến độ còn hiệu lực đến khi cấp chứng nhận; admin xác minh Google Form thủ công và cộng một lượt duy nhất qua `CreditService`. Link form cấu hình bằng `NEWBIE_MISSION_FORM_URL` trong `backend/.env`.
- Lưu ý: rollback (`down()`) của các migration Nhóm 1 đã được làm idempotent để PHPUnit `refresh` chạy được; **không đổi `up()`** đã áp dụng.

---

## 1. Tóm tắt dự án & stack

- Web lên plan du lịch: tạo plan nhiều route/địa điểm, chia sẻ nhóm bằng mã mời, theo dõi chi phí, plan public cộng đồng, mini game, mua lượt Premium, tích hợp AI.
- Actor: Khách, Người dùng, Thành viên, Trưởng nhóm (TN), admin, hệ thống ngoài (Google/Facebook, Maps, thanh toán, AI).
- Premium gắn với **plan**, không gắn tài khoản; gói 1/10/20 lượt; tạo hoặc nâng cấp Premium = 1 lượt; không hạ cấp.
- Tham gia plan chỉ bằng mã mời + TN duyệt; plan private không tìm được bằng ID; số tiền lưu số nguyên VND.
- Trợ lý AI trong plan chỉ dành cho plan Premium và Trưởng nhóm. Mỗi plan có hội thoại riêng; AI đề xuất route/địa điểm/chi phí dự tính, Trưởng nhóm phải xác nhận mới áp dụng. Ưu tiên danh bạ đã duyệt, xác minh địa điểm mới qua OSM; không thay đổi chi phí thực tế, dữ liệu thành viên hoặc bảng chia tiền. Smart Plan là trang riêng chỉ tạo/lưu lịch trình trong `ai_drafts`; Smart Plan không chỉnh plan hiện có.
- Stack thực tế (từ `docs/AUDIT.md`): CodeIgniter `4.7.6` + Shield `1.4.1`, PHP `^8.2` (Docker 8.4), MySQL `8.4` (SPEC yêu cầu ≥ `8.0.16`), React `19` + Vite `8` + Oxlint, Docker Compose, PHPUnit `10.5`.
- API dùng tiền tố `/api` theo deviation đã chấp thuận; hiện có auth, health, plan và danh bạ địa điểm cộng đồng. SPEC §11 vẫn ghi đích đến `/api/v1` (xem mục 12).

---

## 2. Chạy dự án, migration, seed, test

```powershell
# 1) Env (không ghi đè file đã có; không commit .env)
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path backend\.env)) { Copy-Item backend\.env.example backend\.env }
if (-not (Test-Path frontend\.env)) { Copy-Item frontend\.env.example frontend\.env }

# 2) Dependency
Push-Location backend; composer install; Pop-Location
Push-Location frontend; npm ci; Pop-Location

# 3) Stack (API :8001, MySQL :3308, phpMyAdmin :8082, Mailpit :8025/:1025)
docker compose up --build -d

# 4) Migration: Shield TRƯỚC, App SAU
docker compose exec -T php php spark migrate -n "CodeIgniter\Shield"
docker compose exec -T php php spark migrate -n App

# 5) Seed (AdminSeeder idempotent; cũng được gọi bởi migration SeedDefaultAdmin)
docker compose exec -T php php spark db:seed AdminSeeder
docker compose exec -T php php spark db:seed Cities5000Seeder

# 6) Frontend :5173
Push-Location frontend; npm run dev; Pop-Location

# 7) Kiểm tra
Invoke-RestMethod http://localhost:8001/api/health
Push-Location frontend; npm run lint; npm run build; Pop-Location
Push-Location backend; composer test; Pop-Location
docker compose down            # KHÔNG dùng -v (mất volume MySQL)
```

- `entrypoint.sh` tự chạy `php spark migrate` lúc start (trừ `AUTO_MIGRATE=false`) và vẫn khởi động Apache dù migrate lỗi; khi rollout migration đặt `AUTO_MIGRATE=false` và chạy có kiểm soát.
- Test PHPUnit dùng DB riêng `travel_planner_test` (`backend/.env` nhóm `database.tests`, cổng `3308`); tạo theo `database/create-test-db.sql` / `backend/README.md`. **Không** trỏ test vào `travel_planner_db`.
- Trước khi migrate, đọc `docs/AUDIT.md` §3.3/§7: đang có xung đột bảng `auth_identities` và CHECK lỗi ở migration `2026-11-02-143000`; phải snapshot DB + đối chiếu bảng `migrations`.

---

## 3. Cấu trúc & quy ước đặt file

```text
backend/app/
  Controllers/Api/        BaseApiController.php, Auth.php, Health.php  (controller MỎNG)
  Services/               AuthService.php, OAuthService.php, OtpService.php + service nghiệp vụ mới
  Models/                 UserProfileModel.php + model/repository mới
  Filters/                TokenAuthFilter.php (auth/quyền)
  Libraries/              interface + driver (StorageInterface, PaymentGatewayInterface, AiProviderInterface, ...)
  ThirdParty/             SDK bên thứ ba
  Config/                 Routes.php, Auth.php, AuthGroups.php, AuthToken.php, ...
  Database/Migrations/    timestamp_MoTa.php (có up()/down())
  Database/Seeds/         AdminSeeder.php + seeder mới
  Commands/               CLI command (dọn notification >90 ngày, đối soát đơn pending, ...)
frontend/src/
  components/  contexts/  pages/  services/  assets/
  App.jsx  main.jsx  App.css  index.css
  constants/enums.js      (bắt buộc theo SPEC §11; chưa có)
```

- Luồng bắt buộc: **Controller mỏng → Service (nghiệp vụ + transaction) → Model/Repository**. Không viết nghiệp vụ trong controller hay view.
- Service đặt `backend/app/Services/`; interface + driver đặt `backend/app/Libraries/`; code bên thứ ba đặt `backend/app/ThirdParty/`.
- Validation ở backend (Validation của CI); React chỉ validate bổ trợ.
- Route khai báo tại `backend/app/Config/Routes.php`; thay route/controller thì cập nhật contract API trong cùng PR.

---

## 4. Quy ước đặt tên

- Bảng: số nhiều `snake_case` (`users`, `plans`, `plan_members`, `ai_messages`). Cột: `snake_case`.
- Giá trị enum: **dùng đúng** SPEC §3 ở DB, API và React; không tự đổi tên/thêm giá trị.
- Từ điển Việt–Anh (SPEC §3): Trưởng nhóm=`truong_nhom`, Thành viên=`thanh_vien`, lượt=`credit`, chặng liền kề=`segment`, ô chi phí=`expense share`, plan mẫu=`public plan`/`sample plan`, plan nháp=`AI draft`.
- Comment/tài liệu tiếng Việt; identifier tiếng Anh.

---

## 5. Enum chuẩn (SPEC §3) & frontend

| Enum | Giá trị |
|---|---|
| users.role | `user`, `admin` |
| auth_identities.provider | `google`, `facebook` |
| verification_codes.purpose | `reset_password`, `verify_email` |
| credit_orders.package | `credits_1`, `credits_10`, `credits_20` |
| credit_orders.payment_method | `momo`, `bank`, `zalopay` |
| credit_orders.status | `pending`, `success`, `failed`, `refunded` |
| credit_ledger.type | `purchase`, `consume_create`, `consume_upgrade`, `refund`, `adjust` |
| plans.plan_tier | `standard`, `premium` |
| plans.type (loại hình) | `nghi_duong`, `sinh_thai`, `culture`, `giai_tri`, `adventure`, `sport`, `mice`, `food_shopping`, `resort`, `eco`, `entertainment`, `kham_pha`, `mao_hiem` |
| plans.status | `active`, `hidden_by_admin`, `deleted` |
| plans.visibility | `private`, `public` |
| plan_members.role | `truong_nhom`, `thanh_vien` |
| plan_members.status | `pending`, `active`, `left`, `removed`, `rejected`, `cancelled` |
| plan_comments.status | `visible`, `hidden`, `deleted` |
| location_submissions.status | `pending`, `approved`, `rejected` |
| location_reviews.status | `visible`, `hidden`, `deleted`, `pending`, `rejected` |
| plan_shares.channel | `copy_link`, `facebook`, `zalo`, `other` |
| location_items.category | `di_chuyen`, `noi_o`, `an_uong`, `ca_phe`, `vui_choi`, `mua_sam` |
| location_items.travel_mode | `motorbike` (mặc định), `car`, `walking` |
| expense_shares.status | `unpaid` (Chưa đóng, mặc định), `paid` (Đã đóng), `covers_other` (Bao), `covered` (Được bao), `advanced` (Ứng trước), `short` (Thiếu), `waived` (Miễn phí) |
| reports.reason | `spam`, `offensive`, `inappropriate_photo`, `other` |
| reports.status | `pending`, `resolved`, `dismissed` |
| affiliate_links.link_type | `hotel`, `ticket`, `transport`, `product` |
| mini_game_tags.tag_type | `equipment`, `setting` |
| notifications.type | `plan_like`, `plan_comment`, `comment_reply`, `join_request`, `join_accepted`, `join_rejected`, `member_removed`, `member_left`, `cost_updated`, `saved_plan_unavailable`, `plan_upgraded`, `plan_deleted`, `credit_refunded`, `plan_updated`, `plan_hidden`, `credit_purchased`, `location_submission_pending`, `location_submission_approved`, `location_submission_rejected`, `location_review_pending`, `location_review_approved`, `location_review_rejected` |
| ai_conversations.kind | `draft_plan`, `plan_assistant` |
| ai_messages.role | `user`, `assistant`, `tool` |
| ai_messages.status | `ok`, `error`, `blocked` |
| ai_proposals.status | `pending`, `applied`, `dismissed` |
| ai_drafts.status | `draft`, `saved`, `discarded` |
| ai_usage_daily.kind | `draft`, `assistant` |

Frontend: dùng **một** file hằng số dùng chung `frontend/src/constants/enums.js` khớp bảng trên; nhãn tiếng Việt tách riêng, không hard-code chuỗi enum trong component.

---

## 6. Ma trận quyền (SPEC §5) – kiểm tra ở BACKEND

| Hành động | Khách | Người dùng | Thành viên | TN | Admin |
|---|---|---|---|---|---|
| Xem plan public (lịch trình, địa điểm, chi phí dự tính, quãng đường nếu Premium, bình luận) | ✔ | ✔ | ✔ | ✔ | ✔ |
| Xem plan private đầy đủ | ✘ | ✘ | ✔ | ✔ | ✔ (ẩn/xóa) |
| Xem preview qua mã mời | ✘ | ✔ | – | – | – |
| Thích/lưu/bình luận/đánh giá/báo cáo | ✘ | ✔ | ✔ | ✔ | ✔ |
| Sửa route, địa điểm, chi phí, đổi visibility, duyệt/xóa thành viên, xem mã mời | ✘ | ✘ | ✘ | ✔ | ✘ |
| Xem bảng chi phí thực tế mọi thành viên (Premium) | ✘ | ✘ | ✔ | ✔ | ✘ |
| Sửa ô chi phí | ✘ | ✘ | ✘ | ✔ | ✘ |
| Rời plan | – | – | ✔ | ✘ (chỉ Xóa plan) | – |
| Nâng cấp Premium, xóa plan | ✘ | ✘ | ✘ | ✔ | ✘ |
| Trợ lý AI trong plan | ✘ | ✘ | ✘ | ✔ | ✘ |
| Tạo nháp AI | ✘ | ✔ | ✔ | ✔ | ✔ |
| Ẩn/khôi phục plan, xử lý báo cáo, affiliate, mini game, thống kê AI | ✘ | ✘ | ✘ | ✘ | ✔ |
| Xem/lọc mini game, affiliate, chia sẻ plan public | ✔ | ✔ | ✔ | ✔ | ✔ |

**Quy tắc:** quyền kiểm tra ở backend qua filter/middleware + policy theo plan; **không** dựa vào frontend. React chỉ ẩn/hiện UI.

---

## 7. Giao dịch bắt buộc (SPEC §7) – checklist

- [ ] **Mọi** thay đổi `users.premium_credits` đi qua **duy nhất `CreditService`** và ghi `credit_ledger` kèm `balance_after`. Cấm UPDATE trực tiếp.
- [ ] **Trừ lượt** (tạo Premium / nâng cấp): `UPDATE ... WHERE premium_credits >= 1`; `affected_rows=0` → `NO_CREDITS`; rollback toàn bộ nếu lỗi; dùng idempotency key phía client; hai tab chỉ trừ 1 lượt.
- [ ] **Nâng cấp Standard→Premium**: 1 transaction (trừ lượt + ledger + `plan_tier='premium'` + `upgraded_at=NOW()` + tạo ô chi phí trống `m×n`); sau transaction mới tính quãng đường; lỗi Maps **không** hoàn tác; gửi `plan_upgraded`; giữ `ai_messages_used` cũ (tổng 40).
- [ ] **Hoàn lượt** khi admin ẩn plan Premium: `credit_refunded_at IS NULL` mới +1, ledger `refund`, thông báo `credit_refunded`; mỗi plan tối đa 1 lần; plan Standard không hoàn.
- [ ] **Webhook thanh toán idempotent**: verify HMAC + số tiền + `transaction_ref`; chỉ cộng lượt khi `UPDATE credit_orders ... WHERE status='pending'` trả `affected=1`; gọi lại không cộng lần hai; hoàn tiền → đơn `refunded` + ledger `adjust`.
- [ ] **Thưởng sao thành tựu**: sao là uy tín tích lũy không tiêu hao; mỗi mốc 10 sao cấp đúng 1 lượt qua `CreditService`, sự kiện mốc + ledger phải idempotent và cùng transaction với sự kiện cộng sao.
- [ ] **Duyệt thành viên Premium / thêm địa điểm**: trong transaction tạo ô chi phí trống cho thành viên mới / mọi thành viên active.
- [ ] **Lưu review có ảnh**: transaction khóa theo `location` để kiểm tra ≤10 ảnh.
- [ ] **AI KHÔNG tự ghi vào plan** (SPEC §10): mọi thay đổi route/địa điểm/chi phí dự tính phải đi qua proposal và được Trưởng nhóm xác nhận. Không đổi chi phí thực tế/chia tiền/thành viên/quyền plan và không gửi dữ liệu thành viên cho AI. Chặn xóa có chi phí thực tế/ô chia chi phí; hoàn tác chỉ khi dữ liệu chưa đổi sau khi áp dụng.
- [ ] Smart Plan chỉ lưu lịch trình mới vào `ai_drafts` sau thao tác lưu rõ ràng; không chỉnh plan hiện có. Địa điểm AI thêm phải ưu tiên danh bạ đã duyệt, nếu tìm OSM thì lấy kết quả Nominatim đã xác minh; tọa độ thủ công phải do Trưởng nhóm cung cấp trực tiếp.

---

## 8. Quy ước API (SPEC §11)

- REST JSON, prefix `/api/v1/...` (đích đến). **Trạng thái hiện tại: `/api` + envelope `status/message/data`** theo code cũ; giữ nguyên để không vỡ auth/frontend (deviation đã chấp thuận ở §15 SPEC). Endpoints mới nằm dưới `/api`.
- Thành công: `{"success":true,"data":...}`.
- Lỗi: `{"success":false,"error":{"code":"SNAKE_CASE_CODE","message":"tiếng Việt","fields":{"field":"lỗi"}}}`.
- HTTP: `200/201`, `400` validate, `401` chưa đăng nhập, `403` thiếu quyền, `404`, `409` xung đột (trùng/đã Premium), `422` validate, `429` hết hạn mức/rate limit.
- Mã lỗi nghiệp vụ: `NO_CREDITS`, `ALREADY_PREMIUM`, `AI_QUOTA_PLAN`, `AI_QUOTA_DAILY`, `AI_QUOTA_MONTHLY`, `AI_DISABLED_BUDGET`, `PHOTO_LIMIT_REACHED`, `INVALID_INVITE_CODE`, `LEADER_CANNOT_LEAVE`, `FORBIDDEN_NOT_LEADER`, `PAYMENT_PENDING`.
- Phân trang `?page=&per_page=`; id dạng số; thời gian ISO 8601; **DB lưu UTC** (đặt rõ chuẩn này theo yêu cầu SPEC §11).

---

## 9. Quy ước migration

- Mỗi migration **nhỏ, một mục đích**, có `up()` và `down()`; tên `YYYY-MM-DD-HHMMSS_MoTa.php` (đã chạy rồi thì **không sửa**, tạo migration mới).
- **Không drop** bảng/cột đang có, không ghi đè dữ liệu; chỉ expand → migrate → contract. Không chạy `down()` trên DB có dữ liệu.
- MySQL ≥ `8.0.16`, InnoDB, utf8mb4, `id BIGINT UNSIGNED AUTO_INCREMENT`; mọi bảng có `created_at`, bảng sửa được có `updated_at`.
- Migration mới phải test trên DB trống **và** clone DB hiện tại; snapshot `SHOW CREATE TABLE` + bảng `migrations` trước khi chạy.
- Xem `docs/AUDIT.md` §7 để biết thứ tự phụ thuộc FK và các điểm đang chặn.
- **Deviation Nhóm 1 (đã chấp thuận):** cột FK mới dùng `INT UNSIGNED` để khớp `users.id` / `plans.id` hiện tại; `id` của bảng mới vẫn `BIGINT UNSIGNED`. Việc mở rộng ID toàn hệ thống sang `BIGINT` làm riêng, không trộn vào migration nghiệp vụ.

---

## 10. Quy ước git

- Nhánh `feature/*` (ví dụ `feature/plan-members`), một nhánh cho một thay đổi; lấy `main` mới nhất trước khi bắt đầu.
- Commit nhỏ, mô tả rõ hành vi; một PR cho một việc; mô tả PR gồm: việc đã đổi, cách kiểm tra, file schema/API đã đụng.
- **Không commit** `.env`, mật khẩu, token, API key; dùng `.env.example` để mô tả biến.

---

## 11. Điều KHÔNG được làm (SPEC §14)

- Không UPDATE `users.premium_credits` ngoài `CreditService`; lượt thanh toán chỉ cộng sau xác thực webhook/đối soát, lượt thành tựu chỉ cộng khi đạt mốc sao và phải ghi ledger.
- Không để AI ghi dữ liệu plan khi chưa có xác nhận của TN; không gửi dữ liệu thành viên/bảng đóng tiền cho AI.
- Không cho thêm/sửa địa điểm công khai trực tiếp; địa điểm do người dùng cung cấp phải chờ admin duyệt; không chuyển quyền TN; không cho TN rời plan; không hạ cấp Premium.
- Không drop/ghi đè bảng hay dữ liệu đã có; không hard-code API key, tên model, giá gói.
- Không dựa vào frontend để kiểm tra quyền; không tự đổi tên enum/bảng/cột khác SPEC màไม่ ghi vào AGENTS.md và báo người dùng.

---

## 12. Bản đồ US → bảng & việc còn mở

| Nhóm | US | Bảng chính |
|---|---|---|
| Tài khoản/nhóm | 01–03 | users, auth_identities, verification_codes, plan_members |
| Plan mẫu | 04–06 | plans, plan_likes, plan_saves, plan_comments, plan_shares |
| Plan/route | 07–12 | plans, routes, location_items, locations, location_reviews |
| Chi phí | 13–17 | location_items, expense_shares |
| Quãng đường | 18 | location_items.distance_from_prev_m, duration_from_prev_min |
| Mini game | 19 | mini_games, mini_game_tags, affiliate_links |
| Lượt Premium | 20–23 | credit_orders, credit_ledger, users.premium_credits, plans.* |
| AI | 24–26 (27 để sau) | ai_* |
| Kiểm duyệt/thông báo | – | reports, notifications |

**Việc còn mở (SPEC §13):** nhà cung cấp QR ngân hàng (PayOS/SePay/…), bật ZaloPay hay không · công thức chi phí §8 cần review · giá gói cuối cùng, có dùng `goong` không · nơi lưu ảnh production (S3/Cloudinary) · đối chiếu đơn giá AI & điều khoản cache Maps trước go-live · session cookie vs JWT.

**Giả định đang dùng (đánh dấu GIẢ ĐỊNH theo SPEC):**
- **[GIẢ ĐỊNH]** session cookie httpOnly + CSRF (SPA cùng site); OAuth2 qua `league/oauth2-client`.
- **[GIẢ ĐỊNH]** ảnh: jpg/png/webp, ≤5 MB, đổi tên ngẫu nhiên; `StorageInterface` + `LocalStorage`; DB chỉ lưu URL tương đối.
- **[GIẢ ĐỊNH]** cổng QR: `MomoGateway` + `BankQrGateway` (PayOS/SePay chọn sau) + `MockGateway`; `zalopay` tắt bằng config.
- **[GIẢ ĐỊNH]** AI model mặc định `claude-haiku-5-5` (`AI_PROVIDER`, `AI_MODEL`, `AI_API_KEY`); qua `AiProviderInterface`.
- **[GIẢ ĐỊNH]** công thức chi phí §8, gom trong `ExpenseCalculator` + unit test; self-FK `expense_shares.covered_by_share_id`.
- **[GIẢ ĐỊNH]** DB lưu UTC (SPEC §11 bắt ghi rõ một chuẩn); hạn mức ngày của trợ lý AI trong plan theo `Asia/Ho_Chi_Minh`; Smart Plan dùng 5 lượt thành công trọn đời.
- **[GIẢ ĐỊNH]** đường dẫn interface/driver `backend/app/Libraries/` (SPEC chỉ nêu tên lớp, không nêu thư mục).
- US-27 (tóm tắt đánh giá bằng AI) để giai đoạn sau — **không làm bây giờ**.

**Xung đột tài liệu hiện có (cần thống nhất):** README/backend README dùng prefix `/api` và `docs/development/team-workflow.md` dùng envelope `status/message/data/errors` & nhánh `task/T0xx`; SPEC §11 quy định `/api/v1` + envelope `success/error`, AGENTS dùng `feature/*`. Ưu tiên SPEC cho đến khi team quyết khác.

---

## 13. Quy trình cho mỗi thay đổi

1. Đọc `docs/SPEC.md` + `AGENTS.md` trước khi sửa code; kiểm tra `docs/AUDIT.md` nếu đụng schema.
2. Nếu cần đổi tên bảng/cột/enum **khác SPEC**: cập nhật `docs/SPEC.md` **và** `AGENTS.md` **trong cùng commit**, đồng thời báo người dùng (SPEC §14).
3. Đụng route/controller → cập nhật contract API trong cùng PR; đụng schema → migration mới + ghi rõ lệnh `spark migrate`.
4. Chạy kiểm tra liên quan (`composer test`, `npm run lint`, `npm run build`) trước khi mở PR; không merge khi test fail.
