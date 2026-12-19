# Lưu trữ và triển khai Cùng Đi

**Cập nhật:** 16-12-2026  
**Mục đích:** Hướng dẫn lựa chọn nơi lưu dữ liệu và triển khai an toàn; đây không phải xác nhận rằng dịch vụ miễn phí phù hợp production.

## Tóm tắt khuyến nghị

- Không chọn InfinityFree Free làm backend production cho Cùng Đi: dịch vụ nêu rõ API hosting không được hỗ trợ; lớp bảo vệ bắt buộc có thể chặn API/cross-origin requests; nhiều tính năng vận hành cần thiết cũng thiếu. Dùng nó cho trang tĩnh/demo đơn giản thì phù hợp hơn.
- Có thể host frontend React/Vite trên một static host như Vercel; backend PHP CodeIgniter, MySQL và file ảnh cần được host ở nơi phù hợp riêng.
- Giữ MySQL cho lần triển khai đầu. Chọn MySQL 8.4 hoặc phiên bản MySQL tương thích với migration hiện tại; không chuyển sang Supabase/Neon chỉ vì có free tier vì đó là PostgreSQL, không phải MySQL.
- Dùng object storage cho ảnh khi rời khỏi máy chủ đơn lẻ. Cloudflare R2 là một lựa chọn để đánh giá; cần triển khai storage driver tương thích với `StorageInterface`, cấu hình quyền riêng tư cho ảnh chờ duyệt và theo dõi hạn mức/chi phí.
- 9Router hiện được cấu hình với địa chỉ local `host.docker.internal:20128`. Production cần một 9Router endpoint mà backend production truy cập qua mạng; không dùng `localhost` của máy cá nhân và không mở gateway không xác thực ra Internet.

## 1. Dữ liệu và ảnh hiện được lưu thế nào?

### Cơ sở dữ liệu

MySQL lưu dữ liệu nghiệp vụ như tài khoản, plan, lịch trình, địa điểm, chi phí, bình luận và metadata/đường dẫn ảnh. Ảnh upload không được lưu dưới dạng blob trong MySQL.

Trong code hiện tại, `LocalStorage` lưu file upload vào `backend/public/uploads/...`, đặt tên ngẫu nhiên và chỉ trả đường dẫn tương đối để lưu trong DB. Ảnh plan dùng `/uploads/plans`; avatar dùng `/uploads/avatars`. Ảnh đề xuất địa điểm/đánh giá đang chờ duyệt được lưu riêng trong `writable` trước khi được publish. Xem [`LocalStorage.php`](../../backend/app/Libraries/LocalStorage.php), [`StorageInterface.php`](../../backend/app/Libraries/StorageInterface.php), [`LocationSubmissionPhotoStorage.php`](../../backend/app/Libraries/LocationSubmissionPhotoStorage.php) và [`LocationReviewPhotoStorage.php`](../../backend/app/Libraries/LocationReviewPhotoStorage.php).

Hệ quả: nếu xóa container, đổi máy chủ hoặc deploy sang nơi có filesystem tạm thời thì các file local có thể mất hoặc không còn khớp với đường dẫn trong DB. Backup DB mà không backup file ảnh sẽ không khôi phục đầy đủ website.

### Dữ liệu mẫu

Seeders hiện nằm trong `backend/app/Database/Seeds/`:

- `LocationSampleSeeder`: 8 địa điểm đã duyệt cho dev/demo; mã nguồn ghi rõ không dùng luồng này để đưa địa điểm chưa kiểm chứng lên production.
- `MiniGameSampleSeeder`: 3 game và affiliate link ví dụ; không tạo plan mẫu, và `affiliate_links.image_url` đang là `null`.
- `Cities5000Seeder`: nạp danh mục GeoNames từ file dữ liệu ngoài repo `backend/data/cities5000.txt`; đây là danh mục địa lý lớn, không phải nội dung demo cần thiết cho mọi môi trường.

