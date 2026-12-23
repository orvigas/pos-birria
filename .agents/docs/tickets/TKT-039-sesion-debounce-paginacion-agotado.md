# TKT-039: Sesión Unificada, Debounce Portable, Fin del Truncamiento y "86 Agotado" + Corte Pre-Cierre

- **Estado:** Publicado (`v1.10.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** whatsapp | catalogo | pos | configuracion | seguridad | auditoria
- **Solicitado / Validado:** 2026-12-23

## Objetivo de Negocio

Eliminar las fricciones y fallas operativas base del bot de WhatsApp y del catálogo en caja antes de introducir Handoff humano, Upselling y NLU híbrido:
1. Centralizar el ciclo de vida de la sesión de WhatsApp (`WhatsAppSessionRepository`) para evitar divergencias de hash de teléfono entre el bot y `RechazarPagoOrdenAction`.
2. Agrupar ráfagas de mensajes de texto consecutivos mediante un **debounce portable** (`Cache::lock` + `Cache::get/put`), evitando respuestas duplicadas sin introducir dependencias ni contenedores adicionales.
3. Eliminar el truncamiento de 1,024 caracteres en el menú de bienvenida y el límite duro de 10 filas en listas de productos y opciones de combo mediante bloques `sendText()` (≤ 3,800 chars) + botones cortos y paginación `9 + Ver más`.
4. Habilitar la operación **"86 Agotado"** en 1 clic desde el POS (para `cajero`, `gerente` y `administrador`, auditada y sincronizada offline-first) con exclusión inmediata en bot, landing y `CrearOrdenAction` (`409 PRODUCTO_AGOTADO`), más reseteo diario a las `05:00` (`America/Mexico_City`) y **corte pre-cierre** configurable en el bot.

## Criterios de Aceptación

- [x] Migración `2026_05_01_000001_add_agotado_hoy_to_catalogo_productos.php` agrega `agotado_hoy BOOLEAN NOT NULL DEFAULT false`, `agotado_en TIMESTAMPTZ NULL` e índice parcial `idx_catalogo_productos_agotado` en `catalogo.productos`.
- [x] `ConfiguracionBaseSeeder` agrega de forma idempotente `bot.minutos_corte_antes_cierre` (`Integer`, `'20'`) y `bot.debounce_segundos` (`Integer`, `'3'`) en la sección `bot_whatsapp`.
- [x] `SeguridadBaseSeeder` registra el permiso `catalogo.productos.disponibilidad` y lo asigna a `cajero`, `gerente` y `administrador`.
- [x] `WhatsAppSessionRepository` centraliza `phoneHash`, `load`, `save`, `clear`, `resetForResendComprobante` y `withLock`; `WhatsAppConversationService` y `RechazarPagoOrdenAction` lo consumen exclusivamente.
- [x] Debounce portable en `WhatsAppWebhookController` + `ProcesarMensajeWhatsAppJob`: ráfagas de texto se agrupan con `\n` en una sola respuesta; mensajes `interactive`, `location` o `media` invalidan el `burst_token` y despachan inmediato sin reprocesar texto viejo.
- [x] `sendQuickMenuOrWelcome()` envía menú completo agrupado por categoría vía `sendText()` (bloques ≤ 3,800 chars) + `sendButtons()` con 3 botones ≤ 20 chars (`Elegir por lista`, `Horarios`, `Hablar con persona`).
- [x] `sendProductsList()` y `sendComboGroupOptions()` paginan en 9 filas + fila 10 `Ver más (pág. X/Y)` y excluyen productos/opciones con `agotado_hoy = true`.
- [x] `PATCH /api/v1/catalogo/productos/{producto}/agotado` protegido con `auth:sanctum` y `catalogo.productos.disponibilidad`, actualiza `agotado_hoy` + `agotado_en`, registra `AuditLog` (`modulo: catalogo`, `accion: disponibilidad_producto`) y ejecuta `CatalogoCacheVersion::bump()`.
- [x] `agotado_hoy` expuesto en `ProductoResource` y `ObtenerCatalogoSyncAction`; excluido en bot y `CatalogoPublicoController`; validado en `CrearOrdenAction` devolviendo `409 PRODUCTO_AGOTADO` (producto o componente/opción de combo).
- [x] Comando `pos:resetear-agotados` programado diariamente a las `05:00` (`America/Mexico_City`) limpia `agotado_hoy` y actualiza `CatalogoCacheVersion` si modificó filas.
- [x] `isWithinOrderWindow()` valida `hora_fin` del turno abierto menos `bot.minutos_corte_antes_cierre` en `America/Mexico_City` (incluyendo horarios que cruzan medianoche).
- [x] Frontend POS: `SyncProducto.agotado_hoy` persistido en Dexie, acción `toggleAgotadoHoy` en `catalogo.ts`, badge `"86 Agotado"` bloqueando carrito y botón 1-clic en `CatalogoView.vue` (deshabilitado offline).
- [x] Pruebas PHPUnit, Pint, PHPStan nivel 6 y Frontend (`typecheck`, `test:coverage ≥ 95%`, `build`) en verde.

## Impacto en Base de Datos (5FN) y POS

- **Esquema `catalogo.productos`:** columnas `agotado_hoy` y `agotado_en` + índice parcial `WHERE agotado_hoy = true` (mantiene 5FN, sin redundancia ni tablas extra).
- **Esquema `configuracion`:** dos parámetros en sección `bot_whatsapp` sin sobrescribir valores existentes.
- **Esquema `seguridad`:** nuevo permiso `catalogo.productos.disponibilidad`.
- **Auditoría:** cada cambio de disponibilidad escribe en `auditoria.audit_logs` con `correlation_id`.
- **Offline-First:** `agotado_hoy` viaja en `/api/v1/catalogo/sync` y se persiste en `posDb.catalog`; el botón de cambio rápido se deshabilita sin red.
