#!/usr/bin/env bash
# Verifica a qué carpetas de R2 sube backup.sh según la fecha, con docker/rclone/age/date simulados.
set -euo pipefail
REPO=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/../.." && pwd -P)
T=$(mktemp -d); trap 'rm -rf -- "$T"' EXIT
mkdir -p "$T/base/deploy" "$T/base/state" "$T/bin"
cp "$REPO/deploy/backup.sh" "$T/base/deploy/"
printf 'BACKUP_AGE_PUBLIC_KEY=age1x\nBACKUP_R2_REMOTE=r2:b\n' >"$T/base/.env"
: >"$T/base/state/release.env"
stub() { printf '#!/usr/bin/env bash\n%s\n' "$2" >"$T/bin/$1"; chmod +x "$T/bin/$1"; }
stub flock 'exit 0'
stub age 'out=$4; cp "$5" "$out"'
stub rclone 'echo "$3" >>"$LOG"'
stub docker 'case "$*" in *pg_dump*) echo "-- PostgreSQL database dump complete";; "volume inspect"*) exit 0;; run*) echo datos | gzip;; esac'
# date simulado: FECHA=AAAA-MM-DD
stub date 'python3 -c "import sys,datetime,os; d=datetime.datetime.fromisoformat(os.environ[\"FECHA\"]+\"T09:00:00\"); print(d.strftime(sys.argv[1][1:]))" "${@: -1}"'
stub chmod 'exit 0'   # backup.sh usa la sintaxis GNU "chmod 700 --" (va al final: stub usa chmod)

fallos=0
probar() { # fecha, carpetas esperadas
  export FECHA=$1 LOG="$T/subidas"; : >"$LOG"
  PATH="$T/bin:$PATH" bash "$T/base/deploy/backup.sh" >/dev/null
  local got n
  got=$(sed 's#^r2:b/##; s#/.*##' "$LOG" | sort -u | tr '\n' ' ')
  n=$(wc -l <"$LOG" | tr -d ' ')
  local esperado=($2)
  if [[ "$got" == "$2 " && "$n" == $((6 * ${#esperado[@]})) ]]; then echo "ok   $1 -> $2"
  else echo "FALLA $1: esperaba '$2', subió '$got' ($n archivos)"; fallos=1; fi
}
probar 2026-12-22 'daily'                  # martes
probar 2026-12-27 'daily weekly'           # domingo
probar 2027-01-01 'daily monthly'          # día 1 (viernes)
probar 2026-11-01 'daily monthly weekly'   # domingo y día 1

# Las fotos subidas desde Admin y los comprobantes viven en volúmenes propios
for v in pos-media pos-private; do
  if grep -q "/$v-" "$T/subidas"; then echo "ok   incluye $v"; else echo "FALLA no respalda $v"; fallos=1; fi
done
exit $fallos
