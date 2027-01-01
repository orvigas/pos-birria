# Guía Oficial de Despliegue a Producción en VPS — `pos-birria`

Esta es la guía definitiva de operación y despliegue de **Birriería El Muñeco POS PWA (`pos-birria`)** en el VPS Hostinger (Ubuntu 24.04, 1 vCPU, 4 GB RAM).

> La instalación ya está hecha. Las secciones 2 a 5 sirven para reconstruir el servidor desde cero (la 2, retirar la aplicación anterior, ya se ejecutó). Para la operación diaria ve a las secciones 6 y 7.

---

## 1. Arquitectura de Producción en el VPS

- **Reverse Proxy (se conserva intacto):** Traefik en modo host escuchando en `:80` y `:443`, red externa Docker `traefik-public`, emisión automática TLS vía Let's Encrypt (`letsencrypt`).
- **Única aplicación en el VPS:** `/opt/pos-birria` (`name: pos-birria`, sin puertos publicados en el host).
- **Enrutamiento Dual Frontend (`LANDING_DOMAIN` + `POS_APP_DOMAIN`):**
  - `https://birriaelmuneco.com` (+ `www` 308 → apex): `pos-landing:8080` (Nginx unprivileged, Landing Dinámica + `/media/*` + `sw.js` kill-switch, `mem_limit: 64m`).
  - `https://pos.birriaelmuneco.com` (`noindex, nofollow`): `pos-frontend:8080` (Nginx unprivileged, POS PWA Workbox + `/media/*`, `mem_limit: 64m`).
  - `PathPrefix(/api)` y `Path(/up)` (`priority=200`) en **ambos dominios** → `pos-api:8000` (FrankenPHP/Octane, 2 workers, `read_only: true`, `mem_limit: 768m`, volumen `pos-media` `rw`).
  - Red interna aislada (`internal: true`): `pos-db` (PostgreSQL `16.8-alpine`, `mem_limit: 1024m`) y `pos-redis` (Redis `7.4-alpine`, `mem_limit: 160m`).
  - `pos-worker` (perfil `worker`, activo con `POS_ENABLE_WORKER=true`) y correo `pos-mail` + `pos-webmail` (perfil `mail`).

---

## 2. Fase 1 — Desmantelamiento Completo de `/opt/restaurante` (en el VPS)

> **Importante:** Ejecuta estos comandos conectado al VPS con un usuario con `sudo`.

### 2.1 Respaldo final de seguridad de `restaurante`
```bash
# Ejecutar un último respaldo offsite de restaurante antes de desmantelarlo
sudo systemctl start restaurante-backup.service || true

# Verificar en los logs que el respaldo terminó correctamente
sudo journalctl -u restaurante-backup.service -n 30 --no-pager
```

### 2.2 Eliminar timers/servicios systemd de `restaurante`
```bash
sudo systemctl disable --now restaurante-backup.timer 2>/dev/null || true
sudo systemctl disable --now restaurante-backup.service 2>/dev/null || true
sudo rm -f /etc/systemd/system/restaurante-backup.timer /etc/systemd/system/restaurante-backup.service
sudo systemctl daemon-reload
```

### 2.3 Apagar y eliminar contenedores, redes, volúmenes, imágenes y directorio de `restaurante`
```bash
# Bajar contenedores, redes internas y volúmenes de restaurante (-v elimina el volumen de MySQL)
if [ -f /opt/restaurante/deploy/compose.prod.yaml ]; then
  sudo -u deploy docker compose \
    -f /opt/restaurante/deploy/compose.prod.yaml \
    --env-file /opt/restaurante/.env \
    down -v --remove-orphans
fi

# Eliminar el directorio completo de la app anterior
sudo rm -rf /opt/restaurante

# Liberar imágenes Docker huérfanas y caché vieja de build
sudo docker image prune -af
sudo docker volume prune -f
```

