# TKT-F2-01: Capa de Datos `inventario` en 5FN (Fase 2 — Enchufable)

- **Estado:** Documentado
- **Fase:** Fase 2
- **Módulos afectados:** `inventario`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Implementar el esquema `inventario` (10 tablas) en 5FN para materias primas, unidades/conversiones SI, presentaciones, proveedores, saldos y ledger de movimientos con puente `movimiento_origen_pos` (`UNIQUE(orden_item_id, insumo_id, tipo_operacion)`) para descuento idempotente y reverso de cancelaciones vía Outbox.

## Criterios de Aceptación

- [x] 10 tablas en esquema `inventario` con `movimientos.tipo` incluyendo `reverso_cancelacion_pos` y `movimiento_origen_pos.tipo_operacion IN ('venta', 'reverso_cancelacion')`.
- [x] Modelos Eloquent, enums, seeders de unidades SI, acción transaccional `RegistrarMovimientoInventarioAction` (`bcmath` + `lockForUpdate`) y pruebas PHPUnit sobre PG16.

## Impacto en Base de Datos (5FN) y POS

- Enchufable vía `pos.outbox_events`; no modifica tablas ni código de Fase 1.
