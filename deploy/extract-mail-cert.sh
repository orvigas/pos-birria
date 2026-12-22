#!/usr/bin/env bash
# ==============================================================================
# Extractor idempotente de certificado TLS para Stalwart (pos-mail)
#
# Lee cert.pem y key.pem de `mail.birriaelmuneco.com` desde el `acme.json`
# gestionado por Traefik, compara SHA-256 contra el volumen `pos-mail-certs`
# y solo actualiza + reinicia `pos-mail` cuando el certificado cambió.
#
# Uso recomendado (cron diario):
#   /opt/pos-birria/deploy/extract-mail-cert.sh
#
# Variables opcionales:
#   MAIL_DOMAIN   (default: valor en .env o mail.birriaelmuneco.com)
#   ACME_JSON     (default: autodetecta /opt/traefik/acme.json, etc.)
#   CERT_VOLUME   (default: <COMPOSE_PROJECT_NAME>_pos-mail-certs)
# ==============================================================================
set -euo pipefail
umask 077

DEPLOY_DIR=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)
BASE_DIR=$(dirname -- "$DEPLOY_DIR")
ENV_FILE="$BASE_DIR/.env"
COMPOSE_FILE="$DEPLOY_DIR/compose.prod.yaml"

log() { printf '%s mail-cert: %s\n' "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$*"; }
fail() { log "ERROR: $*" >&2; exit 1; }

env_value() {
  local line
  [[ -f "$ENV_FILE" ]] || { printf ''; return 0; }
  line=$(grep -E "^[[:space:]]*$1=" "$ENV_FILE" | tail -n 1 || true)
  line=${line#*=}; line=${line%\"}; line=${line#\"}; line=${line%\'}; line=${line#\'}
  printf '%s' "$line"
}

command -v jq >/dev/null 2>&1 || fail 'se requiere jq instalado'
command -v base64 >/dev/null 2>&1 || fail 'se requiere base64 instalado'
command -v sha256sum >/dev/null 2>&1 || fail 'se requiere sha256sum instalado'
command -v docker >/dev/null 2>&1 || fail 'se requiere docker instalado'

MAIL_DOMAIN=${MAIL_DOMAIN:-$(env_value MAIL_DOMAIN)}
MAIL_DOMAIN=${MAIL_DOMAIN:-mail.birriaelmuneco.com}

PROJECT_NAME=$(env_value COMPOSE_PROJECT_NAME)
PROJECT_NAME=${PROJECT_NAME:-pos-birria}
CERT_VOLUME=${CERT_VOLUME:-${PROJECT_NAME}_pos-mail-certs}

if [[ -z "${ACME_JSON:-}" ]]; then
  for candidate in \
    /opt/traefik/acme.json \
    /opt/traefik/letsencrypt/acme.json \
    /etc/traefik/acme.json \
    /letsencrypt/acme.json; do
    if [[ -f "$candidate" ]]; then
      ACME_JSON="$candidate"
      break
    fi
  done
fi
[[ -n "${ACME_JSON:-}" && -f "$ACME_JSON" ]] || fail 'no se encontró acme.json de Traefik (define ACME_JSON=/ruta/acme.json)'

TMP_DIR=$(mktemp -d)
trap 'rm -rf -- "$TMP_DIR"' EXIT

CERT_B64=$(jq -r --arg d "$MAIL_DOMAIN" '
  [.. | objects | select(.Certificates? != null) | .Certificates[]
   | select((.domain.main == $d) or ((.domain.sans // []) | index($d) != null))
   | .certificate] | first // empty
' "$ACME_JSON")

KEY_B64=$(jq -r --arg d "$MAIL_DOMAIN" '
  [.. | objects | select(.Certificates? != null) | .Certificates[]
   | select((.domain.main == $d) or ((.domain.sans // []) | index($d) != null))
   | .key] | first // empty
' "$ACME_JSON")

[[ -n "$CERT_B64" && -n "$KEY_B64" ]] || fail "no se encontró certificado para $MAIL_DOMAIN en $ACME_JSON"

printf '%s' "$CERT_B64" | base64 -d >"$TMP_DIR/cert.pem"
printf '%s' "$KEY_B64" | base64 -d >"$TMP_DIR/key.pem"
[[ -s "$TMP_DIR/cert.pem" && -s "$TMP_DIR/key.pem" ]] || fail "certificado o llave vacíos tras decodificar base64 para $MAIL_DOMAIN"
grep -q 'BEGIN CERTIFICATE' "$TMP_DIR/cert.pem" || fail "cert.pem decodificado no contiene un bloque PEM válido"
grep -qE 'BEGIN ([A-Z0-9 ]+)?PRIVATE KEY' "$TMP_DIR/key.pem" || fail "key.pem decodificado no contiene una llave privada PEM válida"
chmod 644 "$TMP_DIR/cert.pem"
chmod 600 "$TMP_DIR/key.pem"

NEW_HASH=$(cat "$TMP_DIR/cert.pem" "$TMP_DIR/key.pem" | sha256sum | awk '{print $1}')

docker volume inspect "$CERT_VOLUME" >/dev/null 2>&1 || docker volume create "$CERT_VOLUME" >/dev/null

CUR_HASH=$(docker run --rm -v "$CERT_VOLUME:/certs:ro" alpine:3.21 \
  sh -c 'if [ -f /certs/cert.pem ] && [ -f /certs/key.pem ]; then cat /certs/cert.pem /certs/key.pem | sha256sum | awk "{print \$1}"; fi' || true)

if [[ "$NEW_HASH" == "$CUR_HASH" ]]; then
  log "certificado de $MAIL_DOMAIN sin cambios (${NEW_HASH:0:12})"
  exit 0
fi

docker run --rm \
  -v "$CERT_VOLUME:/certs" \
  -v "$TMP_DIR:/src:ro" \
  alpine:3.21 sh -c '
    set -eu
    install -m 644 /src/cert.pem /certs/cert.pem.tmp
    install -m 600 /src/key.pem /certs/key.pem.tmp
    mv /certs/cert.pem.tmp /certs/cert.pem
    mv /certs/key.pem.tmp /certs/key.pem
  '

log "certificado de $MAIL_DOMAIN actualizado en $CERT_VOLUME (${NEW_HASH:0:12})"

if [[ -f "$ENV_FILE" ]]; then
  if [[ -f "$BASE_DIR/state/release.env" ]]; then
    set -a
    # shellcheck source=/dev/null
    source "$BASE_DIR/state/release.env"
    set +a
  fi
  RUNNING_ID=$(docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" --profile mail ps --status running -q pos-mail 2>/dev/null || true)
  if [[ -n "$RUNNING_ID" ]]; then
    log 'reiniciando pos-mail para cargar el nuevo certificado TLS...'
    docker compose -f "$COMPOSE_FILE" --env-file "$ENV_FILE" --profile mail restart pos-mail >/dev/null
    log 'pos-mail reiniciado'
  fi
fi
