# Historia del Proyecto — `pos-birria`

## Origen y Evolución

- **Etapa Previa (`finanzas-birria`):** MVP inicial en Vanilla JS + Supabase + GitHub Pages que validó la operación real en caja, comandas, impresión térmica ESC/POS (58 mm Bluetooth/USB/Sistema) y control de gastos/mermas.
- **Decisión de Nueva Arquitectura (`pos-birria`):** Se decidió evolucionar hacia una arquitectura propia más robusta sobre **VPS + Docker + Traefik**, **Laravel 13 + PHP 8.4 + FrankenPHP (Octane)**, **PostgreSQL 16**, **Redis 7** y **Vue 3 + Pinia + Workbox + Dexie.js** con verdadero soporte *Offline-First* e idempotencia por `client_uuid`.

---

## Hitos Documentados

### 2026-12-16 — Fundación Documental, Modelo 5FN y Equipo de Agentes
- Se definió el modelo relacional hasta **Quinta Forma Normal (5FN)** centrado en `catalogo.productos` y `pos`.
- Se estableció el arranque modular en **Fase 1** con 4 módulos obligatorios (*Catálogo*, *Usuarios/Seguridad*, *POS*, *Logs/Auditoría*) y base limpia sin seeders de catálogo inicial.
- Se diseñaron las extensiones desacopladas por eventos (*Outbox*) para **Fase 2** (*Recetas* e *Inventario de materia prima*) y **Fase 3** (*Mermas* y *Gastos Fijos/Variables*).
- Se configuró el flujo de trabajo con agentes especializados y despliegue `feat/* → develop → main` hacia VPS con GitHub Actions.

### 2026-12-16 — Inicialización de Infraestructura Docker + Traefik + CI/CD (`TKT-001`)
- Se analizó la configuración productiva existente del VPS (`/Users/orvigas/Desktop/Negocio/restaurante`) y se adoptó la convivencia con el Traefik compartido en la red externa `traefik-public` (`web`/`websecure`, `letsencrypt`), sin puertos publicados en el host en `deploy/compose.prod.yaml`.
- Se creó el entorno local completo en `compose.yaml` con `traefik:v3.6` (compatible con Docker 29), `pos-frontend` (Nginx unprivileged en puerto 8080 con `no-cache` en `index.html` y `sw.js`), `pos-api` (FrankenPHP + Octane sin *file capabilities* para operar con `cap_drop: [ALL]` y `no-new-privileges:true`), `pos-worker`, `pos-db` (PostgreSQL 16 con esquemas base de Fase 1) y `pos-redis` (Redis 7).
- Se creó el scaffolding inicial de Laravel (API-only + Sanctum + Spatie Permission + `X-Correlation-ID` + `/api/v1/health`) y Vue 3 (TypeScript + Pinia + Tailwind + `vite-plugin-pwa` + Dexie.js).
- Se implementaron `.github/workflows/ci.yml`, `.github/workflows/deploy-vps.yml` y `deploy/deploy.sh` con respaldo `pg_dump` previo a migración y rollback automático.

### 2026-12-16 — Capa de Datos `seguridad` y `auditoria` + Base PG16 para Tests (`TKT-002`)
- Se sincronizó `modelo-5fn.md` incorporando `tipo = 'especial'` (`SYS-CUSTOM`), `catalogo.combo_grupos` / `combo_grupo_opciones`, `pos.orden_item_componentes`, bandera `reingresa_stock` en cancelaciones e idempotencia por `tipo_operacion` en `inventario.movimiento_origen_pos`.
- Se configuró `search_path` multi-esquema en `config/database.php`, `pos_birria_test` en PostgreSQL 16, Spatie Permission en esquema `seguridad.*` con `register_octane_reset_listener => true` y Sanctum con modelo custom en `seguridad.personal_access_tokens`.
- Se implementaron los modelos Eloquent (`Usuario`, `Terminal`, `PersonalAccessToken`, `AuditLog`), enum `EstadoAuditLog`, factories, `SeguridadBaseSeeder` idempotente y pruebas PHPUnit corriendo directamente sobre PostgreSQL 16.

### 2026-12-16 — Estándares TDD/SOLID/KISS y Capa de Datos `catalogo` en 5FN (`TKT-003`)
- Se adoptaron estándares de ingeniería: TDD pragmático (*Red → Green → Refactor*), `Model::shouldBeStrict()`, `DB::prohibitDestructiveCommands()`, Laravel Pint y Larastan nivel 6 en CI y skills.
- Se implementó el esquema `catalogo` completo (13 tablas) con `CatalogoBaseSeeder` (`Alimentos`, `Bebidas`, `Promociones`, `Extras` + `SYS-CUSTOM`), `BirriaCatalogoSeeder` opcional (`Queso extra` como modificador, `Consomé 1/2 Litro`, `Orden de Quesabirrias` como `simple` y combos fijos/elegibles) y `RegistrarComponentesComboAction` garantizando explosión plana a 1 nivel.