### 2.4 Verificar que el VPS quedó limpio (solo Traefik corriendo)
```bash
docker ps --format 'table {{.Names}}\t{{.Image}}\t{{.Status}}'
free -m
df -h /
```
*Resultado esperado:* únicamente el contenedor de **Traefik** activo, >3 GB de RAM disponible y espacio en disco recuperado.

---

## 3. Fase 2 — Preparar `/opt/pos-birria` en el VPS

### 3.1 Crear estructura de directorios con permisos estrictos
```bash
sudo install -d -o deploy -g deploy -m 750 \
  /opt/pos-birria \
  /opt/pos-birria/deploy \
  /opt/pos-birria/state \
  /opt/pos-birria/backups
```

### 3.2 Copiar archivos de `deploy/` desde tu Mac al VPS
Ejecuta en **tu Mac** (desde `/Users/orvigas/Desktop/pwa-birria/pos-birria`):
```bash
scp -P <VPS_SSH_PORT> \
  deploy/compose.prod.yaml \
  deploy/deploy.sh \
  deploy/backup.sh \
  deploy/extract-mail-cert.sh \
  deploy/env.production.example \
  <USUARIO_ADMIN>@<VPS_HOST>:/tmp/
```

Luego, **en el VPS**:
```bash
sudo install -o deploy -g deploy -m 644 /tmp/compose.prod.yaml /opt/pos-birria/deploy/compose.prod.yaml
sudo install -o deploy -g deploy -m 750 /tmp/deploy.sh /opt/pos-birria/deploy/deploy.sh
sudo install -o deploy -g deploy -m 750 /tmp/backup.sh /opt/pos-birria/deploy/backup.sh
sudo install -o deploy -g deploy -m 750 /tmp/extract-mail-cert.sh /opt/pos-birria/deploy/extract-mail-cert.sh
sudo install -o deploy -g deploy -m 600 /tmp/env.production.example /opt/pos-birria/.env
rm -f /tmp/compose.prod.yaml /tmp/deploy.sh /tmp/backup.sh /tmp/env.production.example
```

### 3.3 Generar secretos y llenar `/opt/pos-birria/.env`
Genera las 3 claves fuertes en el VPS:
```bash
echo "APP_KEY=base64:$(openssl rand -base64 32)"
echo "DB_PASSWORD=$(openssl rand -hex 32)"
echo "REDIS_PASSWORD=$(openssl rand -hex 32)"
```

Edita `/opt/pos-birria/.env` (`sudo -u deploy nano /opt/pos-birria/.env`) y configura:
- `LANDING_DOMAIN=birriaelmuneco.com`, `POS_APP_DOMAIN=pos.birriaelmuneco.com` y `MEDIA_URL=/media`
- `APP_KEY`, `DB_PASSWORD`, `REDIS_PASSWORD` *(los valores generados arriba)*
- `POS_BOOTSTRAP_ADMIN_NAME`, `POS_BOOTSTRAP_ADMIN_EMAIL`, `POS_BOOTSTRAP_ADMIN_PASSWORD` (mín. 12 caracteres) y `POS_BOOTSTRAP_ADMIN_PIN` (4–16 dígitos).
- `BACKUP_AGE_PUBLIC_KEY`, `BACKUP_R2_REMOTE`, `BACKUP_HEALTHCHECK_URL` *(para los respaldos offsite)*.

Verifica permisos obligatorios (`600`):
```bash
stat -c '%a %U:%G %n' /opt/pos-birria/.env
# Debe mostrar: 600 deploy:deploy /opt/pos-birria/.env
```

### 3.4 Apuntar la llave SSH del usuario `deploy` a `/opt/pos-birria/deploy/deploy.sh`
Edita `/home/deploy/.ssh/authorized_keys` (`sudo nano /home/deploy/.ssh/authorized_keys`) y reemplaza la ruta antigua de `restaurante` por:
```text
restrict,command="/opt/pos-birria/deploy/deploy.sh" ssh-ed25519 AAAA... github-actions-deploy
```

