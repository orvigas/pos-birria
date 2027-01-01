# CHECKPOINT — `pos-birria`

- **Fecha:** 2027-01-01
- **En producción:** `v1.26.0` (`TKT-067`), publicado el 2027-01-01 desde `main` (`e0ea288`). CI y despliegue en verde; POS, landing y `/api/v1/health` respondieron `200`, y el catálogo público cobra `+$5` por Molote de Birria en los combos #25 y #26.
- **Manuales:** los 4 PDF `v1.26.0` se enviaron por correo.
- **Repositorio:** `git@github.com:orvigas/pos-birria.git`
- El detalle de cada versión está en [CHANGELOG.md](./CHANGELOG.md) e [historia-proyecto.md](./historia-proyecto.md).

## Producción (VPS `179.236.68.95`)
- **Contenedores:** `pos-api`, `pos-worker`, `pos-frontend`, `pos-landing`, `pos-db`, `pos-redis`, `pos-mail`, `pos-webmail` y el Traefik compartido.
- **Catálogo:** menú de molotes (martes a viernes) y de birria (sábado y domingo), 8:30–15:00. Productos por kilo desactivados. Quesabirria con **queso asadero**, 26 fotos comerciales importadas y `combo #25` con `+$8` en Refresco (`TKT-051`).
- **Bot & Meta:** envíos, venta sugerida e IA activos (`google/gemini-3.5-flash-lite`, límite $3/mes, llave vence 2027-12-23). **Facebook Graph API `v26.0`** (`META_FACEBOOK_PAGE_ID=1524143984111772`) activo en vivo con Page Access Token permanente (feed cacheado en Redis 20 min + publicación desde POS).
- **Usuarios activos:** 1 administrador, 1 gerente y 3 cajeros (manuales PDF `v1.18.0` enviados por correo).
- **Crons:** `schedule:run` cada minuto, certificado de correo `04:15` y `pos-birria-backup.timer` `03:00`.
- **Datos operativos:** preservados sin eliminación (`Expand → Backfill → Contract` + guardia CI). Copias previas en `/opt/pos-birria/backups/`.
- **Respaldos offsite:** bucket R2 `restaurante-respaldos` (diario, semanal y mensual; con bloqueo de retención), aviso por Healthchecks.
- **Credenciales:** `CREDENCIALES-PRODUCCION.txt` consolidado con las 53 variables activas del VPS y `rclone.conf` (local, `chmod 600`, ignorado por Git; nunca imprimir su contenido).

## Antes de publicar un release
- **Seguimiento de `v1.26.0`:** antes del próximo día de venta, cerrar y abrir la app en cada dispositivo, revisar que no quede nada por sincronizar y confirmar que el Antojo con dos molotes de birria y agua cobre `$90`. Pendiente del propietario: la Quesabirria figura como «queso Oaxaca» en producción y como «asadero» en este checkpoint.
- **Migración única:** una base anterior a `v1.25.1` (incluida la local de desarrollo) debe pasar primero por `v1.25.1`. Respaldo previo: `/opt/pos-birria/backups/manual/20270101T080258Z-pre-tkt067.sql.gz`.
- **Seguimiento de `v1.25.1`:** antes del próximo día de venta, cerrar y abrir la app en cada dispositivo, revisar que no quede nada por sincronizar, hacer un cobro de prueba en tablet y celular y avisar a los cajeros del nuevo cobro.
- Si cambió `deploy/compose.prod.yaml` o `deploy/deploy.sh`, copiarlo primero a `/opt/pos-birria/deploy/` (si no, el CD falla con código 4).
- `deploy/backup.sh` se copia a mano.

## Pendientes
0. **Tickets futuros:** «Enviar a cocina», agrupar productos repetidos y agregar sin modal; fallo intermitente de una prueba de PIN en `ordenes.spec.ts`; y de la Fase A: pagos aceptados en `PENDIENTE_PAGO` de un turno cerrado; `lock_timeout` en migraciones; persistir el aviso de recaptura; mensaje en español al cobrar una orden abierta sin red. No probado en QA: WhatsApp E2E, canal Mesa, impresión, móvil, `pg_dump` y rollback.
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
