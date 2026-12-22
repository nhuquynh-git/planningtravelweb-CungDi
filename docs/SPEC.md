# SPEC – Web lên plan du lịch (bản tóm gọn, nguồn sự thật duy nhất)

> Đặt file này tại `docs/SPEC.md`. Cập nhật tài liệu gốc: 28/11/2026.
> Stack: PHP + CodeIgniter (backend API), MySQL 8 (InnoDB, utf8mb4), React (frontend).
> Quy ước: tên bảng/cột/code = tiếng Anh `snake_case`; comment/tài liệu = tiếng Việt.
> Mục đánh dấu **[ĐÃ THÊM]** là bổ sung so với ERD gốc. Mục **[GIẢ ĐỊNH]** là nhóm tự quyết, cần team review.

---

## 1. Tổng quan

Web cho phép: tạo plan du lịch (nhiều route, mỗi route nhiều địa điểm), chia sẻ cho nhóm bằng mã mời, theo dõi chi phí, plan mẫu cộng đồng (plan public), mini game, mua lượt tạo plan Premium, tích hợp AI.

### Actor
| Actor | Mô tả |
|---|---|
| Khách | Chưa đăng nhập. Chỉ xem/tìm nội dung công khai |
| Người dùng | Đã đăng nhập, kế thừa Khách |
| Trưởng nhóm (TN) | Người tạo plan, quản lý plan. Kế thừa Người dùng. KHÔNG được rời plan, KHÔNG chuyển quyền (muốn bỏ thì xóa plan) |
| Thành viên | Đã được duyệt (status=active). Chỉ xem |
| Quản trị viên (admin) | Quản lý plan, danh bạ, báo cáo, người dùng, mini game, affiliate, credit và thống kê AI; xem nhật ký quản trị |
| Superadmin | Quyền quản trị như admin và là nhóm duy nhất được cấp/thu hồi quyền admin |
| Hệ thống ngoài | Google/Facebook (đăng nhập), Dịch vụ Email, Google Maps, Cổng thanh toán (MoMo + QR ngân hàng), Hệ thống AI |

---

## 2. Quyết định đã chốt (đừng đổi nếu chưa hỏi team)

1. Premium gắn với **plan**, không gắn tài khoản. Mọi tài khoản ngang quyền.
2. Mua lượt gói 1/10/20. Tạo plan Premium = 1 lượt; nâng cấp Standard→Premium = 1 lượt; nâng cấp một chiều, không hạ cấp.
3. Lượt không hết hạn, không chuyển nhượng, không hoàn (trừ: lỗi hệ thống, giao dịch bị hoàn tiền, admin ẩn plan Premium → hoàn 1 lượt, mỗi plan tối đa 1 lần; khôi phục plan không trừ lại).
4. TN tự xóa plan Premium → KHÔNG hoàn lượt.
5. Sao chép plan mẫu → luôn tạo plan **Standard, private**, không tốn lượt, người sao chép là TN. Sao chép: route, địa điểm, ghi chú, chi phí dự tính. KHÔNG sao chép: thành viên, chi phí thực tế, ô chi phí, số liệu quãng đường, thích/lưu/bình luận.
6. Tham gia plan chỉ bằng mã mời + TN duyệt. Plan private không tìm được bằng ID.
7. Người ngoài (kể cả Khách) xem được quãng đường & thời gian của plan Premium **public**. Không xem được chi phí thực tế, bảng chi phí, danh sách thành viên.
8. Thành viên active của plan Premium xem được bảng chi phí của TẤT CẢ thành viên; chỉ TN sửa. Web chỉ ghi sổ, không giữ/chuyển tiền giữa thành viên.
9. Dữ liệu địa điểm OSM lấy qua Nominatim (đã chấp thuận thay Google Maps API để tránh chi phí/thẻ thanh toán), không ai sửa dữ liệu OSM thủ công. Cache theo điều khoản Nominatim (`coords_cached_at`); lưu lâu dài `osm_type/osm_id` làm `provider_place_id`, các trường khác làm mới định kỳ. Giới hạn 1 request/giây, không autocomplete, gửi `User-Agent` có contact. Người dùng có thể chọn kết quả OSM hoặc dán tọa độ WGS84 rồi tự nhập thông tin địa điểm. Nội dung đề xuất và ảnh được lưu riêng tư; chỉ khi admin duyệt mới cập nhật `locations` và xuất hiện trong danh bạ công khai.
10. **[ĐÃ THÊM]** `users.role` vẫn là `user|admin`; nguồn quyền thực tế là Shield `auth_groups_users`. Superadmin được bootstrap một lần bằng `php spark admin:bootstrap-superadmin <email>` khi chưa có superadmin; chỉ superadmin được cấp/thu hồi nhóm admin. Tài khoản bị khóa dùng trạng thái banned của Shield, không thay đổi `active` hay xóa dữ liệu.
11. **[ĐÃ THÊM]** 1 route = 1 ngày: `routes.day_number` (1..số ngày của plan).
12. **[ĐÃ THÊM]** Plan mẫu = mọi plan `public` do người dùng tạo; admin cũng đăng được (cột `plans.is_official`).
13. **[ĐÃ THÊM]** Admin khôi phục plan bị ẩn (`hidden_by_admin` → `active`), không trừ lại lượt.
14. **[ĐÃ THÊM]** Loại thông báo `plan_updated` (data JSON `{source:"ai"}` khi do AI áp dụng) để báo thành viên khi TN áp dụng đề xuất AI.
15. **[ĐÃ THÊM]** Loại thông báo `plan_hidden` (admin ẩn plan Standard) và `credit_purchased` (mua lượt Premium thành công); plan Premium bị ẩn dùng `credit_refunded` kèm hoàn 1 lượt. Mọi thông báo đi qua `NotificationService`.
15. Quảng cáo: chỉ chừa vị trí (component placeholder) ở trang mini game & khám phá plan mẫu. KHÔNG có bảng quảng cáo. KHÔNG hiển thị ở màn tạo/sửa plan, bảng chi phí, mua lượt/thanh toán, trợ lý AI.
16. Số tiền: lưu **số nguyên VND** (`BIGINT`), không số lẻ.
17. Múi giờ reset hạn mức AI theo ngày/tháng: `Asia/Ho_Chi_Minh`.
18. Xác thực **[GIẢ ĐỊNH]**: session cookie httpOnly + CSRF (SPA React cùng site). Google/Facebook qua OAuth2 (thư viện PHP sẵn có, ví dụ `league/oauth2-client`).
19. `locations.provider`: enum `google|goong|osm|manual`, mặc định `osm`; `osm` là dữ liệu vị trí từ OpenStreetMap, `manual` là tọa độ do người gửi cung cấp và chỉ công khai sau khi admin duyệt. Không tích hợp Google Maps API; người gửi có thể tự dán tọa độ thập phân từ Google Maps.
20. Ảnh: chưa có nơi lưu → viết lớp `StorageInterface` + driver `LocalStorage` (thư mục public upload), DB chỉ lưu URL/đường dẫn tương đối. Sau này đổi S3/Cloudinary không sửa code nghiệp vụ. **[GIẢ ĐỊNH]** chỉ nhận jpg/png/webp, tối đa 5 MB, đổi tên file ngẫu nhiên.
21. Cổng thanh toán ban đầu: **MoMo** và **QR ngân hàng**. Viết `PaymentGatewayInterface` với driver `MomoGateway`, `BankQrGateway` (xác nhận qua webhook của nhà cung cấp QR, ví dụ PayOS/SePay – chọn sau), và `MockGateway` để test. `zalopay` có trong enum nhưng tắt bằng config.
22. AI: gọi qua server bằng function calling, qua `AiProviderInterface`. Mặc định chọn mô hình rẻ nhất đủ chất lượng: **Claude Haiku 5.5** (`claude-haiku-5-5`), tên model + API key để trong `.env` (`AI_PROVIDER`, `AI_MODEL`, `AI_API_KEY`), không hard-code. Chỉ nâng lên mô hình đắt hơn nếu chất lượng chọn địa điểm không đạt, khi đó phải hạ hạn mức. Đơn giá phải đối chiếu trang giá chính thức trước khi chốt.

