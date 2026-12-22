# CHECKPOINT DE SESIÓN — `pos-birria`

- **Fecha:** 2026-12-21
- **Versión en producción (`main`):** `v0.8.0`
- **Rama de desarrollo (`develop`):** incluye `TKT-F3-02` (Dashboard Financiero P&L y CSV — Cierre de Fase 3) listo para release `v1.0.0`
- **Repositorio:** `git@github.com:orvigas/pos-birria.git`

---

## 1. Estado Actual en Producción (VPS Hostinger `179.236.68.95`)

- **Dominios HTTPS (Traefik + Let's Encrypt):**
  - Landing Pública dinámica + mini-carrito WhatsApp: `https://birriaelmuneco.com` (`www` redirige 308 → apex)
  - POS PWA Offline-First (`noindex`): `https://pos.birriaelmuneco.com`
  - Webhook Meta WhatsApp Cloud API: `https://birriaelmuneco.com/api/v1/webhooks/whatsapp` (suscrito a `messages`, número `+52 1 735 278 2306`, Phone Number ID `1362197810312215`)
- **Servicios activos (7 contenedores):** `pos-api` (FrankenPHP/Octane), `pos-worker` (red `egress`, colas `whatsapp,push,outbox,default`), `pos-frontend` (POS PWA `injectManifest` Web Push), `pos-landing`, `pos-redis` (`128mb volatile-lru`), `pos-db` (PostgreSQL 16 5FN) y `traefik`.
- **Volúmenes persistentes:** `pos-db-data`, `pos-redis-data`, `pos-media` (fotos públicas de productos), `pos-private` (comprobantes de pago privados, nunca expuestos públicamente).
- **Respaldos automáticos:** `pos-birria-backup.timer` activo (`03:00 America/Mexico_City`, cifrado `age` hacia Cloudflare R2).
- **Credenciales locales:** guardadas en `CREDENCIALES-PRODUCCION.txt` (ignorado en `.gitignore`, permisos `600`).

### Módulos y Tickets Completados (`v0.1.0` → `v0.5.0`)
- **Fase 1 MVP + Infra (`TKT-001`–`TKT-012`):** Auth Sanctum/RBAC/PIN, Catálogo 5FN + Combos + Galería multi-foto, POS Offline-First (Dexie), Turnos de caja (`bcmath`), Órdenes/Pagos mixtos/Cancelaciones con PIN, Outbox, Panel Admin, Dual Frontend (`birriaelmuneco.com` + `pos.birriaelmuneco.com`).
- **Fase 1.5 Canal Digital y Operación (`TKT-013`–`TKT-022`):**
  - `TKT-014` / `TKT-015`: Bot WhatsApp Meta Cloud API + Alertas tiempo real (Weak `ETag`/`304`, Web Audio chime) + Web Push VAPID 100% open source (`minishlink/web-push`, `sw.ts`).
  - `TKT-016`: Impresión térmica **58mm** (perfil por defecto sin cuchilla `ESC d 4`) y 80mm configurable en pantalla + sanitización XSS + notas/botón **"Abrir en Maps"** en `OrdenesView.vue`.
  - `TKT-017` / `TKT-018`: Flujo rápido de bot (3–5 pasos, menú numerado del turno abierto, `QuickOrderParser` sin IA), mini-carrito en landing, ubicación GPS nativa (`location_request_message`), `DeliveryQuoteService` (ORS + Photon/Nominatim + fallback Haversine × 1.30, 0–8 km en tramos de 2 km: \$20 / \$35 / \$50 / \$70 MXN) y `SYS-DELIVERY`.
  - `TKT-019` / `TKT-020`: Esquema 5FN `configuracion` (`secciones` + `parametros`), `ConfiguracionService` Octane-safe, panel dinámico por bloques en `Admin → ⚙️ Configuración` y deshardcodeo de Landing, Bot y Envíos.
  - `TKT-021` / `TKT-022`: Toggle `bot.envios_activos`, prepago obligatorio en WhatsApp por depósito/transferencia, almacenamiento privado de comprobantes (`pos-private`), detección de comprobantes duplicados (`hash_sha256`), validación manual del cajero en `OrdenesView.vue`, tiempo de espera dinámico (`TiempoEsperaService`, 15–20 min base) y notificación automática al cliente vía WhatsApp.
- **Fase 2 iniciado (`TKT-F2-01`):** Capa de datos 5FN de `inventario` (10 tablas, 3 enums, `RegistrarMovimientoInventarioAction`, `InventarioBaseSeeder`).

---

## 2. Acciones Pendientes del Usuario (Post-Despliegue `v0.5.0` — ~5 min)

1. **Capturar datos bancarios en el POS (obligatorio para recibir pedidos por WhatsApp):**
   - Entrar a `https://pos.birriaelmuneco.com` (cerrar sesión y volver a iniciar para cargar el nuevo permiso `configuracion.gestionar`).
   - Ir a **Admin → ⚙️ Configuración → Cuenta para Depósito / Transferencia**.
   - Llenar **Banco**, **Nombre del titular** y **CLABE (18 dígitos)** y/o **Número de tarjeta**, y hacer clic en **Guardar cambios**.
   - Aprovechar para revisar **Dirección del negocio** y **Latitud/Longitud** en el bloque *Datos del Negocio*.
2. **Probar flujo completo de prepago en vivo:**
   - Abrir turno en `CAJA-01` + activar **`🔔 Alertas`**.
   - Enviar un pedido rápido por WhatsApp (`2 tacos birria`) → elegir entrega → confirmar → recibir datos bancarios → enviar foto de prueba → validar en **Órdenes → 🧾 Validar comprobante** → comprobar notificación de confirmación + ETA en WhatsApp y ticket de 58mm.
3. **(Opcional, \$0 sin tarjeta) API Key de OpenRouteService:**
   - Hoy el cálculo de distancias ya opera sin API key usando **Haversine × 1.30** + **Photon/Nominatim**.
   - Si deseas distancia vial calle-por-calle exacta (2,000 rutas/día gratis), crea una cuenta gratuita en `https://openrouteservice.org`, obtén tu API key y agrégala como `DELIVERY_ORS_API_KEY=...` en `/opt/pos-birria/.env`.

---

## 3. Pendientes de Ingeniería para Siguientes Sesiones

### Prioridad 1 — Mejoras Menores de Fase 1.5 (Quick Wins — `TKT-023` en `develop`)
- [x] **Deshardcodear encabezado del POS y tickets 58mm/80mm:** cargar `GET /api/v1/publico/configuracion` al iniciar la PWA (`businessConfig.ts` + `App.vue` + `printer.ts`).
- [x] **Retención automática de comprobantes en `pos-private`:** comando `php artisan pos:purgar-comprobantes --dias=90` programado semanalmente en `routes/console.php`.
- [x] **Advertencia al cerrar turno con pagos pendientes:** aviso visual en `CajaView.vue` cuando hay órdenes `PENDIENTE_PAGO`.
- [x] **Desarrollo local (`compose.yaml`):** colas `whatsapp,push,outbox,default` y volumen `pos-private` agregados.
- [x] **Permisos de volumen `pos-private` en VPS:** verificados (`82:82`, `750`) y desplegado en `v0.5.1`.

### Prioridad 2 — Fase 2: Recetas e Inventario Operativo
- [x] **`TKT-F2-02` — Capa de Datos `recetas` (5FN) + Descuento Automático vía Outbox (en `develop`):**
  - 4 tablas `recetas.*` vinculadas a `catalogo.productos` (solo `simple`), combos (`pos.orden_item_componentes` con precedencia de empaque), modificadores e `inventario.insumos`.
  - `ProcesarOutboxInventarioAction` + `php artisan pos:procesar-outbox-inventario` (cada minuto `withoutOverlapping`) con `FOR UPDATE SKIP LOCKED`, `bcmath`, idempotencia en `inventario.movimiento_origen_pos` y reversos condicionados a `reingresa_stock`.
- [x] **`TKT-F2-03` — API RESTful (HATEOAS + Paginación) y UI de Inventario y Recetas en POS Admin (en `develop`):**
  - Pantallas `📦 Inventario` y `📖 Recetas` en `AdminView.vue`, entradas de compra con conversión SI + promedio ponderado `bcmath`, ajustes manuales, kardex, alertas de stock bajo y costeo/margen de recetas.

### Prioridad 3 — Fase 3: Finanzas (Mermas y Gastos) y Reportes
- [x] **`TKT-F3-01` — Finanzas 5FN, API RESTful HATEOAS y UI Admin (Mermas y Gastos) (en `develop`):**
  - 9 tablas `finanzas.*`, descuento automático en `inventario.movimientos` (`salida_merma`), gastos fijos/variables con retiro atómico opcional de caja abierta y pestaña `Admin → 💸 Finanzas`.
- [x] **`TKT-F3-02` — Dashboard Financiero (P&L), Utilidad Real y Exportación CSV (en `develop`):**
  - Vista `Admin → 📊 Reportes` (`ReportesPanel.vue`), P&L exacto `bcmath` por periodo, desglose por canal/método de pago, Top 10 productos y descarga CSV UTF-8 con BOM (`resumen`, `ventas`, `gastos`, `mermas`).

---

## 4. Cómo Retomar en la Siguiente Sesión

Al abrir una nueva conversación, simplemente di:
> *"Lee `.agents/docs/historia/CHECKPOINT.md` y continuemos con [Prioridad 1 / TKT-F2-02 / lo que elijas]."*
