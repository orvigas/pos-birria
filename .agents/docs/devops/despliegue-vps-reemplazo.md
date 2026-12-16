# Runbook de Reemplazo en VPS — `restaurante` → `pos-birria`

Esta guía describe el corte limpio y reversible para reemplazar `/opt/restaurante` por `/opt/pos-birria` en el VPS Hostinger (Ubuntu 24.04, 1 vCPU, 4 GB RAM) reutilizando **Traefik (`traefik-public`)**, el usuario `deploy` y `ghcr.io`.

---

## 1. Respaldo Final y Retiro Seguro de `restaurante` (en el VPS)

```bash
# 1. Disparar un último respaldo offsite de restaurante (si el servicio existe)
sudo systemctl start restaurante-backup.service || true

# 2. Deshabilitar el timer anterior
sudo systemctl disable --now restaurante-backup.timer || true

# 3. Apagar contenedores de restaurante (CONSERVANDO volúmenes temporalmente como red de seguridad)
sudo -u deploy docker compose -f /opt/restaurante/deploy/compose.prod.yaml --env-file /opt/restaurante/.env down
```

---

## 2. Preparar `/opt/pos-birria` en el VPS

```bash
sudo install -d -o deploy -g deploy -m 750 /opt/pos-birria /opt/pos-birria/deploy /opt/pos-birria/state /opt/pos-birria/backups

# Copiar los 3 archivos desde tu máquina local (o clonar solo deploy/)
# Desde tu Mac:
# scp deploy/compose.prod.yaml deploy/deploy.sh deploy/backup.sh deploy/env.production.example <usuario-admin>@<VPS_HOST>:/tmp/

sudo install -o deploy -g deploy -m 644 /tmp/compose.prod.yaml /opt/pos-birria/deploy/compose.prod.yaml
sudo install -o deploy -g deploy -m 750 /tmp/deploy.sh /opt/pos-birria/deploy/deploy.sh
sudo install -o deploy -g deploy -m 750 /tmp/backup.sh /opt/pos-birria/deploy/backup.sh
sudo install -o deploy -g deploy -m 600 /tmp/env.production.example /opt/pos-birria/.env
rm -f /tmp/compose.prod.yaml /tmp/deploy.sh /tmp/backup.sh /tmp/env.production.example

# Editar secretos en /opt/pos-birria/.env (APP_KEY, DB_PASSWORD, REDIS_PASSWORD, POS_BOOTSTRAP_ADMIN_*)
sudo -u deploy nano /opt/pos-birria/.env
```

### Actualizar `authorized_keys` del usuario `deploy`
Reemplaza `command="/opt/restaurante/deploy/deploy.sh"` por:
```text
restrict,command="/opt/pos-birria/deploy/deploy.sh" ssh-ed25519 AAAA... github-actions-pos-birria
```

---

## 3. Secrets en GitHub (`orvigas/pos-birria` → Settings → Environments → `production`)

Misma convención que `restaurante`:
- `VPS_HOST`
- `VPS_SSH_PORT` (`22` o tu puerto SSH configurado)
- `VPS_SSH_USER` (`deploy`)
- `VPS_SSH_PRIVATE_KEY`
- `VPS_SSH_KNOWN_HOSTS`

---

## 4. Primer Despliegue y Verificación

1. Haz push de `main` y `develop` (o dispara manualmente `CD — Deploy VPS (pos-birria)` en GitHub Actions).
2. Verifica en el VPS y desde fuera:
   ```bash
   curl -I https://birriaelmuneco.com
   curl -s https://birriaelmuneco.com/api/v1/health
   free -m && docker stats --no-stream
   ```
3. Inicia sesión en la PWA con el admin inicial, cambia contraseña/PIN si deseas y vacía `POS_BOOTSTRAP_ADMIN_PASSWORD` / `POS_BOOTSTRAP_ADMIN_PIN` en `/opt/pos-birria/.env`.
4. *(Opcional)* Cuando lleves 1–2 semanas operando con `pos-birria` sin incidencias, elimina los volúmenes antiguos de `restaurante` (`docker volume ls`).
