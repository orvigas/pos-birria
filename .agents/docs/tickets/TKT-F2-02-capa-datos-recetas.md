# TKT-F2-02: Capa de Datos `recetas` en 5FN (Fase 2 — Enchufable)

- **Estado:** Documentado (en `develop`, listo para release `v0.6.0`)
- **Fase:** Fase 2
- **Módulos afectados:** `recetas`, `inventario` (consumidor `pos.outbox_events`)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Implementar el esquema `recetas` (4 tablas) en 5FN para composición exacta de cada producto `simple` (con `activa` y `rendimiento_porciones`), empaque condicional por canal (`receta_empaque_canal`, con precedencia de empaque para combos), delta de insumos para modificadores (`modificador_insumos`), y el consumidor idempotente de `pos.outbox_events` que descuenta o revierte inventario automáticamente al cobrar o cancelar órdenes POS.

## Criterios de Aceptación

- [x] 4 tablas en esquema `recetas` (`recetas`, `receta_items`, `receta_empaque_canal`, `modificador_insumos`) con índice único parcial `WHERE activa = true AND eliminado_en IS NULL` y `search_path` actualizado.
- [x] Regla de dominio: `GuardarRecetaAction` solo admite productos `tipo = 'simple'` (`422 RECETA_SOLO_PRODUCTO_SIMPLE`); combos se descuentan descomponiendo `pos.orden_item_componentes` con precedencia de empaque del combo sobre sus componentes.
- [x] `ProcesarOutboxInventarioAction` + comando `php artisan pos:procesar-outbox-inventario` (programado cada minuto `withoutOverlapping()`) con `FOR UPDATE SKIP LOCKED`, aritmética exacta `bcmath`, idempotencia por `inventario.movimiento_origen_pos` y reverso condicionado a `reingresa_stock = true`.
- [x] Suite TDD `RecetasYOutboxInventarioTest` + Pint (224 archivos) + Larastan nivel 6 (142/142, 0 errores) + PHPUnit PG16 × 2 (80 pruebas, 566 aserciones).

## Impacto en Base de Datos (5FN) y POS

- Depende de `catalogo.productos` y `inventario.insumos`.
