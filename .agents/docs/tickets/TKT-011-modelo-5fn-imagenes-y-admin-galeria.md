# TKT-011: Modelo 5FN de Imágenes (`catalogo.imagenes` + `catalogo.producto_imagenes`), Storage y CRUD Galería en Admin

- **Estado:** Documentado
- **Fase:** Fase 1 (Catálogo & Media 5FN)
- **Módulos afectados:** `catalogo`, `backend/Dockerfile`, `config/filesystems.php`, `frontend/src/services/api.ts`, `frontend/src/components/AdminView.vue`, `frontend/src/stores/admin.ts`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Permitir asociar múltiples imágenes a cada producto en 5FN (`catalogo.imagenes` reutilizable + tabla puente `catalogo.producto_imagenes` con imagen `default` única por producto y `orden_display`), gestionarlas desde el panel `Admin` del POS (subir, elegir default, reordenar, eliminar con promoción automática) y corregir el selector de menús y campo `descripcion` en `AdminView.vue`.

## Criterios de Aceptación

- [x] Migración PG16 crea `catalogo.imagenes` (Categoría A: Soft Delete + Blameable + `Auditable`), `catalogo.producto_imagenes` (con índice único parcial `WHERE es_principal = true`) y `catalogo.menus.orden_display`.
- [x] `backend/Dockerfile` configura `upload_max_filesize=8M` / `post_max_size=10M` y `storage/app/public`; `config/filesystems.php` usa `MEDIA_URL` (`/media`).
- [x] Endpoints CRUD Admin (`catalogo.gestionar`): `GET/POST/DELETE /api/v1/catalogo/imagenes` y `GET/POST/PATCH/DELETE /api/v1/catalogo/productos/{producto}/imagenes` con promoción automática de default al borrar/desvincular e invalidación de caché (`CatalogoCacheVersion::bump()`).
- [x] `frontend/src/services/api.ts` soporta `FormData` y `AdminView.vue` corrige el bug de `menu_ids`, agrega `descripcion` y gestor de galería de producto.
- [x] Suite TDD PHPUnit en PG16 verifica unicidad de principal, promoción automática tras soft delete y validación MIME/tamaño.
