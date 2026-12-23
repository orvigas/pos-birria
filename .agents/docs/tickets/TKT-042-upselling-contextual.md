# TKT-042: Upselling / Cross-Selling Contextual en el Bot de WhatsApp

- **Estado:** En Desarrollo
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | pos | whatsapp | configuracion | auditoria | frontend
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio
Subir el ticket promedio con una sola sugerencia contextual, a un toque y sin fricción, al finalizar el pedido por WhatsApp.

## Criterios de Aceptación
- [ ] Máximo una sugerencia por pedido, al pulsar "Finalizar pedido", con 2 botones de ≤ 20 caracteres. "Vaciar carrito" reinicia el contador.
- [ ] Comida sin bebida sugiere Agua Fresca 1/2 L; tacos o quesabirrias sin consomé sugieren Consomé. Si faltan ambos gana la bebida (prioridad editable en Admin).
- [ ] No sugiere lo ya incluido (Orden de 3 Quesabirrias, combos con bebida o consomé), ni productos inactivos, agotados o fuera del menú vigente.
- [ ] Toda respuesta avanza a la modalidad de entrega.
- [ ] Cada sugerencia se registra en `pos.whatsapp_upsell_eventos` y se atribuye a la orden creada.
- [ ] Interruptor `bot.upsell_activo` (`true`).
- [ ] CRUD `/api/v1/catalogo/reglas-upsell` en Admin con tasa de conversión a 30 días, soft delete y auditoría.
- [ ] Las reglas iniciales llegan a producción por migración de datos (sin reejecutar el seeder completo).

## Impacto en Base de Datos (5FN) y POS
Nuevas tablas `catalogo.reglas_upsell` (CHECK: exactamente uno de `producto_origen_id` / `categoria_origen_id`) y `pos.whatsapp_upsell_eventos`. Sin cambios en P&L ni en el flujo de caja.
