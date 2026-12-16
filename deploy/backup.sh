#!/usr/bin/env bash
# ==============================================================================
# Respaldo diario offsite para pos-birria (PostgreSQL 16 -> age -> Cloudflare R2)
#
# Pensado para ejecutarse vía systemd timer a las 03:00 America/Mexico_City
# (reemplazando el timer de /opt/restaurante). Comparte deploy.lock.
# ==============================================================================
set -euo pipefail
umask 077

DEPLOY_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
BASE_DIR=$(dirname -- "$DEPLOY_DIR")
ENV_FILE="$BASE_DIR/.env"
STATE_DIR="$BASE_DIR/state"
BACKUP_DIR="$BASE_DIR/backups/offsite"
COMPOSE_FILE="$DEPLOY_DIR/compose.prod.yaml"

log() { printf '%s backup: %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
fail() { log "ERROR: $*" >&2; exit 1; }

env_value() {
  local line
  line=$(grep -E "^[[:space:]]*$1=" "$ENV_FILE" | tail -n 1 || true)
  line=${line#*=}; line=${line%\"}; line=${line#\"}; line=${line%\'}; line=${line#\'}
  printf '%s' "$line"
}

[[ -f "$ENV_FILE" ]] || fail "falta $ENV_FILE"
[[ -f "$STATE_DIR/release.env" ]] || fail "falta $STATE_DIR/release.env (aún no hay despliegue activo)"

AGE_PUB=$(env_value BACKUP_AGE_PUBLIC_KEY)
R2_REMOTE=$(env_value BACKUP_R2_REMOTE)
HC_URL=$(env_value BACKUP_HEALTHCHECK_URL)
[[ -n "$AGE_PUB" ]] || fail 'falta BACKUP_AGE_PUBLIC_KEY en .env'
[[ -n "$R2_REMOTE" ]] || fail 'falta BACKUP_R2_REMOTE en .env'

mkdir -p -- "$STATE_DIR" "$BACKUP_DIR"
chmod 700 -- "$STATE_DIR" "$BACKUP_DIR"

exec 9>"$STATE_DIR/deploy.lock"
flock -w 1800 9 || fail 'timeout esperando deploy.lock'

STAMP=$(date -u +%Y%m%dT%H%M%SZ)
RAW_FILE="$BACKUP_DIR/pos-birria-$STAMP.sql.gz"
ENC_FILE="$RAW_FILE.age"
trap 'rm -f -- "$RAW_FILE" "$ENC_FILE"' EXIT

# Cargar imágenes actuales para que compose resuelva sin error
set -a
# shellcheck source=/dev/null
source "$STATE_DIR/release.env"
set +a

docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" exec -T pos-db \
  sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --no-privileges' \
  | gzip -c >"$RAW_FILE"

gzip -t -- "$RAW_FILE" || fail 'gzip corrupto'
zgrep -q -- '-- PostgreSQL database dump complete' "$RAW_FILE" || fail 'pg_dump incompleto'

age -r "$AGE_PUB" -o "$ENC_FILE" "$RAW_FILE"
rclone copyto "$ENC_FILE" "$R2_REMOTE/daily/$(basename -- "$ENC_FILE")"

if [[ -n "$HC_URL" ]]; then
  curl -fsS -m 10 --retry 3 "$HC_URL" >/dev/null || log 'ADVERTENCIA: falló ping a Healthchecks.io'
fi

log "respaldo offsite completado: $(basename -- "$ENC_FILE")"
