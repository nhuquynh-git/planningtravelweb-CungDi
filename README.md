# Cùng Đi – Travel Planner

Website lập kế hoạch du lịch cá nhân/nhóm, khám phá và chia sẻ plan, quản lý chi phí, địa điểm, mini game, Premium và các tính năng AI.

## Công nghệ

- Frontend: React 19, JavaScript, Vite 8, Oxlint.
- Backend: PHP 8.4 trong Docker, CodeIgniter 4, Shield; REST API dưới `/api`.
- Cơ sở dữ liệu: MySQL 8.4.
- Môi trường local: Docker Compose, Composer 2, Node.js 22.

## Cài đặt trên Windows

Các lệnh bên dưới dùng PowerShell và chạy từ thư mục gốc repository.

### 1. Cài công cụ cần thiết

- Git.
- Docker Desktop đã khởi động và đang dùng Linux containers; Docker Compose v2.
- Node.js 22 LTS và npm.
- PHP 8.4, Composer 2 và các extension `intl`, `mbstring`, `curl`, `mysqli`, `pdo_mysql`, `zip` nếu muốn chạy PHPUnit trực tiếp trên máy. Docker tự cung cấp PHP cho ứng dụng.

Kiểm tra Docker trước khi tiếp tục:

```powershell
docker info
docker compose version
```

### 2. Clone repository

```powershell
git clone https://github.com/nhuquynh-git/planningtravelweb-CungDi.git
Set-Location planningtravelweb-CungDi
```

### 3. Tạo file cấu hình local

Tạo các file từ mẫu nếu chúng chưa tồn tại:

```powershell
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path backend\.env)) { Copy-Item backend\.env.example backend\.env }
if (-not (Test-Path frontend\.env)) { Copy-Item frontend\.env.example frontend\.env }
```

Mở `.env` và `backend\.env`, đặt mật khẩu local riêng. Các thông tin kết nối MySQL phải khớp giữa hai file:

| Cấu hình | `.env` ở thư mục gốc | `backend\.env` |
|---|---|---|
| Database | `MYSQL_DATABASE` | `database.default.database` |
| Tài khoản | `MYSQL_USER` | `database.default.username` |
| Mật khẩu | `MYSQL_PASSWORD` | `database.default.password` |

Trong `backend\.env`, ứng dụng chạy bên trong Docker nên cấu hình database mặc định phải dùng host `db`, port `3306`. PHPUnit dùng database riêng `travel_planner_test` trên `127.0.0.1:3308`; cấu hình này được đặt mặc định trong `backend\app\Config\Database.php`, và tài khoản/mật khẩu test kế thừa từ `database.default`. Không đổi database test thành database phát triển.

`frontend\.env` mặc định gọi API tại `http://localhost:8001/api`. Giữ các biến URL local này khi chạy trên máy cá nhân. Không chép `.env.production` hoặc bất kỳ secret production nào vào các file local; không commit `.env`.

### 4. Cài thư viện

```powershell
Push-Location backend
composer install
Pop-Location

Push-Location frontend
npm ci
Pop-Location
```

Nếu chỉ chạy ứng dụng, container PHP cũng tự chạy `composer install` khi chưa có `backend\vendor`. Cài Composer trên máy host vẫn cần thiết để chạy PHPUnit theo hướng dẫn bên dưới.

### 5. Khởi động backend và database

```powershell
docker compose up --build -d
docker compose ps
```

Đợi dịch vụ `db` báo healthy và `php` chạy xong khởi tạo. Container PHP tự chạy migration Shield rồi migration App khi khởi động (trừ khi đặt `AUTO_MIGRATE=false` trong `.env`). Nếu đã tắt tự động migrate hoặc cần chạy lại sau khi xử lý lỗi, dùng:

```powershell
docker compose exec -T php php spark migrate -n "CodeIgniter\Shield"
docker compose exec -T php php spark migrate -n App
```

Xem log nếu cần:

```powershell
docker compose logs --tail 100 db php
```

#### Dữ liệu mẫu và lưu ý về database

Khi MySQL khởi tạo **volume mới, trống**, Docker tự chạy `database\init.sql` và sau đó nạp `database\seed\seed.sql`. Bộ dữ liệu nền, migration history và các ảnh mẫu trong `backend\public\uploads` được chuẩn bị sẵn trong repository; không cần chạy thêm seeder để có dữ liệu ban đầu.

Các script trong `/docker-entrypoint-initdb.d` chỉ chạy ở lần khởi tạo volume đầu tiên. Nếu bạn đã có volume từ trước, pull code mới **không** tự nhập lại dữ liệu. `seed.sql` có các lệnh tạo/xóa bảng nên không chạy thủ công lên database đang sử dụng. **Không chạy `docker compose down -v`** để thử nạp lại: tùy chọn `-v` xóa volume MySQL và toàn bộ dữ liệu local.

#### Tài khoản demo (chỉ dùng local)

| Vai trò | Email | Mật khẩu |
|---|---|---|
| Admin | user1@example.com | Demo@123456 |
| Người dùng | user3@example.com | Demo@123456 |

### 6. Khởi động frontend

Mở một cửa sổ PowerShell khác tại thư mục gốc repo và chạy:

```powershell
Push-Location frontend
npm run dev
```

Mở URL Vite được in trong terminal, thường là `http://localhost:5173`. Dừng Vite bằng `Ctrl+C`, sau đó chạy `Pop-Location`.

### 7. Địa chỉ dịch vụ local

