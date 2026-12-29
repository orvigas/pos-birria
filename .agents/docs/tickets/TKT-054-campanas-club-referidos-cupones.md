# TKT-054: Motor de Campañas Promocionales, Club Birriero, Referidos por WhatsApp y Cupones Digitales

- **Estado:** En Desarrollo
- **Fase:** Fase 1.5
- **Módulos afectados:** marketing | pos | finanzas | whatsapp | catalogo | admin
- **Solicitado / Validado:** 2026-12-29

## Objetivo de Negocio

Implementar un motor de campañas promocionales 100% compatible con las políticas de Meta (2026), rentable (protegiendo el margen real mediante consumo mínimo configurable entre semana vs fin de semana) y verificable anti-fraude mediante cupones digitales de un solo uso ligados a WhatsApp (`wa_id`) y al POS:

1. **Club Birriero (Bienvenida):** el cliente envía `CLUB` por WhatsApp y obtiene 1 cupón único de por vida (`Agua Fresca 1/2 L`).
2. **Referidos ("Trae un Amigo y Ganan los Dos"):** el cliente envía `REFERIDO`, recibe su código `MUNECO-XXXX` y enlace `wa.me`. Cuando un amigo nuevo paga una orden con su cupón de referido, se emite automáticamente un cupón premio para el referente (con tope mensual).
3. **Dinámica "Comenta tu Favorito" (Facebook):** emisión manual de cupones de un solo uso desde `Admin → Campañas` para ganadores de dinámicas orgánicas legales en Facebook.
4. **Ciclo de vida seguro en POS:** `emitido → reservado → canjeado` (o revertido a `emitido` si la orden se cancela/expira/rechaza). El producto regalo se agrega como `OrdenItem` real a precio de catálogo y `descuento_mxn` se calcula **siempre en el servidor**.
5. **Canje Online-Only en POS:** preservando la cola offline `Dexie.js` para ventas normales sin cupón.
6. **Visibilidad en P&L:** `GenerarResumenFinancieroAction` expone `ventas_brutas_mxn` y `descuentos_mxn` manteniendo `ventas_totales_mxn` como neto.

## Criterios de Aceptación

- [x] Esquema 5FN aditivo `marketing` (`campanas_promocionales`, `clientes_club`, `cupones`) sin operaciones destructivas.
- [x] Sembrado inicial idempotente protegido por existencia de productos `#19` / `#22` en migración y `DatabaseSeeder`.
- [x] `CuponService` con bloqueo transaccional `SELECT ... FOR UPDATE`, consumo mínimo por día en `America/Mexico_City` (sáb/dom fin de semana, lun–vie entre semana), reserva, confirmación idempotente de canje + emisión de premio de referido, y liberación al cancelar/rechazar.
- [x] `CrearOrdenAction` valida `cupon_codigo` en el servidor, agrega el `producto_regalo_id` como `OrdenItem` real, calcula `descuento_mxn` server-side y reserva el cupón en la misma transacción ACID.
- [x] `RegistrarPagosOrdenAction` confirma el canje al cobrarse la orden (incluyendo flujo `ValidarPagoOrdenAction`).
- [x] `RechazarPagoOrdenAction` (al cancelar) y `CancelarOrdenAction` liberan el cupón reservado.
- [x] `GenerarResumenFinancieroAction` expone `ventas_brutas_mxn` y `descuentos_mxn` en `pnl`.
- [x] Bot WhatsApp soporta comandos ultracompactos `CLUB`, `REFERIDO` y `MIS CUPONES` (1 solo mensaje consolidado cada uno).
- [x] Endpoints REST `/api/v1/pos/cupones/{codigo}` y `/api/v1/admin/marketing/*` protegidos por Sanctum y permisos.
- [x] POS PWA: campo "Cupón promocional" online-only en `CatalogoView.vue` / `stores/ordenes.ts`.
- [x] POS Admin: sub-tab "Campañas" (`CampanasAdminPanel.vue`) en `AdminView.vue` con edición, pausa/activación, emisión manual y listado de cupones.
- [x] Reportes P&L muestran `Ventas brutas` y `Descuentos / Promos` cuando vienen en la respuesta.