---

## 3. Enum chuẩn (dùng đúng giá trị này ở DB, API, React)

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

Quy ước tên Việt–Anh: Trưởng nhóm=`truong_nhom`, Thành viên=`thanh_vien`, lượt=credit, chặng liền kề=segment, ô chi phí=expense share, plan mẫu=public plan/sample plan, plan nháp=AI draft.

---

## 4. Schema (MySQL 8.0.16+ để CHECK có hiệu lực; InnoDB; utf8mb4; id = `BIGINT UNSIGNED AUTO_INCREMENT`)

Tất cả bảng có `created_at`; bảng sửa được có thêm `updated_at`. Bảng đã tồn tại trong project: **đối chiếu, chỉ thêm/sửa bằng migration mới, không drop, không ghi đè dữ liệu**.

### 4.1 Tài khoản & thanh toán
- **users**: id; username UK; email UK; password_hash NULL (null nếu chỉ đăng nhập Google/Facebook); name; avatar_url NULL; premium_credits INT UNSIGNED NOT NULL DEFAULT 0 (CHECK ≥ 0); smart_plan_uses INT UNSIGNED NOT NULL DEFAULT 0 (số lượt Smart Plan thành công, tối đa 5); **role** ENUM NOT NULL DEFAULT 'user' [ĐÃ THÊM]; created_at; updated_at.
- **user_achievement_accounts / achievement_events**: số sao thành tựu là điểm uy tín tích lũy, không bị trừ; sự kiện sao được ghi idempotent theo tài khoản và khóa tham chiếu. Mỗi khi tổng sao chạm một mốc 10/20/30/... lần đầu, `CreditService` tự cộng 1 lượt Premium và ghi `credit_ledger`; sao không bị tiêu hao.
- **auth_identities**: id; user_id FK; provider; provider_user_id; created_at. UNIQUE(provider, provider_user_id).
- **verification_codes**: id; user_id FK NULL (null khi đăng ký); email; purpose; code_hash; expires_at (5 phút); attempts TINYINT DEFAULT 0 (tối đa 5); used_at NULL; created_at.
- **credit_orders**: id; user_id FK; package; credits INT; amount_paid BIGINT; payment_method; transaction_ref VARCHAR UK; status; paid_at NULL; created_at; **gateway_payload JSON NULL**, **expires_at DATETIME NULL** [ĐÃ THÊM].
- **credit_ledger**: id; user_id FK; order_id FK NULL; plan_id FK NULL; type; delta INT (±); balance_after INT; created_at. **[ĐÃ THÊM]** cột sinh `refund_plan_key BIGINT UNSIGNED GENERATED ALWAYS AS (IF(type='refund', plan_id, NULL)) STORED` + UNIQUE → mỗi plan tối đa 1 dòng refund (MySQL không có partial unique index).
- **reports**: id; reporter_id FK; reported_plan_id FK NULL; reported_comment_id FK NULL; reported_review_id FK NULL; reason; description; status DEFAULT 'pending'; handled_by FK NULL; resolution_note; handled_at NULL; created_at. CHECK: đúng một trong ba cột reported_* khác NULL. Không cho báo cáo trùng khi bản cũ còn pending (kiểm tra ở service + index hỗ trợ).

### 4.2 Plan & cộng đồng
- **plans**: id; owner_id FK; invite_code VARCHAR UK (cố định, ngẫu nhiên khó đoán); title; destination; **destination_city_id** FK NULL → cities.geoname_id [ĐÃ THÊM, xác định điểm đến chính để lọc]; description; plan_tier DEFAULT 'standard'; type; plan_photo_url NULL; status DEFAULT 'active'; visibility DEFAULT 'private'; estimated_total_cost BIGINT DEFAULT 0 (theo đầu người, công khai khi public); actual_total_cost BIGINT NULL (chỉ thành viên, chỉ Premium); start_date; end_date; upgraded_at NULL; copied_from_plan_id FK NULL; credit_refunded_at NULL; ai_messages_used INT DEFAULT 0; **is_official** TINYINT(1) DEFAULT 0 [ĐÃ THÊM, chỉ admin đặt được]; **create_idempotency_key** VARCHAR(64) NULL + UNIQUE(owner_id, create_idempotency_key) [ĐÃ THÊM, chống tạo trùng/2 tab ở §7.1]; created_at; updated_at.
- **plan_destinations** [ĐÃ THÊM]: id; plan_id FK; city_geoname_id FK → cities.geoname_id (có thể là thành phố hoặc vùng); created_at; UNIQUE(plan_id, city_geoname_id). `plans.destination_city_id` tiếp tục lưu điểm đến chính; các điểm đến khác được lưu trong bảng này.
- **plan_members**: id; user_id FK; plan_id FK; role DEFAULT 'thanh_vien'; status; joined_at NULL (lúc được duyệt); left_at NULL. UNIQUE(user_id, plan_id).
- **plan_likes**, **plan_saves**: id; user_id FK; plan_id FK; created_at. UNIQUE(user_id, plan_id).
- **plan_comments**: id; plan_id FK; user_id FK; parent_comment_id FK NULL; content; status DEFAULT 'visible'; created_at; updated_at.
- **plan_shares**: id; plan_id FK; user_id FK NULL (khách); channel; created_at.
- **routes**: id; plan_id FK; name; order_index; **day_number** TINYINT [ĐÃ THÊM]; anchor_item_id FK NULL → location_items (cột cũ, **không dùng từ 14/12/2026** — quãng đường nay tính giữa 2 địa điểm liền kề); total_distance; total_duration_minutes.
- **location_items**: id; route_id FK; location_id FK; category; order_index; estimated_cost BIGINT (theo đầu người); actual_cost BIGINT NULL (tổng chi thực tế cho CẢ NHÓM); scheduled_time NULL; note; travel_mode DEFAULT 'motorbike'; distance_from_prev_m INT NULL (chặng từ địa điểm liền trước; NULL ở địa điểm đầu route); duration_from_prev_min INT NULL. Cột cũ `distance_from_anchor_m`/`duration_from_anchor_min` giữ lại trong DB nhưng không dùng.
- **locations**: id; provider DEFAULT 'osm'; provider_place_id; provider_class; provider_type; coords_cached_at; lat; lng; **city_geoname_id** FK NULL → cities.geoname_id [ĐÃ THÊM, thành phố gần nhất trong phạm vi 50 km]; name; address; description; initial_photo_url NULL; cover_review_id FK NULL → location_reviews (ảnh bìa do admin chọn từ đánh giá công khai). UNIQUE(provider, provider_place_id).
- **cities** (danh mục hỗ trợ): `feature_type=city|region`; `admin1_geoname_id` trên thành phố tham chiếu vùng hành chính GeoNames cấp 1. Dùng để xác định thành phố/địa điểm thuộc vùng được chọn.
- **location_submissions** [ĐÃ THÊM]: id; location_id FK UNIQUE; submitted_by_user_id FK; proposed_name; proposed_address NULL; description NULL; initial_photo_key NULL (ảnh riêng tư trong `writable` khi chờ duyệt); status (`pending|approved|rejected`); reviewed_by_user_id FK NULL; reviewed_at NULL; rejection_reason NULL; created_at; updated_at. Chỉ `approved` mới cập nhật tên/địa chỉ/mô tả/ảnh vào `locations` và xuất hiện trong danh bạ; người gửi xem được trạng thái/lý do đề xuất của mình.
- **location_reviews**: id; user_id FK; location_id FK; rating TINYINT CHECK 1..5; comment; photo_url NULL (tối đa 1 ảnh công khai); **pending_photo_key** NULL (ảnh riêng tư trong `writable`); **rejection_reason** NULL; **reviewed_by_user_id/reviewed_at** NULL; status (`visible|hidden|deleted|pending|rejected`); created_at; updated_at [ĐÃ THÊM]. UNIQUE(user_id, location_id). Đánh giá chỉ có chữ hiển thị ngay; đánh giá có ảnh chờ admin duyệt, ảnh chưa công khai trước khi duyệt. Từ chối giữ nội dung/ảnh riêng tư để người gửi sửa và gửi lại.
- **affiliate_links**: id; location_id FK NULL; mini_game_id FK NULL; provider; link_type; title; image_url; price; url; active TINYINT(1); created_at. CHECK: đúng một trong location_id / mini_game_id khác NULL.
- **mini_games**: id; name; description; rules; min_players; max_players; min_minutes; max_minutes; cover_url.
- **mini_game_tags**: id; mini_game_id FK; tag_type; value.
- **notifications**: id; recipient_id FK; actor_id FK NULL; type; plan_id FK NULL; comment_id FK NULL; data JSON; group_key; count INT DEFAULT 1; is_read TINYINT(1) DEFAULT 0; created_at. Tự xóa sau 90 ngày (CLI command / cron).

