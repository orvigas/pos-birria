# Stack Tecnológico e Infraestructura (VPS + Docker + Traefik)

## 1. Stack Tecnológico Oficial

### Backend (API REST)
- **Framework:** **Laravel 11 / 12** en modo API exclusiva.
- **Servidor de Aplicación:** **FrankenPHP** con **Laravel Octane** (baja latencia; sin estado mutable en singletons).
- **Autenticación y RBAC:** **Laravel Sanctum** (tokens por usuario/terminal) + **Spatie Laravel-Permission**.
- **Base de Datos:** **PostgreSQL 16** (esquemas modulares en 5FN e integridad ACID).
- **Caché y Colas:** **Redis 7** (procesamiento de eventos *Outbox*, colas en segundo plano y caché).

### Frontend (SPA PWA *Offline-First*)
- **Framework UI:** **Vue 3** (Composition API + `<script setup>`) con **TypeScript**.
- **Estado:** **Pinia** (stores por dominio: auth, caja, catálogo, carrito/comandas, sync).
- **Estilos:** **Tailwind CSS** (identidad Birriería El Muñeco: guinda `#650e0e`/`#490808` y ámbar dorado `#f59e0b`/`#fbbf24`, contraste WCAG AA).
- **Empaquetado y PWA:** **Vite** + **`vite-plugin-pwa` (Workbox)**.
- **Persistencia Offline:** **Dexie.js** sobre **IndexedDB** (`catalog`, `pending_sales`, `active_shift`).
- **Impresión Térmica:** Servicio desacoplado multi-protocolo (Web Bluetooth ESC/POS CP850, WebSerial y `@media print` 58 mm / 80 mm).

---

## 2. Infraestructura en Producción (`docker-compose.yml`)

Despliegue en un **VPS Linux** administrado con Docker Compose y **Traefik v3.2** como *Reverse Proxy* y gestor automático de certificados TLS (**Let's Encrypt**, requisito obligatorio para Service Workers, Web Bluetooth y WebSerial).

| Servicio | Imagen | Red / Puertos | Responsabilidad |
|---|---|---|---|
| `traefik` | `traefik:v3.2` | `80`, `443` públicos + `pwa-network` | Enrutamiento HTTPS (`app.tudominio.com`, `api.tudominio.com`) y TLS automático. |
| `pos-frontend` | `nginx:alpine` | `pwa-network` (`80` interno) | Sirve el build estático de Vue 3 (`dist/`). Sirve `index.html` y `sw.js` con `Cache-Control: no-cache`. |
| `pos-api` | `dunglas/frankenphp` | `pwa-network` (`8000` interno) | API REST Laravel + Octane. Configurado con `TrustProxies` y `CORS`. |
| `pos-worker` | Misma imagen `pos-api` | `pwa-network` | Ejecuta `php artisan queue:work` (Outbox, logs, futuros descuentos de inventario). |
| `pos-db` | `postgres:16-alpine` | `pwa-network` (`5432` interno) | Base de datos PostgreSQL 16 con volumen persistente. |
| `pos-redis` | `redis:7-alpine` | `pwa-network` (`6379` interno) | Colas de trabajo y caché. |

---

## 3. Reglas Críticas de Producción
1. **Aislamiento de Red:** Solo `traefik` expone puertos al exterior (`80`/`443`); PostgreSQL y Redis nunca se exponen públicamente.
2. **Concurrencia en Octane:** Prohibido almacenar estado de usuario/request en propiedades estáticas o singletons de PHP.
3. **Respaldo de BD:** Cron automático diario con `pg_dump` comprimido y política de retención fuera del contenedor.
