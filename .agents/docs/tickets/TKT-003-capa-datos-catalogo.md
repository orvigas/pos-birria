# TKT-003: Capa de Datos `catalogo` en 5FN (Horarios, Menús, Categorías, Productos y Combos)

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** `catalogo`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Implementar el modelo relacional 5FN y Eloquent ORM del catálogo de productos atómicos (`catalogo.productos`), horarios, menús, categorías (`Alimentos`, `Bebidas`, `Promociones`, `Extras`), modificadores (`Queso extra`), producto de sistema `SYS-CUSTOM` (`Pedido Especial`, `tipo = 'especial'`) y combos con descomposición a 1 nivel plano (`combo_items` fijos + `combo_grupos`/`combo_grupo_opciones` elegibles).

## Criterios de Aceptación

- [x] 13 tablas creadas en esquema `catalogo` (`horarios`, `horario_dias`, `menus`, `categorias`, `productos`, `horario_menus`, `producto_categorias`, `menu_productos`, `combo_items`, `combo_grupos`, `combo_grupo_opciones`, `modificadores`, `producto_modificadores`).
- [x] `productos.tipo` soporta `simple`, `combo` y `especial`.
- [x] Invariante de combos a 1 nivel plano: `combo_producto_id` es `tipo = 'combo'`; componentes en `combo_items` y `combo_grupo_opciones` son estrictamente `tipo = 'simple'`.
- [x] Modelos Eloquent, pivots, enum `TipoProducto`, scopes (`activos()`, `ordenados()`, `enCategoria()`, `vigentesEn()`) y factories.
- [x] `CatalogoBaseSeeder` idempotente (4 categorías base + `SYS-CUSTOM`).
- [x] `BirriaCatalogoSeeder` opcional (separado de `DatabaseSeeder`) con catálogo deduplicado de `finanzas-birria`, `Consome 1/2 Litro`, `Queso extra` en `modificadores`, `Orden de Quesabirrias` como `simple` y combos fijos/elegibles.
- [x] Pruebas PHPUnit en verde sobre PostgreSQL 16.

## Impacto en Base de Datos (5FN) y POS

- Esquema `catalogo` completo (13 tablas), independiente de `pos` y de Fase 2/3.
