# Deploy production trên VM Ubuntu

Tài liệu này dùng một VM Ubuntu, Docker Compose, Caddy và domain chung cho frontend/API; áp dụng được cho Google Compute Engine. Không chạy `DemoDataSeeder`; chỉ seed admin bằng `AdminSeeder`.

Production PHP container dùng PHP built-in server theo `docker/php/Dockerfile.production`, ở port nội bộ 80. Caddy tiếp tục làm HTTPS/reverse proxy ở phía ngoài. Cách này ưu tiên staging đơn máy; production nhiều replica nên dùng FPM/Apache/nginx có worker pool phù hợp.

## 1. Chuẩn bị VM

- Ubuntu 22.04/24.04, public IPv4 cố định, SSH.
- Trỏ DNS `DOMAIN` về public IPv4 của VM.
- Với Google Compute Engine, nên reserve/assign static external IP trước khi trỏ DNS. Tạo VPC firewall rule cho TCP 80/443 tới VM; chỉ mở TCP 22 từ IP quản trị nếu có thể. Không mở MySQL (3306), API PHP (8001) hoặc 9Router (20128) ra Internet. UFW trong VM không thay thế VPC firewall rule.
- Cài Docker:

```bash
cd /opt/cungdi
chmod +x deploy/oci/setup.sh
./deploy/oci/setup.sh
newgrp docker
```

`deploy/oci/setup.sh` chỉ cài Docker và cấu hình UFW trên Ubuntu; tên thư mục là lịch sử, script không gọi API riêng của Oracle Cloud.

## 2. Clone repo và tạo `.env.production`

```bash
sudo mkdir -p /opt/cungdi
sudo chown "$USER":"$USER" /opt/cungdi
git clone https://github.com/nhuquynh-git/planningtravelweb-CungDi.git /opt/cungdi
cd /opt/cungdi
cp .env.production.example .env.production
chmod 600 .env.production
nano .env.production
```

Điền đầy đủ secret/URL. Không commit `.env.production`.

Các biến bắt buộc:

- Domain: `DOMAIN`, `APP_BASE_URL`, `FRONTEND_ORIGIN`, `FRONTEND_URL`, `VITE_API_BASE_URL`, `VITE_PUBLIC_BASE_URL`.
- MySQL: `MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD`.
- 9Router: `ROUTER_JWT_SECRET`, `ROUTER_INITIAL_PASSWORD`, `ROUTER_API_KEY_SECRET`, `ROUTER_MACHINE_ID_SALT`, `AI_PROVIDER`, `AI_BASE_URL`, `AI_API_KEY`, `AI_CHAT_MODEL`, `AI_PLANNER_MODEL`.
- Email: `EMAIL_SMTP_HOST`, `EMAIL_SMTP_PORT`, `EMAIL_SMTP_USER`, `EMAIL_SMTP_PASS`, `EMAIL_FROM`, `EMAIL_FROM_NAME`.
- Cloudflare Turnstile: `VITE_TURNSTILE_SITE_KEY`, `CAPTCHA_ENABLED=true`, `CAPTCHA_SECRET_KEY`. Tạo widget cho domain production; site key được nhúng vào frontend build, secret chỉ truyền cho backend.
- Admin: `ADMIN_EMAIL`, `ADMIN_USERNAME`, `ADMIN_PASSWORD`.
- Thanh toán SePay: `BANK_ACCOUNT_NUMBER`, `BANK_ACCOUNT_NAME`, `PAYMENT_WEBHOOK_SECRET` (HMAC secret của webhook), `PAYMENT_WEBHOOK_SIGNATURE_HEADER=X-SePay-Signature`, `PAYMENT_WEBHOOK_TIMESTAMP_HEADER=X-SePay-Timestamp`.
- Google Form nhiệm vụ tân thủ: `NEWBIE_MISSION_FORM_URL=https://forms.gle/TNmGCoUoogtHWwuh7`.
- OAuth tùy chọn: `GOOGLE_*`, `FACEBOOK_*`.
- DNS tùy chọn: `DUCKDNS_DOMAIN`, `DUCKDNS_TOKEN`.

`COOKIE_SECURE=true`, `COOKIE_HTTPONLY=true`, `COOKIE_SAMESITE=Lax` cho HTTPS production.

## 3. Build và chạy

