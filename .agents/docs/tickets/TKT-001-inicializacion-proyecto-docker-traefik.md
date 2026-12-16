# TKT-001: Inicialización del Proyecto e Infraestructura Docker + Traefik + CI/CD

- **Estado:** En Arquitectura
- **Fase:** Fase 1
- **Módulos afectados:** Plataforma transversal (`seguridad`, `catalogo`, `pos`, `auditoria` — estructura modular base)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Establecer los cimientos técnicos reproducibles del sistema **Birriería El Muñeco POS PWA (`pos-birria`)** con entornos contenerizados (**Docker Compose + Traefik v3.2**), pipeline de **GitHub Actions (CI/CD)** y scaffolding base de **Laravel (API-only + FrankenPHP/Octane)** y **Vue 3 (TypeScript + Pinia + Tailwind + PWA Workbox + Dexie.js)**, alineado con el VPS existente del negocio (`traefik-public`, `ghcr.io/orvigas`, endurecimiento de contenedores y respaldo previo a despliegue).

## Hallazgos de Integración con VPS Existente (`/Users/orvigas/Desktop/Negocio/restaurante`)

Al analizar la configuración actual del VPS (`restaurante`), se detectaron convenciones clave que `pos-birria` adopta para convivir sin conflictos en el mismo servidor:
1. **Traefik compartido en producción:** El VPS ya ejecuta Traefik conectado a la red externa `traefik-public` (entrypoints `web`/`websecure`, `certresolver=letsencrypt`). Por ello:
   - En **producción (`deploy/compose.prod.yaml`)**, `pos-frontend` y `pos-api` se conectan a la red externa `${TRAEFIK_NETWORK:-traefik-public}` sin levantar un segundo Traefik ni exponer puertos en el host.
   - En **desarrollo local (`compose.yaml`)**, se incluye un servicio `traefik` (`traefik:v3.2`) local para operar inmediatamente con `app.pos-birria.localhost` y `api.pos-birria.localhost`.
2. **Aislamiento y endurecimiento:** Redes internas (`internal: true`) para PostgreSQL 16 y Redis 7; rotación de logs `json-file` (`10m` × 5); `cap_drop: [ALL]` y `no-new-privileges:true` donde aplica; imágenes por digest desde `${POS_REGISTRY:-ghcr.io/orvigas}`.
3. **Despliegue seguro (`deploy/deploy.sh`):** Validación de precondiciones (`.env` con permisos `600`), respaldo automático `pg_dump` comprimido antes de migrar, ejecución de migraciones, validación de `healthy` + probe HTTPS a través de Traefik y rollback automático si falla.

## Criterios de Aceptación

- [ ] Repositorio Git inicializado con ramas `main`, `develop` y rama de trabajo `feat/TKT-001-inicializacion-docker-traefik`.
- [ ] Dominios, red Traefik, entrypoints y certresolver 100% parametrizados mediante variables de entorno (`.env.example` y `deploy/env.production.example`).
- [ ] `compose.yaml` (desarrollo local) levanta los 6 servicios (`traefik`, `pos-frontend`, `pos-api`, `pos-worker`, `pos-db`, `pos-redis`) en estado `healthy`/`running`.
- [ ] `deploy/compose.prod.yaml` se integra con la red externa `traefik-public` sin exponer puertos de host, sin Traefik duplicado y con redes internas para `pos-db` y `pos-redis`.
- [ ] Traefik enruta hacia `pos-frontend` (SPA Vue 3 PWA) y `pos-api` (`/up` y `/api/v1/health` responden `200 OK` verificando conectividad con PostgreSQL 16 y Redis 7).
- [ ] `pos-frontend` sirve `index.html` y `sw.js` con `Cache-Control: no-cache`, compila manifest + Service Worker (`vite-plugin-pwa`) e incluye base de Pinia, Tailwind (paleta Birriería El Muñeco) y Dexie.js.
- [ ] `pos-api` corre sobre FrankenPHP + Laravel Octane, Sanctum, Spatie Permission, `TrustProxies`, `CORS` y estructura modular `app/Modules/{Seguridad,Catalogo,Pos,Auditoria}`.
- [ ] `pos-worker` procesa trabajos en segundo plano mediante Redis 7.
- [ ] Workflows de GitHub Actions (`.github/workflows/ci.yml` y `.github/workflows/deploy-vps.yml`) y `deploy/deploy.sh` implementados y validados sintácticamente.
- [ ] Pruebas backend (`php artisan test`), build/pruebas frontend (`npm run build`) y verificación de contenedores en verde.

