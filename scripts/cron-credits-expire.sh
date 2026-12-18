#!/usr/bin/env bash
set -euo pipefail

DEPLOY_DIR="${DEPLOY_DIR:-/opt/cungdi}"
cd "$DEPLOY_DIR"

docker compose --env-file .env.production -f compose.production.yaml \
  exec -T php php spark credits:expire-orders
