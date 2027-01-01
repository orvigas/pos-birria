# Flujo GitHub, CI/CD y Despliegue en VPS (GitHub Actions)

## 1. Estrategia de Ramas (`feat/* → develop → main`)

```text
  feat/<TKT-XXX-slug>  ──(TDD + QA)──▶  develop  ──(Docs + Autorización)──▶  main  ──(CI Verde → CD GHCR + SSH)──▶  VPS
```

1. **`feat/<TKT-XXX-descripcion>`**: Todo ticket aprobado se desarrolla en su propia rama saliendo de `develop`.
2. **`develop`**: Rama de integración. Todo push/PR ejecuta `CI — pos-birria`.
3. **`main`**: Rama de producción (`v0.1.0` → `v1.12.0`). Solo recibe merges `--no-ff` desde `develop` con autorización explícita del usuario.

---

## 2. Pipeline Real de GitHub Actions

1. **CI (`.github/workflows/ci.yml`) — 4 jobs en paralelo:**
   - `docker-validate`: `bash -n deploy/deploy.sh`, `bash -n deploy/backup.sh`, `docker compose config` (local y `deploy/compose.prod.yaml`).
   - `backend`: PHP 8.4 (`gd, exif, zip`, `coverage: pcov`) + PostgreSQL 16 + Redis 7 → caché de Composer (`actions/cache@v4`), `pint --test`, `phpstan analyse` (Larastan nivel 6), `route:cache`, `php artisan test --stop-on-failure` (reporte de cobertura `pcov`).
   - `frontend`: Node 22 → `npm ci`, `npm run typecheck`, `npm run build` (PWA Workbox), `npm run test:coverage` (Vitest + umbral 95%).
   - `landing`: Node 22 → `npm ci`, `npm run typecheck`, `npm run build`, `npm test` (Vitest).
2. **CD (`.github/workflows/deploy-vps.yml`) — Condicionado a `CI — pos-birria` exitoso en `main` (`workflow_run`):**
   - Gestiona **3 imágenes base privadas** en GHCR (`pos-birria-api-base`, `pos-birria-frontend-base`, `pos-birria-landing-base`) etiquetadas por hash SHA-256 de sus lockfiles + `Dockerfile.base` (`:deps-<hash12>` y `:latest`). Solo se reconstruyen cuando cambian dependencias, con `workflow_dispatch` (`rebuild_bases: true`) o los lunes `04:00 UTC` (`schedule` solo refresca bases sin reiniciar producción).
   - Construye y publica las 3 imágenes de app por digest en **GHCR** (`BASE_IMAGE` inmutable + `cache-to: type=gha,mode=min`). En local, `compose.yaml` usa `additional_contexts` (`service:*`) como fallback automático desde `Dockerfile.base`.
   - Calcula checksum SHA-256 de `deploy/{compose.prod.yaml,deploy.sh}` y ejecuta vía SSH restringido (`authorized_keys` `command="/opt/pos-birria/deploy/deploy.sh"`) el despliegue atómico con respaldo `pg_dump`, migraciones, probes HTTPS (`/api/v1/health`, `/healthz` en ambos dominios) y rollback automático.

Para el procedimiento completo de operación en VPS, consulta [despliegue-produccion.md](./despliegue-produccion.md).

---

## 3. Puerta Obligatoria de Release

Antes de mezclar `develop → main` y etiquetar (`vX.Y.Z`), se presenta al usuario:
- Lista de tickets incluidos y evidencia de QA aprobada.
- Cambios en [CHANGELOG.md](../historia/CHANGELOG.md), manuales y migraciones/variables `.env` requeridas en el VPS.

## Migración única desde `v1.26.0`
Restaurar un respaldo anterior a `v1.25.1` requiere desplegar primero `v1.25.1` y después la versión actual.

## Variables opcionales desde `v1.11.0`
`NLU_BASE_URL` y `NLU_API_KEY` viven en `/opt/pos-birria/.env` (no en GitHub). Sin llave, la IA del bot permanece inactiva. Guía: `ia-bot-openrouter.md`.