### 2026-12-16 — Pistas de Auditoría, Timestamps y Soft Delete Transversal (`TKT-003B`)
- Se clasificaron las 60 tablas del modelo 5FN en 5 categorías (A maestras con Soft Delete + Blameable, B transaccionales/ciclo de vida sin Soft Delete, C ledgers inmutables append-only, D pivotes M:N y E tablas Spatie).
- Se implementó la migración aditiva `2026_01_01_000004` con 9 índices únicos parciales `WHERE eliminado_en IS NULL`, enriquecimiento de `auditoria.audit_logs` (diffs JSONB, `entidad`/`entidad_id`, `terminal_id`, `user_agent`, `motivo`) y trigger PostgreSQL de inmutabilidad (`trg_audit_logs_immutable`).
- Se implementaron los traits Octane/strict-safe `HasSpanishSoftDeletes`, `Blameable` y `Auditable` junto con `AuditContextResolver` y `Context` en `CorrelationIdMiddleware`.

### 2026-12-16 — Capa de Datos `pos` en 5FN — Cierre de Sprint 1 (`TKT-004`)
- Se implementó el esquema `pos` completo (15 tablas) naciendo ya con el estándar de auditoría/Soft Delete/Blameable en maestras, ledgers append-only, `orden_item_componentes` para snapshot inmutable de combos, `reingresa_stock` en cancelaciones, columnas `STORED` (`subtotal_mxn`, `cambio_mxn`), `client_uuid` idempotente y `outbox_events`.
- Con `TKT-002`, `TKT-003`, `TKT-003B` y `TKT-004` queda completado el **100% de la capa de datos de Fase 1** (37 tablas de dominio en PostgreSQL 16 + Eloquent ORM, 37 pruebas TDD en verde, Pint y Larastan nivel 6).

### 2026-12-16 — Sprint 2 Corte Vertical A: Auth Sanctum, PIN y Turnos de Caja (`TKT-005`)
- Se implementó el primer corte vertical extremo a extremo (API + PWA): autenticación Sanctum por terminal, `VerificarPinAutorizacionAction` con rate limiting (5/min) y auditoría en `auditoria.audit_logs`, y gestión de turnos/movimientos de efectivo con aritmética exacta `bcmath` y soporte de PIN de supervisor para cajeros.
- En Frontend PWA se agregaron los stores Pinia `auth` y `caja` con respaldo offline en Dexie (`active_shift`), cliente HTTP con `X-Correlation-ID` y `X-Terminal-ID`, y pantallas táctiles `LoginView` y `CajaView`.

### 2026-12-16 — Estándares RESTful Nivel 2.5, RFC 9457, Paginación Dual y Caché 3 Capas (`TKT-005B`)
- Se estandarizaron los contratos HTTP antes de `TKT-006`/`TKT-007`: errores RFC 9457 (`application/problem+json` + `DomainProblemException`), URIs por recurso con `Location` y `links` contextuales, paginación offset y cursor respaldada por índices B-tree en PostgreSQL 16, caché HTTP Weak `ETag`/`304` + Redis versionado en arrays planos (compatible con `serializable_classes => false` de Laravel 13), `route:cache` verificado y cliente PWA actualizado (`If-None-Match`/`304`, RFC 9457 y `etag` en Dexie).

### 2026-12-16 — Sprint 2 Corte Vertical B: Catálogo Vigente + Sync Offline + UI Táctil (`TKT-006`)
- Se implementó `GET /api/v1/catalogo/sync` con snapshot completo cacheado en Redis como array plano, Weak `ETag`/`304 Not Modified`, y sincronización incremental `?since=<iso8601>` incluyendo registros `eliminados` (soft-deleted), más los endpoints paginados `GET /api/v1/catalogo/productos` (filtros `categoria`, `tipo`, `q`, RFC 8288 `Link`) y `GET /api/v1/catalogo/productos/{producto}`.
- En la PWA se agregó el store `catalogo` persistido en Dexie.js (`catalog` + `etag`), la función pura `resolverMenuVigente` para evaluar horarios/menús localmente sin red y la vista táctil `CatalogoView` con pestañas de categorías y buscador, sembrando `BirriaCatalogoSeeder` en el entorno local.

### 2026-12-16 — Sprint 2 Corte Vertical C: Órdenes, Pagos Mixtos, Sync Offline, Cancelaciones e Impresión (`TKT-007`) — MVP Fase 1 Completo
- Se completó el flujo operativo de venta de Fase 1 extremo a extremo: catálogos POS con Weak `ETag`/`304`, creación/cobro de órdenes idempotente por `client_uuid`/`Idempotency-Key` con congelamiento de snapshots (combos fijos/elegibles, modificadores, `SYS-CUSTOM`), pagos mixtos exactos con `bcmath`, cancelaciones totales y parciales autorizadas por PIN de supervisor con bandera `reingresa_stock`, auditoría completa y emisión de eventos transaccionales en `pos.outbox_events` (`pos.orden.cobrada`, `pos.orden.cancelada`, `pos.orden_item.cancelado`).
- En Frontend PWA se integró el carrito táctil con cobro inmediato y comanda abierta en `CatalogoView`, la cola offline en Dexie (`pending_sales`) con sincronización automática al reconectar, la vista `OrdenesView` y el servicio de impresión térmica 80mm (`@media print` + WebSerial ESC/POS).

