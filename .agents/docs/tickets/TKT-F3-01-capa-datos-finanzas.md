# TKT-F3-01: Capa de Datos `finanzas` en 5FN — Mermas y Gastos (Fase 3 — Enchufable)

- **Estado:** Documentado (en `develop`, listo para release `v0.8.0`)
- **Fase:** Fase 3
- **Módulos afectados:** `finanzas`, `seguridad` (permisos RBAC), `inventario`, `recetas`, `pos`, `frontend`
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Implementar el esquema `finanzas` (9 tablas) en 5FN para mermas de materia prima (`merma_insumos`) o producto preparado `simple` (`merma_productos`, descontando sus ingredientes vía `recetas`), y gastos fijos/variables con puente `gasto_caja_movimientos` cuando se cubren desde efectivo de caja abierta, junto con su API 100% RESTful (HATEOAS `links`, paginación dual `page`/`cursor`, RFC 8288 `Link`, Weak `ETag`/`304`, RFC 9457) y la vista administrativa `Admin → 💸 Finanzas`.

## Criterios de Aceptación

- [x] 9 tablas en esquema `finanzas` sin FKs anulables dispersas (`merma_motivos`, `mermas`, `merma_insumos`, `merma_productos`, `gasto_categorias`, `gasto_tipos`, `periodicidades`, `gastos`, `gasto_caja_movimientos`) con Soft Delete/Blameable en catálogos y gastos, y `search_path` actualizado.
- [x] `merma_productos` restringido a productos `tipo = 'simple'` (`422 MERMA_SOLO_PRODUCTO_SIMPLE`), descontando ingredientes en `inventario.movimientos` (`salida_merma`) con costo exacto `bcmath`.
- [x] `gastos` con vínculo opcional atómico a `pos.caja_movimientos` (`gasto_caja_movimientos`) bloqueando modificación de monto o eliminación si está descontado de caja.
- [x] Permisos RBAC `finanzas.ver` y `finanzas.gestionar` asignados a `administrador` y `gerente` (`cajero` recibe `403 application/problem+json`).
- [x] API 100% RESTful Nivel 2.5 (`/api/v1/finanzas/catalogos`, `/mermas`, `/gastos`) y pestaña `Admin → 💸 Finanzas` (`FinanzasPanel.vue`).
- [x] Suite QA completa en verde: Pint (254), Larastan nivel 6 (167/167), `route:cache`, PHPUnit PG16 × 2 (89 pruebas, 700 aserciones), Vitest (14/14), `vue-tsc` y build PWA.

## Impacto en Base de Datos (5FN) y POS

- Enchufable sobre `pos.caja_movimientos`, `catalogo.productos` e `inventario.insumos`.
