# Deploy production trên VM Ubuntu

Tài liệu này dùng một VM Ubuntu, Docker Compose, Caddy và domain chung cho frontend/API. Không chạy `DemoDataSeeder`; chỉ seed admin bằng `AdminSeeder`.

## 1. Chuẩn bị VM

- Ubuntu 22.04/24.04, public IPv4, SSH key.
- Mở firewall VM và cloud: TCP 22, 80, 443.
- Trỏ DNS `DOMAIN` về public IPv4 của VM.
- Cài Docker:

```bash
cd /opt/cungdi
chmod +x deploy/oci/setup.sh
./deploy/oci/setup.sh
newgrp docker
```

Nếu dùng Oracle Cloud, tạo VM Ampere A1 Always Free; nếu OCI báo hết capacity, thử Availability Domain khác hoặc thử lại sau.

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
- Admin: `ADMIN_EMAIL`, `ADMIN_USERNAME`, `ADMIN_PASSWORD`.
- Thanh toán: `BANK_ACCOUNT_NUMBER`, `BANK_ACCOUNT_NAME`, `PAYMENT_WEBHOOK_SECRET`.
- OAuth tùy chọn: `GOOGLE_*`, `FACEBOOK_*`.
- DNS tùy chọn: `DUCKDNS_DOMAIN`, `DUCKDNS_TOKEN`.

`COOKIE_SECURE=true`, `COOKIE_HTTPONLY=true`, `COOKIE_SAMESITE=Lax` cho HTTPS production.

## 3. Build và chạy

```bash
cd /opt/cungdi
docker compose --env-file .env.production -f compose.production.yaml pull db 9router
docker compose --env-file .env.production -f compose.production.yaml build php caddy
docker compose --env-file .env.production -f compose.production.yaml up -d db 9router
```

Chạy migration theo thứ tự:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark migrate -n "CodeIgniter\Shield"
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark migrate -n "CodeIgniter\Settings"
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark migrate -n App
```

Nạp danh mục thành phố bắt buộc để tìm điểm đến:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed Cities5000Seeder
```

Nếu muốn có dữ liệu mẫu không dùng `DemoDataSeeder`, có thể seed riêng:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed MiniGameSampleSeeder
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed LocationSampleSeeder
```

Seed admin nếu migration chưa tạo admin:

```bash
docker compose --env-file .env.production -f compose.production.yaml run --rm php php spark db:seed AdminSeeder
```

Khởi động PHP/Caddy:

```bash
docker compose --env-file .env.production -f compose.production.yaml up -d php caddy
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

## 5. OAuth redirect URI

Google:

```text
https://<DOMAIN>/api/auth/oauth/google/callback
```

Facebook:

```text
https://<DOMAIN>/api/auth/oauth/facebook/callback
```

Điền `GOOGLE_*` hoặc `FACEBOOK_*` vào `.env.production`, recreate PHP.

## 6. Cron hết hạn lượt

```bash
chmod +x /opt/cungdi/scripts/cron-credits-expire.sh
crontab -e
```

Thêm:

```cron
*/10 * * * * DEPLOY_DIR=/opt/cungdi /opt/cungdi/scripts/cron-credits-expire.sh >>/tmp/cungdi-credits-cron.log 2>&1
```

## 7. Backup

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
BACKUP_REMOTE_METHOD=rclone
BACKUP_REMOTE_DEST=remote:cungdi-backups
```

hoặc:

```bash
BACKUP_REMOTE_METHOD=scp
BACKUP_REMOTE_DEST=user@backup-host:/backups/cungdi
```

Khôi phục: xem [restore.md](../scripts/restore.md).

## 8. Rollback

```bash
cd /opt/cungdi
git fetch --tags
git checkout <TAG_HOẶC_COMMIT>
docker compose --env-file .env.production -f compose.production.yaml build php caddy
docker compose --env-file .env.production -f compose.production.yaml up -d php caddy
```

Không chạy migration down trên database production. Nếu tag mới đổi schema, rollback code cần restore database backup tương ứng.

## 9. GitHub Actions

Secrets cần tạo:

- `SSH_HOST`
- `SSH_USER`
- `SSH_KEY`
- `SSH_PORT` (tùy chọn, mặc định 22)

CI chạy khi PR/push `main`. Deploy chạy thủ công `workflow_dispatch` hoặc tag `v*`.
