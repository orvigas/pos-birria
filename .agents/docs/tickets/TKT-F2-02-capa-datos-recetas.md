# TKT-F2-02: Capa de Datos `recetas` en 5FN (Fase 2 — Enchufable)

- **Estado:** Aprobado (Planificado — ejecutar tras `TKT-F2-01`)
- **Fase:** Fase 2
- **Módulos afectados:** `recetas`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Implementar el esquema `recetas` (4 tablas) en 5FN para composición exacta de cada producto `simple` (con `activa` y `rendimiento_porciones`), empaque condicional por canal (`receta_empaque_canal`, con precedencia de empaque para combos) y delta de insumos para modificadores (`modificador_insumos`).

## Criterios de Aceptación

- [ ] 4 tablas en esquema `recetas` (`recetas`, `receta_items`, `receta_empaque_canal`, `modificador_insumos`).
- [ ] Regla de dominio: `recetas.recetas` solo admite productos `tipo = 'simple'`; combos se descuentan descomponiendo `pos.orden_item_componentes`.
- [ ] Modelos Eloquent, seeder de recetas reales de `finanzas-birria`, factories y pruebas PHPUnit sobre PG16.

## Impacto en Base de Datos (5FN) y POS

- Depende de `catalogo.productos` y `inventario.insumos`.
