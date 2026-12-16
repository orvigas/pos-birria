# TKT-004: Capa de Datos `pos` en 5FN (Caja, Órdenes, Componentes de Combos, Pagos Mixtos y Outbox)

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** `pos`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Implementar el núcleo de movimiento comercial del POS en 5FN con Eloquent ORM: turnos y movimientos de caja por terminal, órdenes con `client_uuid` idempotente, snapshot inmutable de componentes de combos (`pos.orden_item_componentes`), pagos mixtos con cambio generado, cancelaciones con bandera `reingresa_stock` y tabla `pos.outbox_events` lista para enchufar Fase 2/3 sin acoplamiento.

## Criterios de Aceptación

- [x] 15 tablas creadas en esquema `pos` (incluyendo `pos.orden_item_componentes` y `reingresa_stock` en cancelaciones/motivos).
- [x] Índice único parcial en `pos.turnos_caja` sobre `WHERE estado IN ('abierto', 'bloqueado')`.
- [x] Columnas `STORED` (`orden_items.subtotal_mxn`, `orden_pagos.cambio_mxn`), `client_uuid UUID UNIQUE` e índice parcial `idx_pos_outbox_pendientes`.
- [x] Modelos Eloquent, enums (`EstadoTurnoCaja`, `TipoCajaMovimiento`, `EstadoOrdenItem`), factories y `PosBaseSeeder` idempotente + `MesasDemoSeeder` opcional.
- [x] Pruebas PHPUnit en verde sobre PostgreSQL 16 validando idempotencia `client_uuid`, 1 turno activo por terminal, snapshot de combos y columnas generadas.

## Impacto en Base de Datos (5FN) y POS

- Esquema `pos` completo (15 tablas). Depende únicamente de `seguridad` (`TKT-002`) y `catalogo` (`TKT-003`).