### 2026-12-16 — Panel de Administración CRUD de Catálogo y Usuarios/PIN (`TKT-008`)
- Se añadieron endpoints administrativos con RBAC estricto y Soft Delete: CRUD de productos, modificadores y horarios (`catalogo.gestionar`, invalidando automáticamente `CatalogoCacheVersion` y protegiendo `SYS-CUSTOM`) y CRUD de usuarios/roles/PIN (`seguridad.usuarios.gestionar`, solo `administrador`, bloqueando auto-eliminación y sin exponer hashes).
- Se incorporó la pestaña condicional `Admin` (`AdminView.vue` y `stores/admin.ts`) en la PWA.

### 2026-12-16 — Hardening de Infraestructura VPS para Reemplazo de `restaurante` (`TKT-009`)
- Tras auditar `/opt/restaurante` y `pos-birria/deploy/`, se corrigieron 10 brechas críticas/altas de producción: `pos:bootstrap-admin` + seeders automáticos, dominio único con `navigateFallbackDenylist` en Workbox, herencia de cabeceras de seguridad/HSTS en Nginx, `route:cache` + `read_only: true` en `pos-api`, tuning de PG16/Redis7 con `mem_limit` para 1 vCPU/4 GB RAM, `pos-worker` en perfil `worker`, `deploy.sh` con verificación `/api/v1/health` + pie `pg_dump` + logs/rollback verificado, `deploy/backup.sh` (R2 + `age`) y `deploy-vps.yml` condicionado a CI en verde.

### 2026-12-16 — Dual Frontend (`birriaelmuneco.com` + `pos.birriaelmuneco.com`), Galería 5FN y Landing Dinámica (`TKT-010`, `TKT-011`, `TKT-012`)
- Se separó la infraestructura en 2 contenedores Nginx aislados (`pos-landing` en `birriaelmuneco.com` con `sw.js` kill-switch y `www` 301 → apex, y `pos-frontend` PWA en `pos.birriaelmuneco.com` con `noindex`) compartiendo `pos-api` (`/api/v1`) sin CORS y volumen `pos-media`.
- Se añadió el modelo 5FN `catalogo.imagenes` + `catalogo.producto_imagenes` (con imagen principal única por producto y promoción automática en soft delete), CRUD de galería en `AdminView.vue` (corrigiendo también `menu_ids` y añadiendo `descripcion`), el endpoint público `GET /api/v1/publico/catalogo` (Redis + Weak `ETag`/`304`) y la Landing Page dinámica en Vue 3 + Tailwind v4 con menús expandibles, promociones y modal con galería de fotos.

### 2026-12-16 — Fase 2: Capa de Datos `inventario` en 5FN (`TKT-F2-01`)
- Se implementó el esquema enchufable `inventario` (10 tablas en PostgreSQL 16) con categorías, unidades/conversiones SI, insumos con Soft Delete/Blameable/`Auditable`, presentaciones, proveedores, saldos transaccionales, ledger inmutable `movimientos` y puente `movimiento_origen_pos` idempotente para ventas y reversos de cancelación POS, junto con `RegistrarMovimientoInventarioAction` (`bcmath` + `lockForUpdate`) y `InventarioBaseSeeder`.

### 2026-12-17 — Sincronización Documental, Bot WhatsApp Meta Cloud API y Alertas Web Push VAPID (`TKT-013`, `TKT-014`, `TKT-015`)
- Se sincronizó la documentación oficial en `.agents/docs/` al estado productivo `v0.2.0` (`TKT-013`).
- Se migró, simplificó y optimizó el bot legado de Meta WhatsApp Cloud API al módulo `App\Modules\WhatsApp` (`TKT-014`): máquina de estados interactiva de 6 pasos (Reply Buttons y List Messages), sesión JSON en Redis (TTL 2 h), `Cache::lock` FIFO, verificación HMAC-SHA256, deduplicación `wa:seen:{wamid}`, soporte de combos/opciones, validación de turno abierto en `CAJA-01` (respondiendo horarios dinámicos si está cerrado) y creación idempotente de orden `ABIERTA` vía `CrearOrdenAction` (`canal = WHATSAPP`, UUID v5) sin plantillas pagadas de Meta.
- Se implementó el sistema de alertas en tiempo real 100% Open Source para cajeros (`TKT-015`): Capa 1 con polling condicional `GET /api/v1/pos/ordenes/alertas` (Weak `ETag`/`304` vía Redis), Web Audio chime, banner clicable y badge animado en la PWA; Capa 2 con Web Push nativo VAPID (`minishlink/web-push`), `seguridad.push_subscriptions`, `php artisan pos:vapid-keys`, Service Worker `injectManifest` (`frontend/src/sw.ts`) y `EnviarPushOrdenNuevaJob` con auto-limpieza `404`/`410`.

### 2026-12-17 — Impresión 58mm, Bot WhatsApp Rápido (3–5 Pasos) y Envío por Distancia en Cuautla (`TKT-016`, `TKT-017`, `TKT-018`)
- Se adaptó la impresión térmica a rollos de **58mm** (con perfil configurable 58mm/80mm, rasgado manual vs corte automático, WebSerial/navegador y sanitización XSS) y se expuso `orden.notas` + enlace **"Abrir en Maps"** en `OrdenesView.vue` (`TKT-016`).
- Se optimizó el bot de WhatsApp a **3–5 pasos** con catálogo filtrado al horario del turno abierto, menú numerado, `QuickOrderParser` determinista, botones de entrega fusionados y mini-carrito en `birriaelmuneco.com` (`TKT-017`).
- Se integró `location_request_message` + `DeliveryQuoteService` (OpenRouteService + Photon/Nominatim + Haversine × 1.30, \$0 sin tarjeta) con tarifas escalonadas cada 2 km hasta 8 km (**\$20 / \$35 / \$50 / \$70 MXN**) y producto de sistema `SYS-DELIVERY` visible en POS (`TKT-018`).

