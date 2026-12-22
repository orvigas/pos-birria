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
  - Vue 3 (Composition API) + Pinia + Tailwind v4 + `vite-plugin-pwa` (`injectManifest` con `src/sw.ts` para Web Push VAPID) + **Dexie.js** (`catalog`, `pending_sales`, `active_shift` con `horarioId`).
  - Catálogo agrupado y filtrable por Menú + Categoría + Búsqueda, alertas tiempo real (Weak `ETag`/`304`, Web Audio y Web Push), validación manual de comprobantes WhatsApp e impresión térmica configurable **58mm** (defecto, `ESC d 4`) y **80mm** (`@media print` + WebSerial ESC/POS).
- **Landing Pública (`landing/` → `https://birriaelmuneco.com` + `www` 301 → apex):**
  - Vue 3 + Tailwind v4 + Nginx unprivileged; consume `GET /api/v1/publico/catalogo` y `/publico/configuracion` (menús expandibles con horarios, galería multi-imagen en modal, promociones y mini-carrito hacia WhatsApp) e incluye `sw.js` kill-switch.

---

## 2. Infraestructura en Producción (`deploy/compose.prod.yaml`)

Despliegue en **VPS Hostinger (Ubuntu 24.04, 1 vCPU, 4 GB RAM)** sobre **Traefik compartido** en red externa `traefik-public` con TLS automático (**Let's Encrypt**). Ningún servicio del stack publica puertos en el host.

| Servicio | Imagen | Red / Límites | Responsabilidad |
|---|---|---|---|
| `traefik` (externo) | `traefik` (host) | `80`, `443` + `traefik-public` | Reverse proxy HTTPS para `birriaelmuneco.com`, `www.` y `pos.birriaelmuneco.com`. |
| `pos-landing` | `ghcr.io/orvigas/pos-birria-landing` | `traefik-public` (`mem_limit: 64m`, `read_only`) | Landing dinámica + `/media/*` (`pos-media:ro`) + `sw.js` kill-switch. |
| `pos-frontend` | `ghcr.io/orvigas/pos-birria-frontend` | `traefik-public` (`mem_limit: 64m`, `read_only`) | POS PWA Offline-First + `/media/*` (`pos-media:ro`) + `X-Robots-Tag: noindex`. |
| `pos-api` | `ghcr.io/orvigas/pos-birria-api` | `internal` + `traefik-public` + `egress` (`mem_limit: 768m`, `read_only`) | API REST Laravel 13 + Octane (`/api/*` y `/up` en ambos dominios, `priority=200`, 0 CORS) + `pos-media` (`rw`) + `pos-private` (`rw`, comprobantes privados). |
| `pos-migrate` | Misma imagen `pos-api` | `internal` (`profile: migrate`, `read_only`) | Ejecuta `migrate --force`, `db:seed --force` y `pos:bootstrap-admin`. |
| `pos-worker` | Misma imagen `pos-api` | `internal` + `egress` (`mem_limit: 384m`) | Ejecuta `queue:work` (`whatsapp,push,outbox,default`) y tareas programadas (`pos:procesar-outbox-inventario`, `pos:purgar-comprobantes`). |
| `pos-db` | `postgres:16.8-alpine` | `internal` (`mem_limit: 1024m`) | PostgreSQL 16 tuneado (`shared_buffers=256MB`, `max_connections=40`), esquemas `seguridad`, `auditoria`, `catalogo`, `pos`, `configuracion`, `inventario`, `recetas`, `finanzas`. |
| `pos-redis` | `redis:7.4-alpine` | `internal` (`mem_limit: 128m`, `volatile-lru`) | Caché versionada, sesiones del bot WhatsApp, rate-limiting y colas. |

---

## 3. Reglas Críticas de Producción
1. **Aislamiento de Red:** `internal: true` aísla `pos-db` y `pos-redis` de Internet; nombres completos `${COMPOSE_PROJECT_NAME:-pos-birria}-pos-db-1` previenen DNS hijacking en `traefik-public`.
2. **Hardening de Contenedores:** `read_only: true` + `tmpfs` (`mode=1777`), `cap_drop: [ALL]`, `no-new-privileges:true`, usuario no-root (`www-data` / `nginx`).
3. **Respaldos:** `deploy.sh` crea dump previo verificado (`gzip -t` + pie `pg_dump`, retención 7) y `pos-birria-backup.timer` (`03:00 America/Mexico_City`) ejecuta `deploy/backup.sh` (`pg_dump` + `age` + Cloudflare R2 + Healthchecks.io).
