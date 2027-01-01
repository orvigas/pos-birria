# Changelog — `pos-birria`

Todos los cambios notables de este proyecto se documentan aquí siguiendo [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y [Semantic Versioning](https://semver.org/).

## [1.26.0] - 2027-01-01

`TKT-067`: extra automático en combos y migración única. Agrega una columna (`catalogo.combo_grupos.precio_incluido_mxn`).

### Added
- Precio incluido por grupo de combo: el extra de cada opción es la diferencia contra su precio. Se edita en `Admin → Combos`.
- Casillas «Opción en combos» al crear o editar un producto.
- La comanda actualiza sus precios cuando cambia el catálogo y lo avisa.

### Fixed
- El Molote de Birria suma $5 en Antojo Entre Semana y Tripleta Molotera (antes $0).
- Un producto desactivado ya no se ofrece ni se acepta como opción de combo.

### Changed
- Las migraciones quedan en una sola (`2027_01_01_000000_esquema_consolidado`). Una base anterior a `v1.25.1` debe actualizarse primero a `v1.25.1`.

## [1.25.1] - 2027-01-01

`TKT-066`. Primer despliegue de lo descrito en `1.25.0`, cuyo CI falló y no llegó a producción.

### Fixed
- Sin turno abierto, Reparto y las entregas por repartidor usan el día local completo (antes, de 06:00 a 05:59).

## [1.25.0] - 2027-01-01

`TKT-064` y `TKT-065`: no dejar la caja fuera de servicio y cobrar con menos toques. Solo `frontend/`.

### Added
- Barra fija con total y «Cobrar» bajo 1024 px; comanda fija al lado desde 1024 px.
- Billetes en un toque y cambio en grande, antes y después de cobrar (Catálogo y Órdenes).

### Changed
- Métodos de pago como botones; «Monto aplicado» solo en pago mixto.

### Fixed
- «Salir» pide confirmación y no cierra la sesión sin red o si el servidor no responde.
- Al recargar sin red ya no se ofrece abrir otro turno: se muestra el turno guardado como «sin verificar».
- Una sesión rechazada (401) pide iniciar de nuevo, conservando carrito y cola.

## [1.24.0] - 2026-12-31

`TKT-062` y `TKT-063`: no perder ni duplicar ventas al cobrar, y enviar solas las que quedan en cola.

> **Notas de publicación:** publicar fuera del horario de venta. Los equipos que ya tienen la app instalada toman esta versión al cerrarla y volverla a abrir. Sin migraciones ni cambios en `deploy/`.

### Fixed
- Crear, cobrar y sincronizar órdenes se interrumpen a los 10 s; la venta nueva queda en la cola con el mismo `client_uuid`.
- El carrito, su `client_uuid` y la marca de intento incierto sobreviven a una recarga (sin el PIN).
- Una versión nueva de la PWA ya no recarga la pantalla a media venta.

### Added
- Las ventas en cola se envían solas cada 30 s, al abrir la app, al iniciar sesión y al volver la red. Las rechazadas y los usuarios sin permiso de venta quedan fuera del envío automático.

### Changed
- El botón de cobro muestra `Cobrando…` y `Cancelar` se bloquea mientras se envía.

## [1.23.0] - 2026-12-30

Fase A: integridad del cobro, controles de caja y correcciones (`TKT-058` a `TKT-061`).

> **Notas de publicación**
> - **Antes de esta versión las ventas sin conexión no se podían guardar** (`DataCloneError` silencioso, presente desde `TKT-007`). Conviene revisar la caja de los días con cortes de internet.
> - Desplegar con **turnos cerrados**, **sincronizar todos los dispositivos antes** y **recargar cada uno después**.
> - Una migración aditiva (cinco índices `CONCURRENTLY`), con respaldo `pg_dump` previo. Sin variables de entorno nuevas ni cambios en `deploy/`.

### Added
- (`TKT-060`) PIN de supervisor, con conexión, para precio libre (`Pedido Especial`) y envío manual (`Envío a domicilio`) capturados por un cajero; también para descuento manual vía API (`403 PIN_AUTORIZACION_REQUERIDO`). El PIN no se guarda en IndexedDB.
- (`TKT-059`) Lista **Ventas sin sincronizar** en `Órdenes` con detalle y motivo; descarte de las rechazadas con motivo y PIN (`POST /api/v1/pos/ventas-offline/descartar`, auditado como `descartar_venta_offline`, `409 VENTA_YA_REGISTRADA`) y aviso **Por volver a capturar**.
- (`TKT-061`) Índices `idx_pos_orden_items_orden_id`, `idx_pos_orden_pagos_orden_id`, `idx_pos_oim_orden_item_id`, `idx_pos_ordenes_estado_cobrado_en` e `idx_inv_movimientos_tipo_creado_en`.

### Changed
- (`TKT-059`) La suma de pagos debe ser igual al total (`422 MONTO_PAGOS_DESCUADRADO`); el cambio va en `monto_recibido_mxn`. En pago mixto el segundo monto se calcula solo; referencia y mesa obligatorias se validan antes de cobrar.
- (`TKT-060`) Retiros y gastos pagados de caja limitados al efectivo esperado, sin propinas (`422 SALDO_INSUFICIENTE`). No se cierra turno con órdenes `ABIERTA`/`EN_COCINA` (`409 ORDENES_ABIERTAS`) ni con ventas offline pendientes en el dispositivo. `Órdenes` muestra todas las órdenes sin terminar del turno.
- (`TKT-060`) Un reintento del mismo carrito reutiliza su `client_uuid`; si el carrito cambió tras un intento incierto, se pide revisar `Órdenes`.
- (`TKT-059`) Al cancelar el regalo o bajar del consumo mínimo por cancelación de ítems, el cupón se libera y no queda descuento; una orden sin ítems activos queda `CANCELADA` (la cancelación por ítem solo existe en la API).

### Fixed
- (`TKT-059`) Las ventas offline se guardan; si no pueden guardarse o el cobro falla, se muestra el error y se conserva el carrito.
- (`TKT-058`) La sesión de WhatsApp del pedido se limpia al aprobar, rechazar o cancelar sin borrar la de un pedido nuevo; listar y ver órdenes `PENDIENTE_PAGO` con varios ítems responde `200`; el outbox se procesa por `creado_en` e `id`.
- (`TKT-061`) La búsqueda de cupones usa el índice de `codigo`; un cupón con regalo agotado hoy se rechaza (`409 PRODUCTO_REGALO_AGOTADO`).

### Limitaciones conocidas
- El aviso de recaptura se pierde al recargar; el bloqueo de cierre por ventas offline solo cubre el dispositivo que cierra.
- Al cobrar una orden abierta sin red el error se muestra como `Failed to fetch`.

## [1.22.0] - 2026-12-29

### Added
- (`TKT-057`) **Autodetección pasiva de impresora térmica en modo `auto`:**
  - `detectarImpresoraDisponible()` con prioridad exacta **BLE conectado en sesión → WebUSB autorizada (`getDevices()`) → WebSerial autorizada (`getPorts()`) → (móvil BLE) → HTML**, sin abrir diálogos inesperados (`allowPrompt: false` en `auto`) ni caer silenciosamente a HTML.
  - Memoria `lastPrinterHint` en `localStorage` (`pos_birria_last_printer_hint_v1`) para priorizar el último `vendorId:productId` exitoso cuando hay múltiples impresoras autorizadas.
  - Listeners en caliente (`onPrinterDevicesChange`) para eventos `connect`/`disconnect` en `navigator.usb` y `navigator.serial`, más helper pasivo `getWebUsbAuthorizedStatus()` para mostrar `Autorizada (lista)` incluso cuando BLE tiene prioridad en sesión.
  - Re-enumeración segura de `getDevices()` en `allowPrompt: false` para evitar referencias obsoletas (`connectedUsbDevice`), chequeo de `device.opened`, registro seguro de listeners antes de `await` en `OrdenesView.vue`, y manejo consistente de `lastFailedTicket` en `aprobarPago()`, `confirmarCobro()` y `handleAutorizarSerial()`.

## [1.21.0] - 2026-12-29

### Added
- (`TKT-056`) **Impresión térmica multiplataforma (macOS / Windows / Linux / Android):**
  - **Nuevo transporte WebUSB (`webusb`):** filtro primario USB Printer Class (`0x07`) + botón secundario **"Mostrar todos USB"** (`filters: []`), reutilización con `navigator.usb.getDevices()`, `transferOut()` en chunks seguros y diagnóstico claro ante bloqueo de CUPS/SO (`SecurityError`/`NetworkError`).
  - **Controles de diagnóstico en `OrdenesView.vue`:** toggle **"Imprimir logo (GS v 0)"** (`includeLogo`), selector **"Modo / Chunk BLE"** (`auto`, `20B sin respuesta`, `64B con respuesta`), diagnóstico BLE en vivo (UUID servicio/característica + modo de escritura) y botón **"Ticket de prueba (solo texto)"**.

### Fixed
- (`TKT-056`) **Bluetooth en macOS:** modo `auto` ahora usa la impresora BLE conectada en cualquier plataforma (no solo móvil), con ranking de UUIDs de servicios/características de impresoras térmicas (`2af1`, `49535343-8841-...`, `bef8d6c9-...`, `ffe1`, `ff02`) y respeto de `bleWriteMode`/`bleChunkSize` persistidos desde el momento de la conexión.
- (`TKT-056`) **USB / Serial y metros de papel con caracteres basura:** `imprimirWebSerial()` envía en chunks de `64 B`, libera `writer.releaseLock()` en `try/finally` y **elimina el fallback silencioso a HTML** (mostrando error claro + botón explícito `"Imprimir por navegador (HTML)"`). Eliminado el doble `ESC @` en `generarEscPosTicketConLogo()`, corregido `@page` inválido (`58mm auto`) en `imprimirTicketHtml()`, espera de carga de logo antes de `win.print()` y soporte de `includeLogo: false` también en HTML.

## [1.20.0] - 2026-12-29

### Added
- (`TKT-055`) **Menú vigente real (`ResolverMenuVigenteService`), no-overlap de horarios, override manual e invalidación de caché en vivo (≤ 8s):**
  - Nuevo `ResolverMenuVigenteService` como fuente única de verdad en `America/Mexico_City`: prioriza override manual activo/no expirado sobre `Menu::vigentesEn()`, y se reutiliza en **Bot de WhatsApp** (`activeMenusWithProducts`, `formatUnavailableForOrdersMessage`, `isWithinOrderWindow`), **POS sync**, **Landing Pública** y **OrdenAlertaController**.
  - Prevención estricta de traslape (*overlap*) en `HorarioController::store/update` dentro de transacción con `pg_advisory_xact_lock` (`422 HORARIO_OVERLAP`), permitiendo rangos contiguos y edición de `menu_ids`. `HorarioResource` expone `menu_ids` y `es_vigente_ahora`.
  - Endpoint `PATCH /api/v1/caja/turnos/{turno}/horario` (con auditoría `turno_horario_corregido` en `auditoria.audit_logs`), `GET/POST /api/v1/admin/catalogo/menu-override` (modo `auto` / `manual` con expiración opcional) y `POST /api/v1/admin/catalogo/cache/invalidar`.
  - Propagación en tiempo real (≤ 8s): `OrdenAlertaController` incluye `catalogo_version`, `menu_vigente_ids` y `turno_horario_id` en payload y `ETag`; `App.vue` detecta cambios y sincroniza catálogo/turno automáticamente.
  - UI POS: `CajaView.vue` preselecciona automáticamente el horario `es_vigente_ahora` (con aviso si el cajero elige otro día), `HorariosExcepcionesPanel.vue` agrega asignación de `menu_ids`, control **Auto / Override Manual** y botón **"Invalidar caché en sesiones abiertas"**.
  - Landing Pública (`landing/src/App.vue`): expande automáticamente el menú vigente según `menu_vigente_ids` y reduce `stale-while-revalidate` (`max-age=15, stale-while-revalidate=30`).

### Fixed
- (`TKT-055`) Corregida la causa raíz por la que el bot y el POS mostraban menú de fin de semana en martes cuando el turno se abrió con `horario_id = 1`; `AbrirTurnoCajaRequest` ahora exige `activo = true`, `CatalogoCacheVersion::bump()` es atómico (`Cache::add` + `Cache::increment`), y `CatalogoView.vue` + `catalogo.ts` dejan de congelar la pestaña de menú por `menuInicializado`.
- (`TKT-055`) En `WhatsAppConversationService::isWithinOrderWindow()`, fuera de ventana operativa nunca permite confirmar pedidos (solo muestra el próximo menú con aviso de horario).

## [1.19.0] - 2026-12-28

### Added
- (`TKT-053`) **Publicación asistida y programada en Facebook (`Meta Graph API v26.0`):**
  - Migración aditiva `meta.publicaciones_facebook`, modelo `PublicacionFacebook`, `PublicarFacebookJob` en cola Redis (falla rápida en `422` vía `InteractsWithQueue`, reintentos solo para errores transitorios) y soporte de programación (+10 min a +30 días) con flujo oficial de 2 pasos para fotos (`temporary=true` → `attached_media` + `scheduled_publish_time` + `unpublished_content_type=SCHEDULED`).
  - Endpoint `GET /api/v1/admin/facebook/publicaciones` para historial reciente.
  - Botón **Guardar y Publicar en Facebook** en `AdminView.vue`, selector de fecha/hora programada, botón **Insertar disclaimer Meta** e historial colapsable en `PublicarFacebookModal.vue`.
- (`TKT-054`) **Motor de Campañas Promocionales, Club Birriero, Referidos por WhatsApp y Cupones Digitales:**
  - Esquema 5FN aditivo `marketing` (`campanas_promocionales`, `clientes_club`, `cupones`) con sembrado inicial idempotente (`Agua Fresca 1/2 L #19` o `Café de Olla #22` gratis, compra mínima `$100` entre semana / `$135` fin de semana).
  - Ciclo de vida transaccional de 3 fases (`emitido → reservado → canjeado`) con bloqueo `SELECT ... FOR UPDATE`, cálculo server-side de `descuento_mxn` en `CrearOrdenAction`, confirmación en `RegistrarPagosOrdenAction`/`ValidarPagoOrdenAction` (incluye premio a referente con tope mensual) y liberación automática en `RechazarPagoOrdenAction`, `CancelarOrdenAction`, `ExpirarOrdenesWhatsappCommand` y comando `CANCELAR` de WhatsApp.
  - Comandos ultracompactos (1 mensaje) en WhatsApp: `CLUB`, `REFERIDO` y `MIS CUPONES`.
  - Finanzas (`GenerarResumenFinancieroAction`): expone `ventas_brutas_mxn` y `descuentos_mxn`.
  - POS PWA: canje de cupón **exclusivamente online** en `CatalogoView.vue` / `ordenes.ts` (con limpieza automática si el carrito baja del consumo mínimo o se vacía) y nuevo panel `CampanasAdminPanel.vue` en `Admin`.

### Fixed
- (`TKT-053`) Eliminado encabezado duplicado `"Catálogo Activo"` en el tab `usuarios` de `AdminView.vue` y corregida generación de `facebookReviewsUrl` en `landing/src/contacto.ts` (`&sk=reviews` para URLs `profile.php?id=...`).

## [1.18.1] - 2026-12-28

### Changed
- **Landing Pública (`landing/src/App.vue`):**
  - Eliminado el enlace de texto `Facebook` del menú de navegación principal y agregados íconos SVG de **Facebook** e **Instagram** (visibles cuando están configurados con `https://`) en `<header>`, `#ubicacion` y `<footer>`.
  - Movida la sección del feed nativo **En Facebook (`#facebook`)** al final de la página, justo antes del `<footer>`.
  - Corregido el encabezado responsivo (`<nav>` desde `lg:flex` con `whitespace-nowrap`) para evitar wrapping y overflow en `375px` y `768px`.

### Fixed
- **Landing Pública (`landing/src/App.vue`):** eliminado import sin usar `Globe`, normalizadas utilidades canónicas de Tailwind v4 (`bg-linear-to-b`, `text-birria-crema`, `lg:w-96`) y resuelto el conflicto CSS (`cssConflict`) de doble `drop-shadow` en el logo del hero mediante `filter-[drop-shadow(...)_drop-shadow(...)]`.

## [1.18.0] - 2026-12-28

### Added
- (`TKT-052`) **Integración con Facebook / Meta Graph API v26.0 + Redes Sociales en Landing y POS:**
  - **Backend (`App\Modules\Meta`):** nueva configuración `backend/config/facebook.php` (`META_GRAPH_VERSION=v26.0`, `META_FACEBOOK_PAGE_ID`, `META_FACEBOOK_PAGE_TOKEN`), `FacebookFeedService` con caché fresca en Redis (20 min) y respaldo *stale* (24 h), `PublicarFacebookAction` (`POST /{page-id}/feed` y `/{page-id}/photos` con auditoría e invalidación de caché) y endpoints `GET /api/v1/publico/facebook-feed` (`ETag` / `304`, `Cache-Control: public, max-age=120`), `GET /api/v1/admin/facebook/estado` y `POST /api/v1/admin/facebook/publicar` (`can:catalogo.gestionar`).
  - **Configuración pública segura (`configuracion.parametros`):** migración aditiva idempotente `2026_12_28_000005_agregar_redes_sociales_configuracion.php` + `DatabaseSeeder` agregando `negocio.facebook_url` y `negocio.instagram_url` (`TipoParametro::Url`, `es_publico = true`) y validación estricta de esquema `https://` en `ConfiguracionAdminController`.
  - **POS PWA (`frontend/`):** servicio `facebook.ts` y modal `PublicarFacebookModal.vue` accesibles desde `Admin → Productos y Precios` (botón principal y precarga rápida por producto/promoción con vista previa).
  - **Landing Pública (`landing/`):** sección nativa **"En Facebook"** (`#facebook`) con tarjetas del feed, acciones sociales (**Seguir en Facebook**, **Déjanos una reseña** y **Compartir** vía Web Share API / `sharer.php`) y enlaces a **Facebook** e **Instagram** en `#ubicacion` y pie de página.

### Changed
- **Catálogo y Landing (`quesabirria.webp` + 26 fotos comerciales):** actualizada la descripción de Quesabirria a **queso asadero**, importadas 26 fotografías comerciales del menú en `backend/database/seeders/media/productos/seed/` y reemplazada la fotografía de la sección **Nuestra Birria** (`landing/public/img/quesabirria.webp?v=2`) con cache-busting para reflejarse de inmediato en navegadores.

## [1.17.0] - 2026-12-28

### Changed
- (`TKT-051`) **Rentabilidad de combos y upselling estratégico (Menu Engineering):** migración idempotente `2026_12_28_000004_sync_upsell_y_combo25_rentabilidad.php` + `datos.json`:
  - `Antojo Entre Semana (#25)` ahora aplica cargo extra de **`+$8.00`** al elegir **Refresco (`#21`)** (manteniendo `Agua Fresca 1/2 Litro` y `Café de Olla` en `+$0.00`), propagando `actualizado_en` para delta sync PWA e invalidando caché con `CatalogoCacheVersion::bump()`.
  - Nuevas reglas de venta sugerida en `catalogo.reglas_upsell` con **`prioridad = 5`**: `Dúo Birriero (#24)` y `Tripleta Molotera (#26)` sugieren automáticamente **`Agua Fresca 1 Litro (#20, $45)`** cuando el carrito no incluye bebidas.

## [1.16.1] - 2026-12-28

### Changed
- **Landing Pública (`landing/src/App.vue`):** reemplazado el logo con recuadro por `logo-birria-flotante.webp` sin fondo (extraído en alta resolución con canal alfa desde el emblema original) y sombra paralela doble (`drop-shadow`) + resplandor cálido en el Hero `#inicio`.

## [1.16.0] - 2026-12-28

### Changed
- (`TKT-050`) **Consolidación segura de migraciones:** incorporadas las migraciones estructurales recientes (`2026_12_27_000001`, `2026_12_27_000002`, `2026_12_28_000002`) dentro de `0001_01_01_000000_esquema_inicial.php` y retirado el backfill ya aplicado (`2026_12_28_000001`), preservando intactos los datos operativos de producción.
- (`TKT-050`) **Catálogo oficial de 10 molotes y promociones con presentación de agua:** migración idempotente `2026_12_28_000003_sync_catalogo_molotes_y_promociones.php` + `datos.json` con los 9 molotes de `$30.00` (renombrando `Molote de Queso` a `Molote de Queso Oaxaca` con sinónimo en bot y corrigiendo `Chicharrón Prensado` de `$32.00` a `$30.00`), `Molote Combinado` (`$35.00`, `+$5.00` extra en combos `25` y `26`), soft-delete de los sabores retirados (`Rajas con Queso` y `Requesón`), `Extra de queso ($5.00)` exclusivo en molotes y especificación de **agua fresca de 1/2 litro (500 ml)** en *Antojo Entre Semana*.
- (`TKT-050`) **Hero de Landing Pública:** `landing/src/App.vue` reestructurado a 2 columnas en escritorio para mostrar `/img/logo-birria.webp` en grande en el lado derecho, debajo del botón **Pedir por WhatsApp**.

## [1.15.0] - 2026-12-28

### Added
- (`TKT-049`) **Asignación equitativa y estado `EN_RUTA` estricto:** nueva tabla `pos.repartidor_estados` (`DISPONIBLE`, `EN_RUTA`, `EN_PAUSA`, `FUERA_TURNO`), `AsignarRepartidorService` (*Least-Loaded + Longest-Idle*), push dirigido al repartidor sugerido con liberación automática por timeout (`reparto.sugerencia_timeout_seg`), bloqueo `409 REPARTO_LIMITE_EN_RUTA` cuando supera `reparto.max_ordenes_activas` (`1`), y selector de repartidor sugerido en `OrdenesView.vue` para evitar auto-asignación accidental del cajero.
- (`TKT-049`) **ETA dinámico con buffer realista en ruta:** `CalcularEtaRepartoService` usa `duration_sec` de ORS/Redis o velocidad promedio configurable (`22 km/h`) con `buffer_operativo_min`, `holgura_rango_min`, `factor_hora_pico` y hora estimada de llegada en `America/Mexico_City`, enviándola por WhatsApp al iniciar el reparto.
- (`TKT-049`) **Seguimiento GPS en vivo (PWA + Traccar Client) y rastreo público efímero:** tracking en primer plano (`watchPosition` + `WakeLock` con re-adquisición en `visibilitychange`), endpoint `OsmAnd` (`/api/v1/reparto/osmand`) con `tracking_token` para **Traccar Client**, mapa interno en vivo con **Leaflet + OpenStreetMap** (`MapaRepartoModal.vue`) y ruta pública `/rastreo/:token` en `landing/` que expira automáticamente al entregar o cancelar.

## [1.14.0] - 2026-12-28

### Added
- (`TKT-048`) **Puente Caja ↔ Finanzas sin doble movimiento:** nuevo endpoint `GET /api/v1/caja/catalogos-gasto` accesible para cajeros; en `CajaView.vue` los retiros de efectivo permiten activar opcionalmente **"Registrar también como gasto en Finanzas"** (con categoría, tipo y periodicidad + PIN de supervisor), creando de forma atómica el `CajaMovimiento`, el `Gasto` (`EFECTIVO`) y el vínculo `GastoCajaMovimiento`.
- (`TKT-048`) **Mensaje de pedido entregado en Bot WhatsApp:** al marcar como `ENTREGADA` una orden `DOMICILIO`, `ActualizarEstadoOperativoOrdenAction` envía automáticamente un mensaje de confirmación de entrega exitosa por WhatsApp al cliente.
- **Gobernanza y CI:** reglas obligatorias en `AGENTS.md` y `.agents/skills/*` para **Preservación, Respaldo y Adaptación de Datos en Producción** (`Expand → Backfill → Contract`) y **TDD Obligatorio (`Red → Green → Refactor`)**, más guardia en `.github/workflows/ci.yml` contra comandos destructivos en migraciones.

### Fixed
- (`TKT-048`) **Zona horaria `America/Mexico_City` end-to-end:** configurada `APP_TIMEZONE=America/Mexico_City` en `config/app.php`, `phpunit.xml` y `console.php`; límites explícitos en `GenerarResumenFinancieroAction` y `GenerarReporteCsvAction`; y fechas locales en `FinanzasPanel.vue` / `ReportesPanel.vue` (`fechaHoyMexicoCity()`), corrigiendo el desfase después de las `18:00` CST.
- (`TKT-048`) **Backfill idempotente de gastos históricos (`2026-12-27`):** migración `2026_12_28_000001_backfill_retiros_caja_2026_12_27.php` que adapta los 4 retiros operativos del 27/dic (`Hielo $35`, `Agua ciel $14`, `Masa $52`, `Maruchan $100` — total `$201.00`) hacia `finanzas.gastos` y `finanzas.gasto_caja_movimientos` sin duplicar registros.
- (`TKT-048`) **Integridad de método de pago en gastos vinculados a caja:** `GastoController::update` bloquea con HTTP 422 (`GASTO_VINCULADO_CAJA`) cambiar el método de pago de un gasto ligado a un retiro de caja.

## [1.13.0] - 2026-12-27

### Added
- (`TKT-046`) Soporte de **múltiples roles por usuario** (`roles[]` en `UsuarioController`, checkboxes en `AdminView.vue` y filtrado multi-rol en `assistantGuides.ts`), nuevo rol **`repartidor`** (`pos.reparto.ver`, `pos.reparto.actualizar`), tabla 5FN `pos.orden_repartos` con asignación atómica, vista móvil `RepartoView.vue` con **Abrir en Maps** y **Web Push segmentado** por permiso (`EnviarPushOrdenNuevaJob` a caja, `EnviarPushRepartoListoJob` a repartidores).
- (`TKT-047`) **Cierre anticipado de turno** (`pos.turno_cierres_anticipados`, `CajaView.vue` con motivo y mensaje personalizado/genérico) y **Calendar Overrides** (`catalogo.horario_excepciones` para días cerrados o con horario especial), unificados en `ServicioEstadoService` y reflejados en Bot WhatsApp, POS (`Admin → Horarios y Excepciones`) y banner + bloqueo de pedido en `landing/`.

### Fixed
- (`TKT-045`) `<Teleport to="body">` en `WhatsappHandoffDrawer.vue` y modal de cancelación de `OrdenesView.vue` para evitar que el botón flotante `? Ayuda` (`z-40`) se superponga al botón **Enviar** en PC.

## [1.12.1] - 2026-12-27

### Added
- Aviso de Privacidad en el pie de página de la Landing (`landing/src/App.vue`), informando explícitamente que los mensajes del bot de WhatsApp pueden procesarse de forma automatizada mediante un proveedor externo de IA sin retención ni entrenamiento.
- Plantilla operativa [plantilla-insumos-y-recetas.md](../manuales/plantilla-insumos-y-recetas.md) alineada con los 30 productos activos en producción para acelerar la captura inicial en `Admin → Inventario` y `Admin → Recetas`.

### Fixed
- El respaldo offsite incluye las fotos de productos (`pos-media`) y los comprobantes de pago (`pos-private`), y añade `--s3-no-check-bucket` en `deploy/backup.sh` para evitar errores transitorios `501 NotImplemented` contra Cloudflare R2.
- Restaurado acceso HTTPS a `https://mail.birriaelmuneco.com/admin` (`200 OK`) tras desbloquear `172.16.0.1` en `BlockedIp` de Stalwart.

### Changed
- Documentación, manuales (`v1.12.0`) y capturas del catálogo y la landing alineados con el estado real.

## [1.12.0] - 2026-12-23

### Changed
- Las 24 migraciones se consolidaron en `0001_01_01_000000_esquema_inicial.php`; en una base existente no hace nada.
- Un único `DatabaseSeeder` carga `seeders/datos.json` (catálogo real y catálogos de sistema, con fotos) sin sobrescribir lo editado. Se retiró `POS_SEED_BIRRIA_CATALOGO`.
- Productos por kilo desactivados (no se venden actualmente).

## [1.11.2] - 2026-12-22

### Added
- Respaldos offsite semanales (domingo) y mensuales (día 1) además de los diarios, con prueba `tests/deploy/backup-copias.sh`.

## [1.11.1] - 2026-12-22

### Fixed
- (`TKT-043`) La IA ya no envía `temperature`, que descartaba los endpoints sin retención de datos (404 con `gemini-3.5-flash-lite`).
- `pos-worker` usa su propio healthcheck en producción y deja de aparecer `unhealthy`.

## [1.11.0] - 2026-12-22

### Added
- (`TKT-042`) Venta sugerida en WhatsApp: máximo una oferta por pedido al finalizar (`bot.upsell_activo`), reglas 5FN `catalogo.reglas_upsell` y exclusiones, atribución a la orden en `pos.whatsapp_upsell_eventos`, CRUD `/api/v1/catalogo/reglas-upsell`, panel en `Admin → Productos y Precios` con conversión a 30 días y migración de datos con las reglas iniciales.
- (`TKT-043`) NLU híbrido del bot: sinónimos (`catalogo.producto_sinonimos`), tolerancia a errores de escritura, extra de queso y notas de cocina en carrito y orden, botones de extra al elegir por lista, intenciones (estatus, horario/ubicación, quitar producto) e IA opcional compatible con OpenAI (OpenRouter por defecto, apagada), con circuit breaker, privacidad (`data_collection: deny`, ZDR) y botón **Probar modelo** en Admin.

### Fixed
- (`TKT-043`) La pestaña `Órdenes` muestra los extras de cada platillo, no solo las notas.
- El formulario de usuarios ya no aparece bajo las demás pestañas de Admin.

### Changed
- (`TKT-043`) Nuevas variables opcionales `NLU_BASE_URL` y `NLU_API_KEY` en `deploy/compose.prod.yaml`.

## [1.10.0] - 2026-12-23

### Added
- (`TKT-039`) Sesión unificada `WhatsAppSessionRepository`, debounce portable (`Cache::lock`, `bot.debounce_segundos`), menú WhatsApp sin truncamiento con paginación `9+1` en listas y combos, botón **"86 Agotado"** en 1 clic (`PATCH /api/v1/catalogo/productos/{producto}/agotado`, sync offline Dexie, protección `409 PRODUCTO_SISTEMA_PROTEGIDO` en `SYS-*`, bloqueo en bot/landing/combos y cron `pos:resetear-agotados` a las `05:00`) y corte pre-cierre (`bot.minutos_corte_antes_cierre`).
- (`TKT-040`) Derivación fluida a humano (**Handoff operativo en POS**): tablas 5FN `pos.whatsapp_conversaciones` y `pos.whatsapp_mensajes`, disparadores por botón/keywords/quejas (`prioridad = 2` urgente)/3 fallos, silencio del bot y reactivación con `volver al bot`, alertas ETag (`PosAlertVersion::bumpHandoff()`) + Web Push incluso con turno cerrado, validación de ventana 24h de Meta (`409 VENTANA_24H_EXPIRADA` con fallback `wa.me`), API REST `/api/v1/whatsapp/conversaciones/*`, cron `pos:cerrar-handoffs-expirados` y bandeja `WhatsappHandoffDrawer.vue` en `OrdenesView.vue`.
- (`TKT-041`) Cierre de gaps críticos del flujo WhatsApp/POS: creación temprana de `PENDIENTE_PAGO` con folio y TTL (`bot.ttl_pendiente_pago_min = 30`, cron `pos:expirar-ordenes-whatsapp`) antes de entregar la CLABE sin disparar falsas alarmas en caja hasta recibir comprobante; separación de `estado_operativo` (`en_cocina → lista → en_reparto → entregada`) con endpoint `PATCH /api/v1/pos/ordenes/{orden}/estado-operativo` y avisos automáticos por WhatsApp; modalidad `COMER_AQUI` con prepago obligatorio; referencias obligatorias de domicilio; e impresión térmica 58mm/80mm de `item.notas` y referencias de entrega en `printer.ts`.

### Fixed
- (`TKT-041`) Alineado `$dateFormat = 'Y-m-d H:i:sP'` en `Orden`, `MovimientoInventario` y `Merma` (y `WhatsappConversacion`/`WhatsappMensaje`) para escritura exacta de `TIMESTAMPTZ` evitando desfases de 6 horas entre UTC y `America/Mexico_City`.

## [1.9.0] - 2026-12-22

### Added
- (`TKT-038`) Alertas automáticas de fallos críticos por correo a todos los `administrador` activos (+ `notificaciones.alertas_correos_extra` configurable en *Admin → Configuración*): captura excepciones críticas del backend (HTTP 500+, BD/Redis), `Queue::failing` (excluyendo `EnviarAlertaFalloCriticoJob` para cero loops) y errores fatales del frontend PWA (`POST /api/v1/sistema/errores-criticos` con deduplicación cliente de 5 min), con anti-tormentas en Redis (deduplicación por huella + tope global 3/10 min), redacción estricta de tokens Sanctum/JSON/contraseñas/PINs y registro en `auditoria.audit_logs`.
- (`TKT-038`) Envío de reportes financieros por correo (`POST /api/v1/finanzas/reportes/enviar-correo`, permiso `finanzas.ver`, throttle 5/min, rango máx. 366 días): refactorización DRY `GenerarReporteCsvAction` compartida entre descarga HTTP y adjuntos CSV, tabla HTML del P&L en el cuerpo, envío exclusivo al correo del usuario autenticado (`$request->user()->email`), bloque **"Enviar a mi correo"** en `ReportesPanel.vue` (deshabilitado en modo offline) y registro en `auditoria.audit_logs`.
- (`TKT-038`) Infraestructura SMTP interna: `aliases: [mail.birriaelmuneco.com]` en `pos-mail` (`deploy/compose.prod.yaml`, red `internal`) para validación TLS estricta contra Stalwart, `MAIL_TIMEOUT` configurable (default 10s en `backend/config/mail.php` para no bloquear Octane) y `MAIL_ALERTS_FALLBACK_TO`.

## [1.8.1] - 2026-12-22

### Added
- (`TKT-037`) Paridad exacta de impresión Bluetooth 58mm con `finanzas-birria/js/ticket.js`: modo **`Auto`** por defecto (Web Bluetooth BLE automático en Android sin apps externas, HTML en escritorio), **logo monocromático térmico `GS v 0`** (`/logo-ticket-lineart.svg` precacheado offline por Workbox + logo SVG en impresión HTML) y codificación española **CP850 (`ESC t 2`)** con acentos, `ñ`, `¿`, `¡` y `°`.

### Fixed
- (`TKT-037`) `imprimirWebBluetooth()` ahora reconecta automáticamente si la impresora se durmió (`gatt.connect()`), limpia handles obsoletos si la reconexión falla para reabrir el selector Bluetooth y prioriza escritura BLE `write` con chunks de **64 bytes** (respaldo `writeWithoutResponse` 20 bytes), migrando automáticamente configuraciones legadas `v1.8.0` con `bleChunkSize: 20`.

## [1.8.0] - 2026-12-22

### Added
- (`TKT-036`) Impresión térmica ESC/POS 58mm/80mm en Android Bluetooth (arquitectura híbrida sin dependencias npm nuevas): soporte **Android RawBT (`intent:base64,...#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`)** para impresoras Bluetooth Classic SPP (`BlueTooth Printer`, MPT-II, PT-210) + **Web Bluetooth BLE GATT** directo (`conectarBluetooth`, `desconectarBluetooth`, `onBluetoothStatusChange` en vivo, chunking secuencial con mutex y detección de desconexión en cola), botón **Ticket de prueba** (`generarTicketPrueba()`) y guía actualizada en `assistantGuides.ts` y `manual-cajero.md`.

### Fixed
- (`TKT-036`) Botón principal `Ticket 58mm` en `OrdenesView.vue` ahora respeta el método de impresión configurado (`imprimirTicket()`) en lugar de forzar HTML; `confirmarCobro()` ahora respeta `autoPrintOnCharge`; `CatalogoView.vue` muestra aviso claro + botón **Reimprimir ticket** si falla la auto-impresión; y `ESC/POS USB` solo se muestra cuando `isWebSerialSupported()`.

## [1.7.1] - 2026-12-21

### Added
- 18 capturas de pantalla actualizadas de `v1.7.0` en `.agents/docs/manuales/imagenes/` (`1280×800`) incrustadas en los 3 manuales por rol (`manual-cajero.md`, `manual-gerente.md`, `manual-administrador.md`).
- Scripts reproducibles 100% open source en `tests/e2e/scripts/`: `capturar-manuales.mjs` (Playwright modo solo lectura + mocks de cierre y comprobante) y `generar-manuales-pdf.mjs` (`marked` + Playwright A4 con portada oficial, tabla de contenidos, paginación y saneamiento de enlaces `.md`).
- Llave de cifrado `age` (`BACKUP_AGE_PUBLIC_KEY`) configurada en el VPS para respaldos offsite.

### Changed
- `.gitignore` actualizado para ignorar `.agents/docs/manuales/pdf/` (regenerables al instante sin inflar el repositorio).
- `CHECKPOINT.md` sincronizado con el estado real de producción `v1.7.1` (32 productos activos, 16 imágenes, auditoría Go-Live completa y PDFs enviados).

### Fixed
- Corregidos escapes `\$` residuales en `manual-cajero.md` y `manual-administrador.md`.

## [1.7.0] - 2026-12-21

### Added
- (`TKT-035`) Productos Birria Grande, Birria Chica, Birriamen, Consomé (sin carne), Agua Natural 1/2 L y molotes de Picadillo, Setas y Huitlacoche.

### Changed
- (`TKT-035`) Horarios de Birria (sáb–dom) y Molotes (mar–vie) de 8:30 a 15:00; precios actualizados.
- (`TKT-035`) Orden de 3 Quesabirrias a $135 con consomé de cortesía (8 oz).
- (`TKT-035`) Festín Familiar $329 (2 órdenes + 2 aguas de 1 L), Dúo Birriero $285 y Antojo Entre Semana $80 (refresco, agua fresca 1/2 L o café), con nombres más descriptivos.
- (`TKT-035`) «Queso extra» pasa a «Extra de queso», solo en molotes.
- Acciones de GitHub actualizadas a versiones con Node.js 24; agentes de Claude versionados y README del backend propio.

### Fixed
- (`TKT-035`) El servidor rechaza extras que no pertenecen al producto de la orden.

### Removed
- (`TKT-035`) Consomé Chico, Grande y 1/2 Litro desactivados (se conserva su historial).

## [1.6.0] - 2026-12-21

### Added
- (`TKT-034`) Parámetro `negocio.telefono_bot` para separar el número del bot de órdenes del contacto del negocio.
- (`TKT-034`) Enlace «WhatsApp del negocio» y correo como enlace `mailto:` en la landing.
- (`TKT-034`) Guía `datos-contacto` en el asistente interactivo.

### Changed
- (`TKT-034`) `negocio.telefono_whatsapp` → `527351599988` y `negocio.telefono_display` → `+52 735 159 9988` mediante la migración `2026_01_01_000014` (respeta valores editados a mano).
- (`TKT-034`) Los pedidos de la landing usan `negocio.telefono_bot`.

### Fixed
- (`TKT-034`) Instalaciones que conservaban `ordenes@birriaelmuneco.mx` pasan a `.com`.

### Removed
- (`TKT-034`) Teléfonos y correo escritos en el código de la landing; si la configuración no carga, se ocultan.

## [1.5.1] - 2026-12-21

### Added
- Guía **`correo-corporativo`** en el asistente interactivo offline (`frontend/src/data/assistantGuides.ts` + test en `assistantGuides.spec.ts`) alineada con los manuales de usuario.
- Cron de host `* * * * * php artisan schedule:run` activado en el VPS para ejecutar `pos:procesar-outbox-inventario` (cada minuto) y `pos:purgar-comprobantes` (semanal).
- Cron diario `15 4 * * *` en el VPS (`deploy/extract-mail-cert.sh`) y certificado Let's Encrypt registrado en Stalwart (`@type: File`, válido hasta `2027-03-22`).

### Changed
- Sincronización integral de documentación post-`v1.5.0`: `README.md`, `.agents/docs/README.md`, `CHECKPOINT.md`, `stack-e-infraestructura.md`, `github-y-cicd.md`, `tickets/README.md`, `TKT-033`, `manuales/{README,manual-cajero,manual-gerente,manual-administrador}.md` e `historia-proyecto.md`.
- Desactivado `POS_SEED_BIRRIA_CATALOGO=false` y dado de baja (soft-delete) el usuario legacy `admin@birriaelmuneco.com` en la PWA tras verificar los 4 usuarios de producción (`orlando@`, `samantha@`, `mateo@`, `zuleyma@`).

### Fixed
- Corregido signo negativo faltante en el default de `DELIVERY_ORIGIN_LNG` (`deploy/compose.prod.yaml:77`: `98.969...` → `-98.96914471124853`).
- Actualizado `negocio.correo` en BD de producción de `ordenes@birriaelmuneco.mx` → `ordenes@birriaelmuneco.com`.

## [1.5.0] - 2026-12-21

### Added
- (`TKT-033`) Servidor de correo self-hosted **Stalwart Mail Server v1** (`stalwartlabs/stalwart:v1`, `512m`) + webmail **SnappyMail** (`djmaze/snappymail`, `128m`) bajo `profiles: [mail]` en `deploy/compose.prod.yaml` (rutas verificadas `/etc/stalwart`, `/var/lib/stalwart` y `/var/lib/snappymail`, sin `${VAR:?error}`, puertos `25/465/587/993` y subdominios HTTPS `mail.birriaelmuneco.com` / `webmail.birriaelmuneco.com`).
- (`TKT-033`) Variables opcionales `MAIL_*` en `x-api-env` (`deploy/compose.prod.yaml`) y `deploy/env.production.example` (default seguro `MAIL_MAILER=log`), extractor TLS idempotente `deploy/extract-mail-cert.sh` (valida PEM antes de escribir desde Traefik `acme.json` y reinicia `pos-mail` solo al rotar), y respaldo consistente de RocksDB en `deploy/backup.sh` (`stop` breve dentro de `trap` → `tar.gz` → `age` → R2).

### Fixed
- (`TKT-033`) Unificadas las 3 referencias restantes de `ordenes@birriaelmuneco.mx` → `ordenes@birriaelmuneco.com` (`deploy/compose.prod.yaml`, `ConfiguracionBaseSeeder.php`, `landing/src/App.vue`).

## [1.4.0] - 2026-12-21

### Added
- (`TKT-032`) Iconografía completa **100% `@lucide/vue`** en los **14 componentes `.vue`** de `frontend/` y `landing/`: agregados iconos en `LoginView`, `AssistantDrawer` (reemplazando `▲`/`▼`), `CatalogoView`, `RecetasPanel`, `ReportesPanel` (KPI cards P&L, rangos, CSV, encabezados), `ConfiguracionPanel`, las 2 sub-tabs faltantes de `AdminView` (`Productos y Precios`, `Usuarios y PIN`) y los 4 CTAs de WhatsApp (`MessageCircle`), Hero CTAs, 3 feature cards responsivas, horarios, fotos y contacto en `landing/src/App.vue`.

### Changed
- Migrado `lucide-vue-next@1.0.0` (deprecado) → **`@lucide/vue@1.94.0`** (ISC, tree-shaken, offline-first) en `frontend/` y `landing/`. Reemplazados todos los símbolos Unicode (`−`, `↻`, `⤢`, `↗`) y botones `-`/`+` de `ComprobanteViewer.vue` (con tooltips fullscreen) y mini-carrito de `landing/src/App.vue` por iconos `@lucide/vue`. Cero `<svg>` inline y 6 atributos `data-tour` intactos.

## [1.3.0] - 2026-12-21

### Added
- (`TKT-031`) Identidad visual oficial de *Birriería El Muñeco* (sin los diseños azules de *Fonda Eva / molotes*): logo ornamentado `logo-birria.webp` en header/hero/login, iconos PWA completos (`192`, `512`, `maskable`, `apple-touch-icon`, `logo-birria-og.jpg`) y `birria.png` para favicons `16–32 px`; recortes WebP (`1024×540`) de platillos desde `Publicidad/*.png` (`birria`, `quesabirria`, `tacos`, `tacos-dorados`, `tostadas`, `pozole`, `molotes`); fondo repetible sutil `fondo-birria` sobre gradiente guinda profundo en Landing Hero y POS Login; fuentes auto-hospedadas `@fontsource/epilogue` y `@fontsource/plus-jakarta-sans` (solo subset `latin`, 0 CDN); e iconos vectoriales offline-first **`lucide-vue-next`** reemplazando todos los emojis en Landing, POS PWA y Admin.

### Changed
- Tokens CSS unificados en `frontend/src/style.css` y `landing/src/style.css` (incluyendo `--color-birria-petroleo: #003040` y `--color-birria-guinda-light: #7c1414` que faltaba en `App.vue`/`AssistantDrawer.vue`). Corregido el recorte vertical del logo en Landing (`object-contain`), `flex-wrap` en el header del POS y orden de fallback en `landing/src/catalog.ts` (`taco dorado` antes que `taco`; `consomé` antes que `birria`). Eliminado el favicon legacy `frontend/public/favicon.svg`.

## [1.2.0] - 2026-12-21

### Added
- (`TKT-030`) 3 imágenes base privadas y versionadas por hash SHA-256 de dependencias en GHCR (`backend/Dockerfile.base`, `frontend/Dockerfile.base`, `landing/Dockerfile.base`): `pos-birria-{api,frontend,landing}-base:deps-<hash12>` y `:latest`. `.github/workflows/deploy-vps.yml` solo reconstruye cada base cuando cambian sus lockfiles/`Dockerfile.base`, mediante `workflow_dispatch` (`rebuild_bases=true`) o cron semanal (`0 4 * * 1`, sin reiniciar producción). `compose.yaml` incluye fallback local automático (`additional_contexts: service:*`) y `ci.yml` agrega caché de Composer (`actions/cache@v4`).

### Changed
- `backend/Dockerfile`, `frontend/Dockerfile` y `landing/Dockerfile` ahora parten de `ARG BASE_IMAGE`. Se movió `setcap -r /usr/local/bin/frankenphp` a `backend/Dockerfile.base` (evita duplicar el binario en cada capa de app), se corrigió `npm ci || npm install` → `npm ci --no-audit --no-fund` en `landing/Dockerfile.base` y se redujo `cache-to: type=gha,mode=max` → `mode=min` en `deploy-vps.yml`.

### Fixed
- (`ci.yml`) Job `landing` corregido de `npm run test:coverage` → `npm test` (ya que `landing/package.json` no define `test:coverage`).

## [1.1.0] - 2026-12-21

### Added
- (`TKT-026`) Cobertura automatizada de pruebas en CI: `backend/Dockerfile.test` con `pcov` (sin afectar la imagen de producción), reporte Clover y pruebas unitarias adicionales (`DeliveryQuoteServiceTest`, `QuickOrderParserTest`) alcanzando `80.6%` en backend (`95/95` tests PG16, Pint y Larastan nivel 6). En frontend, `@vitest/coverage-v8` + `@vue/test-utils` + `jsdom` con umbral estricto `>= 95%` en `vitest.config.ts` (`95.49%` líneas/stmts, `100%` funciones, `40/40` tests).
- (`TKT-027`) Suite E2E con Playwright (`tests/e2e/playwright.config.ts`, `specs/pos-flujos-criticos.spec.ts` contra `http://app.pos-birria.localhost`) y 3 escenarios reproducibles de estrés/carga local con **k6** (`tests/load/publico.js`, `pos_sync_y_alertas.js`, `pos_ordenes_concurrencia.js`). Validado en local: `p(95) = 15.38ms`, `94.8 req/s`, `0%` errores 5xx, caché `ETag`/`304` y protección `429` (`throttle:publico`).
- (`TKT-028`) Manuales completos de usuario por rol en `.agents/docs/manuales/` (`manual-cajero.md`, `manual-gerente.md`, `manual-administrador.md`), archivo de la especificación inicial obsoleta (`historia/archivo-arquitectura-inicial.md`), registro retroactivo de `TKT-013` y sincronización integral de la documentación técnica post-`v1.0.0`.
- (`TKT-029`) Asistente interactivo en tiempo real 100% open source y offline-first dentro del POS (`minisearch` + `driver.js`): botón flotante **`? Ayuda`** en `App.vue`, `AssistantDrawer.vue` con búsqueda en texto libre (fuzzy matching), sugerencias contextuales por vista/rol, guías paso a paso y tours visuales con atributos `data-tour` en la navegación, estado de red y alertas (`assistantGuides.spec.ts`).

### Changed
- Regla obligatoria pre-release añadida en `AGENTS.md` y `.agents/skills/technical-documentarian/SKILL.md`: antes de cada release se debe actualizar toda la documentación técnica, `CHANGELOG.md`, manuales de usuario y guías/tours del asistente interactivo.

## [1.0.0] - 2026-12-21

### Added
- (`TKT-F3-02`) Cierre de Fase 3 — Dashboard Financiero (P&L) y Exportación CSV sin migraciones nuevas: `GenerarResumenFinancieroAction` (cruce exacto `bcmath` de ventas cobradas, costo de insumos neto de reversos, utilidad bruta, mermas, gastos fijos/variables, utilidad neta, margen %, desglose por canal/método de pago y Top 10 productos), `ReporteFinancieroController` (`GET /api/v1/finanzas/reportes/resumen` con HATEOAS `links` y `GET /exportar-csv` `StreamedResponse` con BOM UTF-8 y sanitización contra formula injection) y vista `Admin → 📊 Reportes` (`ReportesPanel.vue`) en Tailwind puro.

## [0.8.0] - 2026-12-21

### Added
- (`TKT-F3-01`) Fase 3 — Esquema 5FN `finanzas` (9 tablas + 9 modelos Eloquent + `FinanzasBaseSeeder` incluido en `DatabaseSeeder` junto con `InventarioBaseSeeder`), permisos RBAC `finanzas.ver` y `finanzas.gestionar` para `administrador` y `gerente`, `RegistrarMermaAction` (mermas de insumo con conversión SI o de producto `simple` descontando receta en `inventario.movimientos` como `salida_merma` con costo `bcmath`), `RegistrarGastoAction` (gastos fijos/variables con retiro atómico opcional en `pos.caja_movimientos` vía `gasto_caja_movimientos`), API 100% RESTful Nivel 2.5 (`/api/v1/finanzas/catalogos`, `/mermas`, `/gastos` con HATEOAS `links`, paginación dual `page`/`cursor`, RFC 8288 `Link`, Weak `ETag`/`304`, `Location` y RFC 9457) y vista `Admin → 💸 Finanzas` (`FinanzasPanel.vue`).

## [0.7.0] - 2026-12-21

### Added
- (`TKT-F2-03`) Cierre operativo de Fase 2 — API 100% RESTful Nivel 2.5 (HATEOAS `links`, paginación dual `page`/`cursor` con cabecera RFC 8288 `Link`, `Location` en `201 Created`, Weak `ETag`/`304` en `/api/v1/inventario/catalogos`, `Cache-Control: no-store` y RFC 9457) + permisos RBAC `inventario.ver`, `inventario.gestionar` y `recetas.gestionar` para `administrador` y `gerente`; `RegistrarEntradaCompraAction` con conversión de unidades SI (`kg → g`, `L → ml`) y recálculo automático de costo promedio ponderado en `bcmath`; endpoints de Kardex, ajustes manuales, recetas con costeo/margen bruto, empaques por canal e insumos de modificadores; y vistas Admin `📦 Inventario` (`InventarioPanel.vue`) y `📖 Recetas` (`RecetasPanel.vue`) en el POS.

## [0.6.1] - 2026-12-18

### Added
- (`TKT-025`) Visor interactivo de comprobantes (`ComprobanteViewer.vue` en `OrdenesView.vue`) con zoom `50%`–`400%`, rueda del mouse, doble clic/toque, arrastre (pan), rotación `90°`, pantalla completa y apertura en nueva pestaña; optimización automática de imágenes de comprobantes en backend (`OptimizarComprobanteImagenService` con PHP `gd` + `exif` en `backend/Dockerfile`: WebP calidad 82, máx. `1600 px`, preservando PDFs y `hash_sha256` original); y rotación mensual/bimestral configurable desde `Admin → ⚙️ Configuración` (`pagos.retencion_comprobantes_dias`, default `60` días) con limpieza de carpetas mensuales vacías en `pos:purgar-comprobantes`.

## [0.6.0] - 2026-12-18

### Added
- (`TKT-024`) Filtrado y agrupación por menú en el POS (`CatalogoView.vue` y `catalogo.ts`): barra de chips de menús (`Todos los menús` + cada menú ordenado por `orden_display` con badge `Vigente` y conteo) combinada con categorías y búsqueda; preselección automática según el horario del turno abierto (persistido en Dexie `active_shift.horarioId`) con fallback por reloj offline; soporte completo para productos compartidos en múltiples menús (Agua, Refresco, Café de Olla) conservando su `precio_menu_mxn`, `menu_id` y etiqueta `menu_nombre` en carrito; secciones dedicadas para `Especiales / Sistema` y `Sin menú asignado`; `orden_display` en `/api/v1/catalogo/sync` y filtro `activo = true` en `CrearOrdenAction`.
- (`TKT-F2-02`) Fase 2 — Capa de datos 5FN `recetas` (`recetas.recetas` Categoría A con índice único parcial de receta activa, `recetas.receta_items`, `recetas.receta_empaque_canal` con precedencia de empaque en combos y `recetas.modificador_insumos`), `GuardarRecetaAction` (restringida a productos `simple`), consumidor transaccional `ProcesarOutboxInventarioAction` (`FOR UPDATE SKIP LOCKED`, `bcmath`, idempotencia por `inventario.movimiento_origen_pos`, reversos condicionados a `reingresa_stock`) y comando programado `php artisan pos:procesar-outbox-inventario` cada minuto en `routes/console.php`.

## [0.5.1] - 2026-12-18

### Added
- (`TKT-023`) Endurecimiento operativo de Fase 1.5: servicio offline-first `businessConfig.ts` (`/api/v1/publico/configuracion` con Weak `ETag`/`304` + `localStorage`) para nombre/dirección dinámicos en el header del POS (`App.vue`) y tickets 58mm/80mm (`printer.ts`); advertencia en `CajaView.vue` si hay comprobantes `PENDIENTE_PAGO` al cerrar turno; comando `php artisan pos:purgar-comprobantes --dias=90` (programado semanalmente en `routes/console.php`) y colas `whatsapp,push` + volumen `pos-private` en `compose.yaml` local.

## [0.5.0] - 2026-12-17

### Added
- (`TKT-019`) Módulo 5FN `configuracion` (`configuracion.secciones` + `configuracion.parametros` con Soft Delete/Blameable/Auditable), `ConfiguracionBaseSeeder` (`firstOrCreate` sin sobrescribir producción), permiso `configuracion.gestionar`, `ConfiguracionService` Octane-safe con caché versionada en Redis, endpoints Admin (`/configuracion/bloques`, `/parametros/lote`, CRUD secciones/parámetros) y públicos (`/publico/configuracion` + embebido en `/publico/catalogo`).
- (`TKT-020`) Panel dinámico `ConfiguracionPanel.vue` en `AdminView.vue` (renderiza bloques solo para secciones con ≥ 1 parámetro activo, controles tipados y switches booleanos + alta de secciones/parámetros) y deshardcodeo de Landing (`landing/src/App.vue`), `DeliveryQuoteService` (coords, ciudad geocoding, tarifas y cache keys con origen) y `WhatsAppConversationService`.
- (`TKT-021`) Prepago obligatorio por depósito/transferencia en el bot de WhatsApp: tablas 5FN `pos.orden_contacto_whatsapp` + `pos.orden_comprobantes_pago` (índice único parcial `aprobado` + `hash_sha256`), estado `PENDIENTE_PAGO`, volumen privado `pos-private` (`/app/storage/app/private`), descarga segura `MetaCloudApiClient::downloadMedia()` (allowlist Meta, `<= 8 MiB`, `finfo`), toggle `bot.envios_activos`, prioridad de comprobantes sobre comandos globales y reenvío sobre la misma orden.
- (`TKT-022`) Validación manual de comprobantes en POS (`OrdenesView.vue`): `TiempoEsperaService` (base 15–20 min + ajuste por cantidad de piezas y envío), `ValidarPagoOrdenAction` (`TRANSFERENCIA` + `NotificarWhatsAppOrdenJob`), `RechazarPagoOrdenAction`, visor seguro autenticado vía Blob (`GET /pos/ordenes/{orden}/comprobante`) con alerta de archivo duplicado `hash_sha256` y timbre en comprobantes reenviados (`ultimo_comprobante_id`).

## [0.4.0] - 2026-12-17

### Added
- (`TKT-016`) Impresión térmica configurable **58mm** (perfil por defecto: 48mm útiles / 32 cols, sin cuchilla con avance `ESC d 4` para rasgado manual) y **80mm** en `printer.ts`, panel de ajustes de impresora (`paperWidth`, `html`/`webserial`, `Font A/B`, `baudRate`, `autoCut`, `autoPrintOnCharge`), sanitización HTML (`escapeHtml`), impresión unificada al cobrar en `CatalogoView.vue`, y bloque visible de `orden.notas` con botón **"📍 Abrir en Maps"** en `OrdenesView.vue`.
- (`TKT-017`) Rediseño rápido del bot de WhatsApp (de 12–15 mensajes a **3–5 pasos**): filtrado de catálogo al `horario_id` del turno abierto en `CAJA-01`, menú compacto numerado al saludar, `QuickOrderParser` determinista en PHP (`3 tacos birria, 1 refresco` o `1x3, 2x1` sin IA), fusión de carrito + botones `[A domicilio]` / `[Recoger en local]` / `[Agregar más]`, y **mini-carrito flotante** en `landing/src/App.vue` hacia `wa.me/527352782306?text=Pedido:...`.
- (`TKT-018`) Envío a domicilio con ubicación GPS nativa (`MetaCloudApiClient::sendLocationRequest` + soporte `type === 'location'` en webhook/job) o dirección escrita, `DeliveryQuoteService` 100% gratuito sin tarjeta (**OpenRouteService** Directions/Pelias + fallback **Photon/Nominatim** + **Haversine × 1.30**, caché Redis 7 días), tope de **8 km** y tarifa escalonada cada 2 km en Cuautla (**\$20 / \$35 / \$50 / \$70 MXN**) registrada mediante producto de sistema `SYS-DELIVERY` (`TipoProducto::Especial`, visible en POS) + enlace de Google Maps en `orden.notas`.

## [0.3.1] - 2026-12-17

### Fixed
- `UsuarioResource` ahora incluye `permisos` (desde `roles.permissions` y `permissions` precargados, sin lazy loading) en `/api/v1/auth/login` y `/api/v1/auth/me`, corrigiendo el error `Cannot read properties of undefined (reading 'includes')` en `useAuthStore.hasPermission` al entrar al POS.
- Guardia defensiva `Array.isArray(usuario.value?.permisos)` en `frontend/src/stores/auth.ts` para sesiones previas en `localStorage`.

## [0.3.0] - 2026-12-17

### Added
- (`TKT-013`) Sincronización integral de documentación (`.agents/docs/` y `AGENTS.md`) al estado real `v0.2.0` + `TKT-F2-01`.
- (`TKT-014`) Bot WhatsApp Meta Cloud API en `App\Modules\WhatsApp` (`MetaCloudApiClient`, `WhatsAppConversationService` FSM interactivo de 6 estados con Reply Buttons/List Messages, sesión JSON en Redis TTL 2h, `Cache::lock` FIFO, `RateLimiter`, validación HMAC-SHA256 `X-Hub-Signature-256`, deduplicación `wa:seen:{wamid}`, soporte de combos/opciones, validación de turno abierto en `CAJA-01` respondiendo horarios dinámicos si está cerrado, creación idempotente de orden `ABIERTA` vía `CrearOrdenAction` con `canal = WHATSAPP` y UUID v5 sin enviar plantillas pagadas de Meta). Hardening de `pos-worker` en `deploy/compose.prod.yaml` (red `egress`, Redis `volatile-lru` 128 MB, `block_for => 5`, rollback en `deploy/deploy.sh`).
- (`TKT-015`) Notificaciones de pedidos WhatsApp para cajero 100% Open Source en dos capas: Capa 1 con `GET /api/v1/pos/ordenes/alertas` (`ETag` débil / `304` respaldado por `PosAlertVersion` en Redis), sonido Web Audio API, banner clicable y badge pulsante en `App.vue`; Capa 2 con Web Push nativo VAPID/RFC 8291 (`minishlink/web-push`), tabla `seguridad.push_subscriptions`, comando `php artisan pos:vapid-keys`, endpoints `/api/v1/seguridad/push/*`, Job `EnviarPushOrdenNuevaJob` con auto-limpieza `404`/`410 Gone` y Service Worker `injectManifest` (`frontend/src/sw.ts`).
- (`TKT-F2-01`) Fase 2 — Capa de datos 5FN de `inventario` (10 tablas enchufables en PostgreSQL 16 sin modificar Fase 1): `insumo_categorias`, `unidades_medida`, `conversiones_globales` SI, `insumos`, `insumo_presentaciones`, `proveedores`, `insumo_proveedores`, `saldos`, ledger inmutable `movimientos` (con `reverso_cancelacion_pos`) y puente idempotente `movimiento_origen_pos` (`UNIQUE(orden_item_id, insumo_id, tipo_operacion)`); 10 modelos Eloquent, 3 enums, `RegistrarMovimientoInventarioAction` (`bcmath` + `lockForUpdate`), `InventarioBaseSeeder` (5 categorías + 5 unidades SI + 4 conversiones) y suite TDD PHPUnit sobre PG16.

## [0.2.0] - 2026-12-16

### Added
- (`TKT-010`) Arquitectura Dual Frontend en Traefik/Docker/CI-CD: `pos-landing` (`landing/`) en `birriaelmuneco.com` (+ redirección 301 `www → apex` + `sw.js` kill-switch) y `pos-frontend` PWA en `pos.birriaelmuneco.com` (`X-Robots-Tag: noindex, nofollow`, `/robots.txt`, `/media/*`), compartiendo `pos-api` en ambos dominios sin preflights CORS y volumen persistente `pos-media`.
- (`TKT-011`) Modelo 5FN de imágenes multi-foto (`catalogo.imagenes` con Soft Delete/Blameable/`Auditable` + tabla puente `catalogo.producto_imagenes` con índice único parcial `WHERE es_principal = true` + `catalogo.menus.orden_display`), promoción automática de imagen default al desvincular/eliminar, límites PHP `upload_max_filesize=8M`, endpoints CRUD Admin de galería, soporte `FormData` en `api.ts` y gestor de galería + `descripcion` + corrección de `menu_ids` en `AdminView.vue`.
- (`TKT-012`) Endpoint público `GET /api/v1/publico/catalogo` (sin auth, `throttle:publico`, Redis + Weak `ETag`/`304`, excluye `SYS-CUSTOM`, resuelve `precio_menu_mxn`) y Landing Page dinámica de Birriería El Muñeco (`landing/`) con menús expandibles + horarios reales, modal de detalle con descripción y galería interactiva multi-imagen, sección de promociones, mapa y pedidos por WhatsApp.

## [0.1.1] - 2026-12-16

### Added
- (`TKT-009`) Hardening de infraestructura VPS para reemplazo limpio de `restaurante`: `navigateFallbackDenylist` en Workbox, cabeceras de seguridad + HSTS en todos los `location` de `frontend/nginx.conf`, `php artisan route:cache` + `/api/v1/health` en `backend/Dockerfile`, comando idempotente `pos:bootstrap-admin` + `config/pos.php`, `deploy/compose.prod.yaml` endurecido (dominio único sin CORS, tuning PG16/Redis7 + `mem_limit`, `read_only: true` en `pos-api`, `REDISCLI_AUTH`, `pos-worker` en perfil `worker`, middlewares HTTPS desacoplados, sin mount roto `initdb`), `deploy/deploy.sh` mejorado, `deploy/backup.sh` (`pg_dump` + `age` + R2 + Healthchecks.io), runbook `despliegue-vps-reemplazo.md` y `.github/workflows/deploy-vps.yml` condicionado a CI en verde.

## [0.1.0] - 2026-12-16

### Added
- Documentación maestra modular en `.agents/docs/` (Visión, Stack/Infraestructura, Modularidad/Outbox, Modelo 5FN Fases 1–3, GitHub/CI-CD, Historia, Tickets y Manuales).
- Gobernanza y equipo de agentes especializados en `AGENTS.md` y `.agents/skills/` (*Business Analyst*, *Solution Architect*, *Backend Laravel Engineer*, *Frontend Vue PWA Engineer*, *QA Engineer* y *Technical Documentarian*).
- (`TKT-001`) Inicialización del repositorio Git (`main`, `develop`, `feat/TKT-001-inicializacion-docker-traefik`) e infraestructura contenerizada: `compose.yaml` (local con Traefik v3.6) y `deploy/compose.prod.yaml` (producción integrada a la red externa `traefik-public` del VPS sin puertos de host).
- (`TKT-001`) Scaffolding backend Laravel API-only sobre FrankenPHP/Octane (`backend/`), con Sanctum, Spatie Permission, `TrustProxies`, `CORS`, middleware stateless `X-Correlation-ID`, endpoint `GET /api/v1/health` (PostgreSQL 16 + Redis 7), estructura `app/Modules/{Seguridad,Catalogo,Pos,Auditoria}` y script SQL inicial de esquemas Fase 1.
- (`TKT-001`) Scaffolding frontend Vue 3 + TypeScript + Pinia + Tailwind CSS (paleta Birriería El Muñeco) + `vite-plugin-pwa` (Workbox) + Dexie.js (`catalog`, `pending_sales`, `active_shift`) servido por Nginx unprivileged con `Cache-Control: no-cache` para `index.html`, `sw.js` y `manifest.webmanifest`.
- (`TKT-001`) Pipelines CI/CD en `.github/workflows/ci.yml` y `.github/workflows/deploy-vps.yml`, plantilla `deploy/env.production.example` y script de despliegue atómico `deploy/deploy.sh` con respaldo `pg_dump` y rollback.
- (`TKT-002`) Capa de datos 5FN en PostgreSQL 16 con Laravel 13 Eloquent ORM para `seguridad` (`usuarios`, `terminales`, `personal_access_tokens`, tablas Spatie con `register_octane_reset_listener => true`) y `auditoria` (`audit_logs` con `JSONB` y `CHECK`), `search_path` multi-esquema, BD de pruebas `pos_birria_test`, factories `#[UseFactory]`, `SeguridadBaseSeeder` idempotente y pruebas PHPUnit sobre PG16.
- (`TKT-003`) Capa de datos 5FN de `catalogo` (13 tablas: horarios, menús, categorías, productos con `tipo IN ('simple','combo','especial')`, modificadores, `combo_items` fijos y `combo_grupos`/`combo_grupo_opciones` elegibles), `RegistrarComponentesComboAction` + DTOs inmutables validando explosión plana a 1 nivel, `CatalogoBaseSeeder` (4 categorías + `SYS-CUSTOM`), `BirriaCatalogoSeeder` opcional y suite TDD PHPUnit sobre PG16 + Pint + Larastan nivel 6.
- (`TKT-003B`) Pistas de auditoría transversales y Soft Delete en español (`creado_en`, `actualizado_en`, `eliminado_en` + `creado_por_id`, `actualizado_por_id`, `eliminado_por_id`): migración aditiva con 9 índices únicos parciales `WHERE eliminado_en IS NULL`, enriquecimiento de `auditoria.audit_logs` con diffs `JSONB` y trigger PostgreSQL de inmutabilidad (`trg_audit_logs_immutable`), traits `HasSpanishSoftDeletes`, `Blameable`, `Auditable` y contexto Octane-safe (`AuditContextResolver` + `Context`).
- (`TKT-004`) Capa de datos 5FN de `pos` (15 tablas): maestras con Soft Delete/Blameable e índices parciales (`canales_venta`, `mesas`, `metodos_pago`, `motivos_cancelacion`), transaccionales (`estados_orden`, `turnos_caja` con índice único parcial `abierto`/`bloqueado`, `ordenes` con `client_uuid` único, `orden_items` con `subtotal_mxn STORED`, `outbox_events` con índice parcial de pendientes) y ledgers inmutables (`caja_movimientos`, `orden_item_componentes`, `orden_item_modificadores`, `orden_pagos` con `cambio_mxn STORED`, `orden_cancelaciones`, `orden_item_cancelaciones` con `reingresa_stock`); 15 modelos Eloquent con `withTrashed()` histórico, 3 enums, factories, `PosBaseSeeder` y `MesasDemoSeeder`. Completa el 100% de la capa de datos de Fase 1.
- (`TKT-005`) Corte Vertical A (API + PWA): endpoints Sanctum (`/api/v1/auth/{login,me,logout,verificar-pin}` con rate limit 5/min y auditoría), gestión de turnos/movimientos de caja (`/api/v1/caja/{turno-activo,turnos/abrir,turnos/{turno}/movimientos,turnos/{turno}/cerrar}` con aritmética exacta `bcmath` y autorización por PIN de supervisor para cajeros), stores Pinia `auth`/`caja` sincronizados a Dexie (`active_shift`) y vistas táctiles Vue 3 de Login y Turno de Caja.
- (`TKT-005B`) Estandarización RESTful Nivel 2.5: errores RFC 9457 (`application/problem+json` + `DomainProblemException`), rutas normalizadas (`/caja/turnos`, `/caja/turnos/activo`, `/caja/turnos/{turno}/cierre`), `Location` en `201`, HATEOAS pragmático (`links` contextuales + header RFC 8288 `Link`), paginación dual (offset + cursor) con índices B-tree en PostgreSQL 16, caché HTTP Weak `ETag`/`304` + Redis versionado en arrays planos (`HorarioController`, habilitando `route:cache`), `Cache-Control: no-store` por defecto, rate limiters nombrados y cliente PWA (`api.ts`/`dexie.ts`) actualizado.
- (`TKT-006`) Corte Vertical B — Catálogo Vigente + Sync Offline (API + PWA): `GET /api/v1/catalogo/sync` (snapshot completo cacheado en Redis como array plano con Weak `ETag`/`304` + modo delta `?since=<iso8601>` con IDs `eliminados`), `GET /api/v1/catalogo/productos` (paginado con filtros `categoria`, `tipo`, `q`, `links`/`meta` y RFC 8288 `Link`) y `GET /api/v1/catalogo/productos/{producto}`, store Pinia `catalogo` respaldado en Dexie (`catalog` + `etag`) con resolución local de menú vigente (`resolverMenuVigente`) y vista táctil `CatalogoView` con navegación por categorías y buscador.
- (`TKT-007`) Corte Vertical C — Órdenes/Comandas, Pagos Mixtos, Sync Offline, Cancelaciones con PIN e Impresión Térmica (cierre MVP Fase 1): `GET /api/v1/pos/catalogos` (Weak `ETag`/`304`), `POST/GET /api/v1/pos/ordenes` (idempotente por `client_uuid`/`Idempotency-Key`, snapshots de combos/modificadores/`SYS-CUSTOM` y cobro inmediato opcional en transacción ACID), `POST /api/v1/pos/ordenes/{orden}/pagos` (pagos mixtos `bcmath` + `pos.orden.cobrada` en `outbox_events`), cancelaciones totales y parciales con PIN de supervisor + `reingresa_stock` + `outbox_events`; en PWA: carrito táctil integrado en `CatalogoView`, modal de cobro mixto, cola offline en Dexie (`pending_sales`) con sincronización automática al reconectar, vista `OrdenesView` e impresión térmica (`@media print` 80mm + WebSerial ESC/POS).
- (`TKT-008`) Panel de Administración CRUD (API + PWA): gestión de productos, modificadores y horarios (`catalogo.gestionar`) con `CatalogoCacheVersion::bump()` automático y protección `409` sobre `SYS-CUSTOM`; gestión de usuarios, roles y rotación de contraseña/PIN (`seguridad.usuarios.gestionar`, solo `administrador`) con protección contra auto-eliminación; pestaña `Admin` condicional en la PWA (`AdminView`, `stores/admin.ts`).
