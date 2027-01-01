# Manual de Usuario — Administrador (`administrador`)

> **Versión:** `v1.26.0` · **Acceso POS:** `https://pos.birriaelmuneco.com` · **Webmail:** `https://webmail.birriaelmuneco.com` · **Stalwart Admin:** `https://mail.birriaelmuneco.com/admin` · Incluye **todo lo de los manuales de [Cajero](./manual-cajero.md) y [Gerente](./manual-gerente.md)** más la administración de usuarios, configuración global, correo corporativo y operación del servidor.

---

## 1. Gestión de Usuarios, Roles y PIN (`Admin → Usuarios y PIN`)
1. **Alta de usuario y múltiples roles:** captura nombre, correo electrónico, contraseña inicial, estado activo/inactivo y selecciona **uno o varios roles** (`cajero`, `gerente`, `administrador`, `repartidor`). Por ejemplo, puedes combinar `cajero + repartidor` o `gerente + repartidor` para turnos con poco personal, o asignar únicamente `repartidor` para que el usuario entre directo a la vista móvil de entregas sin ver Caja ni Admin.
2. **Asignación y rotación de PIN:** asigna un PIN numérico a gerentes y administradores para autorizar cancelaciones, movimientos de caja, precio libre, envío manual y descarte de ventas offline rechazadas. El PIN siempre se guarda hasheado y nunca es visible en texto plano.
3. **Principio de menor privilegio:** otorga `cajero` al personal de ventanilla, `gerente` a encargados de turno/inventario y reserva `administrador` para la dirección del negocio.
4. **Cambio de rol o permisos:** tras modificar roles, indica al usuario cerrar sesión e iniciar nuevamente para refrescar sus permisos en el POS.

![Panel de Usuarios, Roles y PIN de supervisor](./imagenes/13-admin-usuarios-pin.png)

---

## 2. Configuración Dinámica del Negocio (`Admin → Configuración`)
Los bloques se renderizan dinámicamente desde `configuracion.secciones` y `configuracion.parametros` (cacheados en Redis y servidos sin reiniciar contenedores):

### Datos del Negocio
- Nombre comercial, dirección física y datos de contacto:

| Campo | Llave | Uso |
|---|---|---|
| Teléfono del bot de órdenes | `negocio.telefono_bot` | Botones de pedido y carrito de la landing. Solo dígitos con lada. |
| Teléfono WhatsApp del negocio | `negocio.telefono_whatsapp` | Enlace «WhatsApp del negocio» de la landing. Solo dígitos con lada. |
| Teléfono visible en landing y tickets | `negocio.telefono_display` | Llamada desde la landing y tickets impresos. |
| Correo de contacto | `negocio.correo` | Landing. |
| Página de Facebook | `negocio.facebook_url` | Enlace `https://` en Landing (sección En Facebook, Ubicación, pie de página y botón de reseñas `{url}/reviews`). |
| Perfil de Instagram | `negocio.instagram_url` | Enlace `https://` en Landing (Ubicación y pie de página). |

- Por seguridad, las URLs de redes sociales exigen estrictamente protocolo **`https://`** (rechaza `http://` o esquemas no seguros).

- Cambiar el teléfono del bot solo cambia a dónde apuntan los enlaces; **no** cambia el número registrado en Meta.
- La landing tarda hasta un minuto en mostrar un cambio; la PWA lo toma al volver a abrirse con conexión.
- **Latitud y Longitud** del local: usadas por el servicio de envíos para calcular distancias desde la sucursal hasta el cliente.

### Bot WhatsApp, Envíos a Domicilio y Horarios / Excepciones (`Admin → Horarios y Excepciones`)
- **Sub-pestaña `Horarios y Excepciones`:** administra los horarios base del negocio y registra **excepciones de calendario** por fecha (`cerrado` para asuetos/días sin operación, o `horario_especial` con hora de apertura y cierre distinta), con mensaje público opcional reflejado en el Bot de WhatsApp y la Landing Pública.
- **Toggle `Ofrecer envíos a domicilio` (`bot.envios_activos`):** apágalo en cualquier momento si no hay repartidores disponibles; el bot ofrecerá únicamente recolección en sucursal y comer aquí.
- **Tarifas por tramo (Cuautla, Morelos):** rango máximo 8 km en tramos de 2 km (`$20 / $35 / $50 / $70 MXN`).
- **Control operativo del bot (`v1.10.0`):**
  - `bot.minutos_corte_antes_cierre` (`20` min por defecto): deja de aceptar nuevos pedidos por WhatsApp antes del cierre del horario vigente.
  - `bot.debounce_segundos` (`3` s por defecto): agrupa ráfagas de mensajes cortos del cliente antes de procesarlos.
  - `bot.handoff_timeout_min` (`30` min por defecto) y `bot.handoff_mostrar_enlace_directo` (`true`): tiempo de cierre automático por inactividad de chats humanos y enlace opcional `wa.me` al número del negocio.
  - `bot.ttl_pendiente_pago_min` (`30` min por defecto, en *Cuenta para Depósito / Transferencia*): vigencia de órdenes `PENDIENTE_PAGO` antes de cancelarse automáticamente por el cron `pos:expirar-ordenes-whatsapp`.

