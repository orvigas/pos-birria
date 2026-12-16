# TKT-006: Catálogo Vigente + Sync Offline (Weak ETag/304 + Dexie.js) + UI Táctil (Corte B)

- **Estado:** Documentado
- **Fase:** Fase 1 (Sprint 2 — Corte Vertical B)
- **Módulos afectados:** `catalogo`, Frontend PWA (`stores/catalogo`, Dexie `catalog`, `CatalogoView`)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Habilitar la sincronización Offline-First del catálogo completo (horarios, menús, categorías, productos atómicos, `SYS-CUSTOM`, modificadores y combos fijos/elegibles) mediante Weak `ETag` + `304 Not Modified`, delta sync por `?since=<iso8601>` y persistencia en Dexie.js, junto con la vista táctil de navegación por categorías en la PWA.

## Criterios de Aceptación

- [x] `GET /api/v1/catalogo/sync` devuelve snapshot completo cacheado en Redis como array plano con Weak `ETag`, `Cache-Control: private, no-cache`, `Vary: Authorization, Accept` y responde `304 Not Modified` ante `If-None-Match`.
- [x] `GET /api/v1/catalogo/sync?since=<iso8601>` devuelve `mode: "delta"` con registros creados/actualizados y lista `eliminados` (soft-deleted) desde esa fecha.
- [x] `GET /api/v1/catalogo/productos` devuelve colección paginada (`links`, `meta`, header `Link`, `per_page <= 100`) con filtros `categoria`, `tipo` y `q`; `GET /api/v1/catalogo/productos/{producto}` devuelve detalle completo + `links`.
- [x] Frontend PWA sincroniza catálogo + `etag` en Dexie (`catalog`), resuelve menú vigente localmente (`resolverMenuVigente`) y renderiza `CatalogoView` táctil por categorías.
- [x] Backend (`pint --test`, `phpstan analyse`, `route:cache`, `php artisan test` PG16) y Frontend (`vue-tsc`, `vite build`, `vitest run`) en verde.
