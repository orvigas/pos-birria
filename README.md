# Birriería El Muñeco — POS PWA (`pos-birria`)

Sistema de Punto de Venta (**POS**) **PWA Offline-First** modular construido sobre **Laravel + FrankenPHP (Octane)**, **PostgreSQL 16 (5FN)**, **Redis 7** y **Vue 3 (TypeScript, Pinia, Tailwind CSS, Workbox, Dexie.js)**, orquestado con **Docker Compose + Traefik** y desplegado en VPS mediante **GitHub Actions**.

Toda la documentación maestra vive en [.agents/docs/README.md](./.agents/docs/README.md).

---

## Arranque Rápido Local (Docker + Traefik)

1. Copia la plantilla de entorno y genera un `APP_KEY` local:
   ```bash
   cp .env.example .env
   KEY="base64:$(openssl rand -base64 32)"
   sed -i '' "s|^APP_KEY=.*|APP_KEY=${KEY}|" .env
   ```
2. Levanta los 6 servicios (`traefik`, `pos-frontend`, `pos-api`, `pos-worker`, `pos-db`, `pos-redis`):
   ```bash
   docker compose up -d --build --wait
   ```
3. Accede localmente (los dominios `*.localhost` resuelven automáticamente a `127.0.0.1`):
   - **Frontend PWA:** `http://app.pos-birria.localhost`
   - **API Health:** `http://api.pos-birria.localhost/api/v1/health`
   - **Traefik Dashboard:** `http://127.0.0.1:8080`

---

## Pruebas

- **Backend (Laravel sobre PostgreSQL 16 `pos_birria_test`):**
  ```bash
  docker run --rm --network pos-birria_internal-network -v "$(pwd)/backend:/app" -w /app -e APP_ENV=testing pos-birria-pos-api php artisan test
  ```
- **Frontend (Vue 3 + TypeScript + PWA):**
  ```bash
  cd frontend && npm run typecheck && npm run build && npm test
  ```

---

## Despliegue en Producción (VPS)

En producción, `pos-birria` convive con el **Traefik compartido del VPS** conectado a la red externa `traefik-public` (sin levantar un segundo Traefik ni exponer puertos de host):

- Plantilla de entorno del VPS (`/opt/pos-birria/.env`, permisos `600`): [deploy/env.production.example](./deploy/env.production.example)
- Compose de producción: [deploy/compose.prod.yaml](./deploy/compose.prod.yaml)
- Script de despliegue atómico (respaldo `pg_dump`, migraciones, probes HTTPS y rollback): [deploy/deploy.sh](./deploy/deploy.sh)
- Workflows CI/CD: [.github/workflows/ci.yml](./.github/workflows/ci.yml) y [.github/workflows/deploy-vps.yml](./.github/workflows/deploy-vps.yml)