Xem [`LocationSampleSeeder.php`](../../backend/app/Database/Seeds/LocationSampleSeeder.php), [`MiniGameSampleSeeder.php`](../../backend/app/Database/Seeds/MiniGameSampleSeeder.php) và [`Cities5000Seeder.php`](../../backend/app/Database/Seeds/Cities5000Seeder.php). Hiện không thấy seeder plan mẫu. Nếu cần thêm dữ liệu mẫu, tạo seeder/import script idempotent, giữ file ảnh ở storage phù hợp, rồi ghi URL/đường dẫn vào record tương ứng. Chạy trước ở local/staging; chỉ nạp nội dung đã rà soát và có quyền sử dụng vào production. Đừng dùng dữ liệu tài khoản/plan phát sinh trong DB local làm bộ dữ liệu production.

## 2. Vì sao InfinityFree Free không phù hợp làm backend chính?

InfinityFree liệt kê API hosting là kiểu sử dụng không được hỗ trợ và cho biết hệ thống free có thể giới hạn truy cập tự động. Tài liệu của họ cũng nêu rõ bảo vệ trình duyệt áp dụng cho mọi URL, không thể tắt theo một route; REST API, webhook và cross-origin AJAX bị ảnh hưởng. Bài hỗ trợ có nêu SPA gọi API cùng domain vẫn hoạt động trong trường hợp đó, nhưng điều này không thay đổi điều khoản API hosting hoặc các giới hạn vận hành khác. Nguồn: [Free hosting: những gì có thể/không thể làm](https://forum.infinityfree.com/t/what-can-i-do-with-my-hosting-account/49316), [giới hạn của browser security system](https://forum.infinityfree.com/t/ensuring-only-web-browsers-can-access-your-website/49353).

Các giới hạn khác liên quan trực tiếp đến repo:

- Không có SSH/command line và không thể chọn phiên bản PHP. Repo yêu cầu PHP 8.2+; cần xác minh PHP/extensions thực tế nếu vẫn thử host ở đó. Cùng Đi cần `intl`, `mbstring`, MySQLi/mysqlnd và cURL; xem [yêu cầu CodeIgniter trong backend README](../../backend/README.md#server-requirements).
- MySQL free chỉ được dùng từ website trên cùng hosting account; không cấp remote MySQL cho backend chạy ở một host khác. Xem [Remote MySQL trên free hosting](https://forum.infinityfree.com/t/can-i-connect-to-my-database-remotely/49339).
- Không có cron job hoặc tiến trình nền. Ứng dụng có các tác vụ vận hành như dọn đơn credit hết hạn; cần xác định cách chạy lệnh định kỳ trước khi chọn host.
- Outbound chỉ qua một số cổng. HTTP/HTTPS qua 80/443 được hỗ trợ, cổng khác bị chặn; do đó URL 9Router local đang dùng ở cổng 20128 không thể dùng nguyên trạng. Nếu cân nhắc InfinityFree cho phần PHP, phải thử endpoint HTTPS thực tế và xác nhận chính sách/điều khoản trước. Xem [giới hạn outbound](https://forum.infinityfree.com/t/what-are-the-outbound-connection-limitations/49348).
- CodeIgniter yêu cầu web root trỏ vào `backend/public`, không phải thư mục gốc chứa source và `.env`. Nếu hosting chỉ có `htdocs`, việc viết lại `.htaccess` cần được kiểm tra để chắc chắn không thể tải xuống `.env`, `app/`, `writable/` hoặc file cấu hình. Hướng dẫn InfinityFree về PHP framework cũng mô tả việc build dependency cục bộ và cấu hình qua `.htaccess`; xem [hướng dẫn triển khai framework trên InfinityFree](https://forum.infinityfree.com/t/how-to-install-a-laravel-site-on-infinityfree/118578) và [CodeIgniter web root](../../backend/README.md#important-change-with-indexphp).

**Kết luận:** không nên đưa backend AI/API và dữ liệu người dùng production lên InfinityFree Free. Rủi ro không chỉ là thiếu hiệu năng; có các giới hạn chính sách, quyền truy cập API, tác vụ định kỳ, PHP runtime và bố trí web root. Đừng lách cơ chế bảo vệ bằng proxy hay đổi user-agent.

## 3. Kiến trúc triển khai nên hướng tới

```text
Trình duyệt
  ├─ Frontend React/Vite: static hosting + HTTPS + domain
  └─ PHP API CodeIgniter: HTTPS + backend domain
       ├─ MySQL: kết nối riêng tư/bảo vệ bằng firewall/TLS
       ├─ Object storage: ảnh public và ảnh chờ duyệt private
       └─ 9Router: endpoint HTTPS chỉ backend truy cập
```

Frontend Vite có thể triển khai như static site; Vercel có hướng dẫn chính thức cho Vite. Cấu hình `VITE_API_BASE_URL` trước khi build production để trỏ đến API thật, không phải `localhost`; biến có tiền tố `VITE_` được đưa vào bundle phía trình duyệt nên tuyệt đối không đặt API key, DB password hoặc secret vào đó. Xem [Vite trên Vercel](https://vercel.com/docs/frameworks/frontend/vite) và [`frontend/.env.example`](../../frontend/.env.example).

Backend nên chạy trên dịch vụ PHP/container/VPS hỗ trợ đầy đủ CodeIgniter 4, document root riêng, MySQL, cURL, cron/scheduled tasks và lưu trữ bền vững. Production `FRONTEND_ORIGIN` phải là origin frontend thật (đúng scheme, host, port); chỉ cho phép origin cần thiết. Thiết lập TLS cho cả frontend/API, dùng secret manager hoặc biến môi trường của host; không commit `.env`.

MySQL hiện được chạy trong Compose bằng `mysql:8.4`, còn Compose trong repo là setup local, không phải cấu hình production hoàn chỉnh. Nếu PHP và DB ở các nhà cung cấp khác nhau, xác nhận DB cho phép kết nối an toàn từ backend. Không dùng DB host chỉ cho phép truy cập nội bộ của hosting nếu backend không chạy cùng nơi.

Supabase và Neon cung cấp PostgreSQL, trong khi code hiện dùng CodeIgniter MySQLi/MySQL. Chuyển sang PostgreSQL cần thay đổi và kiểm thử driver/schema/migrations; không phải chỉ đổi hostname/password. Xem tài liệu chính thức [Supabase Database](https://supabase.com/docs/guides/database/overview) và [Neon PostgreSQL](https://neon.com/docs/introduction).

## 4. Ảnh production: lựa chọn và lưu ý

### Khuyến nghị

Với một máy chủ PHP duy nhất, persistent disk có thể đủ lúc đầu nếu host bảo đảm backup và file sống qua redeploy. Khi cần scale, nhiều instance hoặc CDN, dùng object storage tương thích S3 như R2. R2 công bố free allowance theo tháng gồm 10 GB-month Standard, 1 triệu Class A và 10 triệu Class B operations; egress miễn phí. Đây là hạn mức, không phải cam kết website luôn miễn phí: theo dõi usage, thiết lập kiểm soát billing và xem lại trang giá trước khi triển khai. [R2 pricing](https://developers.cloudflare.com/r2/pricing/).

Repo hiện mới có `LocalStorage`; chưa có R2 driver. Muốn dùng R2 cần bổ sung một implementation theo `StorageInterface` và cập nhật chỗ khởi tạo storage. Không chuyển sang R2 chỉ bằng cách đổi URL trong `.env`. Rà soát riêng:

1. Quyền upload/xóa, MIME/size validation và tên object ngẫu nhiên.
2. Ảnh công khai sau khi duyệt.
3. Ảnh đề xuất/review đang chờ duyệt phải private; không bật bucket public cho toàn bộ ảnh. Chỉ publish khi được duyệt hoặc cấp URL có thời hạn qua backend.
4. Backup/export metadata và quy trình xóa ảnh cũ.

R2 hỗ trợ presigned URLs cho thao tác cụ thể mà không tiết lộ credential; tài liệu chính thức mô tả URL có thể cấp quyền GET/PUT cho một object trong thời hạn cấu hình. Nếu triển khai direct-to-storage upload, backend vẫn phải xác thực người dùng, kiểm soát object key, loại/kích thước file và trạng thái moderation. [R2 presigned URLs](https://developers.cloudflare.com/r2/api/s3/presigned-urls/).

Tránh dùng filesystem ephemeral làm nơi lưu ảnh người dùng. Ví dụ, Render Free ghi rõ file local bị mất khi redeploy, restart hoặc spin-down; dịch vụ web Free cũng ngủ khi không có traffic và tài liệu của Render nói free instance không dành cho production. [Render Free services](https://render.com/docs/free).

## 5. 9Router production

Hiện cấu hình local trong [`backend/.env.example`](../../backend/.env.example) dùng `AI_BASE_URL=http://host.docker.internal:20128/v1`, phù hợp khi PHP ở Docker Desktop trên Windows còn 9Router ở máy host. Từ production, `host.docker.internal`/`localhost` không trỏ đến máy dev của bạn.

Chọn một trong hai cách:

1. Dùng 9Router service đã có endpoint được host cung cấp, nếu đó là dịch vụ bạn định sử dụng; xác nhận URL, HTTPS, quyền truy cập, giới hạn và chính sách dữ liệu với nhà cung cấp.
2. Tự host 9Router trên VPS/container có kết nối mạng riêng với backend. Chỉ cho backend gọi gateway; bật xác thực/TLS/firewall. Không phơi cổng gateway không xác thực ra Internet.

Giữ `AI_API_KEY` ở backend. Giữ model tách biệt: `AI_CHAT_MODEL` cho Chatbox và `AI_PLANNER_MODEL` cho Smart Plan. Cấu hình provider/model/URL/quota và theo dõi chi phí thực tế trước khi mở cho người dùng. Nếu gateway chạy cùng private network với backend thì dùng hostname nội bộ; nếu khác nhà cung cấp, dùng endpoint HTTPS có thể truy cập từ backend.

## 6. Checklist triển khai theo thứ tự

### A. Chọn nhà cung cấp và môi trường

- [ ] Tạo `staging` trước production nếu có thể; chọn PHP >= 8.2, extensions `intl`, `mbstring`, MySQLi/mysqlnd, cURL, web root `backend/public`, HTTPS và cron/scheduler.
- [ ] Chọn MySQL tương thích với schema/migrations hiện tại; xác nhận chính sách backup, restore, giới hạn kết nối, vùng dữ liệu và TLS.
- [ ] Chọn nơi lưu ảnh bền vững: persistent disk hoặc object storage. Tách bucket/path public khỏi vùng ảnh pending private.
- [ ] Chọn frontend static host, domain/subdomain và cấu hình DNS/TLS.
- [ ] Xác định 9Router endpoint reachable từ backend; không dùng URL loopback/local của máy phát triển.

### B. Sao lưu và cấu hình production

- [ ] Sao lưu DB hiện tại theo cách có thể khôi phục; lưu riêng backup file upload. Không chép nguyên DB dev vào production.
- [ ] Đối chiếu [`docs/AUDIT.md`](../AUDIT.md) trước khi chạy migration: repo có các điểm cần snapshot/đối chiếu schema/migration history theo hướng dẫn audit.
- [ ] Cấp database/user production riêng, quyền tối thiểu; đặt secrets bằng dashboard/secret manager của host.
- [ ] Đặt `CI_ENVIRONMENT=production`, `app.baseURL`, thông tin DB, `FRONTEND_ORIGIN`, `AI_BASE_URL`, `AI_API_KEY`, `AI_CHAT_MODEL`, `AI_PLANNER_MODEL` và các cấu hình mail/payment đang dùng. Không ghi secret ra log/response.
- [ ] Đặt `VITE_API_BASE_URL=https://<api-domain>/api` ở môi trường build frontend. Vite build URL vào bundle nên chỉ đặt URL công khai ở đây.
- [ ] Kiểm tra xác thực/token, CORS, cookies nếu có, gửi email/OTP, OAuth redirect, webhook thanh toán và upload trước khi chuyển domain production.

### C. Build và deploy

- [ ] Frontend: chạy `npm ci`, lint/test/build; deploy thư mục build `dist` lên static host; cấu hình SPA fallback nếu các route phía client cần truy cập trực tiếp.
- [ ] Backend: cài Composer dependencies theo quy trình của host, trỏ document root vào `backend/public`, cấu hình writable directories, file permissions, timezone và log rotation. Không upload `.env` vào web root có thể truy cập.
- [ ] Chạy migration có kiểm soát, không bật auto-migrate mù quáng. Theo repo, chạy Shield trước App: `php spark migrate -n "CodeIgniter\Shield"` rồi `php spark migrate -n App`. Snapshot DB và kiểm tra trạng thái `migrations` trước/sau.
- [ ] Seed chỉ danh mục/nội dung production đã kiểm duyệt. Nếu tạo admin bằng seeder, dùng credential production riêng được cấp an toàn; không đưa sample accounts, placeholder affiliate URLs hoặc plan demo vào production. Seeder địa điểm mẫu ghi rõ chỉ dành cho dev/demo.
- [ ] Nếu sử dụng R2, xác minh upload, public serving, moderation pending/private, xóa object và đường dẫn đã lưu trong DB.
- [ ] Cấu hình scheduled command phù hợp cho tác vụ định kỳ như `credits:expire-orders`; xác nhận timezone và ghi log kết quả.

### D. Kiểm tra trước khi mở public

- [ ] `GET /api/health` báo API và DB connected; không để lộ thông tin nhạy cảm trong health response.
- [ ] Đăng ký/đăng nhập/token, quyền riêng tư plan, CORS từ domain frontend, upload ảnh và tải ảnh đều chạy qua HTTPS.
- [ ] Thử Smart Plan/Chatbox; xác nhận backend gọi đúng model riêng và lỗi gateway/quota được xử lý rõ ràng.
- [ ] Thử webhook thanh toán trong môi trường thử nghiệm và xác minh chữ ký; không cộng credit chỉ dựa vào thao tác frontend.
- [ ] Thử khôi phục DB và ảnh từ backup. Ghi rõ người phụ trách, lịch backup, thời hạn lưu và quy trình rollback.
- [ ] Theo dõi error logs, disk/object-storage usage, DB connections, latency, AI usage và payment reconciliation sau khi ra mắt.

## Nguồn chính thức đã đối chiếu

- InfinityFree, [free hosting capabilities and restrictions](https://forum.infinityfree.com/t/what-can-i-do-with-my-hosting-account/49316), [browser security behavior](https://forum.infinityfree.com/t/ensuring-only-web-browsers-can-access-your-website/49353), [outbound connection limits](https://forum.infinityfree.com/t/what-are-the-outbound-connection-limitations/49348), [remote MySQL](https://forum.infinityfree.com/t/can-i-connect-to-my-database-remotely/49339), [framework deployment guidance](https://forum.infinityfree.com/t/how-to-install-a-laravel-site-on-infinityfree/118578).
- CodeIgniter project server requirements and deployment guidance: [`backend/README.md`](../../backend/README.md).
- Cloudflare, [R2 pricing](https://developers.cloudflare.com/r2/pricing/) and [presigned URLs](https://developers.cloudflare.com/r2/api/s3/presigned-urls/).
- Vercel, [Vite deployment](https://vercel.com/docs/frameworks/frontend/vite).
- Render, [Free service limitations](https://render.com/docs/free).
- Supabase, [database overview](https://supabase.com/docs/guides/database/overview); Neon, [PostgreSQL introduction](https://neon.com/docs/introduction).