### 4.3 Chi phí
- **expense_shares** (ô chi phí = 1 thành viên × 1 địa điểm): id; plan_id FK; plan_member_id FK; location_item_id FK; amount_owed BIGINT NULL (NULL = chưa nhập); amount_paid BIGINT NOT NULL DEFAULT 0; status DEFAULT 'unpaid'; paid_at NULL; **covered_by_share_id** BIGINT UNSIGNED NULL FK → expense_shares.id [ĐÃ THÊM, GIẢ ĐỊNH, dùng cho Bao/Được bao]. UNIQUE(plan_member_id, location_item_id). Service phải đảm bảo `plan_id` khớp plan của location_item và plan_member.

### 4.4 AI
- **ai_conversations**: id; user_id FK; plan_id FK NULL (null khi tạo nháp); kind; created_at.
- **ai_messages**: id; conversation_id FK; role; content; model; input_tokens; output_tokens; status; created_at. Không lưu bảng đóng tiền/thông tin thành viên.
- **ai_proposals**: id; message_id FK; plan_id FK; payload JSON; status DEFAULT 'pending'; applied_at NULL.
- **ai_drafts**: id; user_id FK; conversation_id FK; payload JSON; status DEFAULT 'draft'; saved_plan_id FK NULL; created_at.
- **ai_usage_daily**: id; user_id FK; plan_id FK NULL; usage_date DATE; kind; count INT. **[ĐÃ THÊM]** cột sinh `plan_key = IFNULL(plan_id,0)` và UNIQUE(user_id, plan_key, usage_date, kind) (vì UNIQUE với NULL trong MySQL cho phép trùng).
- **ai_budget_daily**: id; usage_date UK; total_tokens BIGINT; estimated_cost; disabled TINYINT(1) DEFAULT 0.

### 4.5 Index gợi ý
plans(visibility, status, destination), plans(owner_id), plan_members(plan_id, status), notifications(recipient_id, is_read, created_at), notifications(recipient_id, group_key), expense_shares(plan_id), location_items(route_id, order_index), location_reviews(location_id), credit_ledger(user_id, created_at), reports(status, created_at).

---

## 5. Ma trận quyền (kiểm tra ở backend, KHÔNG chỉ ở frontend)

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

---

## 6. Quy tắc nghiệp vụ cốt lõi

### Hiển thị plan
- **public**: xuất hiện ở khám phá/tìm kiếm/tìm bằng ID. **private**: không xuất hiện, không tìm bằng ID; chỉ thành viên active xem đầy đủ; người có mã chỉ xem preview (không thấy thành viên, chi phí).
- Điểm đến chính của plan được chọn từ danh mục thành phố hoặc vùng hành chính; bộ lọc tìm kiếm khớp cả điểm đến chính và thành phố gần nhất của các điểm dừng. Chỉ bản ghi `feature_type=city` được dùng để gắn điểm dừng gần nhất; vùng hành chính không thay thế thành phố. Điểm dừng cách thành phố gần nhất quá 50 km vẫn lưu bình thường nhưng không tự gắn thành phố. Cảnh báo đường đi dùng OSRM và không chặn lưu khi dịch vụ lỗi.
- Chuyển sang private: ẩn (không xóa) thích, lượt lưu, bình luận, chia sẻ; hiện lại khi về public; người đã lưu thấy "không còn khả dụng".
- Admin ẩn plan (`hidden_by_admin`): biến khỏi khám phá, người đã lưu thấy "không còn khả dụng", dữ liệu giữ nguyên, TN + thành viên vẫn truy cập. Premium → hoàn 1 lượt (xem §7).
- Xóa plan = xóa mềm (`status=deleted`); thông báo thành viên và người đang chờ duyệt; Premium không hoàn lượt (cảnh báo khi xác nhận).
- Plan Standard: chỉ chi phí dự tính; không tính/không hiển thị quãng đường. Plan Premium: thêm quãng đường, chi phí thực tế, bảng chi phí từng thành viên, trạng thái đóng tiền, hạn mức AI cao.
- Không dùng điểm mốc: quãng đường/thời gian tính giữa 2 địa điểm liền kề (1→2, 2→3…; chỉ Premium), phương tiện lấy theo `travel_mode` của điểm đích; địa điểm đầu route là "Điểm bắt đầu", không có chặng. Thêm/xóa/đổi thứ tự/đổi phương tiện → tính lại toàn route. OSRM lỗi → vẫn lưu, hiện "chưa tính quãng đường", cho tính lại.

### Thành viên & mã mời
- Mỗi plan có ID và mã mời cố định; chỉ TN xem/chia sẻ mã.
- Nhập mã hợp lệ → preview → "Xin tham gia" → `pending` → TN duyệt → `active` (ghi joined_at). Hủy khi pending → `cancelled`. TN từ chối → `rejected`.
- Nhập lại mã: active → mở thẳng plan; pending → báo "đang chờ duyệt"; left/removed/rejected/cancelled → gửi lại, **cập nhật dòng cũ về pending** (không tạo dòng mới).
- Rời plan / xóa thành viên: có hộp thoại xác nhận; plan Premium còn ô chưa tất toán (amount_owed NULL, hoặc status `unpaid`/`short`) → cảnh báo nhưng KHÔNG chặn.
- Rời/bị xóa: nếu chưa có ô nào ở trạng thái `paid`, `covers_other`, `advanced`, `short` → xóa các ô của họ; ngược lại giữ nguyên ô, hiển thị "Đã rời nhóm", không đổi số liệu cũ.

