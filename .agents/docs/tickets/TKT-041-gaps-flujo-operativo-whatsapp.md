# TKT-041: Cierre de Gaps Críticos del Flujo Operativo WhatsApp y POS

- **Estado:** Publicado (`v1.10.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** pos | whatsapp | configuracion | auditoria | frontend
- **Solicitado / Validado:** 2026-12-23

## Objetivo de Negocio

Cerrar los gaps operativos críticos entre el bot de WhatsApp, la caja del POS, la cocina y la impresión térmica: crear la orden `PENDIENTE_PAGO` con folio y vigencia (TTL) antes de solicitar el comprobante sin generar falsas alarmas en caja, separar el estado financiero (`COBRADA`) del estado operativo de preparación/entrega (`en_cocina → lista → en_reparto → entregada`), soportar modalidad `COMER_AQUI` respetando el tope de 3 botones de Meta, exigir referencias de domicilio en entregas y reflejar notas de platillos y referencias en tickets térmicos 58mm/80mm.

## Criterios de Aceptación

- [ ] Migración `2026_05_03_000001_upgrade_pos_ordenes_operativo_y_whatsapp_entrega.php` agrega `estado_operativo` (con `CHECK` y backfill seguro) y `expira_en TIMESTAMPTZ` en `pos.ordenes` con índices parciales, y amplía `pos.orden_contacto_whatsapp` (`tipo_entrega` con `COMER_AQUI`, `direccion_entrega`, `referencias_domicilio`, `maps_url`, `distancia_km`).
- [ ] `ConfiguracionBaseSeeder` registra de forma idempotente `bot.ttl_pendiente_pago_min` (`Integer`, `'30'`) en la sección `pagos_bancarios`.
- [ ] Al confirmar pedido (`btn_confirmar_orden`), el bot crea inmediatamente la orden `PENDIENTE_PAGO` con `estado_operativo = 'pendiente_validacion'` y `expira_en`, devuelve Folio + CLABE + vigencia sin disparar alarma/push en caja; al recibir el comprobante lo adjunta a esa orden sin duplicarla y dispara alerta/push.
- [ ] `OrdenAlertaController` cuenta en `pendientes_pago_whatsapp` solo órdenes `PENDIENTE_PAGO` con comprobante `pendiente` y expone el contador pasivo `esperando_comprobante_whatsapp` (sin chime ni push).
- [ ] Cron `pos:expirar-ordenes-whatsapp` (cada minuto) cancela órdenes impagas vencidas sin comprobante `pendiente`/`aprobado`, limpia sesión y notifica al cliente; `cancelar` del cliente, `RechazarPagoOrdenAction` (renovando TTL si pide reenvío) y `CancelarOrdenAction` sincronizan `estado_operativo = 'cancelada'` y `expira_en = null`.
- [ ] `ValidarPagoOrdenAction` conserva `estado = COBRADA` (reportes P&L intactos), establece `estado_operativo = 'en_cocina'`, `expira_en = null` y adapta el mensaje para `DOMICILIO`, `RECOGER` y `COMER_AQUI`.
- [ ] Endpoint `PATCH /api/v1/pos/ordenes/{orden}/estado-operativo` (`auth:sanctum`, permiso `pos.ordenes.crear`) valida transiciones `en_cocina → lista → (en_reparto solo DOMICILIO) → entregada`, audita, actualiza `PosAlertVersion` y notifica por WhatsApp en `lista` y `en_reparto`.
- [ ] Botones del carrito respetan tope de 3 botones de Meta (`Finalizar pedido` → `A domicilio` / `Recoger en local` / `Comer aquí`); en `DOMICILIO` exige estado `referencias_domicilio` (≥ 5 caracteres) antes de confirmar.
- [ ] `OrdenResource`, `ordenes.ts`, `notifications.ts`, `printer.ts` (ESC/POS 58mm/80mm + HTML) y `OrdenesView.vue` exponen e imprimen `estado_operativo`, `item.notas`, `COMER_AQUI` y bloque de dirección + referencias + Google Maps.
- [ ] Pruebas PHPUnit (`WhatsAppTkt041Test`), Pint, PHPStan nivel 6 y Frontend (`typecheck`, `test:coverage ≥ 95%`, `build`) en verde.

## Impacto en Base de Datos (5FN) y POS

- **Esquema `pos`:** `pos.ordenes` agrega `estado_operativo`, `expira_en` e índices parciales; `pos.orden_contacto_whatsapp` amplía `tipo_entrega` y agrega columnas normalizadas de entrega.
- **Esquema `configuracion`:** parámetro `bot.ttl_pendiente_pago_min` en `pagos_bancarios`.
- **Reportes P&L / Finanzas:** 100% intactos porque el cobro mantiene `estado = COBRADA`.
- **Auditoría:** expiración por TTL, cancelación por cliente y avances de `estado_operativo` registrados en `auditoria.audit_logs`.
