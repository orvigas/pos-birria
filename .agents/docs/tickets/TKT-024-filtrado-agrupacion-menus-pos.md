# TKT-024: Filtrado y Agrupación por Menú en el POS (con Soporte para Productos Compartidos)

- **Estado:** Documentado (en `develop`, listo para release `v0.6.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** `catalogo`, `pos`, `frontend`
- **Solicitado / Validado:** 2026-12-18

## Objetivo de Negocio

Permitir que el POS agrupe y filtre los productos por **menú** (además de las categorías existentes `Alimentos`, `Bebidas`, `Promociones`, `Extras` y búsqueda), respetando que productos compartidos (como `Agua 1/2 L`, `Agua 1 L`, `Refresco` y `Café de Olla`) puedan pertenecer a más de un menú con su propio `precio_menu_mxn`, `orden_display` y trazabilidad exacta de `menu_id` en `pos.orden_items`.

## Criterios de Aceptación

- [x] `GET /api/v1/catalogo/sync` ordena los menús por `orden_display, nombre` e incluye `orden_display` en cada menú.
- [x] `CrearOrdenAction` filtra `MenuProducto` por `activo = true` al resolver `precio_menu_mxn`.
- [x] El POS muestra una barra de chips de menú (`Todos los menús` + cada menú activo ordenado por `orden_display` con badge `Vigente` y conteo), combinada con los chips de categoría y el buscador.
- [x] Preselección automática del menú vigente del turno abierto (`turnoActivo.horario_id` persistido en Dexie `active_shift`) o del horario por reloj offline si es único; de lo contrario abre en `Todos los menús` agrupados colocando primero los menús vigentes.
- [x] Los productos compartidos aparecen dentro de cada menú al que pertenecen (clave `${grupo.key}-${prod.id}`), con su `precio_menu_mxn ?? precio_base_mxn` y enviando el `menu_id` exacto (y `menu_nombre` en carrito) al agregar la línea.
- [x] Productos `especial` (`SYS-CUSTOM`, `SYS-DELIVERY`) en sección **"Especiales / Sistema"** (`menu_id: null`), y productos `simple`/`combo` sin menú en **"Sin menú asignado"** bajo `Todos los menús`.
- [x] Pruebas unitarias Vitest (14/14), `vue-tsc`, build PWA (`npm run build`), Pint (224), Larastan nivel 6 (142/142) y PHPUnit sobre PG16 × 2 (80 pruebas, 568 aserciones) en verde.

## Impacto en Base de Datos (5FN) y POS

- Sin cambios de migración en PostgreSQL 16 (el esquema 5FN `catalogo.menus` + `catalogo.menu_productos` ya soporta M:N con `orden_display`, `precio_menu_mxn` y `activo`).
- Campo aditivo opcional `horarioId` en Dexie `active_shift` (sin requerir nueva versión destructiva).
