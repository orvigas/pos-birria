# Birriería El Muñeco — POS PWA + Landing Pública + Correo Corporativo (`pos-birria`)

Sistema integral modular construido sobre **Laravel 13 + PHP 8.4 + FrankenPHP (Octane)**, **PostgreSQL 16 (5FN)**, **Redis 7**, **Dual Frontend Vue 3** (TypeScript, Pinia, Tailwind v4, Workbox, Dexie.js, `@lucide/vue`, `@fontsource`, asistente offline `minisearch` + `driver.js`) y **Correo Self-Hosted (`Stalwart v1` + `SnappyMail`)**, orquestado con **Docker Compose + Traefik** y desplegado en VPS mediante **GitHub Actions** (imágenes base privadas en GHCR).

Toda la documentación maestra vive en [.agents/docs/README.md](./.agents/docs/README.md).

---

## URLs de Producción (`v1.7.0`)

- **Landing Pública (clientes):** `https://birriaelmuneco.com` (`www` redirige 308 → apex)
- **Terminal POS PWA (personal, `noindex`):** `https://pos.birriaelmuneco.com`
- **Webmail (SnappyMail):** `https://webmail.birriaelmuneco.com`
- **Admin Correo (Stalwart v1):** `https://mail.birriaelmuneco.com/admin`
- **API Health:** `https://pos.birriaelmuneco.com/api/v1/health`

---

## Arranque Rápido Local (Docker + Traefik)

1. Copia la plantilla de entorno y genera un `APP_KEY` local:
   ```bash
   cp .env.example .env
   KEY="base64:$(openssl rand -base64 32)"
   sed -i '' "s|^APP_KEY=.*|APP_KEY=${KEY}|" .env
   ```
2. Levanta los 6 servicios runtime (`traefik`, `pos-frontend`, `pos-api`, `pos-worker`, `pos-db`, `pos-redis`) — las imágenes base locales se construyen automáticamente vía `additional_contexts`:
   ```bash
   docker compose up -d --build --wait
   ```
3. Accede localmente (los dominios `*.localhost` resuelven automáticamente a `127.0.0.1`):
   - **Frontend PWA:** `http://app.pos-birria.localhost`
   - **API Health:** `http://api.pos-birria.localhost/api/v1/health`
   - **Traefik Dashboard:** `http://127.0.0.1:8080`

---

## Pruebas y Calidad

- **Backend (Laravel + PostgreSQL 16 `pos_birria_test`, `pcov` en `Dockerfile.test`):**
  ```bash
  docker build -t pos-birria-pos-api-test -f backend/Dockerfile.test backend
  docker run --rm --network pos-birria_internal-network -v "$(pwd)/backend:/app" -w /app -e APP_ENV=testing pos-birria-pos-api-test php artisan test
  ```
- **Frontend POS PWA (Vitest + cobertura `>= 95%`):**
  ```bash
  npm --prefix frontend run typecheck && npm --prefix frontend run test:coverage && npm --prefix frontend run build
  ```
- **Landing Pública (Vitest):**
  ```bash
  npm --prefix landing run typecheck && npm --prefix landing test && npm --prefix landing run build
  ```
- **E2E Playwright (local contra `http://app.pos-birria.localhost`):**
  ```bash
  npx --prefix tests/e2e playwright test --config=tests/e2e/playwright.config.ts
  ```
- **Estrés / Carga local con k6 (solo entorno local):**
  ```bash
  k6 run tests/load/publico.js
  ```

---

## Despliegue en Producción (VPS)

En producción, `pos-birria` convive con el **Traefik compartido del VPS** conectado a la red externa `traefik-public`. Solo `pos-mail` (`--profile mail`) publica puertos de host para clientes IMAP/SMTP (`25`, `465`, `587`, `993/tcp`):

- Plantilla de entorno del VPS (`/opt/pos-birria/.env`, permisos `600`): [deploy/env.production.example](./deploy/env.production.example)
- Compose de producción (incluye `pos-mail` y `pos-webmail` bajo `profiles: [mail]`): [deploy/compose.prod.yaml](./deploy/compose.prod.yaml)
- Script de despliegue atómico (`pg_dump`, migraciones, probes HTTPS y rollback): [deploy/deploy.sh](./deploy/deploy.sh)
- Respaldo cifrado (`pg_dump` + volúmenes RocksDB de correo → `age` → R2): [deploy/backup.sh](./deploy/backup.sh)
- Extractor idempotente de TLS desde `acme.json` de Traefik: [deploy/extract-mail-cert.sh](./deploy/extract-mail-cert.sh)
- Workflows CI/CD: [.github/workflows/ci.yml](./.github/workflows/ci.yml) y [.github/workflows/deploy-vps.yml](./.github/workflows/deploy-vps.yml)
- Guía operativa completa: [.agents/docs/devops/despliegue-produccion.md](./.agents/docs/devops/despliegue-produccion.md)