## Impacto en Base de Datos (5FN) y POS

- No se crean aún tablas de negocio (Fase 1 5FN se implementará en `TKT-002`).
- Se crea la infraestructura de PostgreSQL 16 con los esquemas base de Fase 1 (`seguridad`, `catalogo`, `pos`, `auditoria`) listos vía script de inicialización idempotente (`docker/postgres/initdb/01-schemas.sql`) respetando la independencia modular (sin crear ni referenciar esquemas de Fase 2/3 en esta etapa).

## Diseño Técnico (`solution-architect`)

### 1. Estructura del Repositorio
```text
pos-birria/
├── .github/workflows/
│   ├── ci.yml                     # CI: pruebas Laravel (PG16+Redis7), build/lint/test Vue 3, validación compose
│   └── deploy-vps.yml             # CD: build & push GHCR por digest + deploy SSH a VPS (solo main)
├── backend/                       # Laravel 12 API-only + FrankenPHP/Octane + Sanctum + Spatie
│   ├── app/Modules/
│   │   ├── Seguridad/
│   │   ├── Catalogo/
│   │   ├── Pos/
│   │   └── Auditoria/
│   ├── Dockerfile                 # Multi-stage: base, dev, prod (dunglas/frankenphp)
│   └── ...
├── frontend/                      # Vue 3 + TS + Pinia + Tailwind + Vite + vite-plugin-pwa + Dexie.js
│   ├── src/
│   │   ├── db/dexie.ts            # Esquema IndexedDB inicial (catalog, pending_sales, active_shift)
│   │   ├── stores/                # Pinia stores base (app/network)
│   │   └── ...
│   ├── nginx.conf                 # SPA fallback + Cache-Control: no-cache en index.html y sw.js
│   └── Dockerfile                 # Multi-stage: build (node:22-alpine) -> prod (nginx:alpine)
├── docker/
│   ├── postgres/initdb/01-schemas.sql
│   └── traefik/dynamic.yml        # Config dinámica local opcional
├── deploy/
│   ├── compose.prod.yaml          # Producción sobre red externa traefik-public (sin puertos en host)
│   ├── deploy.sh                  # Despliegue atómico con pg_dump, migrate, healthchecks y rollback
│   └── env.production.example     # Plantilla .env de producción (permisos 600)
├── compose.yaml                   # Desarrollo local completo con Traefik v3.2
├── .env.example                   # Variables parametrizadas para desarrollo local
└── README.md                      # Guía de arranque rápido
```

### 2. Contratos REST Iniciales
- `GET /up` — Healthcheck ligero de Laravel (para Docker healthcheck / Traefik).
- `GET /api/v1/health` — Diagnóstico estructurado JSON (`status`, `app`, `timestamp`, `checks: { database, redis }`) retornando `200 OK` o `503 Service Unavailable`.

### 3. Desglose de Tareas
1. **Infraestructura & Git:** Inicializar Git (`main`, `develop`, `feat/TKT-001-inicializacion-docker-traefik`), `compose.yaml`, `deploy/compose.prod.yaml`, `deploy/deploy.sh`, `deploy/env.production.example`, `.env.example`, `docker/postgres/initdb/01-schemas.sql`, `.github/workflows/{ci.yml,deploy-vps.yml}`.
2. **Backend (`backend-laravel-engineer`):** Scaffolding Laravel 12 API-only con `Dockerfile` (FrankenPHP), Octane, Sanctum, Spatie Permission, `TrustProxies`, `CORS`, `GET /api/v1/health`, estructura `app/Modules/` y pruebas PHPUnit/Pest.
3. **Frontend (`frontend-vue-pwa-engineer`):** Scaffolding Vue 3 + TypeScript + Vite + Tailwind (paleta `#650e0e`/`#490808` y `#f59e0b`/`#fbbf24`) + Pinia + `vite-plugin-pwa` (Workbox) + Dexie.js + Nginx config (`no-cache` en `index.html` y `sw.js`) + `Dockerfile`.
4. **QA (`qa-engineer`):** Levantar stack completo con `docker compose up -d --build`, validar salud de los 6 servicios, enrutamiento Traefik, cabeceras `Cache-Control`, `/api/v1/health` (PG16 + Redis7), worker Redis, `php artisan test` y `npm run build`.
5. **Documentación (`technical-documentarian`):** Actualizar `README.md`, `historia-proyecto.md`, `CHANGELOG.md` y estado de `TKT-001`.