### 2026-12-17 — Configuración Dinámica en BD, Prepago con Comprobante WhatsApp y ETA Dinámico (`TKT-019`–`TKT-022`)
- Se creó el esquema 5FN `configuracion` (`secciones` + `parametros`), `ConfiguracionService` Octane-safe con caché Redis y el panel dinámico por bloques en Admin (`TKT-019`, `TKT-020`), deshardcodeando negocio, coordenadas, tarifas, envíos y cuenta bancaria en Landing, POS y Bot.
- Se implementó el flujo de prepago obligatorio en WhatsApp con toggle de envíos, almacenamiento privado de comprobantes (`pos-private`), validación manual en `OrdenesView.vue` (con detección de comprobantes duplicados SHA-256), cálculo dinámico de tiempo de espera (`TiempoEsperaService`) y notificación automática al cliente (`TKT-021`, `TKT-022`).

### 2026-12-18 — Endurecimiento Operativo POS (`TKT-023`, `v0.5.1`) y Fase 2: Recetas 5FN + Descuento Automático vía Outbox (`TKT-F2-02`)
- Se liberó `v0.5.1` (`TKT-023`): encabezado y tickets térmicos 58mm/80mm alimentados dinámicamente desde `/api/v1/publico/configuracion` (`businessConfig.ts`), advertencia al cerrar turno con pagos `PENDIENTE_PAGO` pendientes en `CajaView.vue`, retención semanal `php artisan pos:purgar-comprobantes --dias=90` y verificación de permisos del volumen privado `pos-private` (`82:82`, `750`) en VPS.
- Se completó `TKT-F2-02` (Fase 2 enchufable sin acoplar Fase 1): esquema `recetas` en 5FN (4 tablas + 4 modelos Eloquent), `GuardarRecetaAction` restringida a productos `simple`, consumidor idempotente `ProcesarOutboxInventarioAction` (`FOR UPDATE SKIP LOCKED` + `bcmath` + precedencia de empaque en combos + reversos solo cuando `reingresa_stock = true`) y comando `pos:procesar-outbox-inventario` programado cada minuto. Suite QA en verde (80 pruebas PG16, 566 aserciones, Pint y Larastan nivel 6).
- Se completó `TKT-024`: filtrado y agrupación por menú en el POS (`CatalogoView.vue` + `catalogo.ts`), soportando productos compartidos en múltiples menús (Agua, Refresco, Café de Olla) con su `precio_menu_mxn` y `menu_id` exactos en carrito/orden, preselección automática por `horario_id` del turno abierto (persistido offline en Dexie `active_shift`), `orden_display` en `/api/v1/catalogo/sync` y filtro `activo = true` en `CrearOrdenAction`. Suite QA en verde (14 pruebas Vitest, build PWA `injectManifest`, 80 pruebas PG16 con 568 aserciones).
- Se completó `TKT-025`: visor interactivo `ComprobanteViewer.vue` (zoom hasta 400%, arrastre/pan, rotación 90°, pantalla completa) en `OrdenesView.vue`, optimización automática WebP calidad 82 / 1600 px (`OptimizarComprobanteImagenService` + extensiones `gd` y `exif` en `backend/Dockerfile`, conservando `hash_sha256` original) y rotación mensual/bimestral configurable (`pagos.retencion_comprobantes_dias`, default `60` días) con poda de carpetas vacías en `pos:purgar-comprobantes`. Suite QA en verde (83 pruebas PG16, 582 aserciones).

### 2026-12-21 — Cierre Operativo de Fase 2: API RESTful HATEOAS y UI Admin de Inventario y Recetas (`TKT-F2-03`)
- Se agregaron los permisos RBAC `inventario.ver`, `inventario.gestionar` y `recetas.gestionar` (`administrador` y `gerente`), la API RESTful Nivel 2.5 completa (`/api/v1/inventario/*` y `/api/v1/recetas/*` con HATEOAS `links`, paginación dual `page`/`cursor` + RFC 8288 `Link`, Weak `ETag`/`304` en catálogos, `Location` en `201 Created`, conversión SI y promedio ponderado `bcmath` en `RegistrarEntradaCompraAction`) y las pestañas `📦 Inventario` (`InventarioPanel.vue`) y `📖 Recetas` (`RecetasPanel.vue`) en `AdminView.vue`. Suite QA en verde (86 pruebas PG16, 650 aserciones, 14 Vitest, `vue-tsc` y build PWA).
- Se completó `TKT-F3-01` (Fase 3): esquema 5FN `finanzas` (9 tablas + 9 modelos + `FinanzasBaseSeeder`), permisos RBAC `finanzas.ver`/`finanzas.gestionar`, `RegistrarMermaAction` (descuento automático en `inventario.movimientos` como `salida_merma` y costo exacto `bcmath`), `RegistrarGastoAction` (vínculo atómico opcional a `pos.caja_movimientos`), API 100% RESTful Nivel 2.5 (`/api/v1/finanzas/*`) y pestaña `Admin → 💸 Finanzas` (`FinanzasPanel.vue`). Suite QA en verde (89 pruebas PG16, 700 aserciones, Pint 254, Larastan 167/167, Vitest 14/14, `vue-tsc` y build PWA).
- Se completó `TKT-F3-02` (Cierre de Fase 3, cero migraciones): motor P&L en `bcmath` (`GenerarResumenFinancieroAction`), API RESTful `/api/v1/finanzas/reportes/resumen` y `/exportar-csv` (BOM UTF-8 + protección formula injection) y vista `Admin → 📊 Reportes` (`ReportesPanel.vue`). Suite QA en verde (91 pruebas PG16, 723 aserciones, Pint 257, Larastan 169/169, Vitest 14/14, `vue-tsc` y build PWA).

