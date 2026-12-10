#!/usr/bin/env bash
# Uptime/readiness probe for cron or an external scheduler.
#
# Usage:
#   APP_BASE_URL=https://riwajgrand.com ./deploy/uptime-check.sh
#
# Optional:
#   MONITORING_WEBHOOK_URL=https://hooks.slack.com/services/...  (JSON {"text": ...})
#   UPTIME_TIMEOUT=10
#
# Exits non-zero when any probe is not HTTP 200, so cron/CI can alert as well.
set -Eeuo pipefail

BASE_URL="${APP_BASE_URL:-http://127.0.0.1:8000}"
TIMEOUT="${UPTIME_TIMEOUT:-10}"
WEBHOOK="${MONITORING_WEBHOOK_URL:-}"
HOSTNAME_VALUE="$(hostname 2>/dev/null || echo unknown)"
STAMP="$(date -u +%Y-%m-%dT%H:%M:%SZ)"

failures=()

for path in /up /ready /; do
  code="$(curl -sS -o /dev/null -w '%{http_code}' --max-time "$TIMEOUT" "${BASE_URL}${path}" 2>/dev/null || true)"
  if [[ "$code" != "200" ]]; then
    failures+=("${path}=${code:-000}")
  fi
done

if [[ ${#failures[@]} -eq 0 ]]; then
  echo "Uptime OK: ${BASE_URL} at ${STAMP}"
  exit 0
fi

message="Riwaj Grand uptime check FAILED on ${HOSTNAME_VALUE} at ${STAMP}: ${failures[*]}"
echo "$message" >&2

if [[ -n "$WEBHOOK" ]]; then
  escaped="$(printf '%s' "$message" | sed 's/\\/\\\\/g; s/"/\\"/g' | tr '\n' ' ')"
  curl -sS --max-time "$TIMEOUT" \
    -H 'Content-Type: application/json' \
    -d "{\"text\":\"${escaped}\"}" \
    "$WEBHOOK" >/dev/null 2>&1 || true
fi

exit 1
