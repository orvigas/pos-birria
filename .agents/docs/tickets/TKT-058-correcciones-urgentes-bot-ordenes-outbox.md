# TKT-058: Correcciones urgentes: sesión de WhatsApp, lista de órdenes y orden del outbox

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** pos, whatsapp
- **Solicitado / Validado:** 2026-12-30
- **Origen:** auditoría de arquitectura y producto (Fase A)
- **Plan:** [2026-12-30-fase-a.md](../planes/2026-12-30-fase-a.md)

## Objetivo de Negocio

Evitar que el bot pida comprobante a quien ya pagó, que la lista de órdenes falle y que el inventario procese una cancelación antes que su cobro.

## Criterios de Aceptación
- [x] Tras aprobar el pago o cancelar la orden, se limpia la sesión de ese pedido; una sesión de otro pedido se conserva.
- [x] Listar y ver órdenes en `PENDIENTE_PAGO` con 2 o más ítems responde `200`.
- [x] Los eventos pendientes del outbox se procesan por `creado_en` y luego `id`.

QA aprobado el 2026-12-30 (release `v1.23.0`). La limpieza de la sesión de WhatsApp se verificó con la suite, no de extremo a extremo.

## Impacto en Base de Datos (5FN) y POS

Sin cambios de esquema.
