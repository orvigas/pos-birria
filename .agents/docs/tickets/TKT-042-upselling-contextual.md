# TKT-042: Upselling / Cross-Selling Contextual en el Bot de WhatsApp

- **Estado:** Documentado (pendiente release `v1.11.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | pos | whatsapp | configuracion | auditoria | frontend
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio
Subir el ticket promedio con una sola sugerencia contextual, a un toque y sin fricción, al finalizar el pedido por WhatsApp.

## Criterios de Aceptación
- [x] Máximo una sugerencia por pedido, al pulsar "Finalizar pedido", con 2 botones de ≤ 20 caracteres. "Vaciar carrito" reinicia el contador.
- [x] Comida sin bebida sugiere Agua Fresca 1/2 L; tacos o quesabirrias sin consomé sugieren Consomé. Si faltan ambos gana la bebida (prioridad editable en Admin).
- [x] No sugiere lo ya incluido (Orden de 3 Quesabirrias, combos con bebida o consomé), ni productos inactivos, agotados o fuera del menú vigente.
- [x] Toda respuesta avanza a la modalidad de entrega.
- [x] Cada sugerencia se registra en `pos.whatsapp_upsell_eventos` y se atribuye a la orden creada.
- [x] Interruptor `bot.upsell_activo` (`true`).
- [x] CRUD `/api/v1/catalogo/reglas-upsell` en Admin con tasa de conversión a 30 días, soft delete y auditoría.
- [x] Las reglas iniciales llegan a producción por migración de datos (sin reejecutar el seeder completo).

## Impacto en Base de Datos (5FN) y POS
Nuevas tablas `catalogo.reglas_upsell` (CHECK: exactamente uno de `producto_origen_id` / `categoria_origen_id`) y `pos.whatsapp_upsell_eventos`. Sin cambios en P&L ni en el flujo de caja.

## Resultado QA (2026-12-22)
Aprobado: backend 151/151 (Pint y PHPStan en verde), frontend `typecheck`, cobertura 96.5 % y `build`; panel verificado en el navegador local. Autorrevisión del diff, sin revisor independiente.

## Diseño Técnico (`solution-architect`)

- `catalogo.reglas_upsell`: origen (producto **o** categoría), `producto_sugerido_id` (nunca combo ni especial), `mensaje_corto`, `prioridad` (menor = primero), `activo`, auditoría y soft delete.
- `catalogo.reglas_upsell_exclusiones (regla_id, producto_id)`: si el carrito contiene ese producto, la regla no aplica (p. ej. la Orden de 3 Quesabirrias ya trae consomé).
- `pos.whatsapp_upsell_eventos`: `draft_uuid` único (una sugerencia por pedido), `regla_id`, `producto_id` y `precio_mxn` ofrecidos, `respuesta` (`ofrecida|aceptada|rechazada`), `orden_id` al confirmar.
- **Cobertura:** el carrito se expande (componentes fijos y opciones de combo). La regla se omite si ya contiene el sugerido, un excluido, o un producto de una categoría del sugerido que no sea categoría del origen (cualquier bebida cubre la bebida).
- **Conversión 30 días:** sugerencias aceptadas / ofrecidas; aparte, las que terminaron en orden.
- **Producción:** `ReglasUpsellSeeder` idempotente (no revive reglas borradas), invocado por una migración de datos y por `BirriaCatalogoSeeder`.
- **Tareas:** (1) migraciones, modelos y seeder; (2) `WhatsAppUpsellService` + estado `upsell` del bot; (3) API CRUD; (4) panel en Admin.
