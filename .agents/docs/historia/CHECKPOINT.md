# CHECKPOINT DE SESIÓN — `pos-birria`

- **Fecha:** 2026-12-22
- **Versión en producción (`main`):** `v1.11.2` — **CI y CD Deploy VPS en verde**
- **Rama de desarrollo (`develop`):** sincronizada con `v1.11.2` (+ este checkpoint)
- **Repositorio:** `git@github.com:orvigas/pos-birria.git`
- **Plan del Corte 2 (publicado):** `/Users/orvigas/.gemini/antigravity/brain/cb47c0c4-0b38-4ce4-8133-a21183a435c4/bot_opensource_handoff_upsell_gaps_plan.md`

---

## 0. Release `v1.11.0` (2026-12-22)
- Publicados `TKT-042` (venta sugerida) y `TKT-043` (NLU híbrido; IA **apagada**). Verificado en producción: migraciones ejecutadas, 3 reglas y 8 sinónimos sembrados, `/health` 200.
- El primer CD falló (código 4) porque cambió `deploy/compose.prod.yaml`; se copió al VPS (respaldo `compose.prod.yaml.v1.10.0.bak`) y se relanzó. **Antes de publicar un cambio en `compose.prod.yaml` o `deploy.sh`, actualizar `/opt/pos-birria/deploy/`.**
- Manuales PDF `v1.11.0` enviados a `orlando@birriaelmuneco.com` y `orvigas@gmail.com`.
- `v1.11.1`: IA **encendida** con `google/gemini-3.5-flash-lite` (llave en `.env`, límite $3/mes, vence 2027-12-23); healthcheck de `pos-worker` corregido.
- Clave `age` de respaldos rotada (la anterior se expuso en una sesión; no había cifrado ningún respaldo offsite).
- **Respaldos offsite activos (2026-12-22):** bucket R2 compartido `restaurante-respaldos` (`BACKUP_R2_REMOTE=r2:restaurante-respaldos`), primer respaldo completo verificado (descarga y descifrado). El bucket tiene bloqueo (`daily/` 7 días, `weekly/` 28, `monthly/` y `env/` 180) y caducidad (8, 29, 186 y 365 días); quedan 14 archivos históricos de `restaurante` bloqueados. Desde `v1.11.2`, `backup.sh` sube además a `weekly/` los domingos y a `monthly/` el día 1. Pendiente: configurar `BACKUP_HEALTHCHECK_URL` para enterarse si falla.

---

## Sesión 2026-12-23
- Healthchecks configurado (`BACKUP_HEALTHCHECK_URL`, el chequeo diario que usaba `restaurante`).
- Productos por kilo desactivados en producción.
- `TKT-044` publicado en `v1.12.0` (una migración y un seeder).
- Se borraron las 2 órdenes y el turno de prueba de producción y la numeración empieza en 1; hay copia en `/opt/pos-birria/backups/` (`20261223T061116Z-839f7e4b7301.sql.gz` y `comprobante-prueba-20261223.jpg`).

---

## 1. Estado Actual en Producción (VPS Hostinger `179.236.68.95`)