Verifica que el usuario `deploy` sigue autenticado en GHCR (`ghcr.io`):
```bash
sudo -u deploy test -f /home/deploy/.docker/config.json && echo "GHCR_CONFIG_OK"
```
*(Si no existe o expiró el PAT, ejecuta `echo "<CLASSIC_PAT_READ_PACKAGES>" | sudo -u deploy docker login ghcr.io -u orvigas --password-stdin`.)*

---

## 4. Fase 3 — Configuración de GitHub (`orvigas/pos-birria`)

1. Abre **https://github.com/orvigas/pos-birria/settings/environments**.
2. Crea el environment **`production`**.
3. Agrega estos **5 Environment secrets**:

| Secret | Valor |
|---|---|
| `VPS_HOST` | IP o hostname del VPS Hostinger |
| `VPS_SSH_PORT` | Puerto SSH (`22` o personalizado) |
| `VPS_SSH_USER` | `deploy` |
| `VPS_SSH_PRIVATE_KEY` | Llave privada `ed25519` correspondiente a `/home/deploy/.ssh/authorized_keys` |
| `VPS_SSH_KNOWN_HOSTS` | Firma del host (`ssh-keyscan -p <PUERTO> <VPS_HOST>`) |

4. **Flujo automático de despliegue:**
   - Todo `push` a `main` dispara **`CI — pos-birria`** (validación Docker/bash, PHPUnit x2 en PG16, Pint, Larastan nivel 6, Vitest y Vite build).
   - Solo si `CI — pos-birria` concluye en **`success`**, se dispara **`CD — Deploy VPS (pos-birria)`**, que construye las imágenes inmutables por digest en GHCR (`pos-birria-api` y `pos-birria-frontend` con `VITE_API_BASE_URL=/api/v1`) y ejecuta `deploy/deploy.sh` vía SSH restringido.

---

## 5. Fase 4 — Primer Despliegue y Verificación Post-Corte

### 5.1 Disparar el primer despliegue
En GitHub → **Actions** → **`CD — Deploy VPS (pos-birria)`** → **Run workflow** (rama `main`).

Internamente `deploy/deploy.sh` ejecuta:
1. Valida permisos `600` de `.env` y que el checksum SHA-256 de `deploy/{compose.prod.yaml,deploy.sh}` en el VPS coincida exactamente con el del commit en GitHub.
2. Descarga `pos-birria-api@sha256:...` y `pos-birria-frontend@sha256:...` desde GHCR.
3. Levanta `pos-db` y `pos-redis` y espera a que ambos estén `healthy`.
4. Ejecuta `pg_dump` previo comprimido con `gzip`, verifica `gzip -t` y el pie `-- PostgreSQL database dump complete` (retención: últimos 7 respaldos locales).
5. Ejecuta `pos-migrate` (desde `v1.26.0` hay una sola migración, que exige una base en `v1.25.1` o vacía): `migrate --force` → `db:seed --force` (`DatabaseSeeder`: solo inserta donde no hay datos) → `pos:bootstrap-admin` (idempotente).
6. Levanta `pos-api` y sondea `https://<POS_APP_DOMAIN>/api/v1/health` a través de Traefik (valida PostgreSQL + Redis).
7. Levanta `pos-frontend` y sondea `https://<POS_APP_DOMAIN>/healthz`.
8. Registra el release en `/opt/pos-birria/state/release.env` y `releases.log`. Si cualquier paso falla, imprime las últimas 50 líneas de log y hace rollback automático verificado.

### 5.2 Verificación post-despliegue
```bash
# 1. Verificar Landing Pública + redirección www + API Pública
curl -I https://birriaelmuneco.com
curl -I https://www.birriaelmuneco.com
curl -s https://birriaelmuneco.com/api/v1/publico/catalogo | head -c 200

# 2. Verificar POS PWA (noindex) + API Health (PostgreSQL 16 + Redis 7)
curl -I https://pos.birriaelmuneco.com
curl -s https://pos.birriaelmuneco.com/api/v1/health

# 3. Verificar estado y consumo de memoria en el VPS
sudo -u deploy docker compose \
  -f /opt/pos-birria/deploy/compose.prod.yaml \
  --env-file /opt/pos-birria/.env \
  --env-file /opt/pos-birria/state/release.env ps
docker stats --no-stream
free -m
```