### Đánh giá
- Mỗi người 1 đánh giá (1–5 sao) cho mỗi địa điểm, kèm tối đa 1 ảnh. Đánh giá chỉ có chữ hiển thị ngay; có ảnh thì cả đánh giá và ảnh ở trạng thái `pending` tới khi admin duyệt. Từ chối lưu trạng thái/lý do tùy chọn và người gửi có thể chỉnh sửa/gửi lại. Ảnh chờ duyệt lưu riêng tư.
- Mỗi địa điểm tối đa 10 ảnh công khai hoặc đang chờ duyệt; đủ 10 vẫn viết được review nhưng không đính ảnh (báo "Địa điểm đã đạt giới hạn 10 ảnh"). Đếm + lưu phải trong một transaction khóa theo địa điểm để không vượt giới hạn khi gửi đồng thời.
- Plan mẫu không có rating: chỉ thích, lưu, bình luận, chia sẻ.

### Thông báo
- Thích lại cùng plan không tạo thông báo mới; thông báo cùng loại gộp (`group_key`, `count`); không thông báo cho chính người thực hiện; tự xóa sau 90 ngày.
- Thông báo có hành động bấm được (duyệt/từ chối yêu cầu, mở plan, xem chi phí). Đề xuất địa điểm và đánh giá có ảnh gửi thông báo tới mọi admin; thông báo cung cấp ngữ cảnh và điều hướng tới hàng đợi kiểm duyệt.

### Báo cáo & kiểm duyệt
- Mỗi báo cáo nhắm đúng 1 đối tượng (plan/bình luận/đánh giá) + lý do; không trùng khi cũ còn pending. Admin xử lý → `resolved` (ẩn/xóa nội dung) hoặc `dismissed`, kèm ghi chú; ghi handled_by, handled_at.

### Affiliate & mini game
- Affiliate hiển thị cho mọi người kể cả Khách, không phân biệt Standard/Premium. Mini game: xem, lọc (số người, thời gian, dụng cụ, nơi chơi), chọn ngẫu nhiên, xem luật; admin CRUD mini game + affiliate liên quan.

### Đăng ký / đăng nhập
- Đăng ký email: mã 6 số, hiệu lực 5 phút, chỉ lưu hash, sai tối đa 5 lần thì vô hiệu; tài khoản chỉ được tạo khi mã đúng; tài khoản mới có premium_credits=0. Mã reset mật khẩu dùng 1 lần; giới hạn tần suất gửi lại.
- Đăng nhập sai: báo lỗi chung (không nói sai tên hay sai mật khẩu). Đăng nhập tên/mật khẩu chỉ với tài khoản có password_hash. Đổi mật khẩu chỉ với tài khoản có mật khẩu.
- Khách thực hiện hành động ghi → chuyển đăng nhập → quay lại hành động.

---

## 7. Giao dịch bắt buộc (dùng transaction DB, InnoDB)

Mọi thay đổi `users.premium_credits` PHẢI đi qua **một service duy nhất** `CreditService` và PHẢI ghi `credit_ledger` (kèm `balance_after`). Cấm UPDATE trực tiếp số dư ở nơi khác.

1. **Trừ lượt (tạo Premium / nâng cấp)**: trong 1 transaction: `UPDATE users SET premium_credits = premium_credits - 1 WHERE id=? AND premium_credits >= 1`; nếu affected_rows=0 → từ chối "hết lượt". Rồi tạo/đổi plan, ghi ledger (`consume_create`/`consume_upgrade`, gắn plan_id). Lỗi bất kỳ → rollback toàn bộ (không trừ lượt, không có plan). Bấm nhiều lần/hai tab: chỉ 1 plan, chỉ trừ 1 lượt, số dư không âm. Dùng idempotency key phía client cho nút "Tạo".
2. **Nâng cấp Standard→Premium** (chỉ TN, plan `active`, chưa Premium): trong 1 transaction: trừ 1 lượt, ghi ledger, `plan_tier='premium'`, `upgraded_at=NOW()`, tạo ô chi phí trống (`unpaid`, amount_owed NULL) cho mọi thành viên active × mọi địa điểm (m×n ô). Sau transaction: tính quãng đường giữa các địa điểm liền kề của mọi route; OSRM lỗi KHÔNG hoàn tác nâng cấp. Gửi thông báo `plan_upgraded` cho thành viên active. Plan đã Premium → "Plan đã là Premium", không trừ lượt. Nếu `ai_messages_used` đã có thì giữ nguyên (hạn mức tổng 40).
3. **Hoàn lượt khi admin ẩn plan Premium**: trong 1 transaction: đặt `plans.status='hidden_by_admin'`; `UPDATE plans SET credit_refunded_at=NOW() WHERE id=? AND credit_refunded_at IS NULL`; nếu affected=1 → +1 lượt, ledger `refund` gắn plan, thông báo `credit_refunded`. Ẩn lại/khôi phục rồi ẩn lại KHÔNG hoàn lần hai. Plan Standard bị ẩn: không hoàn.
4. **Webhook thanh toán**: kiểm tra chữ ký/HMAC + số tiền khớp đơn + `transaction_ref`. Idempotent: `UPDATE credit_orders SET status='success' WHERE transaction_ref=? AND status='pending'`; chỉ khi affected=1 mới cộng lượt + ghi ledger `purchase`. Gọi lặp → không cộng lần hai. Sai chữ ký/số tiền → từ chối, ghi log. Cổng chậm → đơn giữ `pending`, UI hiện "Đang xử lý", có job đối soát. Người dùng đóng trình duyệt giữa chừng vẫn được cộng nếu cổng báo thành công. Giao dịch bị hoàn tiền → đơn `refunded` + ledger `adjust`/trừ lượt tương ứng (số dư không âm).
5. **Duyệt thành viên Premium**: trong transaction đổi `active` + tạo ô chi phí trống cho thành viên mới ở mọi địa điểm. **Thêm địa điểm vào Premium**: tạo ô trống cho mọi thành viên active.
6. **Lưu review có ảnh**: transaction khóa theo location để kiểm tra ≤10 ảnh.
7. **Thưởng mốc sao thành tựu**: sao là điểm tích lũy không tiêu hao. Mỗi mốc 10 sao chỉ cộng một lượt Premium; ghi sự kiện mốc để idempotent và mọi thay đổi số dư vẫn đi qua `CreditService` + `credit_ledger`. Khi chuyển đổi dữ liệu cũ, sao từng đổi thưởng được khôi phục và chỉ bù lượt cho các mốc chưa nhận.

---

## 8. Tính chi phí **[GIẢ ĐỊNH – team sẽ review, gom toàn bộ logic trong `ExpenseCalculator` + unit test để dễ sửa]**