| Dịch vụ | Địa chỉ |
|---|---|
| Frontend | `http://localhost:5173` |
| API | `http://localhost:8001/api` |
| API health | `http://localhost:8001/api/health` |
| phpMyAdmin | `http://localhost:8082` |
| Mailpit – hộp thư nhận email local | `http://localhost:8025` |
| MySQL từ máy host | `127.0.0.1:3308` |

phpMyAdmin dùng tài khoản/mật khẩu MySQL trong `.env`. Compose truyền `.env` gốc vào container PHP, vì vậy cấu hình email của ứng dụng khi chạy Docker cũng đặt trong file này. Mẫu đang minh họa Gmail; để thử an toàn local, đổi các biến SMTP trong `.env` sang Mailpit:

```ini
email.protocol = smtp
email.SMTPHost = mailpit
email.SMTPPort = 1025
email.SMTPUser =
email.SMTPPass =
email.SMTPCrypto =
email.fromEmail = 'noreply@cungdi.local'
email.fromName = 'Cùng Đi Local'
```

Nếu chạy PHP trực tiếp trên máy thay vì Docker, đặt cùng cấu hình vào `backend\.env` và dùng SMTP host phù hợp với môi trường đó. Sau khi sửa cấu hình, khởi động lại backend bằng `docker compose restart php`. Email local sẽ xuất hiện trong Mailpit, không được gửi ra hộp thư thật.

### 8. Tạo tài khoản admin local (nếu cần)

Không dùng tài khoản hay mật khẩu admin production. Để tạo admin riêng cho database local, thêm các biến sau vào `backend\.env`; chọn email và username chưa có trong bộ dữ liệu:

```ini
ADMIN_EMAIL = 'admin-local@example.test'
ADMIN_USERNAME = 'admin_local'
ADMIN_PASSWORD = 'đặt-mật-khẩu-local-riêng'
```

Sau khi backend và migration đã chạy:

```powershell
docker compose exec -T php php spark db:seed AdminFromEnvSeeder
```

### 9. Dịch vụ tích hợp tùy chọn

Các chức năng không cần dịch vụ ngoài vẫn chạy local. Muốn kiểm thử tích hợp tương ứng, cấu hình thông tin riêng trong `backend\.env` hoặc `frontend\.env`:

- **AI:** cần một dịch vụ 9Router truy cập được từ backend và `AI_API_KEY` hợp lệ. Khi PHP chạy trong Docker Desktop còn 9Router chạy trên máy host, dùng `AI_BASE_URL=http://host.docker.internal:20128/v1` như file mẫu. Để trống key thì không sử dụng được tính năng AI.
- **Google/Facebook OAuth:** cần OAuth app riêng và redirect URI local lần lượt là `http://localhost:8001/api/auth/oauth/google/callback` và `http://localhost:8001/api/auth/oauth/facebook/callback`. Không dùng client secret production.
- **Cloudflare Turnstile:** mẫu local tắt CAPTCHA (`captcha.enabled = false`). Chỉ bật khi đã tạo site key/secret cho môi trường thử nghiệm; secret chỉ nằm ở backend.
- **Email:** dùng Mailpit như mục trên. SMTP thật không cần thiết để thử local.
- **Địa điểm/bản đồ:** tìm kiếm địa điểm sử dụng Nominatim/OpenStreetMap và đường đi sử dụng OSRM; cần internet. Đặt `LOCATION_CONTACT_EMAIL` thành email liên hệ của bạn và tuân thủ giới hạn của dịch vụ công cộng.
- **Thanh toán:** cấu hình mẫu không phải cổng thanh toán local. Không chuyển tiền thật hoặc dùng webhook production để thử nghiệm; chỉ kiểm thử đối soát khi đã thiết lập môi trường và thông tin SePay riêng.

### 10. Kiểm tra nhanh

Kiểm tra API và kết nối database:

```powershell
Invoke-RestMethod http://localhost:8001/api/health | ConvertTo-Json -Depth 5
```

Kiểm tra frontend:

```powershell
Push-Location frontend
npm run lint
npm test
npm run build
Pop-Location
```

#### Chạy backend test

PHPUnit dùng riêng database `travel_planner_test`, không dùng `travel_planner_db`. Trước tiên, từ thư mục gốc, tạo database test và quyền truy cập bằng file SQL có sẵn:

```powershell
Get-Content .\database\create-test-db.sql -Raw |
    docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD"'
```

Sau khi tạo database test và quyền truy cập, chạy:

```powershell
Push-Location backend
composer test
Pop-Location
```

### 11. Dừng ứng dụng và khắc phục lỗi thường gặp

Dừng các container nhưng giữ nguyên database:

```powershell
docker compose down
```

- Nếu Docker báo không kết nối được daemon/pipe, mở Docker Desktop, chờ máy chủ sẵn sàng rồi kiểm tra lại bằng `docker info`.
- Nếu không truy cập được cổng, kiểm tra các cổng `8001`, `3308`, `8082`, `8025`, `1025` có đang bị ứng dụng khác sử dụng không.
- Nếu API không kết nối MySQL, đối chiếu `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD` trong `.env` với `database.default.*` trong `backend\.env`; bên trong Compose, database host phải là `db`.
- Nếu dữ liệu mẫu không xuất hiện, kiểm tra `docker compose logs db`. File khởi tạo chỉ chạy khi volume rỗng; không xóa volume đang có dữ liệu chỉ để chạy lại file SQL.

Đây là hướng dẫn phát triển local, không phải quy trình deploy. Quy trình production nằm trong [`docs/DEPLOY.md`](docs/DEPLOY.md).
