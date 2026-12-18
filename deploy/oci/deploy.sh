#!/usr/bin/env bash
set -euo pipefail

cd /opt/cungdi
export APP_ENV_FILE=.env.production

docker compose -f compose.production.yaml --env-file .env.production pull db 9router
docker compose -f compose.production.yaml --env-file .env.production build php caddy
docker compose -f compose.production.yaml --env-file .env.production up -d db 9router

docker compose -f compose.production.yaml --env-file .env.production run --rm php php spark migrate -n "CodeIgniter\Shield"
docker compose -f compose.production.yaml --env-file .env.production run --rm php php spark migrate -n "CodeIgniter\Settings"
docker compose -f compose.production.yaml --env-file .env.production run --rm php php spark migrate -n App

docker compose -f compose.production.yaml --env-file .env.production up -d php caddy

domain="$(grep '^DOMAIN=' .env.production | cut -d= -f2-)"
curl --retry 20 --retry-delay 5 --retry-all-errors -fsS "https://${domain}/api/health"
docker compose -f compose.production.yaml --env-file .env.production ps
