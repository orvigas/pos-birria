# TKT-051: Rentabilidad en Combo #25 y Reglas de Upselling para Combos sin Bebida

- **Estado:** En QA
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | whatsapp | pos
- **Solicitado / Validado:** 2026-12-28

## Objetivo de Negocio
Cerrar la fuga de margen detectada en la auditoría de Ingeniería de Menú en el combo *Antojo Entre Semana (`#25`)* cuando el cliente elige *Refresco (`#21`)* en lugar de *Agua Fresca 1/2 Litro (`#19`)* o *Café de Olla (`#22`)*, e incrementar la penetración de bebidas de alto margen (*Agua Fresca 1 Litro `#20`*) mediante reglas de upselling prioritarias en WhatsApp para los combos compartidos sin bebida (*Dúo Birriero `#24`* y *Tripleta Molotera `#26`*).

## Criterios de Aceptación
- [x] Migración idempotente `2026_12_28_000004_sync_upsell_y_combo25_rentabilidad.php` (sin `TRUNCATE` ni `DELETE` destructivo):
  - En el grupo de bebidas del combo `#25` (*Antojo Entre Semana*), actualizar `precio_extra_mxn = '8.00'` para `producto_id = 21` (*Refresco*), manteniendo `'0.00'` en `producto_id = 19` (*Agua Fresca 1/2 Litro*) y `producto_id = 22` (*Café de Olla*).
  - Insertar de forma idempotente (verificando existencia de `producto_origen_id` y `producto_sugerido_id` en `catalogo.productos` y ausencia de regla previa para ese par):
    1. `producto_origen_id = 24` (*Dúo Birriero*) → `producto_sugerido_id = 20` (*Agua Fresca 1 Litro*), `prioridad = 5`, `activo = true`, mensaje `"¿Acompañas tu Dúo Birriero con 1 litro de agua fresca bien fría por $45?"`.
    2. `producto_origen_id = 26` (*Tripleta Molotera*) → `producto_sugerido_id = 20` (*Agua Fresca 1 Litro*), `prioridad = 5`, `activo = true`, mensaje `"¿Le sumamos 1 litro de agua fresca recién hecha a tu Tripleta por $45?"`.
  - Invalidar caché del catálogo mediante `CatalogoCacheVersion::bump()` en bloque `try/catch` seguro si Redis no está disponible.
- [x] Sincronizar `backend/database/seeders/datos.json` con los mismos ajustes (`catalogo.combo_grupo_opciones` y `catalogo.reglas_upsell`).
- [x] Pruebas TDD en `backend/tests/Feature/Tkt051MenuEngineeringUpsellTest.php` verificando:
  - Precio extra de `$8.00` en Refresco (`#21`) y `$0.00` en Agua Fresca 1/2 L (`#19`) y Café de Olla (`#22`) dentro de Combo `#25`.
  - Sugerencia de `Agua Fresca 1 Litro (#20)` con prioridad `5` (< `10`) por `WhatsAppUpsellService` para `Dúo Birriero (#24)` y `Tripleta Molotera (#26)` sin bebida, y supresión automática cuando ya hay bebida en el carrito.
  - Idempotencia estricta de la migración `2026_12_28_000004` al ejecutarse dos veces sobre datos heredados y ejecución limpia en BD vacía.

## Impacto en Base de Datos (5FN) y POS
- Actualización aditiva/idempotente en `catalogo.combo_grupo_opciones` (sin alterar estructura ni eliminar opciones).
- Inserción idempotente en `catalogo.reglas_upsell`. No requiere filas adicionales en `catalogo.reglas_upsell_exclusiones` porque `WhatsAppUpsellService` ya suprime la sugerencia cuando la categoría propia del producto sugerido (*Bebidas*, `id = 2`) está presente en el carrito (mismo patrón que Regla `#1`).
