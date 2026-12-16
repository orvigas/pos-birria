# TKT-F3-01: Capa de Datos `finanzas` en 5FN — Mermas y Gastos (Fase 3 — Enchufable)

- **Estado:** Aprobado (Planificado — ejecutar tras Fase 2)
- **Fase:** Fase 3
- **Módulos afectados:** `finanzas`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Implementar el esquema `finanzas` (9 tablas) en 5FN para mermas de materia prima (`merma_insumos`) o producto preparado `simple` (`merma_productos`), y gastos fijos/variables con puente `gasto_caja_movimientos` cuando se cubren desde efectivo de caja.

## Criterios de Aceptación

- [ ] 9 tablas en esquema `finanzas` sin FKs anulables dispersas.
- [ ] `merma_productos` restringido a productos `tipo = 'simple'`.
- [ ] Modelos Eloquent, seeders de catálogos + los 11 gastos reales de `finanzas-birria`, factories y pruebas PHPUnit sobre PG16.

## Impacto en Base de Datos (5FN) y POS

- Enchufable sobre `pos.caja_movimientos`, `catalogo.productos` e `inventario.insumos`.
