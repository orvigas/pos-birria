# TKT-030: Imágenes Base Precompiladas por Dependencias (GHCR + CI/CD)

- **Estado:** En Desarrollo
- **Fase:** Infraestructura / DevOps
- **Módulos afectados:** `backend`, `frontend`, `landing`, `.github/workflows`, `compose.yaml`
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio

Reducir ancho de banda y tiempo de despliegue construyendo **3 imágenes base inmutables y versionadas por hash de dependencias** en GHCR (`pos-birria-api-base`, `pos-birria-frontend-base`, `pos-birria-landing-base`). Estas bases solo se recompilan cuando cambian `composer.json`/`composer.lock`, `package.json`/`package-lock.json` o el propio `Dockerfile.base`, o cuando se fuerza una actualización de seguridad de OS/PHP/Node (manualmente o vía cron semanal).

## Decisiones Aprobadas

1. Los paquetes `-base` en GHCR serán **privados** (autenticados con `GITHUB_TOKEN` en GitHub Actions).
2. En `compose.yaml` local se incluye un fallback local con `Dockerfile.base` (`profiles: ["bases"]` + `additional_contexts` con `service:*`) para que `docker compose up --build` compile automáticamente las bases sin `docker login ghcr.io` ni conexión a internet.
3. Parches de seguridad del OS/runtime: `workflow_dispatch` con input booleano `rebuild_bases` (default `false`) **y** `schedule` semanal (lunes 04:00 UTC) que solo refresca las imágenes base sin reiniciar producción.
4. Caché de Composer (`actions/cache@v4`) en el job `backend` de `.github/workflows/ci.yml`.

## Criterios de Aceptación

- [ ] `backend/Dockerfile.base` instala extensiones PHP, `uploads.ini`, ejecuta `setcap -r /usr/local/bin/frankenphp` y corre `composer install --no-dev`.
- [ ] `frontend/Dockerfile.base` y `landing/Dockerfile.base` instalan `node_modules` de forma determinista con `npm ci --no-audit --no-fund`.
- [ ] `backend/Dockerfile`, `frontend/Dockerfile` y `landing/Dockerfile` parten de `ARG BASE_IMAGE` (`FROM ${BASE_IMAGE} AS ...`).
- [ ] `deploy/deploy.sh` y `deploy/compose.prod.yaml` permanecen sin cambios (`deploy_sum` intacto).
- [ ] `.github/workflows/deploy-vps.yml` calcula hashes SHA-256 (12 chars), inspecciona GHCR con `docker buildx imagetools inspect` (fallando explícitamente ante errores distintos de 404), reconstruye bases solo si faltan o `FORCE_REBUILD=true`, usa `cache-to: type=gha,mode=min` en apps y omite build/deploy de apps en eventos `schedule`.
- [ ] `.github/workflows/ci.yml` incluye caché de Composer en `backend` y mantiene `npm test` en `landing`.
- [ ] `compose.yaml` valida con `docker compose config` y permite compilar bases locales desde `Dockerfile.base`.

## Impacto en Base de Datos (5FN) y POS

Ninguno. Cambio exclusivo de empaquetado Docker y pipeline CI/CD.
