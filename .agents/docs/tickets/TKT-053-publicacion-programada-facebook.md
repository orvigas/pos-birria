# TKT-053: Publicación Asistida y Programada de Promociones en Facebook + Historial + Fixes de UI/Landing

- **Estado:** En Desarrollo
- **Fase:** Fase 1.5
- **Módulos afectados:** meta | catalogo | auditoria | frontend | landing
- **Solicitado / Validado:** 2026-12-29

## Objetivo de Negocio
Evolucionar la integración con Facebook (`TKT-052`, Meta Graph API `v26.0`) para que el equipo administrador pueda publicar promociones/combos directamente al guardarlos en el POS, programar publicaciones futuras dentro de la ventana oficial de Meta (+10 min a +30 días) sin bloquear la interfaz mediante cola Redis, consultar el historial reciente de publicaciones, insertar el disclaimer legal de Meta con un clic, y corregir dos detalles de UI/Landing detectados (`AdminView.vue` y `facebookReviewsUrl` para URLs `profile.php`).

## Criterios de Aceptación
- [ ] Migración aditiva 5FN `meta.publicaciones_facebook` sin operaciones destructivas, con FK `producto_id` (`catalogo.productos`, `ON DELETE SET NULL`), FK `usuario_id` (`seguridad.usuarios`, `ON DELETE SET NULL`), estado (`pendiente`, `programada`, `publicada`, `error`), `programado_para`, `fb_post_id`, `permalink_url`, `con_imagen`, `error_mensaje` y `publicado_en`.
- [ ] `PublicarFacebookAction` soporta `programarPara` opcional validando la ventana de Meta (+10 min a +30 días, rechazando con `422 FACEBOOK_PROGRAMACION_INVALIDA`).
- [ ] Programación con foto ejecuta el flujo oficial de 2 pasos de Meta Graph API `v26.0`: `POST /{page-id}/photos` (`published=false`, `temporary=true`) → `POST /{page-id}/feed` (`attached_media`, `published=false`, `scheduled_publish_time`, `unpublished_content_type=SCHEDULED`).
- [ ] Programación solo texto envía `published=false`, `scheduled_publish_time`, `unpublished_content_type=SCHEDULED` a `/{page-id}/feed`.
- [ ] Publicación inmediata conserva el comportamiento actual (`published=true`) y limpia el caché Redis del feed. La programación NO limpia el caché del feed.
- [ ] `PublicarFacebookJob` (`ShouldQueue`) permite encolar publicaciones en Redis cuando `encolar=true`.
- [ ] `GET /api/v1/admin/facebook/publicaciones` (`can:catalogo.gestionar`) lista las últimas 20 publicaciones/programaciones.
- [ ] `POST /api/v1/admin/facebook/publicar` acepta `producto_id`, `programar_para` y `encolar` opcionales.
- [ ] `AdminView.vue` corrige el encabezado duplicado `"Catálogo Activo"` en el sub-tab `usuarios` y ofrece `"Guardar y Publicar en Facebook"` al crear/editar productos.
- [ ] `PublicarFacebookModal.vue` agrega selector opcional `"Programar publicación"` (`datetime-local`), botón `"Insertar disclaimer Meta"` y sección colapsable `"Historial reciente"`.
- [ ] `landing/src/contacto.ts` genera `facebookReviewsUrl` con `&sk=reviews` (o `?sk=reviews`) cuando la URL de Facebook contiene `profile.php`, manteniendo `/reviews` para URLs cortas.
- [ ] Pruebas unitarias/integración actualizadas y en verde (`PHPUnit`, `Vitest` ≥ 95% en `frontend/`, `Vitest` en `landing/`).

## Impacto en Base de Datos (5FN) y POS
- Nueva tabla aditiva `meta.publicaciones_facebook` (esquema `meta` creado con `CREATE SCHEMA IF NOT EXISTS meta`).
- No modifica ni elimina tablas o registros existentes (`Expand`).
- Eventos auditados en `auditoria.audit_logs` (`modulo = 'meta'`, `accion = 'facebook_publicar'`).