- **Dominios HTTPS (Traefik + Let's Encrypt):**
  - Landing Pública dinámica + mini-carrito WhatsApp: `https://birriaelmuneco.com` (`www` redirige 308 → apex)
  - POS PWA Offline-First (`noindex`): `https://pos.birriaelmuneco.com`
  - Webmail corporativo (SnappyMail): `https://webmail.birriaelmuneco.com` (`birriaelmuneco.com.json` configurado con IMAPS `993` / SMTPS `465` TLS estricto y `default_domain = "birriaelmuneco.com"`)
  - Admin de correo (Stalwart v1.3.2): `https://mail.birriaelmuneco.com/admin`
  - Webhook Meta WhatsApp Cloud API: `https://birriaelmuneco.com/api/v1/webhooks/whatsapp` (`+52 1 735 278 2306`)
- **Contenedores activos (9):** `pos-api`, `pos-worker`, `pos-frontend`, `pos-landing`, `pos-redis` (`160m`), `pos-db` (PostgreSQL 16 5FN), `traefik`, `pos-mail` (`stalwartlabs/stalwart:v1`, `512m`, con `aliases: [mail.birriaelmuneco.com]` en red `internal`) y `pos-webmail` (`djmaze/snappymail`, `128m`).
- **Correo saliente de la app activo en `/opt/pos-birria/.env` (`v1.9.0`+):**
  - `MAIL_MAILER=smtp`, `MAIL_SCHEME=smtps`, `MAIL_HOST=mail.birriaelmuneco.com`, `MAIL_PORT=465`, `MAIL_USERNAME=admin@birriaelmuneco.com`, `MAIL_FROM_ADDRESS=admin@birriaelmuneco.com`, `MAIL_TIMEOUT=10`, `MAIL_ALERTS_FALLBACK_TO=orlando@birriaelmuneco.com` (verificado en vivo con `SMTP_SEND_OK`).
- **Crons y timers activos:**
  - `pos-birria-backup.timer` (diario `03:00 America/Mexico_City`, `BACKUP_AGE_PUBLIC_KEY` ya configurada en `.env`)
  - `15 4 * * *` — `deploy/extract-mail-cert.sh` (renovación TLS `mail.birriaelmuneco.com` desde Traefik `acme.json`)
  - `* * * * *` — `docker exec pos-birria-pos-api-1 php artisan schedule:run` (ejecuta cada minuto `pos:procesar-outbox-inventario` y `pos:expirar-ordenes-whatsapp`; cada 5 min `pos:cerrar-handoffs-expirados`; diario `05:00` `pos:resetear-agotados`; semanal `pos:purgar-comprobantes`).
- **Flags y datos verificados en producción:**
  - `POS_SEED_BIRRIA_CATALOGO=false`, `POS_ENABLE_WORKER=true`, `WHATSAPP_ENABLED=true`, `VAPID_PUBLIC_KEY=<SET>`.
  - `notificaciones.*` (3 parámetros sembrados para alertas críticas) y `bot.*` (`minutos_corte_antes_cierre=20`, `debounce_segundos=3`, `handoff_timeout_min=30`, `ttl_pendiente_pago_min=30`).
  - **Usuarios PWA verificados:** `orlando@` (`administrador`, 17 permisos + PIN), `samantha@` (`gerente`, 14 permisos + PIN), `mateo@` (`cajero`, 5 permisos), `zuleyma@` (`cajero`, 5 permisos).
  - **Manuales PDF `v1.10.0`:** generados y enviados por correo a `orlando@birriaelmuneco.com` y `orvigas@gmail.com` (`tests/e2e/scripts/enviar-manuales-pdf.py` ya corregido para ordenar SemVer numéricamente).
  - **Credenciales locales:** `CREDENCIALES-PRODUCCION.txt` (`chmod 600`, ignorado por Git; nunca imprimir secretos en salida o commits).

---

## 2. Releases Completados (`v0.1.0` → `v1.10.0`)

- **`v0.1.0`–`v1.7.1`:** Fases 1, 1.5, 2 y 3, Hardening (`TKT-026`–`TKT-029`), Imágenes base GHCR (`TKT-030`), Identidad visual oficial (`TKT-031`), `@lucide/vue` (`TKT-032`), Stalwart + SnappyMail (`TKT-033`), Contacto separado (`TKT-034`), Menús Birria/Molotes (`TKT-035`) y 18 capturas/PDFs.
- **`v1.8.0`–`v1.8.1` (`TKT-036`, `TKT-037`):** Impresión térmica 58mm/80mm con paridad exacta con `finanzas-birria` (`Auto` por defecto, auto-conexión/reconexión Web Bluetooth BLE en Android, chunks 64B `write` / 20B `writeWithoutResponse`, CP850 `ESC t 2` y logo monocromático raster `GS v 0` desde `frontend/public/logo-ticket-lineart.svg`).
- **`v1.9.0` (`TKT-038`):** Alertas automáticas de fallos críticos por correo a administradores (500s, `Queue::failing` sin loops, errores fatales PWA, anti-tormentas Redis, redacción de tokens Sanctum/JSON/PINs) + descarga y envío de reportes P&L HTML + CSV adjuntos al correo del usuario autenticado (`ReportesPanel.vue`).
- **`v1.10.0` (`TKT-039`, `TKT-040`, `TKT-041` — Corte 1 Bot WhatsApp):**
  - `TKT-039`: `WhatsAppSessionRepository` unificado, debounce portable (`Cache::lock`), menú completo sin truncamiento + paginación `9+1` en listas y combos, botón **"86 Agotado"** en 1 clic (`agotado_hoy`, sync Dexie, cron `05:00`) y corte pre-cierre.
  - `TKT-040`: Derivación a humano (**Handoff en POS**), tablas 5FN `pos.whatsapp_conversaciones` y `pos.whatsapp_mensajes`, alertas ETag/Push incluso fuera de turno, validación ventana 24h Meta (`wa.me` fallback), `WhatsappHandoffDrawer.vue`.
  - `TKT-041`: Creación temprana `PENDIENTE_PAGO` con folio y TTL (`30m`) antes de dar la CLABE (sin falsas alarmas hasta subir comprobante), separación `estado_operativo` (`en_cocina → lista → en_reparto → entregada`), `COMER_AQUI` con prepago obligatorio, referencias obligatorias de domicilio e impresión 58mm/80mm de `item.notas` y referencias.

---

## 3. Qué Falta: Siguiente Trabajo para Retomar con Claude (`Corte 2`)

El usuario aprobó el plan completo en `/Users/orvigas/.gemini/antigravity/brain/cb47c0c4-0b38-4ce4-8133-a21183a435c4/bot_opensource_handoff_upsell_gaps_plan.md` con estas reglas explícitas:
- **Descartados totalmente:** alérgenos, OCR de comprobantes y notas de voz (STT).
- **Motor IA:** PHP determinista (`$0/mes`) + **Google Gemini Flash (`gemini-2.5-flash`) solamente** como capa opcional (`bot.gemini_nlu_activo = false` por defecto hasta configurar `GEMINI_API_KEY`).
- **Restricciones:** 0 dependencias nuevas en `composer.json` / `package.json`, 0 contenedores nuevos en VPS, 5FN estricta, Octane stateless, cobertura frontend `>= 95%`.

### Tickets pendientes de implementar (en ramas `feat/TKT-XXX-...` desde `develop`)

1. **`TKT-042` — Upselling / Cross-Selling Contextual (Máx. 1 Intento, Sin Fricción):**
   - Migración `2026_05_04_000001_create_upsell_tables.php`: `catalogo.reglas_upsell` (con `CHECK` de exclusión mutua entre `producto_origen_id` y `categoria_origen_id`, soft delete + auditoría) y `pos.whatsapp_upsell_eventos` (atribución con backfill de `orden_id` al confirmar orden).
   - Seeders: reglas iniciales en `BirriaCatalogoSeeder` y parámetro `bot.upsell_activo` (`true`) en `ConfiguracionBaseSeeder`.
   - `WhatsAppUpsellService`: se evalúa una única vez al pulsar `btn_finalizar` (excluyendo agotados `agotado_hoy = true` y productos fuera del menú vigente), envía **2 botones ≤ 20 chars** (`Sí, agregar ($25)` / `No, continuar`) y avanza directo a `sendDeliveryChoice()`.
   - CRUD `/api/v1/catalogo/reglas-upsell` + tasa de conversión 30 días en Admin.

2. **`TKT-043` — NLU Híbrido (`QuickOrderParser` v2 + Modificadores/Notas + Sinónimos + Google Gemini Flash):**
   - Migración `2026_05_05_000001_create_producto_sinonimos_table.php`: `catalogo.producto_sinonimos` con semillas mexicanas (*coca/chesco → Refresco*, *quesa → Quesabirria*, *caldo → Consomé*, *ramen → Birriamen*, *medio kilo → Birria 1/2 Kilo*, *chicharron → Molote de Chicharrón Prensado*).
   - Config: `bot.gemini_nlu_activo` (`false`), `bot.gemini_model` (`gemini-2.5-flash`) en `ConfiguracionBaseSeeder`; `'gemini_api_key' => (string) env('GEMINI_API_KEY', '')` en `backend/config/whatsapp.php`; `GEMINI_API_KEY` opcional en `deploy/compose.prod.yaml` / `deploy/env.production.example`.
   - **Capa 1 (`DeterministicPhpNluResolver`, `$0/mes`):** `WhatsAppIntentClassifier` (`handoff_humano`, `estatus_pedido` devolviendo folio + `estado_operativo` + ETA, `horario_ubicacion`, `quitar_item`, `pedido_rapido`) + `QuickOrderParser` v2 (sinónimos → tokens → fuzzy `levenshtein`), extractor de modificadores por frase explícita (`extra queso`, `queso extra`, sin falsos positivos en *Molote de Rajas con Queso*) y re-adjuntado de notas culinarias (*"sin cebolla y sin cilantro"*, *"salsa aparte"*). Botones de extra ≤ 20 chars (`Extra queso (+$5)` / `Sin extras`).
   - **Capa 2 (`GeminiFlashNluResolver`):** solo corre si `bot.gemini_nlu_activo === true`, hay `gemini_api_key`, circuit breaker cerrado (`wa:gemini:cb_open` en `Cache`) y Capa 1 dejó `unmatched` o `unknown`. Llama vía `Http::post()` a `generativelanguage.googleapis.com/v1beta/models/{model}:generateContent` con `responseSchema` estricto (`connectTimeout(2)->timeout(4)`), validando IDs contra PG (`activo = true`, `agotado_hoy = false`) y degradando a Capa 1 tras 3 fallos en 5 min.

---

## 4. Guía Rápida de Entorno y Comandos QA (Para Claude Code)

- **Gobernanza obligatoria (`AGENTS.md` / `.claude/`):**
  - Notificar en español al usuario antes de iniciar cada agente/subagente.
  - Todo requerimiento pasa por `develop` → `feat/TKT-XXX` → QA → `technical-documentarian` (actualizar docs, `CHANGELOG.md`, `historia-proyecto.md`, `assistantGuides.ts`, manuales en `.agents/docs/manuales/`, `generar-manuales-pdf.mjs`) → **pedir autorización explícita** antes de mergear `develop → main`, taggear y desplegar → ejecutar `node tests/e2e/scripts/generar-manuales-pdf.mjs` + `/usr/bin/python3 tests/e2e/scripts/enviar-manuales-pdf.py`.
- **Cómo correr QA de Backend en este Mac (el host no tiene `php`; se usa Docker contra PG16):**
  ```bash
  docker run --rm --network pos-birria_internal-network \
    -e APP_ENV=testing -e DB_DATABASE=pos_birria_test \
    -v "$PWD/backend:/app" -w /app pos-birria-pos-api \
    sh -c "./vendor/bin/pint --test && ./vendor/bin/phpstan analyse --memory-limit=512M && ./vendor/bin/phpunit --no-coverage"
  ```
- **Cómo correr QA de Frontend:**
  ```bash
  npm --prefix frontend run typecheck && npm --prefix frontend run test:coverage && npm --prefix frontend run build
  ```
  *(Debe mantener cobertura global ≥ 95% en `frontend/vitest.config.ts`.)*
- **Reglas técnicas críticas verificadas en el proyecto:**
  - **PostgreSQL `TIMESTAMPTZ` vs Laravel `UTC`:** todo modelo con `TIMESTAMPTZ` debe declarar `protected $dateFormat = 'Y-m-d H:i:sP';` y las consultas deben usar `->toIso8601String()` para evitar desfases de 6 horas con `America/Mexico_City`.
  - **Tests con `CACHE_STORE=array`:** usar `Cache::lock()` / `Cache::get()` / `Cache::put()`, nunca comandos Redis crudos en lógica que corre bajo PHPUnit.
  - **Concurrencia PG:** usar `pg_advisory_xact_lock` y/o `SAVEPOINT` (transacción anidada) alrededor de inserts protegidos por índices únicos parciales.
  - **Meta Cloud API:** máx. **3 botones** por mensaje interactivo y máx. **20 caracteres** por título de botón.

---

## 5. Pendientes Operativos de Negocio / VPS (Fuera de Corte 2)
1. **Insumos, Costos y Recetas:** capturar en `Admin → Inventario` y `Admin → Recetas` (hoy `INSUMOS=0`, `RECETAS=0`).
2. **Respaldos Offsite R2:** instalar/configurar `rclone` (`r2:pos-birria-backups`) en el VPS (`BACKUP_AGE_PUBLIC_KEY` ya está configurada) e incluir `pos-media` y `pos-private` en `deploy/backup.sh`.
3. **Validación física en caja:** probar ticket 58mm en `"BlueTooth Printer"` desde Chrome Android (`v1.8.1+` modo `Auto`) y, si se activa Gemini Flash en `TKT-043`, cargar `GEMINI_API_KEY` en `/opt/pos-birria/.env`.
