#!/usr/bin/env bash
# ==============================================================================
# Respaldo offsite (diario, semanal y mensual) para pos-birria (PostgreSQL 16 + correo -> age -> R2)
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
PROJECT_NAME=$(env_value COMPOSE_PROJECT_NAME)
PROJECT_NAME=${PROJECT_NAME:-pos-birria}
[[ -n "$AGE_PUB" ]] || fail 'falta BACKUP_AGE_PUBLIC_KEY en .env'
[[ -n "$R2_REMOTE" ]] || fail 'falta BACKUP_R2_REMOTE en .env'

mkdir -p -- "$STATE_DIR" "$BACKUP_DIR"
chmod 700 -- "$STATE_DIR" "$BACKUP_DIR"

exec 9>"$STATE_DIR/deploy.lock"
flock -w 1800 9 || fail 'timeout esperando deploy.lock'

STAMP=$(date -u +%Y%m%dT%H%M%SZ)
# Cada respaldo va a daily/; los domingos también a weekly/ y el día 1 a monthly/.
# La caducidad y el bloqueo de cada carpeta se configuran en el bucket de R2.
DESTINOS=(daily)
if [[ "$(date -u +%u)" == 7 ]]; then DESTINOS+=(weekly); fi
if [[ "$(date -u +%d)" == 01 ]]; then DESTINOS+=(monthly); fi
RAW_FILE="$BACKUP_DIR/pos-birria-$STAMP.sql.gz"
ENC_FILE="$RAW_FILE.age"
TEMP_FILES=("$RAW_FILE" "$ENC_FILE")
MAIL_WAS_RUNNING=false

# Cargar imágenes actuales para que compose resuelva sin error
set -a
# shellcheck source=/dev/null
source "$STATE_DIR/release.env"
set +a

restart_mail_if_needed() {
  if [[ "$MAIL_WAS_RUNNING" == true ]]; then
    log 'reiniciando pos-mail tras respaldo de RocksDB...'
    docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" --profile mail start pos-mail >/dev/null || \
      log 'ADVERTENCIA: no se pudo reiniciar pos-mail automáticamente'
    MAIL_WAS_RUNNING=false
  fi
}

cleanup() {
  restart_mail_if_needed
  local f
  for f in "${TEMP_FILES[@]}"; do
    rm -f -- "$f"
  done
}
trap cleanup EXIT

subir() {
  local archivo=$1 destino
  for destino in "${DESTINOS[@]}"; do
    rclone copyto --s3-no-check-bucket "$archivo" "$R2_REMOTE/$destino/$(basename -- "$archivo")"
  done
}

backup_volume() {
  local vol_name=$1
  local label=$2
  local stop_mail=${3:-false}

  if ! docker volume inspect "$vol_name" >/dev/null 2>&1; then
    log "volumen $vol_name no existe; se omite respaldo de $label"
    return 0
  fi

  local raw_vol="$BACKUP_DIR/$label-$STAMP.tar.gz"
  local enc_vol="$raw_vol.age"
  TEMP_FILES+=("$raw_vol" "$enc_vol")

  if [[ "$stop_mail" == true ]]; then
    local running_id
    running_id=$(docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" --profile mail ps --status running -q pos-mail 2>/dev/null || true)
    if [[ -n "$running_id" ]]; then
      MAIL_WAS_RUNNING=true
      log 'deteniendo brevemente pos-mail para respaldo consistente de RocksDB...'
      docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" --profile mail stop pos-mail >/dev/null
    fi
  fi

  docker run --rm -v "$vol_name:/data:ro" alpine:3.21 tar -C /data -czf - . >"$raw_vol"

  # Reiniciar pos-mail de inmediato antes de cifrar/subir para minimizar downtime
  if [[ "$stop_mail" == true ]]; then
    restart_mail_if_needed
  fi

  gzip -t -- "$raw_vol" || fail "gzip corrupto en respaldo de $label"
  age -r "$AGE_PUB" -o "$enc_vol" "$raw_vol"
  subir "$enc_vol"
  rm -f -- "$raw_vol" "$enc_vol"
  log "respaldo de volumen completado: $(basename -- "$enc_vol")"
}

# --- Base de datos PostgreSQL 16 ----------------------------------------------
docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" exec -T pos-db \
  sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --no-privileges' \
  | gzip -c >"$RAW_FILE"

gzip -t -- "$RAW_FILE" || fail 'gzip corrupto'
zgrep -q -- '-- PostgreSQL database dump complete' "$RAW_FILE" || fail 'pg_dump incompleto'

age -r "$AGE_PUB" -o "$ENC_FILE" "$RAW_FILE"
subir "$ENC_FILE"
rm -f -- "$RAW_FILE" "$ENC_FILE"

# --- Volúmenes de correo (solo si existen — TKT-033) --------------------------
backup_volume "${PROJECT_NAME}_pos-mail-etc" "pos-mail-etc" false
backup_volume "${PROJECT_NAME}_pos-mail-data" "pos-mail-data" true
backup_volume "${PROJECT_NAME}_pos-webmail-data" "pos-webmail-data" false

# --- Fotos de productos y comprobantes de pago --------------------------------
backup_volume "${PROJECT_NAME}_pos-media" "pos-media" false
backup_volume "${PROJECT_NAME}_pos-private" "pos-private" false

if [[ -n "$HC_URL" ]]; then
  curl -fsS -m 10 --retry 3 "$HC_URL" >/dev/null || log 'ADVERTENCIA: falló ping a Healthchecks.io'
fi

log "respaldo offsite completado: $(basename -- "$ENC_FILE")"
