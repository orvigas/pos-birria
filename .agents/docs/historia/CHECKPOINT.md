# CHECKPOINT DE SESIÓN — `pos-birria`

- **Fecha:** 2026-12-21
- **Versión en producción (`main`):** `v1.7.1`
- **Rama de desarrollo (`develop`):** sincronizada con `main` (`v1.7.1`)
- **Repositorio:** `git@github.com:orvigas/pos-birria.git`
- **Estado Go-Live:** **LISTO PARA VENDER (`GO` comercial)** — 32 productos reales activos, 16 imágenes, 3 manuales PDF ilustrados enviados por correo, llave `age` configurada en VPS. Quedan solo: instalar `rclone` para R2, cargar insumos/recetas y prueba física de impresora 58mm.

---

## 1. Estado Actual en Producción (VPS Hostinger `179.236.68.95`)

- **Dominios HTTPS (Traefik + Let's Encrypt):**
  - Landing Pública dinámica + mini-carrito WhatsApp: `https://birriaelmuneco.com` (`www` redirige 308 → apex)
  - POS PWA Offline-First (`noindex`): `https://pos.birriaelmuneco.com`
  - Webmail corporativo (SnappyMail): `https://webmail.birriaelmuneco.com`
  - Admin de correo (Stalwart v1.3.2): `https://mail.birriaelmuneco.com/admin`
  - Webhook Meta WhatsApp Cloud API: `https://birriaelmuneco.com/api/v1/webhooks/whatsapp` (`+52 1 735 278 2306`, Phone Number ID `1362197810312215`)
- **Contenedores activos (9):** `pos-api`, `pos-worker`, `pos-frontend`, `pos-landing`, `pos-redis` (`160m`), `pos-db` (PostgreSQL 16 5FN), `traefik`, `pos-mail` (`stalwartlabs/stalwart:v1`, `512m`, puertos `25/465/587/993`) y `pos-webmail` (`djmaze/snappymail`, `128m`).
- **Consumo total medido:** ~`411 MiB` / `3.8 GiB` RAM + `2 GiB` swap.
- **Crons y timers activos:**
  - `pos-birria-backup.timer` (diario `03:00 America/Mexico_City`, R2 + RocksDB seguro)
  - `15 4 * * *` — `deploy/extract-mail-cert.sh` (renovación TLS `mail.birriaelmuneco.com` desde Traefik `acme.json`)
  - `* * * * *` — `docker exec pos-birria-pos-api-1 php artisan schedule:run` (ejecuta `pos:procesar-outbox-inventario` cada minuto y `pos:purgar-comprobantes` semanalmente)
- **Flags críticos verificados en `/opt/pos-birria/.env`:**
  - `POS_SEED_BIRRIA_CATALOGO=false` (protege el catálogo real en futuros deploys)
  - `POS_ENABLE_WORKER=true`, `WHATSAPP_ENABLED=true`, `VAPID_PUBLIC_KEY=<SET>`
  - `POS_BOOTSTRAP_ADMIN_PASSWORD=` y `POS_BOOTSTRAP_ADMIN_PIN=` vacíos
- **Datos en BD de producción:**
  - `pagos.banco=Mercado Pago W`, `pagos.titular=Orlando Villegas Galan`, `pagos.clabe=<18 dígitos>`, `pagos.retencion_comprobantes_dias=60`
  - `negocio.correo=ordenes@birriaelmuneco.com`, `negocio.latitud=18.81823603166285`, `negocio.longitud=-98.96914471124853`, `bot.envios_activos=true`
  - **Usuarios PWA verificados (legacy `admin@` dado de baja por soft-delete):** `orlando@` (`administrador`, 17 permisos + PIN OK), `samantha@` (`gerente`, 14 permisos + PIN OK), `mateo@` (`cajero`, 5 permisos), `zuleyma@` (`cajero`, 5 permisos).
  - **Buzones Stalwart verificados (IMAP 993 + SMTP 465 Let's Encrypt TLS):** `admin@` (admin técnico), `orlando@` (+ alias `ordenes@` verificado), `samantha@`, `mateo@`, `zuleyma@`.
- **Credenciales locales:** `CREDENCIALES-PRODUCCION.txt` (`chmod 600`, ignorado por Git; copia enviada por correo desde `admin@` a `orvigas@gmail.com` y `orlando@birriaelmuneco.com`).

---

## 2. Releases Completados (`v0.1.0` → `v1.7.0`)
- **`v0.1.0`–`v1.0.0`:** Fases 1, 1.5, 2 y 3 completas (Auth Sanctum/RBAC/PIN, Catálogo 5FN + Galería + Landing, Bot WhatsApp prepago/GPS/envíos, Configuración dinámica 5FN, Comprobantes WebP con zoom/rotación, Inventario/Recetas Outbox, Finanzas Mermas/Gastos y Dashboard P&L + CSV).
- **`v1.1.0` (`TKT-026`–`TKT-029`):** Hardening (cobertura `pcov` + Vitest ≥ 95%, Playwright + k6 local, manuales por rol, asistente interactivo offline `minisearch` + `driver.js`).
- **`v1.2.0` (`TKT-030`):** 3 imágenes base privadas en GHCR (`api-base`, `frontend-base`, `landing-base`) + caché de Composer en CI + fallback local `compose.yaml`.
- **`v1.3.0` (`TKT-031`):** Identidad visual oficial de *Birriería El Muñeco* (`logo-birria`, `birria.png` favicons, recortes WebP, fondo repetible guinda, fuentes locales `@fontsource`).
- **`v1.4.0` (`TKT-032`):** Migración a `@lucide/vue` e iconografía completa en los 14 componentes `.vue`.
- **`v1.5.0`–`v1.5.1` (`TKT-033`):** Servidor de correo Stalwart v1 + SnappyMail, backup RocksDB, extractor TLS, cuentas de producción verificadas, cron `schedule:run`, fix `DELIVERY_ORIGIN_LNG` y sincronización documental total.
- **`v1.6.0` (`TKT-034`):** teléfono del bot separado del contacto del negocio (`negocio.telefono_bot`), landing sin datos de contacto en el código y migración `2026_01_01_000014`.
- **`v1.7.0` (`TKT-035`):** nuevos menús de Birria y Molotes, extra de queso solo en molotes (validado en servidor) y migración `2026_01_01_000015`.

---

## 3. Siguientes Pasos (Arranque Comercial)
1. **PTR / rDNS en Hostinger:** ✅ Configurado. El 2026-12-21 el DNS autoritativo (`rdns1.hostinger.com`) ya responde `179.236.68.95 → mail.birriaelmuneco.com`; los resolutores públicos pueden mostrar el valor anterior hasta que venza su caché (TTL de hasta 24 h).
2. **Insumos, Costos y Recetas (Catálogo Real `v1.7.0` ya activo: 32 productos y 16 imágenes):**
   - Capturar en `Admin → Inventario` y `Admin → Recetas`: **Insumos + Presentaciones + Costos → Recetas + Empaques por canal** (hoy `INSUMOS=0`, `RECETAS=0`).
   - Completar fotos reales restantes en `Admin → Productos y Precios`.
3. **Respaldos Offsite R2 (Obligatorio):** configurar `BACKUP_AGE_PUBLIC_KEY` en `/opt/pos-birria/.env` e instalar/configurar `rclone` (`r2:pos-birria-backups`) para que `pos-birria-backup.service` deje de fallar, y posteriormente incluir `pos-media` y `pos-private` en `deploy/backup.sh`.
4. **Prueba física en caja:** impresora térmica 58mm, alertas Web Push y 1 venta offline con reconexión.
