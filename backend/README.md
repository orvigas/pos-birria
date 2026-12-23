# Backend — `pos-birria`

API REST del POS de Birriería El Muñeco: **Laravel 13 + PHP 8.4 + FrankenPHP (Octane)**, **PostgreSQL 16** en 5FN y **Redis 7**. Sirve a la PWA (`frontend/`), a la landing (`landing/`) y al bot de WhatsApp.

Todo se ejecuta en Docker: no necesitas PHP ni Composer en tu equipo. La documentación completa está en [`.agents/docs`](../.agents/docs/README.md).

## Estructura

El código es un monolito modular en `app/Modules/<Modulo>`, con esquemas de PostgreSQL separados:

| Módulo | Responsabilidad |
|---|---|
| `Seguridad` | Usuarios, roles, PIN, terminales y Web Push |
| `Catalogo` | Horarios, menús, categorías, productos, imágenes, sinónimos y venta sugerida |
| `Configuracion` | Secciones y parámetros dinámicos |
| `Pos` | Turnos de caja, órdenes, pagos, cancelaciones y Outbox |
| `WhatsApp` | Bot con Meta Cloud API, comprensión de mensajes (PHP e IA opcional), paso a humano y cotización de envíos |
| `Sistema` | Alertas de fallos críticos |
| `Auditoria` | `audit_logs` y `correlation_id` |
| `Recetas`, `Inventario` | Fase 2 |
| `Finanzas` | Fase 3 |

Los módulos de Fase 1 nunca dependen de Fase 2 o 3; se comunican mediante `pos.outbox_events`. Detalles en [módulos e independencia](../.agents/docs/arquitectura/modulos-e-independencia.md) y [modelo 5FN](../.agents/docs/base-de-datos/modelo-5fn.md).

## Desarrollo local

Desde la raíz del repositorio:

```bash
cp .env.example .env          # solo la primera vez
docker compose up -d --build
docker compose exec pos-api php artisan migrate --seed
```

- API: `http://api.pos-birria.localhost/api/v1`
- El código va dentro de la imagen: tras un cambio, reconstruye con `docker compose up -d --build pos-api pos-worker`.

## Pruebas y calidad

Las pruebas usan PostgreSQL real (base `pos_birria_test`) y requieren la imagen de pruebas, que incluye las dependencias de desarrollo y `pcov`. La imagen de `pos-api` es de producción y no sirve para esto.

Desde la raíz, con el stack levantado:

```bash
# Crear o actualizar la imagen de pruebas (después de `docker compose build`)
docker build -t pos-birria-pos-api-test -f backend/Dockerfile.test backend

# Atajo para ejecutar comandos con tu código actual
run() { docker run --rm --network pos-birria_internal-network -v "$PWD/backend:/app" -w /app -e APP_ENV=testing pos-birria-pos-api-test "$@"; }

run php artisan test
run php artisan test --filter=ConfiguracionApiTest
run ./vendor/bin/pint --test
run ./vendor/bin/phpstan analyse --memory-limit=1G
```

El CI ejecuta las mismas tres comprobaciones en cada push a `develop` y `main`.

## Comandos propios

| Comando | Uso |
|---|---|
| `pos:bootstrap-admin` | Crea el primer administrador |
| `pos:vapid-keys` | Genera las llaves de Web Push |
| `pos:procesar-outbox-inventario` | Descuenta inventario desde el Outbox (programado cada minuto) |
| `pos:purgar-comprobantes` | Elimina comprobantes vencidos (programado cada semana) |
| `pos:expirar-ordenes-whatsapp` | Cancela órdenes sin pago vencidas (cada minuto) |
| `pos:cerrar-handoffs-expirados` | Cierra chats humanos inactivos (cada 5 minutos) |
| `pos:resetear-agotados` | Reactiva los productos "86" (diario 05:00) |

## Reglas al contribuir

- **Octane:** no guardes estado por request en singletons ni propiedades estáticas.
- **Transacciones:** cobros, cancelaciones y movimientos de caja van en `DB::transaction()`.
- **Idempotencia:** las órdenes del POS usan `client_uuid`.
- **Dinero:** nunca `float`; usa `NUMERIC(12,2)` y `bcmath`.
- **Base de datos:** el esquema está en una sola migración (`esquema_inicial`); cada cambio va en una migración nueva. Después regenera `database/schema/columnas-phpstan.sql` (una prueba falla si se desactualiza).
- **Seeder:** `DatabaseSeeder` carga `database/seeders/datos.json` y solo llena tablas vacías. Un dato nuevo para producción se agrega con una migración. `POS_SEED_CATALOGO=false` omite el catálogo (así corren las pruebas).
- **Flujo:** cada cambio funcional parte de un ticket y una rama `feat/TKT-XXX-slug` desde `develop` (ver [`AGENTS.md`](../AGENTS.md)).