- **Venta sugerida (`v1.11.0`):** `bot.upsell_activo` (`true`) enciende o apaga la sugerencia al finalizar el pedido; las reglas se editan en `Admin → Productos y Precios`.
- **IA del bot (`v1.11.0`, activa en producción):** el bot ya entiende sin IA sinónimos (*chesco, coca, caldo, ramen, quesa*), errores de escritura, *extra queso*, notas como *sin cebolla*, quitar productos, estatus del pedido y horarios. La IA solo atiende lo que no entienda.
  1. Con la llave ya instalada en el servidor (ver `.agents/docs/devops/ia-bot-openrouter.md`), escribe el modelo en **Modelo de IA** y pulsa **Probar modelo**.
  2. Si interpreta bien la frase de ejemplo, **guarda** y enciende **Usar IA para mensajes que el bot no entienda**.
  3. El **modelo de respaldo** es opcional. Tras 3 fallos seguidos la IA se pausa 15 minutos y el bot sigue funcionando; si la llave vence o se agota el saldo, llega un correo de alerta.

### Cuenta para Depósito / Transferencia y Comprobantes
- **Banco**, **Titular** y **CLABE (18 dígitos) / Tarjeta:** el bot de WhatsApp lee estos valores directamente para solicitar prepago obligatorio antes de preparar el pedido.
- **Rotación de comprobantes (`pagos.retencion_comprobantes_dias`):** valor predeterminado **`60` días (bimestral)**, editable a **`30` días (mensual)** o lo que requiera tu contabilidad. La tarea programada `pos:purgar-comprobantes` elimina comprobantes vencidos del volumen privado `pos-private`.

### Notificaciones y Alertas de Fallos Críticos
- La aplicación monitorea automáticamente errores críticos del servidor (HTTP 500+, BD/Redis), fallos en tareas en segundo plano (WhatsApp/Push/Outbox) y errores fatales del navegador en la PWA, enviando una alerta por correo desde `admin@birriaelmuneco.com` a **todos los usuarios activos con rol `administrador`**.
- Parámetros configurables en **Admin → Configuración → Notificaciones y Alertas**:
  - `notificaciones.alertas_criticas_activas` (`true` por defecto): enciende o apaga las alertas críticas sin reiniciar servicios.
  - `notificaciones.alertas_cooldown_min` (`15` min por defecto): evita correos repetidos del mismo fallo (además de un tope global anti-tormentas de **3 alertas cada 10 minutos**).
  - `notificaciones.alertas_correos_extra`: correos adicionales separados por coma (ej. un Gmail personal) que recibirán copia de las alertas críticas.
- Por seguridad, los correos de alerta **redactan automáticamente** cualquier token, cookie, contraseña o PIN y registran el evento en `auditoria.audit_logs`.

![Panel dinámico de Configuración: negocio, bot de envíos y cuenta bancaria](./imagenes/14-admin-configuracion.png)

![Controles de venta sugerida e IA del bot, con el botón Probar modelo](./imagenes/18-admin-ia-bot.png)

---

## 3. Correo Corporativo (`Stalwart v1` + `SnappyMail`)
- **Webmail (todos los usuarios):** `https://webmail.birriaelmuneco.com`
- **Panel técnico de correo (Admin):** `https://mail.birriaelmuneco.com/admin` (`admin@birriaelmuneco.com`)
- **Buzones activos:** `orlando@` (alias `ordenes@birriaelmuneco.com`), `samantha@`, `mateo@`, `zuleyma@`.
- **Configuración para clientes (Apple Mail, Outlook, Thunderbird, Gmail/K-9):**
  - **IMAP (entrante):** `mail.birriaelmuneco.com` · Puerto **`993`** · **`SSL/TLS`**
  - **SMTP (saliente):** `mail.birriaelmuneco.com` · Puerto **`465`** (**`SSL/TLS`**) o **`587`** (**`STARTTLS`**)
  - **Usuario:** correo completo (`@birriaelmuneco.com`) · **Contraseña:** la de correo (distinta a la del POS).
- **Límite VPS Hostinger:** máximo **5 correos salientes/minuto** (ideal para los 4 buzones humanos diarios).
- **Renovación TLS y respaldos:** cron diario `15 4 * * *` (`deploy/extract-mail-cert.sh` desde Traefik `acme.json`) y respaldo consistente RocksDB dentro de `deploy/backup.sh`.