### 2026-12-21 — Hardening `v1.1.0`, Regla Pre-Release, Manuales por Rol y Asistente Interactivo (`TKT-026`–`TKT-029`)
- Se habilitó cobertura automatizada en CI (`TKT-026`): `backend/Dockerfile.test` (`pcov`, sin afectar imagen de producción) alcanzando `80.6%` (`95/95` PG16, Pint, Larastan lvl 6), y `@vitest/coverage-v8` + `@vue/test-utils` + `jsdom` en frontend con umbral estricto `>= 95%` (`95.49%` líneas/stmts, `100%` funciones, `40/40` tests).
- Se incorporaron pruebas E2E con Playwright y carga/estrés local con **k6** (`TKT-027`), corrigiendo la URL local E2E a `http://app.pos-birria.localhost` y verificando `p(95) = 15.38ms`, `94.8 req/s`, `0%` errores 5xx, `ETag`/`304` y `429` (`throttle:publico`).
- Se depuró y sincronizó toda la documentación técnica post-`v1.0.0`, se archivó la especificación inicial en `historia/archivo-arquitectura-inicial.md`, se registró `TKT-013` y se crearon los manuales por rol (`manual-cajero.md`, `manual-gerente.md`, `manual-administrador.md`) (`TKT-028`).
- Se implementó el asistente interactivo offline-first (`TKT-029`) con `minisearch` + `driver.js` (botón flotante `? Ayuda`, `AssistantDrawer.vue`, `assistantGuides.ts` y `assistantGuides.spec.ts`).
- Se agregó la **regla obligatoria pre-release** en `AGENTS.md` y `.agents/skills/technical-documentarian/SKILL.md`: antes de cada release se debe actualizar toda la documentación técnica, `CHANGELOG.md`, manuales de usuario y guías/tours del asistente interactivo.

### 2026-12-21 — Imágenes Base Precompiladas en GHCR (`TKT-030`)
- Se crearon `backend/Dockerfile.base`, `frontend/Dockerfile.base` y `landing/Dockerfile.base` para aislar y cachear dependencias (`vendor/` y `node_modules/`), evitando duplicar capas pesadas y el binario `frankenphp` en cada despliegue.
- Se actualizó `.github/workflows/deploy-vps.yml` con verificación por hash SHA-256 (`docker buildx imagetools inspect`), `rebuild_bases` manual, cron semanal (lunes `04:00 UTC` solo bases) y `cache-to: type=gha,mode=min`.
- Se agregó fallback automático local en `compose.yaml` (`additional_contexts: service:*`) y caché de Composer en `.github/workflows/ci.yml`.
- Las 3 bases y las 3 imágenes de app se compilaron exitosamente en local con Docker 29.9.3 / Compose v5.7.0 (`deploy/` intacto).

### 2026-12-21 — Identidad Visual Oficial, Iconos Lucide y Fuentes Locales (`TKT-031`)
- Se integraron los activos oficiales de *Birriería El Muñeco* (ignorando los diseños azules de *Fonda Eva / molotes*): escudo `logo-birria.png` para header/hero/login/PWA/OG, sticker `birria.png` para favicons `16–32 px` y recortes WebP (`1024×540`) de platillos desde `Publicidad/*.png`.
- Se aplicó el fondo repetible sutil (`fondo-birria`) sobre gradiente guinda profundo en Landing Hero y POS Login, se corrigió el recorte del logo en Landing (`object-contain`), se unificaron los tokens CSS (`--color-birria-petroleo` y `--color-birria-guinda-light`), y se eliminó `frontend/public/favicon.svg`.
- Se reemplazaron todos los emojis de UI por **`lucide-vue-next`** (tree-shaken inline SVG, offline-first) en Landing, POS PWA y Admin, conservando los 6 atributos `data-tour` del asistente interactivo.
- Se auto-hospedaron las fuentes de la Landing (`@fontsource/epilogue` y `@fontsource/plus-jakarta-sans`, solo subset `latin`, 16 archivos) eliminando llamadas a Google Fonts CDN.
- Verificación en verde: `frontend` (`40/40` tests, `95.49%` líneas/stmts, `100%` funcs, PWA precache `1127.14 KiB`) y `landing` (`2/2` tests, CSS `6.55 kB` gz).