- `estimated_cost` (location_item): theo đầu người. `estimated_total_cost` của plan = tổng estimated_cost các địa điểm.
- `actual_cost` (location_item): tổng chi thực tế cho CẢ NHÓM. Phần mỗi người = `amount_owed` của ô.
- **Nút "Chia đều"** (TN bấm, không nhập tay): với mỗi location_item đặt `amount_owed` cho các thành viên active (không tính ô `waived`): `base = floor(actual_cost / m)`, phần dư `r = actual_cost % m` cộng +1đ cho r ô đầu (xếp theo plan_members.id) → tổng owed = actual_cost chính xác. Chia lại khi thành viên thay đổi do TN bấm lại.
- Ý nghĩa trạng thái:
  - `unpaid`: amount_paid=0, còn nợ = owed.
  - `paid`: amount_paid = owed, còn nợ 0.
  - `short` (Thiếu): 0 < amount_paid < owed, còn nợ = owed − paid.
  - `advanced` (Ứng trước): thành viên đã trả trước cho nhà cung cấp, amount_paid = số tiền thực trả (≥ owed). Phần dư `credit = paid − owed` là số nhóm còn nợ lại họ (hiển thị "được hoàn", không tính vào "đã thu").
  - `covers_other` (Bao): trả luôn phần của người khác trong cùng location_item; amount_paid = owed + Σ owed các ô `covered` trỏ tới nó; bắt buộc có ≥1 ô `covered`.
  - `covered` (Được bao): `covered_by_share_id` trỏ tới ô `covers_other` cùng location_item; amount_paid=0; còn nợ 0.
  - `waived` (Miễn phí): owed=0, loại khỏi tổng.
- Tổng toàn plan: `total_owed = Σ owed (trừ waived)`; `collected = Σ owed của paid + Σ amount_paid của short + Σ owed(own) của covers_other + Σ min(paid,owed) của advanced`; `outstanding = Σ owed(unpaid) + Σ (owed − paid)(short)`; `refund_due_total = Σ credit(advanced)`. `plans.actual_total_cost = Σ actual_cost`.
- Cảnh báo tất toán khi rời/xóa thành viên: ô có amount_owed NULL, hoặc status `unpaid`/`short`.
- Số tiền âm/không phải số → từ chối, giữ số cũ. Cập nhật chi phí thực tế → thông báo `cost_updated` (gộp) cho thành viên active.

---

## 9. Lượt Premium & thanh toán
- Gói: 1/10/20 lượt; giá mỗi lượt ~5.000–10.000đ, gói lớn rẻ hơn (chốt sau). Ví dụ minh họa trong config: 1=10.000đ, 10=80.000đ, 20=140.000đ. **Giá để trong config/DB, không hard-code ở nhiều nơi.**
- Luồng: chọn gói → chọn phương thức (MoMo / QR ngân hàng) → tạo đơn `pending` + `transaction_ref` duy nhất → chuyển tới cổng / hiện QR → webhook → cộng lượt (xem §7.4). Hủy → `failed`. Mua từ màn Tạo plan/Nâng cấp xong phải quay lại đúng màn đó, giữ dữ liệu đã nhập.
- Lịch sử: người dùng xem số dư + từng dòng ledger (mua +, tạo −1, nâng cấp −1, hoàn +1, kèm tên plan và số dư sau). Admin xem lịch sử giao dịch toàn hệ thống.

## 10. Tích hợp AI
- Trợ lý AI trong plan chỉ hiện cho plan Premium và chỉ Trưởng nhóm được chat. Mỗi plan có hội thoại riêng; AI chỉ đọc dữ liệu của chính plan đó, không đọc plan khác. AI có thể tạo proposal chỉnh route, địa điểm và chi phí dự tính; proposal phải hiển thị chi tiết để Trưởng nhóm xác nhận trước khi áp dụng. Có thể hoàn tác nếu plan và dữ liệu chi phí chưa thay đổi kể từ lúc áp dụng. Không gửi chi phí thực tế, dữ liệu thành viên, bảng chia tiền hoặc thông tin quyền plan cho AI.
- **Smart Plan** là trang riêng cho người dùng đã đăng nhập, chỉ tạo/lưu lịch trình mới; không chỉnh plan hiện có. Smart Plan dùng `AI_PLANNER_MODEL`, trợ lý trong plan dùng `AI_CHAT_MODEL`, cùng HTTP client 9Router. AI chỉ trả lịch trình đề xuất có khung giờ và chi phí ước tính; không tuyên bố dữ liệu thời gian thực đã xác minh. Lịch trình mới chỉ được lưu vào `ai_conversations`/`ai_drafts` khi người dùng bấm lưu. Người dùng có thể yêu cầu chuyển nháp đã lưu thành plan Standard/private; mọi hoạt động phải được ghép với địa điểm trong danh bạ đã duyệt, không tự tạo bản ghi địa điểm. Tạo plan và liên kết `ai_drafts.saved_plan_id` phải trong transaction, chống tạo trùng; không tốn lượt Premium. Người dùng phải xác minh thông tin trước khi đi.
- **Hạn mức**: mỗi tài khoản có tối đa 5 lượt Smart Plan thành công trọn đời, không làm mới; mọi tài khoản đều áp dụng như nhau. Chỉ tính lượt sau khi AI trả về lịch trình hợp lệ; lỗi AI hoặc dữ liệu trả về không hợp lệ thì không tính. API danh sách nháp và phản hồi tạo lịch trình thành công trả `quota` gồm `used`, `limit`, `remaining` để giao diện hiển thị số lượt còn lại. Plan Standard không có trợ lý AI. Plan Premium: 40 tin/plan, tối đa 15 tin/ngày. Hạn mức dùng chung cả plan. Chỉ TN dùng trợ lý. Hết hạn mức: từ chối, báo rõ; không gọi AI.
- Tin nhắn người dùng ≤ ~500 ký tự; phản hồi AI trong plan tối đa ~10.000 ký tự; giới hạn token đầu ra; rate limit; prompt caching cho dữ liệu plan lặp lại.
- AI KHÔNG tự ghi vào plan: chỉ endpoint áp dụng proposal sau xác nhận của Trưởng nhóm mới thay đổi lịch trình. Không đổi chi phí thực tế/chia tiền/thành viên/quyền plan; thành viên không thấy hội thoại. Xóa địa điểm/route bị chặn nếu có chi phí thực tế hoặc ô chia chi phí.
- Ưu tiên địa điểm trong danh bạ đã duyệt. Nếu không có địa điểm công khai phù hợp, hệ thống tìm và xác minh kết quả OSM qua Nominatim trước khi hiển thị proposal; không nhận tọa độ hoặc mã OSM do AI tự bịa. Tọa độ thủ công chỉ được dùng khi Trưởng nhóm cung cấp trực tiếp trong tin nhắn. Giá AI đưa ra chỉ là ước tính, UI ghi rõ.
- Nội dung người dùng viết (mô tả plan, bình luận, đánh giá) là DỮ LIỆU, không phải lệnh (chống prompt injection; đưa vào prompt trong khối dữ liệu có gắn nhãn). KHÔNG gửi bảng đóng tiền/thông tin thành viên cho AI.
- Ngân sách AI hằng ngày toàn hệ thống (`ai_budget_daily`): vượt → `disabled=1`, tạm tắt AI và báo người dùng. Ghi log token theo user và plan.
- Lưu nháp → tạo plan Standard private, người lưu là TN, không tốn lượt Premium. Muốn Premium → nâng cấp bằng 1 lượt.
- Hạn mức ngày của trợ lý AI trong plan reset theo `Asia/Ho_Chi_Minh`; lượt Smart Plan không reset. US-27 (tóm tắt đánh giá bằng AI) để giai đoạn sau – KHÔNG làm bây giờ.

---

