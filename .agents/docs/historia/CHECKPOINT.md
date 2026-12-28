# CHECKPOINT — `pos-birria`

- **Fecha:** 2026-12-28
- **En producción (`main`):** `v1.16.1` (en `develop` preparando `v1.17.0` con `TKT-051`)
- **Repositorio:** `git@github.com:orvigas/pos-birria.git`
- El detalle de cada versión está en [CHANGELOG.md](./CHANGELOG.md) e [historia-proyecto.md](./historia-proyecto.md).

## Producción (VPS `179.236.68.95`)
- **Contenedores:** `pos-api`, `pos-worker`, `pos-frontend`, `pos-landing`, `pos-db`, `pos-redis`, `pos-mail`, `pos-webmail` y el Traefik compartido.
- **Catálogo:** menú de molotes (martes a viernes) y de birria (sábado y domingo), 8:30–15:00. Productos por kilo desactivados.
- **Bot:** envíos y venta sugerida activos; IA activa (`google/gemini-3.5-flash-lite`, límite $3/mes, llave vence 2027-12-23).
- **Usuarios activos:** 1 administrador, 1 gerente y 3 cajeros.
- **Crons:** `schedule:run` cada minuto, certificado de correo `04:15` y `pos-birria-backup.timer` `03:00`.
- **Datos operativos:** se borraron las órdenes de prueba el 2026-12-23; la numeración empieza en 1. Copias previas en `/opt/pos-birria/backups/`.
- **Respaldos offsite:** bucket R2 `restaurante-respaldos` (diario, semanal y mensual; con bloqueo de retención), aviso por Healthchecks (el chequeo que usaba `restaurante`). Quedan archivos antiguos de `restaurante` que caducan solos.
- **Credenciales:** `CREDENCIALES-PRODUCCION.txt` (local, ignorado por Git; nunca imprimir su contenido).

## Antes de publicar un release
- Si cambió `deploy/compose.prod.yaml` o `deploy/deploy.sh`, copiarlo primero a `/opt/pos-birria/deploy/` (si no, el CD falla con código 4).
- `deploy/backup.sh` se copia a mano.

## Pendientes
1. **Insumos y recetas:** capturarlos en `Admin → Inventario` y `Admin → Recetas` usando la guía `.agents/docs/manuales/plantilla-insumos-y-recetas.md` para que reportes y costeo sean reales (`insumos = 0`, `recetas = 0`).
2. **Restauración completa:** los respaldos se descargaron y descifraron, pero no se han restaurado en un servidor limpio.
3. **IA:** vigilar en pedidos reales las frases ambiguas (p. ej. «con quesito de más»).
4. **Stalwart (`mail.birriaelmuneco.com/admin`):** ya restaurado a `200 OK` (si vuelve a dar `502`, revisar `x:BlockedIp` por `172.16.0.1` y considerar whitelisting de `172.16.0.0/16`).

## QA local
```bash
docker build -t pos-birria-pos-api-test -f backend/Dockerfile.test backend
docker run --rm --network pos-birria_internal-network -e APP_ENV=testing -e DB_DATABASE=pos_birria_test \
  -v "$PWD/backend:/app" -w /app pos-birria-pos-api-test \
  sh -c "./vendor/bin/pint --test && ./vendor/bin/phpstan analyse --memory-limit=512M && ./vendor/bin/phpunit --no-coverage"
npm --prefix frontend run typecheck && npm --prefix frontend run test:coverage && npm --prefix frontend run build
tests/deploy/backup-copias.sh
```