### 2026-12-21 — Iconografía Completa `@lucide/vue` (`TKT-032`)
- Se migró `lucide-vue-next` (deprecado) a **`@lucide/vue@1.94.0`** (ISC, 100% offline-first) en `frontend/` y `landing/`.
- Se cubrieron los 14 componentes `.vue` (incluyendo los 6 que no tenían iconos, los 7 símbolos Unicode de `ComprobanteViewer`, las 2 sub-tabs faltantes de `AdminView` y los 4 CTAs de WhatsApp + Hero cards responsivas + mini-carrito en `landing/src/App.vue`).
- Verificación en verde: 0 referencias a `lucide-vue-next`, 0 `<svg>` inline, 0 símbolos Unicode en botones, 6 atributos `data-tour` intactos, `frontend` `40/40` tests (`95.49%` líneas/stmts, `100%` funcs, precache `1151.07 KiB`) y `landing` `2/2` tests (`36.14 kB` gz JS).

### 2026-12-21 — Servidor de Correo Stalwart v1 + SnappyMail y Cuentas de Producción (`TKT-033`)
- Se añadieron `pos-mail` (`stalwartlabs/stalwart:v1`, `512m`) y `pos-webmail` (`djmaze/snappymail`, `128m`) bajo `profiles: [mail]` en `deploy/compose.prod.yaml` (`mem_limit` total Compose ~3.03 GiB sobre 4 GB RAM).
- Se implementó `deploy/extract-mail-cert.sh` (validación PEM, SHA-256 idempotente desde `acme.json` de Traefik) y respaldo consistente RocksDB en `deploy/backup.sh` (parada breve con `trap` de reinicio garantizado).
- Se unificaron las 3 referencias restantes `.mx` → `.com` (`VAPID_SUBJECT`, `ConfiguracionBaseSeeder`, `landing/src/App.vue`) y se preparó localmente `CREDENCIALES-PRODUCCION.txt` (`chmod 600`, gitignored) con las 4 cuentas de correo y 4 usuarios PWA (contraseñas distintas + PINs únicos).
- Verificaciones en verde: `bash -n`, `compose.prod.yaml config` (con y sin `--profile mail`), pruebas mock E2E de `extract-mail-cert.sh` y `backup.sh`, `landing` `typecheck`/`2/2 tests`/`build` y auditoría de metadatos de credenciales.

### 2026-12-21 — Auditoría Go-Live, Verificación de Cuentas y Sincronización Documental (`v1.5.1`)
- Se auditaron DNS/PTR/TLS/VPS: `A`, `MX`, `SPF`, `DMARC` y ambas firmas `DKIM` propagadas; pendiente solo `PTR/rDNS` de `179.236.68.95 → mail.birriaelmuneco.com` en Hostinger.
- Se registró el certificado Let's Encrypt en Stalwart (`@type: File`) y se verificaron las 5 cuentas de correo (`IMAP 993` SSL + `SMTP 465` SSL + alias `ordenes@ → orlando@`), además de los 4 usuarios de la PWA (`17/14/5/5` permisos y PINs exactos por `autorizador.id`).
- Se corrigieron dos bloqueadores críticos de producción: instalación del cron `* * * * * php artisan schedule:run` en el VPS (para Outbox de inventario y purga de comprobantes) y signo negativo faltante en el default de `DELIVERY_ORIGIN_LNG` (`deploy/compose.prod.yaml:77`).
- Se desactivó `POS_SEED_BIRRIA_CATALOGO=false`, se actualizó `negocio.correo` en BD a `.com`, se dio de baja por soft-delete al admin previo `admin@birriaelmuneco.com` en la PWA y se enviaron credenciales + guía de clientes desde `admin@birriaelmuneco.com` a `orvigas@gmail.com` y `orlando@birriaelmuneco.com`.
- Se sincronizaron los 12 documentos post-`v1.5.0` y se agregó la guía `correo-corporativo` al asistente interactivo offline (`40/40` Vitest, `95.49%` cobertura).

### 2026-12-21 — Contacto desde Configuración (`TKT-034`, `v1.6.0`)
- Se separó el número del bot de órdenes (`negocio.telefono_bot`) del contacto del negocio, que antes compartían `negocio.telefono_whatsapp`.
- La landing dejó de tener teléfonos y correo de respaldo en el código.
- La migración de datos usa los modelos Eloquent para conservar auditoría y solo reemplaza valores que seguían en su default anterior.

### 2026-12-21 — Nuevos menús de Birria y Molotes (`TKT-035`, `v1.7.0`)
- La migración `2026_01_01_000015` renombra productos conservando ids e imágenes y reaplica `BirriaCatalogoSeeder`, que sigue siendo la definición del catálogo.
- Se descubrió que la API aceptaba cualquier modificador en cualquier producto; `CrearOrdenAction` ahora valida `producto_modificador`.

