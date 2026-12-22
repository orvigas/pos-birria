# TKT-035: Nuevos menús de Birria y Molotes

- **Estado:** Publicado (`v1.7.0`)
- **Fase:** Fase 1
- **Módulos afectados:** catalogo, pos
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Actualizar precios, productos, horarios y nombres de promociones, y limitar el extra de queso a los molotes.

## Criterios de Aceptación

- [x] Birria: sábado y domingo de 8:30 a 15:00. Molotes: martes a viernes de 8:30 a 15:00.
- [x] Productos y precios de la lista solicitada; los productos que no aparecían en ella se conservan.
- [x] «Extra de queso» ($5) solo se ofrece en molotes y el servidor rechaza extras que no pertenecen al producto.
- [x] Promociones y combos con nombres descriptivos.
- [x] La migración conserva los ids (imágenes e historial) y no duplica productos.
- [x] Verificación en POS y landing, y documentación.

## Impacto en Base de Datos (5FN) y POS

Sin cambios de esquema. Migración de datos `2026_01_01_000015` que renombra y reaplica `BirriaCatalogoSeeder`. `CrearOrdenAction` valida `producto_modificador`.

## Decisiones de Negocio (aprobadas)

| Producto | Incluye | Precio |
|---|---|---|
| Orden de 3 Quesabirrias | 3 quesabirrias + consomé de cortesía (8 oz) | $135 |
| Dúo Birriero | 2 órdenes + 1 taco | $285 |
| Festín Familiar | 2 órdenes + 2 aguas frescas de 1 L | $329 |
| Antojo Entre Semana | 2 molotes + refresco, agua fresca 1/2 L o café | $80 |
| Tripleta Molotera | 3 molotes | $85 |

Solo existe un consomé a la venta: «Consomé (sin carne)».

## Resultado QA (2026-12-21): Aprobado

- Backend: 108 pruebas, Pint y Larastan en verde. Playwright existente: 3/3.
- Sobre la base local restaurada al estado anterior: migración, catálogo público, extra visible en molote y no en taco (POS), y promos en la landing.
- No ejecutado: cobro de un combo desde la interfaz, bot de WhatsApp con los nombres nuevos, ni impresión.
