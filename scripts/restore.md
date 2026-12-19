# Khôi phục production

Chỉ chạy trên VM production sau khi đã xác nhận backup cần khôi phục.

## 1. Giải nén bundle

```bash
cd /opt/cungdi
mkdir -p /tmp/cungdi-restore
tar -xzf backups/cungdi-YYYYMMDDTHHMMSSZ.tar.gz -C /tmp/cungdi-restore
```

## 2. Dừng PHP/Caddy

```bash
docker compose --env-file .env.production -f compose.production.yaml stop php caddy
```

## 3. Khôi phục MySQL

```bash
gzip -dc /tmp/cungdi-restore/db.sql.gz \
  | docker compose --env-file .env.production -f compose.production.yaml \
      exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
```

Nếu database hiện tại có schema khác, tạo database mới hoặc drop/recreate database test trước khi import. Không dùng lệnh này trên database thật khi chưa xác nhận.

## 4. Khôi phục upload

```bash
docker run --rm \
  -v cungdi_backend_public_uploads:/data \
  -v /tmp/cungdi-restore:/restore \
  alpine sh -c 'rm -rf /data/* && tar -xzf /restore/public-uploads.tar.gz -C /data'

docker run --rm \
  -v cungdi_backend_writable:/writable \
  -v /tmp/cungdi-restore:/restore \
  alpine sh -c 'rm -rf /writable/uploads && tar -xzf /restore/writable-uploads.tar.gz -C /writable'
```

## 5. Khởi động lại

```bash
docker compose --env-file .env.production -f compose.production.yaml up -d php caddy
curl -fsS https://<DOMAIN>/api/health
```