### 2026-12-21 — Manuales Ilustrados con 18 Capturas, Generador de PDFs y Corte Go-Live (`v1.7.1`)
- Se capturaron 18 pantallas actualizadas de `v1.7.0` vía Playwright (`tests/e2e/scripts/capturar-manuales.mjs`, sin mutar datos en producción) y se incrustaron en los 3 manuales de usuario por rol (`manual-cajero.md`, `manual-gerente.md`, `manual-administrador.md`).
- Se implementó `tests/e2e/scripts/generar-manuales-pdf.mjs` (`marked` en `tests/e2e` sin afectar imágenes base GHCR) generando los 3 PDFs oficiales (`Manual-{Cajero,Gerente,Administrador}-v1.7.0.pdf`, `7.9 MB` total), enviados por correo desde `admin@birriaelmuneco.com` a `orlando@birriaelmuneco.com` y `orvigas@gmail.com`.
- Se completó la auditoría Go-Live (`CI/CD` `v1.7.0` en verde, 4 dominios HTTPS `200`, cron `schedule:run` Outbox cada minuto, cron TLS correo, 32 productos activos, 16 imágenes) y se configuró `BACKUP_AGE_PUBLIC_KEY` en el VPS.

### 2026-12-22 — Impresión Térmica Bluetooth 58mm en Android: RawBT + Web Bluetooth BLE (`TKT-036`)
- Se implementó arquitectura híbrida en `frontend/src/services/printer.ts` (0 dependencias npm nuevas): **Android RawBT (`intent:base64,...`)** para impresoras Bluetooth Classic SPP (`BlueTooth Printer`, MPT-II, PT-210) y **Web Bluetooth BLE GATT** directo con `onBluetoothStatusChange` en vivo, chunking de 20 bytes con mutex secuencial y manejo seguro de reconexión/desconexión.
- Se corrigieron `OrdenesView.vue` (botón `Ticket 58mm` respetando el método elegido, `confirmarCobro()` con `autoPrintOnCharge`, botón **Ticket de prueba** y panel de impresora con los 4 métodos) y `CatalogoView.vue` (aviso + botón **Reimprimir ticket**), junto con `assistantGuides.ts` y `manual-cajero.md`.
- Suite QA en verde: `vue-tsc` 0 errores, **47/47** Vitest (**95.98%** global, **96.86%** en `printer.ts`, **100%** funciones) y `vite build` PWA OK.

### 2026-12-22 — Paridad Exacta de Impresión Bluetooth 58mm con `finanzas-birria` (`TKT-037`)
- Se replicó fielmente el flujo probado de `finanzas-birria/js/ticket.js` en `frontend/src/services/printer.ts`: modo **`Auto`** por defecto (BLE directo en Android sin apps externas), auto-conexión y auto-reconexión BLE al imprimir (con limpieza de dispositivo obsoleto si la reconexión falla), prioridad de escritura `write` a 64 bytes (con migración de `bleChunkSize: 20` legado `v1.8.0`), codificación española **CP850 (`ESC t 2`)** y logo monocromático raster `GS v 0` desde `frontend/public/logo-ticket-lineart.svg` (también incrustado en impresión HTML).
- Se actualizaron `OrdenesView.vue`, `assistantGuides.ts` y `manual-cajero.md`. Suite QA en verde: `vue-tsc` 0 errores, **49/49** Vitest (**95.84%** global, **96.19%** en `printer.ts`, **100%** funciones) y `vite build` PWA OK.

### 2026-12-22 — Alertas de Fallos Críticos a Administradores y Envío de Reportes por Correo (`TKT-038`)
- Se integró la aplicación (`Laravel 13` + `Vue 3 PWA`) con el servidor de correo corporativo propio **Stalwart** (`mail.birriaelmuneco.com`, alias TLS en red interna `internal` de `deploy/compose.prod.yaml`, `MAIL_TIMEOUT=10` en `config/mail.php`), manteniendo **0 dependencias nuevas** y **0 tablas/migraciones nuevas** (sección `notificaciones` sembrada de forma idempotente en `configuracion`).
- Se implementó `CriticalErrorReporter` (stateless Octane-safe) capturando 500s, fallos de `Queue::failing` (sin loops) y errores fatales del navegador (`POST /api/v1/sistema/errores-criticos` + `errorReporter.ts`), con anti-tormentas en Redis (deduplicación + tope 3/10 min) y redacción de tokens Sanctum/JSON/PINs.
- Se refactorizó `GenerarReporteCsvAction` (DRY) y se agregó `POST /api/v1/finanzas/reportes/enviar-correo` + tarjeta **"Enviar a mi correo"** en `ReportesPanel.vue` (exclusivo a `auth.usuario.email`, HTML P&L + CSVs adjuntos, deshabilitado offline).
- Suite QA en verde: Pint (272 archivos), PHPStan nivel 6 (0 errores), **121/121** PHPUnit (917 aserciones), `vue-tsc` 0 errores, **56/56** Vitest (**95.97%** global, **100%** funciones), `vite build` PWA OK y `docker compose config` válido.

