# Especificación Técnica y Arquitectura: Sistema Punto de Venta (POS) PWA

## 1. Visión General del Proyecto
Sistema de Punto de Venta (POS) desarrollado como una **Progressive Web App (PWA)** con arquitectura desacoplada (*API REST*) y enfoque ***Offline-First***. Diseñado para operar de forma ininterrumpida en puntos de venta físicos incluso ante caídas de red, sincronizando transacciones automáticamente con el servidor central al restablecerse la conexión.

---

## 2. Alcance Funcional (Módulos Core)

### 2.1 Catálogo e Inventario
* Gestión integral de productos (nombre, descripción, SKU, código de barras).
* Clasificación por categorías y gestión de precios (costo, venta, impuestos aplicables).
* Control de stock en tiempo real y alertas de inventario bajo.

### 2.2 Caja y Ventas (Terminal POS)
* Interfaz optimizada para pantallas táctiles y lectores de códigos de barras (USB/Bluetooth y cámara).
* Carrito de compras ágil con cálculo automático de subtotales, impuestos y descuentos.
* Soporte para múltiples métodos de pago (efectivo, tarjeta, transferencia, pagos mixtos).
* Generación e impresión de tickets/comprobantes (soporte para impresoras térmicas).

### 2.3 Control de Turnos (Cortes de Caja)
* Apertura y cierre de caja por usuario/terminal con fondo inicial.
* Registro de movimientos de efectivo (entradas/retiros de caja).
* Arqueo final con comparativa entre efectivo esperado y contado.

### 2.4 Usuarios y Roles (RBAC)
* Gestión de empleados y asignación de perfiles con permisos granulares:
  * **Administrador:** Acceso total a configuración, reportes, usuarios y catálogo.
  * **Gerente / Supervisor:** Autorización de cancelaciones, devoluciones y ajustes de inventario.
  * **Cajero:** Operación de terminal POS, apertura/cierre de su propio turno y consulta básica.

### 2.5 Clientes y Reportes
* Directorio de clientes para historial de compras y facturación.
* Reportes de ventas por rango de fechas, cajero, método de pago y productos más vendidos.

---

## 3. Arquitectura del Sistema (*Offline-First*)

1. **Cliente (PWA):** Descarga los recursos estáticos y sincroniza el catálogo de productos hacia el almacenamiento local del navegador (**IndexedDB**). Las ventas se registran localmente primero para garantizar respuesta instantánea.
2. **Capa de Transporte (HTTPS):** Comunicación segura mediante peticiones REST JSON autenticadas con tokens Bearer.
3. **Servidor (API REST):** Valida la integridad de cada transacción, descuenta el inventario maestro, previene duplicados mediante identificadores únicos (UUID) y consolida la información para reportes.

---

## 4. Stack Tecnológico Completo

### 4.1 Backend (API REST)
* **Framework:** Laravel 11 / 12 (configurado exclusivamente en modo API).
* **Servidor de Aplicación:** FrankenPHP (con Laravel Octane para baja latencia).
* **Autenticación y Autorización:** Laravel Sanctum (tokens por terminal/usuario) + Spatie Laravel-Permission (roles y permisos).
* **Base de Datos Principal:** PostgreSQL 16 (integridad transaccional ACID).
* **Caché y Colas:** Redis 7 (procesamiento asíncrono de notificaciones, recibos y tareas pesadas).

### 4.2 Frontend (PWA Terminal)
* **Framework UI:** Vue 3 (con Pinia) o React (con Zustand / TanStack Query), empaquetado con **Vite**.
* **Motor PWA:** `vite-plugin-pwa` (Workbox para gestión de caché y *Service Worker*).
* **Base de Datos Local:** Dexie.js (wrapper sobre IndexedDB para catálogo offline y cola de sincronización).
* **Estilos y Hardware:** Tailwind CSS + Web APIs (impresión térmica vía `@media print` / WebUSB y lectura de códigos).

---

## 5. Infraestructura y Despliegue (VPS + Docker + Traefik)

Toda la solución se despliega en un VPS Linux mediante **Docker Compose**, utilizando **Traefik** como *Reverse Proxy* y gestor automático de certificados SSL/TLS (Let's Encrypt), requisito obligatorio para el funcionamiento de *Service Workers*.

### 5.1 Mapa de Servicios (`docker-compose.yml`)

| Contenedor / Servicio | Imagen / Base | Puerto Interno | Responsabilidad |
| :--- | :--- | :--- | :--- |
| **`traefik`** | `traefik:v3.2` | `80`, `443` (Expuestos) | Enrutamiento por dominio/subdominio, redirección HTTPS y renovación SSL. |
| **`pos-frontend`** | `nginx:alpine` | `80` | Sirve los archivos estáticos compilados (`dist/`) de la PWA (`tudominio.com`). |
| **`pos-api`** | `dunglas/frankenphp` | `8000` | Ejecuta la API REST de Laravel (`api.tudominio.com`). |
| **`pos-worker`** | *(Misma imagen API)* | N/A | Procesa trabajos en cola (`php artisan queue:work`). |
| **`pos-db`** | `postgres:16-alpine` | `5432` | Persistencia relacional de productos, ventas, usuarios y cortes. |
| **`pos-redis`** | `redis:7-alpine` | `6379` | Almacenamiento en memoria para colas y caché. |

### 5.2 Reglas Clave de Configuración en Producción
* **Aislamiento de Red:** Solo `traefik` expone puertos al exterior; el resto de servicios se comunican mediante una red interna de Docker (`pwa-network`).
* **Caché del Service Worker:** Nginx debe servir `sw.js` e `index.html` con encabezados `Cache-Control: no-cache` para asegurar actualizaciones inmediatas en las terminales.
* **Proxies de Confianza:** Configurar `TrustProxies` en Laravel para interpretar correctamente las cabeceras HTTPS reenviadas por Traefik.
* **CORS:** Autorizar explícitamente el origen del frontend (`https://tudominio.com`) en `config/cors.php`.

---

## 6. Flujo de Sincronización Offline

1. **Inicio de Jornada:** Al iniciar sesión con conexión, la PWA descarga o actualiza el catálogo de productos en **IndexedDB**.
2. **Registro de Venta:** Cada venta generada en caja recibe un **UUID v4** único en el cliente, se almacena en la tabla local `pending_sales` y se imprime el ticket al instante.
3. **Sincronización en Segundo Plano:** Un proceso (*Background Sync* o listener de red `online`) envía las ventas pendientes a `POST /api/v1/sales`.
4. **Idempotencia en Backend:** Laravel verifica el UUID recibido; si ya fue procesado anteriormente, devuelve éxito sin duplicar el registro ni descontar stock dos veces.
