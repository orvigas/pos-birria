# TKT-005B: Estándares RESTful Nivel 2.5, HATEOAS Pragmático, RFC 9457, Paginación Dual y Caché en 3 Capas

- **Estado:** Documentado
- **Fase:** Fase 1 (Habilitador transversal previo a `TKT-006` y `TKT-007`)
- **Módulos afectados:** Plataforma HTTP (`bootstrap/app.php`, `cors.php`, `routes/api.php`), `seguridad`, `catalogo`, `pos`, Frontend PWA (`api.ts`, `dexie.ts`, `caja.ts`)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Estandarizar los contratos HTTP de `pos-birria` antes de escalar a Catálogo/Sync (`TKT-006`) y Órdenes/Pagos (`TKT-007`), aplicando REST Nivel 2.5 pragmático (compatible con Offline-First y KISS): errores RFC 9457 (`application/problem+json`), paginación dual (offset + cursor) respaldada por índices B-tree en PostgreSQL 16, caché HTTP con Weak `ETag`/`304` + caché Redis segura para Laravel 13 (solo arrays planos), rate limiting por perfil y eliminación de rutas Closure para habilitar `route:cache` en FrankenPHP/Octane.

## Criterios de Aceptación

- [x] Errores API en formato RFC 9457 (`application/problem+json`) con `type`, `title`, `status`, `detail`, `instance`, `error_code`, `correlation_id` y `errors` (en `422`), respaldados por `DomainProblemException`.
- [x] Rutas REST normalizadas: `POST/GET /api/v1/caja/turnos`, `GET /api/v1/caja/turnos/activo` (`422` si `X-Terminal-ID` inválido, `200 {"data": null}` si terminal válida sin turno), `GET /api/v1/caja/turnos/{turno}`, `GET/POST /api/v1/caja/turnos/{turno}/movimientos`, `POST /api/v1/caja/turnos/{turno}/cierre`; header `Location` en `201 Created`; HATEOAS pragmático (`links` contextuales + header RFC 8288 `Link` en colecciones).
- [x] Paginación dual (`paginate` en turnos, `cursorPaginate` en movimientos, `per_page` máx 100) + migración de índices B-tree compuestos en PostgreSQL 16.
- [x] `GET /api/v1/catalogo/horarios` migrado de Closure a `HorarioController` + caché Redis (array plano) + Weak `ETag` (`W/"..."`) + `304 Not Modified`; `php artisan route:cache` pasa sin errores.
- [x] `Cache-Control: no-store` y `X-Content-Type-Options: nosniff` por defecto en `/auth/*`, `/caja/*`, `/health`; `cors.php` expone `X-Correlation-ID`, `ETag`, `Location`, `Link`, `Retry-After`, `X-Idempotent-Replayed`.
- [x] Rate limiters nombrados (`api` 120/min, `auth-login` 10/min, PIN 5/min).
- [x] Cliente PWA (`api.ts`, `dexie.ts`, `caja.ts`) actualizado con soporte RFC 9457, `If-None-Match` / `304`, `etag` en Dexie y pruebas Vitest en verde.
- [x] `pint --test`, `phpstan analyse` (nivel 6), `php artisan test` sobre PG16 y build PWA en verde.
