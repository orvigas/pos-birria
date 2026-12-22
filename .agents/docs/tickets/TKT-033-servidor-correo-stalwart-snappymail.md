# TKT-033: Servidor de Correo (`Stalwart v1` + `SnappyMail`) y Usuarios de Producción

- **Estado:** Publicado (`v1.5.0`)
- **Fase:** Cross-Cutting / Infraestructura
- **Módulos afectados:** infra (`deploy/`), `backend` (seeder), `landing`, `seguridad` (usuarios de producción)
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio

Desplegar un servidor de correo **100% open source** en el mismo VPS (`179.236.68.95`, Ubuntu 24.04, 1 vCPU / 4 GB RAM) bajo el dominio `birriaelmuneco.com`, que permita tanto la configuración de clientes externos (IMAP/SMTP) como el acceso mediante interfaz web (webmail), junto con la definición de los 4 buzones de correo y los 4 usuarios definitivos de la PWA de producción.

### Presupuesto de Recursos

| Servicio | Imagen | `mem_limit` |
|---|---|---|
| Stack actual (`pos-db`, `pos-redis`, `pos-api`, `pos-worker`, `pos-frontend`, `pos-landing`) | — | `2464m` (~2.41 GiB) |
| `pos-mail` (MTA/IMAP/JMAP/Anti-spam/UI Admin) | `stalwartlabs/stalwart:v1` | `512m` |
| `pos-webmail` (Webmail) | `djmaze/snappymail` | `128m` |
| **Total Compose** | — | **`3104m` (~3.03 GiB)** |

### Cuentas de Correo y Usuarios PWA

| Orden | Nombre | Rol PWA | Correo | Alias |
|---|---|---|---|---|
| 1 | Orlando Villegas Galán | `administrador` | `orlando@birriaelmuneco.com` | `ordenes@birriaelmuneco.com` *(nota: `admin@birriaelmuneco.com` es buzón técnico independiente de Stalwart)* |
| 2 | Samantha Gutiérrez Camacho | `gerente` | `samantha@birriaelmuneco.com` | — |
| 3 | Mateo Armando Villegas Gutiérrez | `cajero` | `mateo@birriaelmuneco.com` | — |
| 4 | Zuleyma J. Rendón | `cajero` | `zuleyma@birriaelmuneco.com` | — |

- Las 8 contraseñas (4 de correo + 4 de PWA) y los PINs se almacenan **únicamente** en `CREDENCIALES-PRODUCCION.txt` (ignorado por Git, `chmod 600`).
- El usuario existente `admin@birriaelmuneco.com` en la PWA se desactivará (soft-delete) **únicamente después** de verificar el inicio de sesión de Orlando en producción (no se elimina automáticamente en código).
- Límite oficial de Hostinger VPS reconocido: máximo **5 correos salientes por minuto** (suficiente para 4 buzones humanos diarios).

## Criterios de Aceptación

- [x] `pos-mail` (`stalwartlabs/stalwart:v1`) y `pos-webmail` (`djmaze/snappymail`) definidos bajo `profiles: [mail]` en `deploy/compose.prod.yaml` con volúmenes verificados (`pos-mail-etc`, `pos-mail-data`, `pos-mail-certs:ro`, `pos-webmail-data`).
- [x] Variables `MAIL_*` en `x-api-env` usan defaults seguros (nunca `${VAR:?error}`), ya que `deploy.sh` y `backup.sh` corren sin `--profile mail`.
- [x] `deploy/env.production.example` documenta las variables de correo (`MAIL_DOMAIN`, `WEBMAIL_DOMAIN`, `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`).
- [x] `deploy/backup.sh` respalda `pos-mail-etc`, `pos-mail-data` y `pos-webmail-data` (solo si los volúmenes existen) cifrados con `age` hacia R2, deteniendo brevemente `pos-mail` dentro de un `trap` seguro para consistencia de RocksDB.
- [x] `deploy/extract-mail-cert.sh` extrae `cert.pem` y `key.pem` de `mail.birriaelmuneco.com` desde `acme.json` de Traefik de forma idempotente (compara SHA-256 y solo actualiza/reinicia `pos-mail` cuando cambia).
- [x] Corrección de las 3 referencias `.mx` → `.com` en `deploy/compose.prod.yaml`, `backend/database/seeders/ConfiguracionBaseSeeder.php` y `landing/src/App.vue` (más actualización de `negocio.correo` en BD de producción).
- [x] `CREDENCIALES-PRODUCCION.txt` actualizado localmente (`chmod 600`, no rastreado por Git) con secciones de correo y usuarios PWA; las 5 cuentas de correo y 4 cuentas PWA fueron verificadas en producción.

## Notas de Despliegue

- **Importante (`deploy_sum`):** Antes de integrar los cambios de `deploy/compose.prod.yaml` a `main`, se debe actualizar `/opt/pos-birria/deploy/` en el VPS para evitar que `deploy.sh` aborte con código `4`.
- **DNS en Hostinger:** Configurar registros `A` (`mail`, `webmail`), `PTR/rDNS`, `MX`, `TXT` SPF, `TXT` DKIM (generado por Stalwart) y `TXT` DMARC.

## Impacto en Base de Datos (5FN) y POS

Sin cambios en esquema de base de datos ni migraciones. Solo se actualiza el valor por defecto del parámetro `negocio.correo` en `ConfiguracionBaseSeeder.php` de `.mx` a `.com`.