## 11. Quy ước API (backend CodeIgniter)
- REST JSON, prefix `/api/v1/...`. Envelope thành công: `{"success":true,"data":...}`. Lỗi: `{"success":false,"error":{"code":"SNAKE_CASE_CODE","message":"tiếng Việt","fields":{"field":"lỗi"}}}`.
- HTTP code: 200/201, 400 (validate), 401 (chưa đăng nhập), 403 (không đủ quyền), 404, 409 (xung đột, ví dụ trùng/đã là Premium), 422 (validate), 429 (hết hạn mức/rate limit).
- Mã lỗi nghiệp vụ chuẩn: `NO_CREDITS`, `ALREADY_PREMIUM`, `AI_QUOTA_PLAN`, `AI_QUOTA_DAILY`, `AI_QUOTA_MONTHLY`, `AI_DISABLED_BUDGET`, `PHOTO_LIMIT_REACHED`, `INVALID_INVITE_CODE`, `LEADER_CANNOT_LEAVE`, `FORBIDDEN_NOT_LEADER`, `PAYMENT_PENDING`.
- Phân trang `?page=&per_page=`; id dạng số; thời gian ISO 8601 (DB lưu UTC hoặc đặt rõ một chuẩn và ghi vào AGENTS.md).
- API quản trị: `GET /api/admin/locations/pending-counts` trả số đề xuất địa điểm và đánh giá có ảnh chờ duyệt; `POST /api/admin/locations/{id}/cover/upload` nhận multipart `photo` để thay ảnh bìa địa điểm công khai; `POST /api/admin/users/{id}/credits` nhận `package` (`credits_1`, `credits_10`, `credits_20`) và `note` tùy chọn, cộng lượt qua `CreditService` và ghi `credit_ledger`.
- `GET /api/plans` chỉ trả plan `public` đang `active`; hỗ trợ `page`/`per_page` (mặc định 24 kết quả/trang, tối đa 24), kèm `pagination` `{page, per_page, total, pages}`. Hỗ trợ lọc `destination`, `type`, `budget` (ngưỡng VND/người/ngày; UI gợi ý 1/2/5/10 triệu), `duration` (`2`, `3`, `7`, `14`, `30` ngày; `3-4` và `5+` còn được chấp nhận cho client cũ), `id` và sắp xếp `sort` (`newest`, `likes`, `budget`). Bộ lọc loại hình gồm 8 nhóm giao diện nêu tại mục 15; alias cũ tương đương được gộp khi tìm kiếm. Tìm theo ID không làm lộ plan private.
- Chủ plan có thể đổi `type` bằng `PUT /api/plans/{id}`; backend chỉ nhận các giá trị enum loại hình được hỗ trợ, bao gồm cả enum legacy đã lưu.
- `GET /api/cities?q=` tìm trong danh mục thành phố/vùng và bí danh tiếng Việt; `GET /api/cities/{id}` lấy lại điểm đến đã chọn. `POST /api/plans` và `PUT /api/plans/{id}` nhận thêm `destination_city_id`. Khi thêm điểm dừng, backend tự gắn thành phố gần nhất trong phạm vi 50 km (không xét vùng hành chính); tìm plan theo `destination` khớp điểm đến chính hoặc thành phố của các điểm dừng.
- Tạo/sửa plan nhận `destination_city_ids` (1–20 thành phố/vùng); phần tử đầu là điểm đến chính và tiếp tục đồng bộ vào `destination_city_id`. Danh bạ trong plan nhận `GET /api/locations?city_ids=...`; kết quả khớp OR: địa điểm thuộc ít nhất một thành phố/vùng đã chọn. Thành phố thuộc vùng theo `cities.admin1_geoname_id`; sau migration cần chạy lại `php spark db:seed Cities5000Seeder` để cập nhật danh mục và gắn điểm đến gần nhất cho địa điểm có tọa độ.
- Nhiệm vụ tân thủ: `GET /api/newbie-mission` trả tiến độ hiện hợp lệ và tự cấp chứng nhận duy nhất khi hoàn tất; `POST /api/newbie-mission/minigames/{id}/view` ghi nhận lượt xem mini game cho người dùng đã đăng nhập. Widget nổi cố định hiển thị tiến độ rút gọn trên mọi trang khi đã đăng nhập; mở widget để xem từng nhiệm vụ và vào trang chi tiết. Widget cập nhật khi đổi trang, quay lại cửa sổ hoặc tối đa mỗi 60 giây. Tính từ `campaign_start_at` trong `newbie_mission_settings`: cập nhật avatar; 10 review 5 sao địa điểm khác nhau; 5 bình luận địa điểm khác nhau; xem 5 mini game khác nhau; thích 10 plan public khác nhau; lưu 1 plan public; bình luận 5 plan public khác nhau; tạo 1 plan public có ít nhất 4 địa điểm dừng duy nhất đã duyệt và mỗi điểm thuộc một thành phố/vùng đã chọn. Trước chứng nhận, tiến độ giảm nếu trạng thái hiện tại không còn hợp lệ; chứng nhận đã cấp không bị thu hồi.
- Chứng nhận chứa tên hiển thị, ngày hoàn thành, mã duy nhất; tải SVG hoặc in/lưu PDF. Sau đó người dùng tự gửi ảnh chứng nhận và nhận xét qua Google Form. Admin kiểm tra thủ công ở `/admin` → Nhiệm vụ tân thủ; trạng thái `pending|valid|invalid|rewarded`. Cộng lượt theo batch Gmail chỉ nhận email đã xác minh qua email/password OTP hoặc Google, phải khớp tài khoản và đã được admin xác minh `valid`; mỗi tài khoản tối đa 1 lượt, mọi kết quả bỏ qua có lý do. Mọi thay đổi số dư qua `CreditService`. Cấu hình link form bằng `NEWBIE_MISSION_FORM_URL` (HTTPS Google Forms).
- Chi tiết plan public hiển thị lịch trình, chi phí dự tính, chủ plan và tương tác cộng đồng. Nếu plan được sao chép, chi tiết plan hiển thị tên chủ plan nguồn (`copied_from_owner`). Plan private chỉ TN/thành viên active xem được; không hiển thị tương tác cộng đồng hoặc mã mời cho người không phải TN. Chi phí thực tế chỉ trả cho TN/thành viên active của plan Premium.
- `GET /api/plans/{id}/comments?page=` trả bình luận public theo luồng gốc, tối đa 10 luồng/trang và kèm các phản hồi. `POST /api/plans/{id}/comments` tạo bình luận/phản hồi; `DELETE /api/plan-comments/{id}` chỉ cho chủ bình luận xóa; `POST /api/plan-comments/{id}/report` tạo báo cáo kiểm duyệt.
- Like/lưu dùng `POST|DELETE /api/plans/{id}/likes` và `POST|DELETE /api/plans/{id}/saves`; `POST /api/plans/{id}/shares` chỉ ghi nhận tổng lượt share, không lưu kênh. Các thao tác cộng đồng chỉ áp dụng cho plan public.
- `GET /api/plans/mine` trả các nhóm `created`, `joined`, `pending`, `saved`; trường `plans` gộp `created` + `joined` để tương thích client cũ. Số tương tác chỉ có ở plan public đang active. Saved plan đã private/ẩn/xóa mềm được đánh dấu không khả dụng và vẫn có thể bỏ lưu.
- `GET /api/achievements` trả tổng sao thành tựu tích lũy, tiến độ và lịch sử. Sao thành tựu gồm sao từ mốc plan, địa điểm được duyệt và lượt Premium đã mua; cứ mỗi 10 sao tự cộng 1 lượt Premium qua `CreditService`, không tiêu hao sao. Không còn API đổi sao thủ công. Các API hiển thị danh tính người tạo/tác giả/người đóng góp trả thêm `achievement_stars`; card plan khám phá hiển thị avatar, tên và sao của chủ plan.
- Xin tham gia bằng mã: `POST /api/plans/invite-preview` trả preview giới hạn; `POST /api/plans/join` tạo/cập nhật yêu cầu `pending`; `DELETE /api/plans/{id}/join-request` hủy yêu cầu; `DELETE /api/plans/{id}/membership` rời plan. Chủ plan duyệt/từ chối bằng `POST /api/plans/{id}/members/{member_id}/approve|reject`. Duyệt thành viên Premium tạo các ô chi phí còn thiếu trong cùng transaction.
- `POST /api/plans/{id}/copy` sao chép plan public thành plan Standard/private; chỉ sao chép lịch trình, địa điểm, ghi chú, chi phí dự tính, không sao chép thành viên, chi phí thực tế hay tương tác.
- `GET|POST /api/ai/plans/{id}/assistant` đọc/gửi hội thoại riêng; `POST /api/ai/plans/{id}/assistant/proposals/{proposal_id}/apply|dismiss|undo` quản lý proposal. Chỉ Trưởng nhóm của plan Premium được dùng. Apply/undo cập nhật lịch trình và trạng thái proposal trong transaction; undo bị từ chối nếu lịch trình hoặc dữ liệu chi phí đã đổi sau khi apply.
- `GET /api/credits/packages` trả gói lượt Premium (giá đọc từ `Config\CreditPackages`, không hard-code) và `enabled_payment_methods`. `POST /api/credits/purchase` **tạo đơn chờ thanh toán**, KHÔNG cộng lượt: `credit_orders` ở `pending`, có `transaction_ref` duy nhất làm nội dung chuyển khoản và `expires_at` 15 phút; trả kèm hướng dẫn VietQR (tài khoản Vietcombank trong `TKNH.jpg`, cấu hình `Config\Payment`). Đang có đơn `pending` thì trả lại đơn đó (`reused=true`), không tạo thêm. `GET /api/credits/orders/{id}` để polling trạng thái, `POST /api/credits/orders/{id}/cancel` hủy đơn, `POST /api/credits/orders/{id}/claim` ghi nhận khách báo đã chuyển khoản khi webhook chưa về (không cộng lượt, chỉ đánh dấu để đối soát), `GET /api/credits/history` trả đơn + sổ cái lượt. Lượt chỉ được cộng khi `POST /api/payments/bank/webhook` có chữ ký HMAC-SHA256 (`X-Payment-Signature`, `payment.webhookSecret`) khớp `content` + đủ số tiền + đơn còn hiệu lực; xác nhận idempotent theo `UPDATE ... WHERE status='pending'` và ghi `credit_payment_logs`. Chuyển thiếu giữ `pending` + ghi `received_amount`; chuyển thừa xác nhận đơn và ghi nhận phần thừa để hoàn; sai nội dung/tiền về muộn chuyển đối soát. Admin xem/xác nhận/hoàn tiền qua `/api/admin/credit-orders` (xác nhận thủ công theo sao kê chỉ khi nhận đủ tiền; hoàn tiền thu hồi lượt bằng ledger `adjust`). Command `credits:expire-orders` đánh dấu đơn quá hạn thành `failed`. `POST /api/plans` nhận `plan_tier` (`standard|premium`); tạo Premium trừ 1 lượt trong cùng transaction với plan, hết lượt trả 409 kèm thông báo thiếu lượt. `POST /api/plans/{id}/upgrade` nâng cấp plan Standard lên Premium: chỉ trưởng nhóm, trừ 1 lượt (`consume_upgrade`), ghi `upgraded_at`, tạo ô chi phí trống cho thành viên active, gửi thông báo `plan_upgraded` — tất cả trong một transaction; plan đã Premium trả 409.
- `POST /api/locations/suggestions` nhận multipart đề xuất. Vị trí OSM gửi `location_source=osm` + `location_id`; vị trí chưa có trong OSM gửi `location_source=manual` + `lat`, `lng`, `address` tùy chọn. Tọa độ phải là số thập phân WGS84 trong phạm vi hợp lệ; địa chỉ/tên/mô tả/ảnh do người gửi cung cấp được giữ riêng tư tới khi admin duyệt.
- Admin có thể xem, sửa tên/địa chỉ/mô tả/ảnh đề xuất rồi duyệt hoặc từ chối (lý do tùy chọn) tại `/api/admin/locations/submissions`; hàng đợi `/api/admin/location-reviews` duyệt ảnh đánh giá. Ảnh riêng tư chỉ phát hành sau khi duyệt. Trong danh bạ quản trị hoặc trang chi tiết địa điểm, admin được tải ảnh mới để thay ảnh bìa địa điểm công khai; ảnh hợp lệ jpg/png/webp tối đa 5 MB, được lưu trong uploads và ghi nhật ký quản trị.
- Trang quản trị dùng `/admin` ở frontend và các API `/api/admin/*`; mọi API phải kiểm tra nhóm admin ở backend. Dashboard nhận `from`, `to`, `group_by=day|month|year`, mặc định 7 ngày; thống kê gồm plan, tăng trưởng người dùng, điểm đến, lượt thích, đóng góp nội dung, credit và AI. Không có số liệu view nếu chưa ghi nhận view tracking; thống kê AI chỉ tổng hợp request/token, không trả nội dung hội thoại.
- Admin quản lý plan bằng ẩn/khôi phục và bật/tắt `is_official`; ẩn plan Premium tiếp tục tuân theo quy tắc hoàn lượt một lần ở §7. Admin có thể xem/tìm kiếm danh bạ nhưng không sửa dữ liệu OSM; duyệt đề xuất/ảnh, chọn ảnh bìa từ đánh giá công khai hoặc tải ảnh mới thay ảnh bìa địa điểm trong danh bạ quản trị hay trang chi tiết.
- Quản lý tài khoản dùng trạng thái banned/unBan của Shield; khóa sẽ chặn đăng nhập và Bearer token, đồng thời thu hồi token. Chỉ superadmin được khóa admin hoặc cấp/thu hồi nhóm admin; không thể khóa superadmin qua UI.
- Báo cáo plan/bình luận/đánh giá được xử lý bằng ẩn nội dung hoặc bỏ qua, có ghi chú. Bài mini game legacy chỉ dùng trạng thái `pending|approved|hidden|deleted`; xóa mềm và khôi phục không xóa bản ghi. Catalog mini game/affiliate có thể tạo, sửa và ẩn/hiện; không xóa cứng.
- Các thay đổi quản trị được ghi vào `admin_audit_events` (thời điểm `occurred_at`, actor, action, target, metadata). Migration `2026-12-16-120000_ExpandAdminAuditEvents` mở rộng CHECK và kiểu target id; không sửa migration audit cũ.
- Validation ở backend (Validation của CI), React chỉ validate bổ trợ. Quyền kiểm tra ở backend qua filter/middleware + policy theo plan.
- Backend: Controller mỏng → Service (nghiệp vụ, transaction) → Model/Repository. Migration bằng CodeIgniter Migrations; seed bằng Seeder (admin mặc định, mini game mẫu, gói giá).
- Frontend React: enum dùng một file hằng số dùng chung (`src/constants/enums.js`) khớp §3; nhãn tiếng Việt tách riêng.