Trước lần deploy có migration, tạo bản backup riêng không bị cron backup tự dọn. Script backup gồm database MySQL và các volume upload; nếu lệnh backup hoặc kiểm tra file thất bại thì **dừng deploy**, không chạy migration:

```bash
cd /opt/cungdi
umask 077
backup_dir="/opt/cungdi/backups/pre-newbie-$(date -u +%Y%m%dT%H%M%SZ)"
DEPLOY_DIR=/opt/cungdi BACKUP_DIR="$backup_dir" BACKUP_KEEP_COUNT=0 bash /opt/cungdi/scripts/backup.sh
backup_archive="$(find "$backup_dir" -maxdepth 1 -type f -name 'cungdi-*.tar.gz' -print -quit)"
test -n "$backup_archive"
test -s "$backup_archive"
tar -tzf "$backup_archive" | grep -Fxq db.sql.gz
tar -xOf "$backup_archive" db.sql.gz | gzip -t
sha256sum "$backup_archive" | tee "$backup_archive.sha256"
```

Giữ nguyên thư mục `pre-newbie-*` và tải thêm một bản về máy/ổ lưu trữ riêng trước khi tiếp tục. Trước khi chạy migration, đối chiếu lịch sử migration production với các migration trong commit; lệnh `migrate -n App` chạy **tất cả** migration App còn thiếu, không chỉ migration nhiệm vụ tân thủ. Không tiếp tục nếu có migration chưa được kiểm tra hoặc lịch sử DB không khớp.

Để xem migration đã ghi trên production:

```bash
docker compose --env-file .env.production -f compose.production.yaml exec -T db sh -c \
  'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" -e "SELECT id, version, class, namespace, time, batch FROM migrations ORDER BY id;"'
```

Sau khi đã tạo backup và đối chiếu lịch sử migration, cập nhật code từ `main` rồi build image:

```bash
cd /opt/cungdi
git pull --ff-only origin main
docker compose --env-file .env.production -f compose.production.yaml pull db 9router
docker compose --env-file .env.production -f compose.production.yaml build frontend php caddy
docker compose --env-file .env.production -f compose.production.yaml up -d db 9router
```

Chạy migration theo thứ tự:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark migrate -n "CodeIgniter\Shield"
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark migrate -n "CodeIgniter\Settings"
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark migrate -n App
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed Cities5000Seeder
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark check:schema
```

Nếu muốn có dữ liệu mẫu không dùng `DemoDataSeeder`, có thể seed riêng:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed MiniGameSampleSeeder
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed LocationSampleSeeder
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed PublicTravelContentSeeder
```

`PublicTravelContentSeeder` tạo idempotent khoảng 100 địa điểm đã duyệt tại Đà Lạt, Nha Trang, Vũng Tàu và Phú Quốc cùng 12 plan công khai: 1 ngày, 2 ngày và 3 ngày cho mỗi điểm đến. Seeder không sao chép dữ liệu người dùng hoặc plan từ máy dev.

Seed admin nếu migration chưa tạo admin:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed AdminSeeder
```

Khởi động PHP/Caddy:

```bash
docker compose --env-file .env.production -f compose.production.yaml up -d frontend php caddy
curl -fsS "https://${DOMAIN}/api/health"
docker compose --env-file .env.production -f compose.production.yaml ps
```

Không chạy `DemoDataSeeder`.

## 4. Cấu hình 9Router

Compose production không publish port 9Router ra host. Để setup provider trên VM, dùng một tunnel tạm thời chỉ trên loopback:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm \
  -p 127.0.0.1:20128:20128 9router
```

Từ máy cá nhân:

```bash
ssh -N -L 20128:127.0.0.1:20128 <USER>@<VM_IP>
```

Mở `http://localhost:20128/dashboard`, đăng nhập bằng `ROUTER_INITIAL_PASSWORD`, connect provider và tạo combo `cungdi-chat`, `cungdi-plan`. Copy API key vào `AI_API_KEY`, recreate PHP:

```bash
docker compose --env-file .env.production -f compose.production.yaml up -d --force-recreate php
```

Sau khi setup, dừng tunnel tạm thời; không để 9Router publish ra host.

## 5. Cloudflare Turnstile

Tạo Turnstile widget kiểu Managed, cho phép domain production, rồi điền site key và secret vào `.env.production`:

```env
VITE_TURNSTILE_SITE_KEY=<site-key>
CAPTCHA_ENABLED=true
CAPTCHA_SECRET_KEY=<secret-key>
```

