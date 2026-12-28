# TKT-046: Multi-Rol por Usuario + Nuevo Rol `repartidor` + Vista Móvil Reparto + Web Push Segmentado

- **Estado:** Publicado (`v1.13.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** seguridad | pos | auditoria | frontend
- **Solicitado / Validado:** 2026-12-27

## Objetivo de Negocio

Permitir asignar múltiples roles por usuario (`cajero + repartidor`, `gerente + repartidor`, etc.), habilitar el rol dedicado **`repartidor`** con vista móvil de entregas (`DOMICILIO`), botón **Abrir en Maps**, asignación atómica multi-repartidor y Web Push segmentado.

## Criterios de Aceptación

- [ ] Tabla satélite `pos.orden_repartos` (`orden_id` PK/FK -> `pos.ordenes.id`, `repartidor_usuario_id` FK -> `seguridad.usuarios.id`, `tomado_en`, `entregado_en`, índice `(repartidor_usuario_id, entregado_en)`).
- [ ] Permisos `pos.reparto.ver` y `pos.reparto.actualizar` (guard `sanctum`) asignados al nuevo rol `repartidor` y a `cajero`, `gerente`, `administrador` (idempotente en migración y `datos.json`).
- [ ] `UsuarioController` (`store` y `update`) soporta `roles: string[]` (mínimo 1 rol, incluyendo `repartidor`) con fallback a `rol` singular.
- [ ] Endpoint `GET /api/v1/pos/reparto/ordenes` (`pos.reparto.ver`) retorna órdenes `COBRADA` + `DOMICILIO` del turno abierto (o del día actual en `America/Mexico_City` si ya cerró el turno), ocultando montos si el usuario no tiene `pos.ordenes.crear` ni `finanzas.ver`.
- [ ] `ActualizarEstadoOperativoOrdenAction` permite a `pos.reparto.actualizar` únicamente `lista -> en_reparto` (asignación atómica con `lockForUpdate()`, `409 REPARTO_YA_ASIGNADO` si ya lo tomó otro repartidor) y `en_reparto -> entregada` en órdenes `DOMICILIO`.
- [ ] Web Push segmentado: `EnviarPushOrdenNuevaJob` envía solo a usuarios con `pos.ordenes.crear`; al pasar una orden `DOMICILIO` a `lista` se envía Web Push *"Pedido listo para entrega"* a usuarios con `pos.reparto.ver`.
- [ ] Frontend POS: pestaña **Reparto** (`RepartoView.vue` móvil-first con Maps, contacto `tel:`/`wa.me`, productos/notas y acciones de entrega), entrada directa para repartidor puro, checkboxes multi-rol en `AdminView.vue` y `assistantGuides.ts` multi-rol con guía de reparto.

## Impacto en Base de Datos (5FN) y POS

- Nueva tabla `pos.orden_repartos` (satélite 1:1 de `pos.ordenes`) y actualización de `backend/database/schema/columnas-phpstan.sql`.
- Nuevos permisos y rol en `seguridad.permissions`, `seguridad.roles` y `seguridad.role_has_permissions`.
