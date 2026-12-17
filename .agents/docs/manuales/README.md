# Manuales de Usuario y Operación — `pos-birria`

Guías operativas activas de **Birriería El Muñeco POS PWA** (`v0.2.0` en producción):

## Guías Disponibles
- **Operación y Despliegue en Producción (VPS):** [despliegue-produccion.md](../devops/despliegue-produccion.md) — desmantelamiento, configuración `/opt/pos-birria`, CI/CD, respaldos offsite (`age` + R2) y rollback.
- **Acceso a Producción:**
  - **Landing Pública (clientes):** `https://birriaelmuneco.com` (menús expandibles en tiempo real, galería de fotos por platillo, promociones y pedidos por WhatsApp).
  - **Terminal POS (personal):** `https://pos.birriaelmuneco.com` (`noindex, nofollow`, instalable como PWA Offline-First).

## Flujo Operativo Rápido por Rol
- **Cajero (`cajero`):** Iniciar sesión en `CAJA-01` → **Caja** (abrir turno con fondo inicial) → **Catálogo** (armar comanda con productos, modificadores, combos o `SYS-CUSTOM`; cobrar ahora con pagos mixtos o guardar comanda abierta; funciona offline en Dexie) → **Órdenes** (cobrar comandas abiertas, imprimir ticket 80mm / ESC-POS, solicitar cancelación con PIN de supervisor) → **Caja** (arqueo y cierre de turno).
- **Gerente (`gerente`):** Todo lo anterior + autorizar cancelaciones/movimientos de caja con su PIN + pestaña **Admin → Productos y Precios** (alta/edición de precios, descripciones, menús y galería de fotos con marca `★ Default`).
- **Administrador (`administrador`):** Todo lo anterior + pestaña **Admin → Usuarios y PIN** (alta/edición de usuarios, roles y rotación de contraseñas/PINs).