Rebuild frontend để nhúng site key và recreate backend để cập nhật secret:

```bash
docker compose --env-file .env.production -f compose.production.yaml build frontend
docker compose --env-file .env.production -f compose.production.yaml up -d --force-recreate frontend php
```

Kiểm tra đăng nhập có CAPTCHA và backend từ chối token thiếu/sai. Không commit `.env.production`; không dùng secret key trong biến `VITE_*`.

## 6. OAuth redirect URI

Google:

```text
https://<DOMAIN>/api/auth/oauth/google/callback
```

Facebook:

```text
https://<DOMAIN>/api/auth/oauth/facebook/callback
```

Điền `GOOGLE_*` hoặc `FACEBOOK_*` vào `.env.production`, recreate PHP.

## 7. Tự động xác nhận chuyển khoản với SePay

Trong SePay, tạo webhook cho đúng tài khoản ngân hàng, chọn sự kiện **Có tiền vào**, định dạng JSON và xác thực **HMAC-SHA256**. Dùng URL:

```text
https://<DOMAIN>/api/payments/bank/webhook
```

Lưu secret HMAC vào `PAYMENT_WEBHOOK_SECRET` trên VM; không gửi secret qua chat hoặc đưa vào Git. Ứng dụng kiểm tra `X-SePay-Signature` trên `{timestamp}.{raw body}`, chỉ nhận timestamp trong ±5 phút, chỉ xử lý giao dịch tiền vào và dùng mã đơn/số tiền để đối soát. Webhook lặp được xử lý idempotent.

Trước khi bật giao dịch thật:

1. Dùng Test Mode của SePay và cấu hình webhook tương ứng trong Test Mode.
2. Dùng chức năng **Gửi thử** để xác nhận endpoint trả HTTP 200 và `{"success":true}`.
3. Tạo giao dịch mô phỏng có nội dung chứa mã đơn và xác nhận lượt chỉ được cộng một lần.
4. Chỉ sau khi thử thành công mới tạo/cấu hình webhook Live và chuyển khoản thật số tiền nhỏ.

Không dùng chế độ webhook không xác thực trong production. Giữ luồng admin đối soát cho giao dịch webhook thất bại, sai nội dung, thiếu tiền hoặc đến sau khi đơn hết hạn.

## 8. Cron hết hạn lượt

```bash
chmod +x /opt/cungdi/scripts/cron-credits-expire.sh
crontab -e
```

Thêm:

```cron
*/10 * * * * DEPLOY_DIR=/opt/cungdi /opt/cungdi/scripts/cron-credits-expire.sh >>/tmp/cungdi-credits-cron.log 2>&1
```

## 9. Backup

```bash
chmod +x /opt/cungdi/scripts/backup.sh
crontab -e
```

Thêm:

```cron
0 2 * * * DEPLOY_DIR=/opt/cungdi BACKUP_DIR=/opt/cungdi/backups BACKUP_KEEP_COUNT=14 /opt/cungdi/scripts/backup.sh >>/tmp/cungdi-backup.log 2>&1
```

Tùy chọn đẩy ngoài VM:

```bash
DEPLOY_DIR=/opt/cungdi BACKUP_REMOTE_METHOD=rclone BACKUP_REMOTE_DEST=remote:cungdi-backups \
  bash /opt/cungdi/scripts/backup.sh
```

hoặc:

```bash
DEPLOY_DIR=/opt/cungdi BACKUP_REMOTE_METHOD=scp BACKUP_REMOTE_DEST=user@backup-host:/backups/cungdi \
  bash /opt/cungdi/scripts/backup.sh
```

Khôi phục: xem [restore.md](../scripts/restore.md).

## 10. Rollback

```bash
cd /opt/cungdi
git fetch --tags
git checkout <TAG_HOẶC_COMMIT>
docker compose --env-file .env.production -f compose.production.yaml build php caddy
docker compose --env-file .env.production -f compose.production.yaml up -d php caddy
```

Không chạy migration down trên database production. Nếu tag mới đổi schema, rollback code cần restore database backup tương ứng.

## 11. GitHub Actions

Secrets cần tạo:

- `SSH_HOST`
- `SSH_USER`
- `SSH_KEY`
- `SSH_PORT` (tùy chọn, mặc định 22)

CI chạy khi PR/push `main`. Deploy chạy thủ công `workflow_dispatch` hoặc tag `v*`.
