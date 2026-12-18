#!/usr/bin/env bash
set -euo pipefail

DEPLOY_DIR="${DEPLOY_DIR:-/opt/cungdi}"
BACKUP_DIR="${BACKUP_DIR:-${DEPLOY_DIR}/backups}"
KEEP_COUNT="${BACKUP_KEEP_COUNT:-14}"
REMOTE_METHOD="${BACKUP_REMOTE_METHOD:-}"
REMOTE_DEST="${BACKUP_REMOTE_DEST:-}"

cd "$DEPLOY_DIR"
set -a
. ./.env.production
set +a

mkdir -p "$BACKUP_DIR"
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
tmp_dir="$(mktemp -d)"
archive="${BACKUP_DIR}/cungdi-${stamp}.tar.gz"

cleanup() {
  rm -rf "$tmp_dir"
}
trap cleanup EXIT

docker compose --env-file .env.production -f compose.production.yaml \
  exec -T db sh -c 'mysqldump -uroot -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines --triggers "$MYSQL_DATABASE"' \
  | gzip -c > "${tmp_dir}/db.sql.gz"

docker run --rm \
  -v cungdi_backend_public_uploads:/data:ro \
  -v "${tmp_dir}:/backup" \
  alpine tar -czf /backup/public-uploads.tar.gz -C /data .

docker run --rm \
  -v cungdi_backend_writable:/writable:ro \
  -v "${tmp_dir}:/backup" \
  alpine tar -czf /backup/writable-uploads.tar.gz -C /writable uploads

tar -czf "$archive" -C "$tmp_dir" db.sql.gz public-uploads.tar.gz writable-uploads.tar.gz

if [[ "$KEEP_COUNT" =~ ^[0-9]+$ ]] && (( KEEP_COUNT > 0)); then
  mapfile -t old_backups < <(find "$BACKUP_DIR" -maxdepth 1 -type f -name 'cungdi-*.tar.gz' -printf '%T@ %p\n' | sort -nr | tail -n "+$((KEEP_COUNT + 1))" | cut -d' ' -f2-)
  for old_backup in "${old_backups[@]}"; do
    rm -f "$old_backup"
  done
fi

case "$REMOTE_METHOD" in
  "")
    ;;
  rclone)
    [[ -n "$REMOTE_DEST" ]] || { echo "BACKUP_REMOTE_DEST chưa được cấu hình." >&2; exit 1; }
    rclone copy "$archive" "$REMOTE_DEST"
    ;;
  scp)
    [[ -n "$REMOTE_DEST" ]] || { echo "BACKUP_REMOTE_DEST chưa được cấu hình." >&2; exit 1; }
    scp "$archive" "$REMOTE_DEST"
    ;;
  *)
    echo "BACKUP_REMOTE_METHOD chỉ hỗ trợ rclone hoặc scp." >&2
    exit 1
    ;;
esac

printf 'Backup đã tạo: %s\n' "$archive"