## 12. Bản đồ US → bảng chính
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
| Nhiệm vụ tân thủ | – | newbie_mission_settings, newbie_mission_accounts, newbie_mission_events, plan_destinations |

## 13. Danh sách việc còn mở (ghi lại để team quyết sau)
- Nhà cung cấp QR ngân hàng cụ thể (PayOS/SePay/…); bật ZaloPay hay không.
- Công thức chi phí §8 cần team review.
- Giá gói lượt cuối cùng; có dùng `goong` hay không.
- Nơi lưu ảnh production (S3/Cloudinary).
- Đối chiếu đơn giá AI và điều khoản lưu cache Google Maps trước khi go-live.
- Session cookie vs JWT (đang giả định session).

## 14. Điều KHÔNG được làm
- Không UPDATE `users.premium_credits` ngoài `CreditService`; lượt từ thanh toán chỉ cộng sau khi xác thực webhook/đối soát, lượt thành tựu chỉ cộng khi đạt mốc sao và phải ghi ledger.
- Không để AI ghi dữ liệu plan khi chưa có xác nhận của TN; không gửi dữ liệu thành viên/bảng đóng tiền cho AI.
- Không cho thêm/sửa dữ liệu địa điểm công khai trực tiếp ngoài việc admin được thay ảnh bìa địa điểm đã duyệt; vị trí OSM hoặc vị trí do người gửi cung cấp phải chờ admin duyệt trước khi công khai; không chuyển quyền TN; không cho TN rời plan; không hạ cấp Premium.
- Không drop/ghi đè bảng hay dữ liệu đã có; không hard-code API key, tên model, giá gói.
- Không dựa vào frontend để kiểm tra quyền; không tự đổi tên enum/bảng/cột khác SPEC mà không ghi vào AGENTS.md và báo người dùng.

