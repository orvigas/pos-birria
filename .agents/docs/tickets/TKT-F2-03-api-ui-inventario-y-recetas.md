# TKT-F2-03: API RESTful (HATEOAS + Paginación) y UI Admin de Inventario y Recetas (Fase 2)

- **Estado:** Documentado (en `develop`, listo para release `v0.7.0`)
- **Fase:** Fase 2
- **Módulos afectados:** `seguridad` (permisos RBAC), `inventario`, `recetas`, `frontend`
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Habilitar la API 100% RESTful (Nivel 2.5 con HATEOAS `links`, paginación offset/cursor con cabecera RFC 8288 `Link`, RFC 9457 `application/problem+json`, `Location` en `201 Created`, Weak `ETag`/`304` en catálogos y `Cache-Control: no-store` en lecturas/escrituras operativas) y las pantallas administrativas `Admin → 📦 Inventario` y `Admin → 📖 Recetas` para operar existencias, compras con conversión SI + promedio ponderado, ajustes manuales, kardex y recetas por platillo/empaque/modificador.

## Criterios de Aceptación

- [x] Permisos RBAC `inventario.ver`, `inventario.gestionar` y `recetas.gestionar` en `SeguridadBaseSeeder` asignados a `administrador` y `gerente` (no a `cajero`).
- [x] API 100% RESTful con HATEOAS (`links`), `Location` en `201 Created`, paginación dual (`page`/`per_page` y `cursor`, RFC 8288 `Link`), RFC 9457 en errores y `Cache-Control: no-store` / Weak `ETag`/`304` en catálogos de inventario:
  - `GET /api/v1/inventario/catalogos` (categorías, unidades de medida, conversiones globales SI y proveedores, con Weak `ETag`/`304`).
  - `GET/POST /api/v1/inventario/insumos` + `GET/PUT/DELETE /api/v1/inventario/insumos/{insumo}` (con `saldo_actual`, `stock_bajo` y `links` HATEOAS).
  - `GET/POST /api/v1/inventario/insumos/{insumo}/movimientos` (Kardex paginado + registro de `entrada_compra` con conversión de unidad SI y recálculo de `costo_unitario_promedio_mxn` por promedio ponderado en `bcmath`, o `ajuste` manual con notas obligatorias).
  - `GET /api/v1/recetas/productos/{producto}` y `PUT /api/v1/recetas/productos/{producto}` (valida `TipoProducto::Simple`, devuelve costo estimado y margen bruto en `bcmath` + `links` HATEOAS).
  - `GET/PUT /api/v1/recetas/empaques/{producto}` (empaque por canal `receta_empaque_canal` para productos simples y combos).
  - `GET/PUT /api/v1/recetas/modificadores/{modificador}` (insumos delta `modificador_insumos`).
- [x] UI Admin en POS (`InventarioPanel.vue` y `RecetasPanel.vue` integrados en `AdminView.vue`):
  - Semáforo de stock bajo (`saldo <= stock_minimo`), filtros por categoría y búsqueda, CRUD de insumos, modal de compra (con selector de unidad compatible SI) / ajuste manual y consulta de Kardex.
  - Editor de recetas por producto `simple` con cálculo en vivo de costo y margen, gestión de empaques por canal y gestión de insumos por modificador.
- [x] Suite QA completa en verde: Pint (234), Larastan nivel 6 (150/150), `route:cache`, PHPUnit PG16 × 2 (86 pruebas, 650 aserciones), Vitest (14/14), `vue-tsc` (0 errores) y build PWA.

## Impacto en Base de Datos (5FN) y POS

- Sin nuevas migraciones (usa las 14 tablas 5FN de `TKT-F2-01` y `TKT-F2-02`); independencia estricta de Fase 1 preservada.
