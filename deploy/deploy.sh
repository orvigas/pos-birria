#!/usr/bin/env bash
# ==============================================================================
# Despliegue atómico en VPS para pos-birria (Dual Frontend: POS + Landing)
#
# Uso (directo o vía authorized_keys command="/opt/pos-birria/deploy/deploy.sh"):
#   deploy <sha40> <api_digest> <frontend_digest> <landing_digest> <deploy_sum>
# ==============================================================================
set -euo pipefail
umask 077

DEPLOY_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
BASE_DIR=$(dirname -- "$DEPLOY_DIR")
ENV_FILE="$BASE_DIR/.env"
STATE_DIR="$BASE_DIR/state"
BACKUP_DIR="$BASE_DIR/backups"
COMPOSE_FILE="$DEPLOY_DIR/compose.prod.yaml"
DEPLOY_FILES=(compose.prod.yaml deploy.sh)
KEEP_BACKUPS=7
HEALTH_TIMEOUT=180
PROBE_TIMEOUT=60
LOCK_TIMEOUT=1800

log() { printf '%s deploy: %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
fail() {
  local code=$1
  shift
  log "ERROR: $*" >&2
  exit "$code"
}

deploy_sum() {
  (cd -- "$DEPLOY_DIR" && sha256sum -- "${DEPLOY_FILES[@]}" | sha256sum | cut -c1-64)
}

env_value() {
  local line
  line=$(grep -E "^[[:space:]]*$1=" "$ENV_FILE" | tail -n 1 || true)
  line=${line#*=}; line=${line%\"}; line=${line#\"}; line=${line%\'}; line=${line#\'}
  printf '%s' "$line"
}

# --- Argumentos ---------------------------------------------------------------
if [[ -n "${SSH_ORIGINAL_COMMAND:-}" ]]; then
  [[ "$SSH_ORIGINAL_COMMAND" =~ ^[A-Za-z0-9:\ ]+$ ]] || fail 2 'comando SSH no permitido'
  read -r -a ARGS <<<"$SSH_ORIGINAL_COMMAND"
else
  ARGS=("$@")
fi
[[ ${#ARGS[@]} -eq 6 && "${ARGS[0]}" == deploy ]] || fail 2 'uso: deploy <sha> <digest api> <digest frontend> <digest landing> <suma deploy/>'
SHA=${ARGS[1]}
API_DIGEST=${ARGS[2]}
FRONTEND_DIGEST=${ARGS[3]}
LANDING_DIGEST=${ARGS[4]}
EXPECTED_SUM=${ARGS[5]}
[[ "$SHA" =~ ^[0-9a-f]{40}$ ]] || fail 2 'sha del commit inválido'
[[ "$API_DIGEST" =~ ^sha256:[0-9a-f]{64}$ ]] || fail 2 'digest de pos-api inválido'
[[ "$FRONTEND_DIGEST" =~ ^sha256:[0-9a-f]{64}$ ]] || fail 2 'digest de pos-frontend inválido'
[[ "$LANDING_DIGEST" =~ ^sha256:[0-9a-f]{64}$ ]] || fail 2 'digest de pos-landing inválido'
[[ "$EXPECTED_SUM" =~ ^[0-9a-f]{64}$ ]] || fail 2 'suma de deploy/ inválida'

# --- Precondiciones -----------------------------------------------------------
[[ -f "$ENV_FILE" ]] || fail 3 "falta $ENV_FILE"
[[ "$(stat -c '%a' -- "$ENV_FILE")" == 600 ]] || fail 3 "$ENV_FILE debe tener permisos 600"
ACTUAL_SUM=$(deploy_sum)
[[ "$ACTUAL_SUM" == "$EXPECTED_SUM" ]] || fail 4 "deploy/ instalado no coincide con el commit $SHA: actualízalo en el VPS"

REGISTRY=$(env_value POS_REGISTRY)
REGISTRY=${REGISTRY:-ghcr.io/orvigas}
APP_DOMAIN=$(env_value POS_APP_DOMAIN)
[[ "$APP_DOMAIN" =~ ^[a-z0-9.-]+$ ]] || fail 3 'POS_APP_DOMAIN inválido o ausente'
LANDING_DOMAIN=$(env_value LANDING_DOMAIN)
[[ "$LANDING_DOMAIN" =~ ^[a-z0-9.-]+$ ]] || fail 3 'LANDING_DOMAIN inválido o ausente'
PROBE_ADDRESS=$(env_value POS_PROBE_ADDRESS)
PROBE_ADDRESS=${PROBE_ADDRESS:-127.0.0.1}
ENABLE_WORKER=$(env_value POS_ENABLE_WORKER)
ENABLE_WORKER=${ENABLE_WORKER:-false}

API_IMAGE="$REGISTRY/pos-birria-api@$API_DIGEST"
FRONTEND_IMAGE="$REGISTRY/pos-birria-frontend@$FRONTEND_DIGEST"
LANDING_IMAGE="$REGISTRY/pos-birria-landing@$LANDING_DIGEST"

mkdir -p -- "$STATE_DIR" "$BACKUP_DIR"
chmod 700 -- "$STATE_DIR" "$BACKUP_DIR"

exec 9>"$STATE_DIR/deploy.lock"
if ! flock -n 9; then
  log 'esperando otro despliegue en curso...'
  flock -w "$LOCK_TIMEOUT" 9 || fail 5 'timeout esperando deploy.lock'
fi

PREVIOUS_API_IMAGE=''
PREVIOUS_FRONTEND_IMAGE=''
PREVIOUS_LANDING_IMAGE=''
if [[ -f "$STATE_DIR/release.env" ]]; then
  PREVIOUS_API_IMAGE=$(sed -n 's/^POS_API_IMAGE=//p' "$STATE_DIR/release.env")
  PREVIOUS_FRONTEND_IMAGE=$(sed -n 's/^POS_FRONTEND_IMAGE=//p' "$STATE_DIR/release.env")
  PREVIOUS_LANDING_IMAGE=$(sed -n 's/^POS_LANDING_IMAGE=//p' "$STATE_DIR/release.env")
fi

compose() {
  local api_img=$1 fe_img=$2 land_img=$3
  shift 3
  POS_API_IMAGE="$api_img" POS_FRONTEND_IMAGE="$fe_img" POS_LANDING_IMAGE="$land_img" \
    docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"
}

compose_new() { compose "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE" "$@"; }

record() {
  printf '%s %s api=%s frontend=%s landing=%s result=%s\n' \
    "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$SHA" "$API_DIGEST" "$FRONTEND_DIGEST" "$LANDING_DIGEST" "$1" >>"$STATE_DIR/releases.log"
}

dump_logs() {
  local service=$1 api_img=$2 fe_img=$3 land_img=$4
  log "últimas 50 líneas de log de $service:"
  compose "$api_img" "$fe_img" "$land_img" logs --tail 50 --no-color "$service" >&2 || true
}

wait_healthy() {
  local service=$1 api_img=$2 fe_img=$3 land_img=$4 id status restarts deadline=$((SECONDS + HEALTH_TIMEOUT))
  while ((SECONDS < deadline)); do
    id=$(compose "$api_img" "$fe_img" "$land_img" ps -aq "$service")
    if [[ -n "$id" ]]; then
      status=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}none{{end}}' "$id")
      restarts=$(docker inspect -f '{{.RestartCount}}' "$id")
      [[ "$status" == healthy ]] && return 0
      if [[ "$restarts" -gt 0 || "$(docker inspect -f '{{.State.Status}}' "$id")" == exited ]]; then return 1; fi
    fi
    sleep 2
  done
  return 1
}

probe_https() {
  local host=$1 path=$2 deadline=$((SECONDS + PROBE_TIMEOUT))
  while ((SECONDS < deadline)); do
    if curl -fs -k -o /dev/null --max-time 5 --resolve "$host:443:$PROBE_ADDRESS" "https://$host$path"; then return 0; fi
    sleep 2
  done
  return 1
}

log "inicio: commit $SHA, api $API_DIGEST, frontend $FRONTEND_DIGEST, landing $LANDING_DIGEST"

# --- 1. Pull de imágenes ------------------------------------------------------
docker pull --quiet "$API_IMAGE" >/dev/null || { record pull_failed; fail 10 'falló docker pull pos-api'; }
docker pull --quiet "$FRONTEND_IMAGE" >/dev/null || { record pull_failed; fail 10 'falló docker pull pos-frontend'; }
docker pull --quiet "$LANDING_IMAGE" >/dev/null || { record pull_failed; fail 10 'falló docker pull pos-landing'; }
log 'imágenes descargadas'

# --- 2. Servicios de datos ----------------------------------------------------
compose_new up -d --wait --wait-timeout 180 pos-db pos-redis || { record data_failed; fail 11 'pos-db o pos-redis no quedó healthy'; }

# --- 3. Respaldo PostgreSQL previo a migración --------------------------------
DUMP="$BACKUP_DIR/$(date -u +%Y%m%dT%H%M%SZ)-${SHA:0:12}.sql.gz"
if ! compose_new exec -T pos-db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner --no-privileges' | gzip -c >"$DUMP.partial"; then
  rm -f -- "$DUMP.partial"
  record dump_failed
  fail 12 'falló pg_dump previo; no se aplicaron cambios'
fi
if ! gzip -t -- "$DUMP.partial" || ! zgrep -q -- '-- PostgreSQL database dump complete' "$DUMP.partial"; then
  rm -f -- "$DUMP.partial"
  record dump_failed
  fail 12 'respaldo corrupto o incompleto'
fi
mv -- "$DUMP.partial" "$DUMP"
find "$BACKUP_DIR" -maxdepth 1 -type f -name '*.sql.gz' -printf '%T@ %p\n' | sort -rn | tail -n +$((KEEP_BACKUPS + 1)) | cut -d' ' -f2- |
  while IFS= read -r old; do rm -f -- "$old"; done
log "respaldo creado y verificado: $(basename -- "$DUMP")"

# --- 4. Migraciones + Seeders base + Bootstrap admin --------------------------
if ! compose_new run --rm --no-deps pos-migrate; then
  record migrate_failed
  fail 13 "falló pos-migrate; revisa respaldo $(basename -- "$DUMP")"
fi
log 'migraciones, catálogos base y bootstrap verificados'

# --- 5. API (y Worker opcional) -----------------------------------------------
if [[ "$ENABLE_WORKER" == true ]]; then
  compose_new --profile worker up -d --no-deps pos-api pos-worker
else
  compose_new up -d --no-deps pos-api
fi

if ! wait_healthy pos-api "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE" || ! probe_https "$APP_DOMAIN" /api/v1/health; then
  dump_logs pos-api "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE"
  log 'pos-api no pasó healthcheck o probe Traefik /api/v1/health'
  if [[ -n "$PREVIOUS_API_IMAGE" ]]; then
    if [[ "$ENABLE_WORKER" == true ]]; then
      compose "$PREVIOUS_API_IMAGE" "${PREVIOUS_FRONTEND_IMAGE:-$FRONTEND_IMAGE}" "${PREVIOUS_LANDING_IMAGE:-$LANDING_IMAGE}" --profile worker up -d --no-deps pos-api pos-worker || true
    else
      compose "$PREVIOUS_API_IMAGE" "${PREVIOUS_FRONTEND_IMAGE:-$FRONTEND_IMAGE}" "${PREVIOUS_LANDING_IMAGE:-$LANDING_IMAGE}" up -d --no-deps pos-api || true
    fi
    wait_healthy pos-api "$PREVIOUS_API_IMAGE" "${PREVIOUS_FRONTEND_IMAGE:-$FRONTEND_IMAGE}" "${PREVIOUS_LANDING_IMAGE:-$LANDING_IMAGE}" || log 'ADVERTENCIA: rollback de pos-api no quedó healthy'
  fi
  record api_failed
  fail 15 'falló pos-api; rollback aplicado si había versión previa'
fi
log 'pos-api healthy (/api/v1/health ok)'

# --- 6. Frontends (POS PWA + Landing Pública) ---------------------------------
compose_new up -d --no-deps pos-frontend pos-landing
if wait_healthy pos-frontend "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE" \
  && wait_healthy pos-landing "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE" \
  && probe_https "$APP_DOMAIN" /healthz \
  && probe_https "$LANDING_DOMAIN" /healthz; then
  if [[ -f "$STATE_DIR/release.env" ]]; then mv -f -- "$STATE_DIR/release.env" "$STATE_DIR/release.env.previous"; fi
  printf 'POS_API_IMAGE=%s\nPOS_FRONTEND_IMAGE=%s\nPOS_LANDING_IMAGE=%s\nPOS_COMMIT=%s\n' \
    "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE" "$SHA" >"$STATE_DIR/release.env.tmp"
  chmod 644 -- "$STATE_DIR/release.env.tmp"
  mv -f -- "$STATE_DIR/release.env.tmp" "$STATE_DIR/release.env"
  record ok
  log "despliegue exitoso: $SHA"
  exit 0
fi

# --- Rollback -----------------------------------------------------------------
dump_logs pos-frontend "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE"
dump_logs pos-landing "$API_IMAGE" "$FRONTEND_IMAGE" "$LANDING_IMAGE"
log 'pos-frontend o pos-landing no pasó healthcheck o probe Traefik'
if [[ -n "$PREVIOUS_FRONTEND_IMAGE" && -n "$PREVIOUS_API_IMAGE" && -n "$PREVIOUS_LANDING_IMAGE" ]]; then
  if [[ "$ENABLE_WORKER" == true ]]; then
    compose "$PREVIOUS_API_IMAGE" "$PREVIOUS_FRONTEND_IMAGE" "$PREVIOUS_LANDING_IMAGE" --profile worker up -d --no-deps pos-api pos-worker pos-frontend pos-landing || true
  else
    compose "$PREVIOUS_API_IMAGE" "$PREVIOUS_FRONTEND_IMAGE" "$PREVIOUS_LANDING_IMAGE" up -d --no-deps pos-api pos-frontend pos-landing || true
  fi
  record frontends_failed_rolled_back
  fail 21 'frontends fallaron; versión anterior restaurada'
fi
record frontends_failed_no_previous
fail 20 'primer despliegue falló en pos-frontend o pos-landing'
