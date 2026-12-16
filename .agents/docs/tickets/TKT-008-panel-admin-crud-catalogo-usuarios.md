# TKT-008: Panel de Administración CRUD (Catálogo, Horarios y Usuarios/PIN)

- **Estado:** Documentado
- **Fase:** Fase 1 (Sprint 2 — Administración MVP)
- **Módulos afectados:** `catalogo`, `seguridad`, `auditoria`, Frontend PWA (`stores/admin`, `AdminView`, pestaña `Admin` en `App.vue`)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Permitir que `administrador` y `gerente` gestionen el catálogo (productos, precios, categorías, menús, modificadores y horarios) con invalidación automática de caché (`CatalogoCacheVersion::bump()`), y que `administrador` gestione usuarios, roles y PINs de autorización directamente desde la PWA con auditoría completa y Soft Delete.

## Criterios de Aceptación

- [x] `POST/PUT/DELETE /api/v1/catalogo/productos` (permiso `catalogo.gestionar`) crea, actualiza y elimina lógicamente productos, sincroniza categorías/menús/modificadores, invalida caché (`CatalogoCacheVersion::bump()`) y bloquea eliminación de `SYS-CUSTOM` (`409`).
- [x] `GET/POST/PUT/DELETE /api/v1/catalogo/modificadores` y `POST/PUT /api/v1/catalogo/horarios` gestionan modificadores y horarios/días con invalidación de caché.
- [x] `GET/POST/PUT/DELETE /api/v1/seguridad/usuarios` (permiso `seguridad.usuarios.gestionar`, solo `administrador`) gestiona usuarios, roles y rotación de contraseña/PIN sin exponer secretos y bloquea auto-eliminación (`409`).
- [x] Un `cajero` recibe `403` en todos los endpoints administrativos; un `gerente` puede gestionar catálogo/horarios pero recibe `403` en usuarios.
- [x] Frontend PWA muestra pestaña `Admin` solo a usuarios autorizados, con sub-vistas de **Productos y Precios** y **Usuarios y PIN**.
- [x] QA completo en verde (`pint --test`, Larastan nivel 6, `route:cache`, PHPUnit PG16 x2, `vue-tsc`, `vite build`, `vitest run`, Docker 6/6 healthy).
