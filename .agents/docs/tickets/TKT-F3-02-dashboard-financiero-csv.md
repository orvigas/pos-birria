# TKT-F3-02: Dashboard Financiero, Utilidad Real (P&L) y Exportación CSV (Cierre Fase 3 → `v1.0.0`)

- **Estado:** Documentado (en `develop`, listo para release `v1.0.0`)
- **Fase:** Fase 3
- **Módulos afectados:** `finanzas` (lectura sobre `pos`, `inventario`, `finanzas`), `frontend`
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Cerrar la Fase 3 (`v1.0.0`) cruzando **Ventas POS/WhatsApp**, **Costo de insumos por receta**, **Mermas** y **Gastos Fijos/Variables** en un Estado de Resultados (P&L) en tiempo real con exportación CSV compatible con Excel/Google Sheets, sin migraciones nuevas.

## Criterios de Aceptación

- [x] `GET /api/v1/finanzas/reportes/resumen?desde=YYYY-MM-DD&hasta=YYYY-MM-DD` (permiso `finanzas.ver`, `Cache-Control: no-store`, RFC 9457, `links` HATEOAS) devuelve:
  - P&L exacto en `bcmath`: ventas cobradas, costo de insumos vendidos (neto de reversos), utilidad bruta, mermas, gastos fijos, gastos variables, utilidad neta estimada y margen neto %.
  - Desglose por canal de venta y por método de pago (`pos.orden_pagos`).
  - Top 10 productos vendidos (piezas, ingreso bruto).
- [x] `GET /api/v1/finanzas/reportes/exportar-csv?desde=...&hasta=...&tipo=resumen|ventas|gastos|mermas` responde `text/csv; charset=UTF-8` con BOM UTF-8 y sanitización contra formula injection.
- [x] Vista `Admin → 📊 Reportes` (`ReportesPanel.vue`) en Tailwind puro con filtros rápidos (`Hoy`, `7 días`, `Mes`, personalizado), tarjetas KPI, barras visuales de canal/pago, Top 10 y botones de descarga CSV.
- [x] Suite QA completa en verde: Pint (257), Larastan nivel 6 (169/169), `route:cache`, PHPUnit PG16 × 2 (91 pruebas, 723 aserciones), Vitest (14/14), `vue-tsc` (0 errores) y build PWA.

## Impacto en Base de Datos (5FN) y POS

- **Cero migraciones nuevas** (100% lectura sobre los esquemas ya desplegados en `v0.8.0`).
