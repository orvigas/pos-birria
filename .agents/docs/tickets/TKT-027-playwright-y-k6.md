# TKT-027: Pruebas E2E con Playwright y Pruebas de Estrés con k6

- **Estado:** Documentado
- **Fase:** Hardening (`v1.1.0`)
- **Módulos afectados:** `tests/e2e`, `tests/load`
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Contar con pruebas de integración extremo a extremo (Playwright, Apache-2.0) para los flujos críticos de caja, catálogo agrupado por menú, RBAC, modo offline y asistente interactivo, además de escenarios reproducibles de estrés/carga con **k6** (AGPL-3.0) **exclusivamente contra entorno local** para detectar cuellos de botella, errores 5xx o fallos de idempotencia.

## Criterios de Aceptación

- [x] `tests/e2e/` con `playwright.config.ts` y specs de login/RBAC, catálogo agrupado por menú, cobro, flujo offline e invocación del asistente (`pos-flujos-criticos.spec.ts`).
- [x] `tests/load/` con 3 escenarios k6 (`publico.js`, `pos_sync_y_alertas.js`, `pos_ordenes_concurrencia.js`) y umbrales (`p(95) < 500ms`, `http_req_failed < 1%`).
- [x] Ejecución real de k6 en local documentada con resultados medidos (`p95`, throughput, errores).

## Resultados Medidos (Entorno Local — 2026-12-21)

### k6 (`k6 v2.4.0`) contra `http://api.pos-birria.localhost/api/v1`
- **`tests/load/publico.js` (10 VUs, 10s, 310 iteraciones):** `951/951` checks OK (`100%`), `p(95) = 15.3ms` (avg `9.16ms`, max `60.68ms`), `93.2 req/s`, `0` errores 5xx. El `60.98%` de respuestas `429` corresponde a la protección intencional `throttle:publico` bajo ráfaga desde localhost.
- **`tests/load/publico.js` (con `http.expectedStatuses(200, 304, 429)`, 10 VUs, 5s):** `500/500` checks OK (`100%`), `p(95) = 15.38ms` (avg `9.06ms`), `94.8 req/s`, `http_req_failed = 0.00%`, **exit code `0`**.
- **`tests/load/pos_sync_y_alertas.js` (smoke sin token, 5 VUs, 3s):** `30/30` checks OK (`100%`), `p(95) = 10.16ms`, `http_req_failed = 0.00%`.
- **`tests/load/pos_ordenes_concurrencia.js` (smoke sin token, 5 VUs, 10 iters):** `10/10` checks OK (`100%`), `p(95) = 5.31ms`, `http_req_failed = 0.00%`.
- **Hallazgo real detectado:** En la primera corrida la BD local no tenía migraciones `000007`–`000012`; al migrar y ejecutar seeders, `publico/catalogo` pasó de 90% a 100% (incluyendo validación `304 Not Modified` por `ETag`).

### Playwright (`@playwright/test ^1.51.1`, Chromium)
- **Hallazgo real detectado:** `playwright.config.ts` apuntaba a `http://pos-birria.localhost` (Traefik `404`). Se corrigió a `http://app.pos-birria.localhost` según la etiqueta real del contenedor `pos-frontend`.
- **Ejecución local:** `2 passed (1.1s), 1 skipped` (flujo autenticado requiere `E2E_ADMIN_PASSWORD` por variable de entorno).
