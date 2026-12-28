# TKT-052: Integración con Facebook / Meta Graph API v26.0, Publicación desde POS y Redes Sociales en Landing

- **Estado:** Completado (`v1.18.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** meta | configuracion | catalogo | auditoria | pos | landing
- **Solicitado / Validado:** 2026-12-28

## Objetivo de Negocio
Integrar la Página oficial de Facebook de **Birriería El Muñeco** con la plataforma (`birriaelmuneco.com` y `pos.birriaelmuneco.com`) mediante **Meta Graph API v26.0** cacheada en Redis (`$0`, 100% nativo en tema guinda/ámbar y sin iframes bloqueados por Safari/AdBlock), permitiendo:
1. Mostrar automáticamente el feed actualizado de publicaciones de Facebook en la Landing Pública con acciones nativas para visitantes (**Ver / Comentar en Facebook**, **Seguir en Facebook**, **Déjanos una reseña** y **Compartir** vía Web Share API / `sharer.php`).
2. Permitir al equipo autorizado (`administrador` y `gerente` con `catalogo.gestionar`) publicar avisos o promociones con foto directo a la Página oficial de Facebook desde `Admin → Productos y Precios` del POS PWA.
3. Administrar las URLs públicas de **Facebook** (`negocio.facebook_url`) e **Instagram** (`negocio.instagram_url`) desde `Admin → Configuración` con validación estricta `https://` y mostrarlas en `#ubicacion` y pie de página de la Landing.

## Criterios de Aceptación
- [x] Configuración `backend/config/facebook.php` y variables `META_GRAPH_VERSION=v26.0`, `META_FACEBOOK_PAGE_ID`, `META_FACEBOOK_PAGE_TOKEN` en `deploy/compose.prod.yaml` (`&api-env`) y `deploy/env.production.example`.
- [x] Migración aditiva idempotente `2026_12_28_000005_agregar_redes_sociales_configuracion.php` (protegida con verificación previa de sección `negocio` para compatibilidad con `RefreshDatabase`) y sembrado idempotente en `DatabaseSeeder.php` para `negocio.facebook_url` y `negocio.instagram_url` (`TipoParametro::Url`, `es_publico = true`).
- [x] Validación estricta de esquema `https://` en `ConfiguracionAdminController` para parámetros `TipoParametro::Url` (rechazando `http://`, `javascript:`, etc. con HTTP `422`).
- [x] `FacebookFeedService` con caché fresca en Redis (20 min), respaldo *stale* (24 h) ante fallos/timeouts de Meta, normalización segura de URLs `https://`, respuesta vacía sin llamadas HTTP cuando faltan credenciales y método `limpiarCache()`.
- [x] `PublicarFacebookAction` publicando en `POST /{page-id}/feed` (solo texto) o `POST /{page-id}/photos` (con imagen `https://`), invalidando caché del feed, registrando auditoría en `auditoria.audit_logs` y manejando `422 FACEBOOK_NO_CONFIGURADO` / `502 META_GRAPH_ERROR` sin exponer tokens.
- [x] Endpoints REST:
  - `GET /api/v1/publico/facebook-feed` (`throttle:publico`, `ETag` / `304`, `Cache-Control: public, max-age=120`).
  - `GET /api/v1/admin/facebook/estado` (`auth:sanctum`, `can:catalogo.gestionar`).
  - `POST /api/v1/admin/facebook/publicar` (`auth:sanctum`, `can:catalogo.gestionar`).
- [x] Modal `PublicarFacebookModal.vue` y servicio `facebook.ts` en POS PWA (`frontend/`), accesible desde `AdminView.vue` (botón principal y precarga rápida por producto/promoción), con cobertura Vitest ≥ 95%.
- [x] Sección **"En Facebook"** (`#facebook`), botones sociales (**Seguir**, **Reseña**, **Compartir**) y enlaces a Facebook/Instagram en `#ubicacion` y pie de página de `landing/`, con pruebas Vitest en verde.
- [x] Pruebas PHPUnit (`FacebookIntegracionApiTest.php`) cubriendo feed, caché, `ETag`/`304`, fallback *stale*, validación `https://`, publicación texto/foto y RBAC.
- [x] Actualización de `assistantGuides.ts`, `manual-gerente.md`, `manual-administrador.md` y `CHANGELOG.md`.

## Impacto en Base de Datos (5FN) y POS
- Inserción aditiva e idempotente de 2 parámetros públicos en `configuracion.parametros` (`negocio.facebook_url`, `negocio.instagram_url`) ligados a la sección `negocio`. Sin alteración ni eliminación de tablas o registros existentes.
- Registro inmutable de publicaciones salientes en `auditoria.audit_logs` (`modulo = 'meta'`, `accion = 'facebook_publicar'`).