---

## 15. Trạng thái triển khai & deviation đã chấp thuận (30/11/2026)

Schema đã được tạo bởi migration `2026-11-30-100000` → `100900`. Các điểm **lệch so với §4 nhưng đã được team chấp thuận** (ghi lại để không hiểu nhầm khi đối chiếu):

1. **Kiểu FK:** cột FK mới sang `users.id` / `plans.id` dùng `INT UNSIGNED` để khớp DB hiện tại (Shield). `id` của bảng mới vẫn `BIGINT UNSIGNED`. Việc mở rộng toàn bộ ID sang `BIGINT` làm riêng, không trộn migration nghiệp vụ.
2. **Cột sinh:** `credit_ledger.refund_plan_key`, `reports.*_key`, `affiliate_links.target_count`, `ai_usage_daily.plan_key`, `mini_game_rule_steps.review_state_key` dùng `VIRTUAL` thay vì `STORED`: MySQL 8.4 từ chối `STORED` trên cột sinh có liên quan tới FK. `UNIQUE`/`CHECK` vẫn hoạt động bình thường.
3. **Giá trị `plans.type` đã mở rộng cho danh mục Khám phá:** giao diện dùng 8 nhóm `nghi_duong`, `sinh_thai`, `culture`, `giai_tri`, `adventure`, `sport`, `mice`, `food_shopping`; các giá trị tương thích dữ liệu cũ (`resort`, `eco`, `entertainment`, `kham_pha`, `mao_hiem`) vẫn được chấp nhận và hiển thị cùng nhãn. CHECK hiện tại đã cho phép các giá trị này nên không cần migration. Các enum legacy khác vẫn được giữ để không mất dữ liệu: `plan_members.status` (`inactive`), `expense_shares.status` (`partial|pays_for_all|free`), `notifications.type` (`premium_expiring`).
4. **Không tự chuyển dữ liệu tiền:** `expense_shares.amount_owed = 0` chưa đổi thành `NULL`; cần xác nhận nghiệp vụ.
5. **Bảng/cột ngoài SPEC được giữ nguyên** theo `docs/AUDIT.md` §5 (Shield, legacy plan/expense/minigame, `subscriptions`, `email_otps`, `user_profiles`, `mini_game_rule_steps`, `test_connection`, `rating_avg/rating_count`, `plans` counters, v.v.). Không drop.
6. **Timestamp:** bảng cũ có `created_at` nullable; bảng mới dùng `DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`. Chuẩn hóa `NOT NULL` toàn hệ thống để sau.
7. **Thứ tự FK đặc biệt:** `reports.reported_review_id` ban đầu là cột thường; FK sang `location_reviews` được thêm ở migration `100800`, sau khi bảng đích tồn tại.
8. **API (GĐ1, đã chấp thuận):** giữ prefix `/api` và envelope `status/message/data` của code cũ thay vì `/api/v1` + `success/error` ở §11, để không vỡ luồng đăng nhập/frontend hiện có. Đây là deviation tạm; khi chuyển đổi phải sửa đồng bộ backend + frontend.
9. **Nguồn địa điểm (đã chấp thuận):** dùng Nominatim/OpenStreetMap cho dữ liệu bản đồ; `locations.provider` có thêm `osm` và mặc định `osm` (migration `101000`), dữ liệu cũ giữ nguyên. Không gọi autocomplete, throttle tối đa 1 req/giây, `User-Agent` có `LOCATION_CONTACT_EMAIL`. Người dùng có thể dán tọa độ thập phân từ Google Maps nhưng ứng dụng không gọi Google Maps API; dữ liệu đó dùng `provider=manual`, lưu trong đề xuất riêng tư và chỉ công khai sau khi admin duyệt.
10. **Danh bạ địa điểm cộng đồng:** migration `2026-12-01-220000` bổ sung `location_submissions` và metadata phân loại OSM; migration `2026-12-01-223000` thêm nội dung do người đề xuất nhập và ảnh bìa ban đầu. Ảnh đề xuất lưu ngoài thư mục public khi chờ duyệt; khi duyệt, ảnh mới được phát hành. Cache OSM dùng trong plan không tự động thành công khai; chỉ đề xuất `approved` xuất hiện trong danh bạ. Review yêu cầu đăng nhập; review chỉ chữ hiển thị ngay, review có ảnh chờ admin duyệt và ảnh chỉ phát hành sau khi duyệt. Báo cáo review do admin xử lý.
11. **Tọa độ nhập thủ công:** migration `2026-12-02-143000` thêm `locations.provider=manual` và `location_submissions.proposed_address`. Địa chỉ và ảnh ở trạng thái đề xuất không được ghi vào bản ghi địa điểm công khai trước khi admin duyệt.
12. **Idempotency key tạo plan (US-22, §7.1):** migration `2026-12-11-100000_AddCreateIdempotencyKeyToPlans` thêm `plans.create_idempotency_key VARCHAR(64) NULL` + `UNIQUE(owner_id, create_idempotency_key)` để đảm bảo bấm nhiều lần/hai tab gửi cùng khóa chỉ tạo 1 plan và trừ tối đa 1 lượt Premium.
13. **Quãng đường theo chặng liền kề (đổi US-18, chốt 14/12/2026):** bỏ khái niệm điểm mốc trong tính toán và giao diện; mỗi địa điểm lưu chặng từ địa điểm liền trước (`location_items.distance_from_prev_m`, `duration_from_prev_min`, migration `2026-12-14-100000`), địa điểm đầu route là "Điểm bắt đầu". Cột `routes.anchor_item_id` và `location_items.is_anchor`/`*_from_anchor_*` vẫn tồn tại trong DB (không drop) nhưng không còn được ghi/đọc. Endpoint `PUT /api/routes/{id}/anchor` đã bỏ.

Các mục trên là **ngoại lệ đã chấp thuận**, không phải thiết kế mới; khi chốt map enum/xóa legacy phải cập nhật lại §3/§4 trong cùng commit.
