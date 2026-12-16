# TKT-007: Órdenes/Comandas, Pagos Mixtos, Sync Offline, Cancelaciones con PIN e Impresión Térmica (Corte C)

- **Estado:** Documentado
- **Fase:** Fase 1 (Sprint 2 — Corte Vertical C)
- **Módulos afectados:** `pos`, `catalogo` (lectura), `seguridad` (PIN), `auditoria`, Frontend PWA (`stores/pos`, `stores/ordenes`, Dexie `pending_sales`, `OrdenesView`, impresión térmica)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Completar el ciclo operativo de venta del POS (MVP Fase 1): armado de comandas táctiles (simples, modificadores, combos con componentes fijos/elegibles y `SYS-CUSTOM`), cobro inmediato o comanda abierta con pagos mixtos exactos (`bcmath`), operación Offline-First idempotente (`client_uuid` + `Idempotency-Key`), cancelaciones totales/parciales con PIN de supervisor y `reingresa_stock`, emisión de `pos.outbox_events` e impresión térmica (80mm/58mm `@media print` + WebSerial ESC/POS).

## Decisiones Validadas
1. **Precios e IVA:** `precio_base_mxn` / `precio_menu_mxn` es **precio final al cliente** (no suma IVA encima; se guarda `tasa_iva_snapshot` y desglose informativo cuando `tasa_iva > 0`).
2. **Flujo de comanda:** Soporta **Cobro inmediato** (crear + cobrar en 1 transacción ACID, ideal para Mostrador/Para llevar/Offline) y **Comanda abierta** (`ABIERTA` para `MESA`, cobrable después).
3. **Impresión térmica:** Ticket 80mm/58mm vía `@media print` + soporte **ESC/POS por WebSerial** con impresión y reimpresión.

## Criterios de Aceptación

- [x] `GET /api/v1/pos/catalogos` devuelve canales, mesas, métodos de pago, motivos de cancelación y estados de orden con Weak `ETag`/`304`.
- [x] `POST /api/v1/pos/ordenes` exige turno abierto en la terminal, es 100% idempotente por `client_uuid` (y `Idempotency-Key`), congela snapshots (`orden_items`, `orden_item_componentes`, `orden_item_modificadores`), soporta `SYS-CUSTOM` con concepto/precio manual y permite cobro inmediato opcional en la misma transacción ACID.
- [x] `GET /api/v1/pos/ordenes` (paginado + filtros `turno_caja_id`, `estado`, `canal_venta_id` + `links`) y `GET /api/v1/pos/ordenes/{orden}` devuelven el recurso completo con relaciones y HATEOAS.
- [x] `POST /api/v1/pos/ordenes/{orden}/pagos` soporta pagos mixtos exactos (`bcmath`), exige referencia si el método la requiere, calcula `cambio_mxn` (`STORED`), valida cobertura del total (RFC 9457 `422`), marca `COBRADA`, audita y registra `pos.orden.cobrada` en `pos.outbox_events`.
- [x] `POST /api/v1/pos/ordenes/{orden}/cancelacion` y `POST /api/v1/pos/ordenes/{orden}/items/{item}/cancelacion` exigen PIN válido con `pos.ordenes.cancelar`, persisten motivo + `reingresa_stock`, recalculan totales en cancelación parcial, auditan y registran evento en `pos.outbox_events`.
- [x] Frontend PWA integra carrito táctil en `CatalogoView`, modal de cobro mixto, cola offline en Dexie (`pending_sales`) con sincronización automática al reconectar, vista de Órdenes del Turno (detalle, cancelación con PIN) e impresión térmica (`@media print` + WebSerial ESC/POS).
- [x] QA completo en verde: `pint --test`, `phpstan analyse` (nivel 6), `route:cache`, `php artisan test` (PG16 x2), `vue-tsc`, `vite build`, `vitest run` y Docker (6/6 healthy).