![Webmail corporativo SnappyMail](./imagenes/07-webmail-snappymail.png)

![Panel técnico de administración Stalwart Mail Server v1](./imagenes/16-stalwart-admin.png)

---

## 4. Operación y Mantenimiento de Producción
- **Landing Pública:** `https://birriaelmuneco.com` (refleja menús, precios, fotos default, datos del negocio y feed nativo de **Facebook** vía Meta Graph API v26.0 cacheado en Redis).
- **Integración Meta / Facebook (`v1.18.0`):** configura `META_GRAPH_VERSION=v26.0`, `META_FACEBOOK_PAGE_ID` y `META_FACEBOOK_PAGE_TOKEN` (Page Access Token permanente derivado de System User) en `/opt/pos-birria/.env` para activar el feed automático en la Landing y la publicación directa desde `Admin → Productos y Precios`.
- **Terminal POS:** `https://pos.birriaelmuneco.com` (`noindex, nofollow`).
- **Bot WhatsApp:** `+52 1 735 278 2306` (webhook Meta Cloud API).
- **Despliegue, Respaldos y Rollback:** consulta el procedimiento completo en [despliegue-produccion.md](../devops/despliegue-produccion.md).
  - Respaldos automáticos de la base de datos, el correo, las fotos de productos y los comprobantes (`03:00 America/Mexico_City`, cifrados con `age` hacia Cloudflare R2): diarios (8 días), semanales los domingos (29) y mensuales el día 1 (186). Si fallan, Healthchecks avisa por correo.
  - Cualquier release a producción requiere autorización explícita antes de integrar `develop → main`.
- **Cómo publicar el release `v1.26.0`:**
  1. Publica fuera del horario de venta. Agrega una columna a la base; no cambia `deploy/`.
  2. Antes de desplegar, abre **cada dispositivo** con conexión y pulsa **`Sync offline`** en `Órdenes` hasta que no queden pendientes: una venta hecha con el precio anterior se rechazaría.
  3. Verifica que exista un respaldo `pg_dump` reciente (el despliegue toma uno antes de migrar).
  4. Después, **cierra y vuelve a abrir la app** y confirma en `Catálogo` que el Antojo con dos molotes de birria y agua cobre **$90**.
- **Cómo se publicó el release `v1.25.0`:**
  1. Avisa a los cajeros: cambia la pantalla de cobro. Publica fuera del horario de venta (no agrega migraciones ni cambia `deploy/`).
  2. Antes de desplegar, abre **cada dispositivo** con conexión y pulsa **`Sync offline`** en `Órdenes` hasta que no queden pendientes.
  3. Después del despliegue, **cierra y vuelve a abrir la app** y haz un cobro de prueba en la tablet y en el celular.
- **Cómo se publicó el release `v1.24.0`:**
  1. Publica fuera del horario de venta (no agrega migraciones ni cambia `deploy/`).
  2. Antes de desplegar, abre **cada dispositivo** con conexión y pulsa **`Sync offline`** en `Órdenes` hasta que no queden pendientes.
  3. Después del despliegue, **cierra y vuelve a abrir la app** en cada dispositivo para que tome la versión nueva.
- **Cómo se publicó el release `v1.23.0`:**
  1. Cierra todos los turnos de caja antes del despliegue.
  2. Antes de desplegar, abre **cada dispositivo** con conexión y pulsa **`Sync offline`** en `Órdenes` hasta que no queden pendientes.
  3. Verifica que exista un respaldo `pg_dump` reciente (el release agrega índices a la base).
  4. Después del despliegue, **recarga cada dispositivo** para que tome la versión nueva.
- **Aviso sobre versiones anteriores:** antes de `v1.23.0` las ventas hechas sin conexión **no se guardaban** (la app no mostraba error). Revisa la caja de los días con cortes de internet: ese dinero puede no estar registrado.

![Landing Pública dinámica (birriaelmuneco.com) — Portada oficial](./imagenes/15a-landing-hero.png)

![Landing Pública — Menús de Birria y Molotes y mini-carrito WhatsApp](./imagenes/15b-landing-menu-carrito.png)

---

## 5. Auditoría y Buenas Prácticas de Seguridad
- Revisa periódicamente los usuarios activos y desactiva cuentas de excolaboradores de inmediato.
- Nunca guardes credenciales en el repositorio; las credenciales maestras locales residen únicamente en `CREDENCIALES-PRODUCCION.txt` (ignorado por Git).
- Verifica periódicamente que la **CLABE** y el **titular** en `Admin → Configuración` estén vigentes antes de abrir turno.