### 5.3 Limpieza post-bootstrap (seguridad)
Inicia sesión en `https://pos.birriaelmuneco.com` con el administrador inicial, verifica que puedes abrir turno en `CAJA-01` y crear/cobrar una orden. Luego vacía `POS_BOOTSTRAP_ADMIN_PASSWORD=` y `POS_BOOTSTRAP_ADMIN_PIN=` en `/opt/pos-birria/.env`.

---

## 6. Fase 5 — Respaldos Offsite Diarios (`age` + Cloudflare R2 + Healthchecks.io)

`backup.sh` sube cada respaldo a `daily/`, los domingos también a `weekly/` y el día 1 a `monthly/` (fecha UTC). Requiere `rclone` instalado y el remoto en `/home/deploy/.config/rclone/rclone.conf`. La retención la define el bucket (hoy: `daily/` 8 días, `weekly/` 29, `monthly/` 186). `backup.sh` no forma parte de la verificación de `deploy.sh`: tras cambiarlo, cópialo a `/opt/pos-birria/deploy/`.

Crea las dos unidades systemd en el VPS:

```bash
sudo tee /etc/systemd/system/pos-birria-backup.service >/dev/null <<'EOF'
[Unit]
Description=Respaldo diario offsite de PostgreSQL para pos-birria
After=docker.service network-online.target
Requires=docker.service

[Service]
Type=oneshot
User=deploy
Group=deploy
ExecStart=/opt/pos-birria/deploy/backup.sh
EOF

sudo tee /etc/systemd/system/pos-birria-backup.timer >/dev/null <<'EOF'
[Unit]
Description=Ejecuta respaldo diario offsite de pos-birria a las 03:00 MX

[Timer]
OnCalendar=*-*-* 03:00:00 America/Mexico_City
Persistent=true
RandomizedDelaySec=120

[Install]
WantedBy=timers.target
EOF

sudo systemctl daemon-reload
sudo systemctl enable --now pos-birria-backup.timer
```

Probar el respaldo manualmente y verificar la programación:
```bash
sudo systemctl start pos-birria-backup.service
sudo journalctl -u pos-birria-backup.service -n 20 --no-pager
systemctl list-timers pos-birria-backup.timer
```

**Qué se respalda:** la base de datos, el correo, las fotos de productos (`pos-media`) y los comprobantes de pago (`pos-private`). Los comprobantes se purgan del servidor según `pagos.retencion_comprobantes_dias`, pero en las copias mensuales se conservan hasta 186 días.

**Aviso de fallos:** `BACKUP_HEALTHCHECK_URL` en `.env` recibe un ping al terminar bien; si un día no llega, Healthchecks avisa.

### Cómo restaurar un respaldo cifrado (`.sql.gz.age`)
```bash
age -d -i <LLAVE_PRIVADA_AGE> pos-birria-YYYYMMDDTHHMMSSZ.sql.gz.age | gunzip | \
  sudo -u deploy docker compose \
    -f /opt/pos-birria/deploy/compose.prod.yaml \
    --env-file /opt/pos-birria/.env \
    --env-file /opt/pos-birria/state/release.env \
    exec -T pos-db sh -c 'psql -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
```

---

## 6.5 Scheduler de Laravel y Stack de Correo (`--profile mail`)

### Scheduler de Laravel (obligatorio para Fase 2 Outbox y purga de comprobantes)
`pos-worker` solo ejecuta `queue:work`. En el VPS debe existir este cron cada minuto para ejecutar `pos:procesar-outbox-inventario` y `pos:purgar-comprobantes`:
```cron
* * * * * docker exec pos-birria-pos-api-1 php artisan schedule:run >> /var/log/pos-scheduler.log 2>&1
```