### 2026-12-23 — Corte 1 Evolución Bot WhatsApp: Estabilidad, Handoff POS y Cierre de Gaps (`TKT-039`, `TKT-040`, `TKT-041`)
- **`TKT-039`:** Se centralizó la sesión en `WhatsAppSessionRepository`, se implementó debounce portable en `Cache::lock`, paginación `9+1` en listas/combos sin truncamiento de 1024c, botón `"86 Agotado"` en 1 clic sincronizado en Dexie/Landing/Bot (`pos:resetear-agotados` a las `05:00`) y corte pre-cierre.
- **`TKT-040`:** Se crearon `pos.whatsapp_conversaciones` y `pos.whatsapp_mensajes` (5FN, sin alérgenos), bandeja de handoff humano en `OrdenesView.vue` (`WhatsappHandoffDrawer.vue`) con alertas ETag/Push incluso fuera de turno, validación de ventana 24h Meta y cierre automático `pos:cerrar-handoffs-expirados`.
- **`TKT-041`:** Se corrigió el riesgo financiero creando `PENDIENTE_PAGO` con folio y TTL (`pos:expirar-ordenes-whatsapp`) antes de entregar la CLABE sin falsas alarmas en caja; se separó `estado_operativo` (`en_cocina → lista → en_reparto → entregada`) manteniendo `COBRADA` intacta para P&L; se agregó `COMER_AQUI`, referencias obligatorias de domicilio e impresión térmica 58mm/80mm de `item.notas` y referencias.
- Suite QA en verde: Pint (290 archivos), PHPStan nivel 6 (0 errores, 189 archivos), **144/144** PHPUnit sobre PG16 (1,208 aserciones), `vue-tsc` 0 errores, **63/63** Vitest (**96.45%** global, **100%** funciones) y `vite build` PWA OK.

### 2026-12-22 — Corte 2 del bot: venta sugerida y NLU híbrido (`v1.11.0`: `TKT-042`, `TKT-043`)
- El bot ofrece como máximo un complemento por pedido, con reglas 5FN editables en Admin y conversión a 30 días.
- Entiende sin IA sinónimos, errores de escritura, extra de queso, notas de cocina e intenciones (estatus, horario, quitar, persona). La IA es una capa opcional, apagada por defecto y agnóstica (protocolo compatible con OpenAI, OpenRouter por defecto), que sustituye el diseño inicial con Gemini directo.
- `Órdenes` muestra los extras de cada platillo y se corrigió el formulario de usuarios que aparecía en otras pestañas de Admin.

### 2026-12-22 — `v1.11.1`: IA con Gemini 3.5 Flash Lite y healthcheck del worker
- Se quitó `temperature` de la petición a la IA y `pos-worker` usa en producción el mismo chequeo que en local.

### 2026-12-22 — `v1.11.2`: respaldos offsite activos, semanales y mensuales
- Se instaló y configuró `rclone` en el VPS (los respaldos offsite nunca se habían completado) y `backup.sh` añade copias semanales y mensuales.

### 2026-12-23 — `v1.12.0`: una migración, un seeder y fin de la venta por kilo (`TKT-044`)
- Se consolidaron 24 migraciones en `esquema_inicial` y los seeders en `DatabaseSeeder` + `datos.json`, con el catálogo real y sus fotos.
- Se desactivaron los productos por kilo y se configuró Healthchecks para los respaldos.

### 2026-12-30 — `v1.23.0`: Fase A, integridad del cobro y controles de caja (`TKT-058` a `TKT-061`)
- Origen: auditoría de arquitectura y producto. Detalle en el [plan](../planes/2026-12-30-fase-a.md) y en [CHANGELOG.md](./CHANGELOG.md).
- QA rechazó la primera entrega: la venta offline nunca se guardaba (`DataCloneError` al clonar un proxy de Vue en IndexedDB), un defecto preexistente desde `TKT-007` que las pruebas no veían porque simulaban `put`. Se corrigió y QA aprobó.
- Decisiones: una venta offline rechazada se **descarta y luego se recaptura** (evita duplicados); las rechazadas por PIN las sincroniza un supervisor; el límite de saldo aplica también a gastos de Finanzas pagados de caja.

### 2026-12-31 — `v1.24.0`: cobro resiliente y envío automático de la cola (`TKT-062`, `TKT-063`)
- Origen: riesgos de dinero detectados en una auditoría de UX del POS.
- Cobro, consulta y sincronización se cortan a los 10 s; el carrito sobrevive a una recarga; la actualización de la PWA espera a que no haya venta en curso.
- Las ventas en cola se envían solas. El envío automático omite las rechazadas y no corre sin permiso de venta, para que un 403 no las marque como rechazadas.
- Solo cambia `frontend/`: sin migraciones ni cambios en `deploy/`.

### 2027-01-01 — `v1.25.0`: caja siempre en servicio y cobro con menos toques (`TKT-064`, `TKT-065`)
- «Salir» no deja el equipo sin sesión cuando no hay red; un turno sin verificar se muestra como tal; un 401 pide entrar de nuevo sin perder carrito ni cola.
- Con ventas pendientes sí se permite salir: una venta rechazada por PIN la resuelve un supervisor desde el mismo dispositivo.
- Barra de cobro en celular, comanda fija en tablet y billetes en un toque; tocar un billete no cobra.
- Solo cambia `frontend/`.
- CI falló por un error previo de zona horaria en Reparto, visible solo de 00:00 a 06:00; se corrigió (`TKT-066`) y se publicó como `v1.25.1` sin mover la etiqueta.

### 2027-01-01 — `v1.26.0`: extra automático en combos y migración única (`TKT-067`)

El Molote de Birria no sumaba extra dentro de los combos. En vez de capturar otro número, el extra se calcula contra el precio incluido de cada grupo. A petición del propietario, las ocho migraciones se consolidaron en una, con respaldo previo de producción.
