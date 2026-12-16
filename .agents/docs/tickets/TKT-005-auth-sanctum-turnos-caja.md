# TKT-005: Autenticación Sanctum, PIN y Turnos/Movimientos de Caja (Corte A — API + PWA)

- **Estado:** Documentado
- **Fase:** Fase 1 (Sprint 2 — Corte Vertical A)
- **Módulos afectados:** `seguridad`, `pos`, `auditoria`, Frontend PWA (`auth`, `caja`, Dexie `active_shift`)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Habilitar el acceso seguro por usuario y terminal (`CAJA-01`), validación de PIN de supervisor con rate limiting, y el ciclo de vida completo de turnos y movimientos de efectivo en caja (apertura, entradas/retiros directos para `gerente`/`administrador` o con PIN de supervisor para `cajero`, arqueo exacto con `bcmath` y cierre), persistiendo el turno activo en IndexedDB (Dexie.js) para soporte Offline-First.

## Criterios de Aceptación

- [x] `POST /api/v1/auth/login`, `GET /api/v1/auth/me`, `POST /api/v1/auth/logout` y `POST /api/v1/auth/verificar-pin` (con rate limit 5/min y auditoría en `auditoria.audit_logs`).
- [x] `GET /api/v1/caja/turno-activo`, `POST /api/v1/caja/turnos/abrir` (`409` si la terminal ya tiene turno activo), `POST /api/v1/caja/turnos/{turno}/movimientos` (directo con `pos.caja.movimientos` o vía `pin_autorizacion` de supervisor para `cajero`) y `POST /api/v1/caja/turnos/{turno}/cerrar` con cálculo exacto `bcmath` de `efectivo_esperado_mxn` y `diferencia_mxn`.
- [x] Frontend PWA con stores Pinia (`auth`, `caja`), persistencia offline en Dexie (`active_shift`), pantallas táctiles de Login y Turno de Caja (paleta Birriería El Muñeco, botones >= 44×44 px, `tabular-nums`, anti-doble clic).
- [x] Backend: `pint --test`, `phpstan analyse` (Larastan nivel 6) y `php artisan test` sobre PG16 en verde.
- [x] Frontend: `npm run typecheck`, `npm run build` (PWA) y `npm test` (Vitest) en verde.
- [x] Stack Docker reconstruido y verificado en vivo a través de Traefik.

## Impacto en Base de Datos (5FN) y POS

- Usa las tablas ya creadas en `TKT-002` a `TKT-004` (`seguridad.*`, `auditoria.audit_logs`, `catalogo.horarios`, `pos.turnos_caja`, `pos.caja_movimientos`), sin nuevas migraciones.