### Servidor de Correo (`Stalwart v1` + `SnappyMail`)
- Puertos publicados por `pos-mail`: `25`, `465`, `587`, `993/tcp` (abiertos en UFW).
- Dominios HTTPS vía Traefik: `https://mail.birriaelmuneco.com/admin` (Stalwart) y `https://webmail.birriaelmuneco.com` (SnappyMail).
- Cron diario de renovación TLS desde `acme.json` de Traefik:
```cron
15 4 * * * ACME_JSON=/var/lib/docker/volumes/traefik_traefik-letsencrypt/_data/acme.json /opt/pos-birria/deploy/extract-mail-cert.sh >> /var/log/mail-cert.log 2>&1
```
- `deploy/backup.sh` incluye respaldo consistente de `pos-mail-etc`, `pos-mail-data` (con parada breve protegida por `trap` para RocksDB) y `pos-webmail-data`.
- DNS requeridos en Hostinger: `A` (`mail`, `webmail`), `PTR/rDNS` (`179.236.68.95 → mail.birriaelmuneco.com`), `MX`, `TXT` SPF (`@` y `mail`), `TXT` DKIM (RSA + Ed25519) y `TXT` `_dmarc`.

---

## 7. Operación Continua, Rollback y Diagnóstico

### Cuando cambias `deploy/compose.prod.yaml` o `deploy/deploy.sh`
Por seguridad, `deploy.sh` rechaza el despliegue con **código `4`** si los archivos instalados en `/opt/pos-birria/deploy/` no coinciden exactamente (SHA-256) con los del commit en GitHub. Cuando modifiques cualquiera de esos dos archivos en el repo, actualiza primero `/opt/pos-birria/deploy/` en el VPS y vuelve a correr el workflow de CD.

### `pos-worker`
Con `POS_ENABLE_WORKER=true` en `/opt/pos-birria/.env` (valor actual), `deploy.sh` levanta el perfil `worker`.

### Rollback manual a la versión anterior
```bash
cd /opt/pos-birria
source state/release.env.previous
sudo -u deploy POS_API_IMAGE="$POS_API_IMAGE" POS_FRONTEND_IMAGE="$POS_FRONTEND_IMAGE" POS_LANDING_IMAGE="$POS_LANDING_IMAGE" \
  docker compose -f deploy/compose.prod.yaml --env-file .env up -d --no-deps pos-api pos-frontend pos-landing
```

### Tabla de códigos de salida de `deploy/deploy.sh`
| Código | Significado | Acción |
|---|---|---|
| `2` | Argumentos o comando SSH inválido | Revisar workflow `deploy-vps.yml` |
| `3` | Falta `.env`, permisos ≠ `600` o `POS_APP_DOMAIN` inválido | Revisar `/opt/pos-birria/.env` |
| `4` | Checksum de `deploy/` no coincide con el commit | Copiar `compose.prod.yaml` y `deploy.sh` actualizados al VPS |
| `5` | Timeout esperando `deploy.lock` | Esperar a que termine backup o despliegue en curso |
| `10` | Falló `docker pull` desde GHCR | Renovar `docker login ghcr.io` del usuario `deploy` |
| `11` | `pos-db` o `pos-redis` no quedó healthy | Revisar `docker logs` de `pos-db` / `pos-redis` |
| `12` | Falló `pg_dump` o dump incompleto (no se aplicó nada) | Revisar espacio en disco (`df -h`) y salud de `pos-db` |
| `13` | Falló `pos-migrate` (migraciones / seeders / bootstrap) | Revisar logs de migración; respaldo previo quedó en `/opt/pos-birria/backups/` |
| `15` | Falló `pos-api` o probe `/api/v1/health` (rollback aplicado) | Revisar las 50 líneas de log impresas por `deploy.sh` |
| `20`/`21` | Falló `pos-frontend` o probe `/healthz` (rollback aplicado si había versión previa) | Revisar logs de Nginx / Traefik |
