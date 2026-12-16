# TKT-009: Hardening de Infraestructura VPS y Reemplazo Limpio de `restaurante`

- **Estado:** Documentado
- **Fase:** Fase 1 (DevOps / Producción VPS)
- **Módulos afectados:** `backend` (`Dockerfile`, `pos:bootstrap-admin`), `frontend` (`vite.config.ts`, `nginx.conf`), `deploy/` (`compose.prod.yaml`, `deploy.sh`, `backup.sh`, `env.production.example`), `.github/workflows/deploy-vps.yml`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Preparar `pos-birria` para reemplazar limpiamente a `/opt/restaurante` en el VPS Hostinger (1 vCPU / 4 GB RAM / Ubuntu 24.04) sobre Traefik compartido, corrigiendo todas las brechas de producción detectadas en auditoría, optimizando el presupuesto de RAM/CPU, automatizando el bootstrap inicial (catálogos base + usuario administrador), alineando CI/CD con `git@github.com:orvigas/pos-birria.git` y habilitando respaldos offsite cifrados (`age` + Cloudflare R2 + Healthchecks.io).

## Criterios de Aceptación

- [x] `frontend/vite.config.ts` excluye `/api/` y `/up` de `navigateFallbackDenylist` en Workbox.
- [x] `frontend/nginx.conf` emite cabeceras de seguridad (`X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Strict-Transport-Security`) en todos los bloques `location`.
- [x] `backend/Dockerfile` ejecuta `php artisan route:cache` y soporta ejecución con `read_only: true`.
- [x] Comando idempotente `php artisan pos:bootstrap-admin` probado con PHPUnit (crea admin inicial solo si no existe ninguno, no loguea secretos).
- [x] `deploy/compose.prod.yaml` sin mount roto `../docker/postgres/initdb`, imágenes fijadas, tuning PG16/Redis7 + `mem_limit`, `REDISCLI_AUTH`, `pos-worker` en perfil `worker`, dominio único con middlewares HTTPS desacoplados y nombres de contenedor completos.
- [x] `deploy/deploy.sh` valida `/api/v1/health`, pie `-- PostgreSQL database dump complete` en `pg_dump`, imprime logs en fallo y valida salud tras rollback; se añade `deploy/backup.sh` y runbook de corte en VPS.
- [x] `.github/workflows/deploy-vps.yml` condicionado a CI en verde, secrets alineados (`VPS_SSH_*`) y build frontend con `VITE_API_BASE_URL=/api/v1`.
- [x] QA completo en verde (`pint --test`, Larastan nivel 6, PHPUnit PG16 x2, `vue-tsc`, `vite build`, `vitest`, `docker compose -f deploy/compose.prod.yaml config`).
