# Stack Tecnológico e Infraestructura (VPS + Docker + Traefik)

## 1. Stack Tecnológico Oficial

### Backend (API REST)
- **Framework:** **Laravel 13** (`^13.17`) sobre **PHP 8.4** en modo API exclusiva.
- **Servidor de Aplicación:** **FrankenPHP** con **Laravel Octane** (`--workers=2`, `route:cache`, sin estado mutable en singletons).
- **Autenticación y RBAC:** **Laravel Sanctum** (tokens Bearer por usuario/terminal en `seguridad.personal_access_tokens`) + **Spatie Laravel-Permission** (`register_octane_reset_listener => true`).
- **Base de Datos:** **PostgreSQL 16** (`16.8-alpine`, esquemas modulares en 5FN, Soft Delete/Blameable/Auditable, integridad ACID).
- **Caché y Colas:** **Redis 7** (`7.4-alpine`, caché de arrays planos versionada con Weak `ETag`/`304`, rate-limiting y colas).

### Dual Frontend (Vue 3 + TypeScript + Tailwind v4)
- **POS PWA (`frontend/` → `https://pos.birriaelmuneco.com`, `noindex, nofollow`):**
  - Vue 3 (Composition API) + Pinia + Tailwind v4 + `vite-plugin-pwa` (Workbox) + **Dexie.js** (`catalog`, `pending_sales`, `active_shift`).
  - Impresión térmica desacoplada (`@media print` 80mm + WebSerial ESC/POS).
- **Landing Pública (`landing/` → `https://birriaelmuneco.com` + `www` 301 → apex):**
  - Vue 3 + Tailwind v4 + Nginx unprivileged; consume `GET /api/v1/publico/catalogo` (menús expandibles con horarios, galería multi-imagen en modal y promociones) e incluye `sw.js` kill-switch.

---

## 2. Infraestructura en Producción (`deploy/compose.prod.yaml`)

Despliegue en **VPS Hostinger (Ubuntu 24.04, 1 vCPU, 4 GB RAM)** sobre **Traefik compartido** en red externa `traefik-public` con TLS automático (**Let's Encrypt**). Ningún servicio del stack publica puertos en el host.

| Servicio | Imagen | Red / Límites | Responsabilidad |
|---|---|---|---|
| `traefik` (externo) | `traefik` (host) | `80`, `443` + `traefik-public` | Reverse proxy HTTPS para `birriaelmuneco.com`, `www.` y `pos.birriaelmuneco.com`. |
| `pos-landing` | `ghcr.io/orvigas/pos-birria-landing` | `traefik-public` (`mem_limit: 64m`, `read_only`) | Landing dinámica + `/media/*` (`pos-media:ro`) + `sw.js` kill-switch. |
| `pos-frontend` | `ghcr.io/orvigas/pos-birria-frontend` | `traefik-public` (`mem_limit: 64m`, `read_only`) | POS PWA Offline-First + `/media/*` (`pos-media:ro`) + `X-Robots-Tag: noindex`. |
| `pos-api` | `ghcr.io/orvigas/pos-birria-api` | `internal` + `traefik-public` (`mem_limit: 768m`, `read_only`) | API REST Laravel 13 + Octane (`/api/*` y `/up` en ambos dominios, `priority=200`, 0 CORS) + `pos-media` (`rw`). |
| `pos-migrate` | Misma imagen `pos-api` | `internal` (`profile: migrate`, `read_only`) | Ejecuta `migrate --force`, `db:seed --force` y `pos:bootstrap-admin`. |
| `pos-worker` | Misma imagen `pos-api` | `internal` (`profile: worker`, `mem_limit: 384m`) | Ejecuta `queue:work` (apagado en Fase 1; activo al habilitar colas/WhatsApp/Outbox). |
| `pos-db` | `postgres:16.8-alpine` | `internal` (`mem_limit: 1024m`) | PostgreSQL 16 tuneado (`shared_buffers=256MB`, `max_connections=40`). |
| `pos-redis` | `redis:7.4-alpine` | `internal` (`mem_limit: 128m`, `maxmemory 96mb`) | Caché versionada, rate-limiting y colas. |

---

## 3. Reglas Críticas de Producción
1. **Aislamiento de Red:** `internal: true` aísla `pos-db` y `pos-redis` de Internet; nombres completos `${COMPOSE_PROJECT_NAME:-pos-birria}-pos-db-1` previenen DNS hijacking en `traefik-public`.
2. **Hardening de Contenedores:** `read_only: true` + `tmpfs` (`mode=1777`), `cap_drop: [ALL]`, `no-new-privileges:true`, usuario no-root (`www-data` / `nginx`).
3. **Respaldos:** `deploy.sh` crea dump previo verificado (`gzip -t` + pie `pg_dump`, retención 7) y `pos-birria-backup.timer` (`03:00 America/Mexico_City`) ejecuta `deploy/backup.sh` (`pg_dump` + `age` + Cloudflare R2 + Healthchecks.io).
