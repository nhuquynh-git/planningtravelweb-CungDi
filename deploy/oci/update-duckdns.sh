#!/usr/bin/env bash
set -euo pipefail

cd /opt/cungdi
domain="$(grep '^DUCKDNS_DOMAIN=' .env.production | cut -d= -f2-)"
token="$(grep '^DUCKDNS_TOKEN=' .env.production | cut -d= -f2-)"

response="$(curl -fsS "https://www.duckdns.org/update?domains=${domain}&token=${token}&verbose=true")"
if [[ "$response" != OK* ]]; then
  echo "DuckDNS update failed" >&2
  exit 1
fi
