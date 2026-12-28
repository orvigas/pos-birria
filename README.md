# Birriería El Muñeco — POS PWA + Landing Pública + Correo Corporativo (`pos-birria`)

Sistema integral modular construido sobre **Laravel 13 + PHP 8.4 + FrankenPHP (Octane)**, **PostgreSQL 16 (5FN)**, **Redis 7**, **Dual Frontend Vue 3** (TypeScript, Pinia, Tailwind v4, Workbox, Dexie.js, `@lucide/vue`, `@fontsource`, asistente offline `minisearch` + `driver.js`) y **Correo Self-Hosted (`Stalwart v1` + `SnappyMail`)**, orquestado con **Docker Compose + Traefik** y desplegado en VPS mediante **GitHub Actions** (imágenes base privadas en GHCR).

Toda la documentación maestra vive en [.agents/docs/README.md](./.agents/docs/README.md).

---

## Estado actual (`v1.12.0`, 2026-12-23)

En producción y listo para operar.

| Área | Qué hace |
|---|---|
| **POS PWA** | Turnos de caja, catálogo por menú y horario, combos y extras, pagos mixtos, operación sin internet, cancelaciones con PIN, botón "86 Agotado" e impresión térmica 58/80 mm (Bluetooth, USB o navegador) |
| **Bot de WhatsApp** | Pedidos con sinónimos, extras y notas, venta sugerida, envío a domicilio por distancia, prepago con comprobante, estatus del pedido y paso a una persona |
| **IA del bot** (opcional) | Solo atiende lo que el bot no entiende por sí mismo. Activa con `google/gemini-3.5-flash-lite` vía OpenRouter; se cambia o apaga en `Admin → Configuración` |
| **Landing** | Menús, precios, fotos y promociones en tiempo real, con mini-carrito hacia WhatsApp |
| **Administración** | Productos, inventario, recetas y costeo, mermas y gastos, reportes P&L con CSV y correo, usuarios y configuración |
| **Operación** | Alertas de fallos por correo, correo propio y respaldos cifrados en R2 con aviso por Healthchecks |

Se venden birria (tacos, quesabirrias, órdenes, birriamen y consomé), molotes, bebidas y paquetes. **La venta por kilo está desactivada.**

Pendientes conocidos: [CHECKPOINT.md](./.agents/docs/historia/CHECKPOINT.md).

## URLs de Producción

- **Landing Pública (clientes):** `https://birriaelmuneco.com` (`www` redirige 308 → apex)
- **Terminal POS PWA (personal, `noindex`):** `https://pos.birriaelmuneco.com`
- **Webmail (SnappyMail):** `https://webmail.birriaelmuneco.com`
- **Admin Correo (Stalwart v1):** `https://mail.birriaelmuneco.com/admin`
- **API Health:** `https://pos.birriaelmuneco.com/api/v1/health`

---

## Estructura del repositorio

| Carpeta | Contenido |
|---|---|
| `backend/` | API Laravel en módulos (`app/Modules`), [guía propia](./backend/README.md) |
| `frontend/` | PWA del POS |
| `landing/` | Sitio público |
| `deploy/` | Compose de producción, despliegue, respaldos y certificado de correo |
| `tests/` | E2E Playwright, carga k6, prueba del script de respaldo y scripts de manuales |
| `.agents/docs/` | Documentación, tickets y manuales por rol |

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
3. La primera vez, crea la base y carga el catálogo real (con fotos):
   ```bash
   docker compose exec pos-api php artisan migrate --seed
   docker compose exec pos-api php artisan pos:bootstrap-admin   # requiere POS_BOOTSTRAP_ADMIN_* en .env
   ```
4. Accede localmente (los dominios `*.localhost` resuelven automáticamente a `127.0.0.1`):
   - **Frontend PWA:** `http://app.pos-birria.localhost`
   - **API Health:** `http://api.pos-birria.localhost/api/v1/health`
   - **Traefik Dashboard:** `http://127.0.0.1:8080`

---

## Pruebas y Calidad

- **Script de respaldo:** `tests/deploy/backup-copias.sh`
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
