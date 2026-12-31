# Manuales de Usuario y Operación — `pos-birria`

Guías operativas activas de **Birriería El Muñeco POS PWA** (`v1.24.0`):

## Manuales de Usuario por Rol
- **[Manual del Cajero (`cajero`)](./manual-cajero.md):** Inicio de sesión, alertas push/sonoras, apertura/cierre de turno (incluyendo cierre anticipado), retiros de caja vinculados a Finanzas, PIN de supervisor para precio libre y envío manual, ventas offline rechazadas, catálogo agrupado por menú, cobro mixto, operación offline, validación de comprobantes WhatsApp, impresión térmica 58mm/80mm y correo corporativo.
- **[Manual del Repartidor (`repartidor`)](./manual-repartidor.md):** Vista directa de entregas a domicilio, estados de disponibilidad (`Disponible`, `En ruta`, `En pausa`, `Fuera de turno`), asignación equitativa, ETA dinámico, Abrir en Maps y seguimiento GPS (`PWA` + `Traccar Client`).
- **[Manual del Gerente (`gerente`)](./manual-gerente.md):** Todo lo de caja + autorizaciones con PIN, productos/precios/galería, inventario y compras con conversión SI, recetas y costeo, mermas/gastos, reportes financieros P&L con exportación CSV/correo y mapa en vivo de reparto.
- **[Manual del Administrador (`administrador`)](./manual-administrador.md):** Todo lo anterior + gestión de usuarios/múltiples roles/PIN, configuración dinámica por bloques, horarios y excepciones de calendario, correo corporativo (`Stalwart v1` + `SnappyMail`) y operación de producción.

## Guías Técnicas y de Operación
- **Operación y Despliegue en Producción (VPS):** [despliegue-produccion.md](../devops/despliegue-produccion.md) — configuración `/opt/pos-birria`, stack de correo (`--profile mail`), `schedule:run`, CI/CD, respaldos offsite (`age` + R2) y rollback.
- **Checkpoint y Continuidad:** [CHECKPOINT.md](../historia/CHECKPOINT.md) — estado actual en producción y pendientes.
- **Acceso a Producción:**
  - **Landing Pública (clientes):** `https://birriaelmuneco.com` (menús expandibles en tiempo real, galería de fotos por platillo, promociones y mini-carrito hacia WhatsApp).
  - **Terminal POS (personal):** `https://pos.birriaelmuneco.com` (`noindex, nofollow`, instalable como PWA Offline-First con Web Push VAPID e iconos `@lucide/vue`).
  - **Webmail Corporativo (personal):** `https://webmail.birriaelmuneco.com` (`SnappyMail`).
  - **Admin Correo (solo Administrador):** `https://mail.birriaelmuneco.com/admin` (`Stalwart v1`).
  - **Contacto del negocio (teléfono y WhatsApp):** `+52 735 159 9988`
  - **Bot WhatsApp:** `+52 1 735 278 2306` (flujo rápido 3–5 pasos, envío a domicilio con GPS/distancia y prepago por depósito/transferencia).

## Flujo Operativo Rápido por Rol
- **Cajero (`cajero`):**
  1. Iniciar sesión en `CAJA-01` y activar **`🔔 Alertas`** (sonido + notificaciones Push).
  2. **Caja:** abrir turno seleccionando el horario vigente y el fondo inicial.
  3. **Catálogo:** el POS preselecciona automáticamente el menú vigente del turno (puedes cambiar a **Todos los menús** o a otro menú con 1 toque, y combinar con **Alimentos / Bebidas / Promociones / Extras** y búsqueda; bebidas compartidas como agua/refresco aparecen en cada menú al que pertenecen). Armar comanda con productos, modificadores, combos o `SYS-CUSTOM`; cobrar con pagos mixtos o guardar comanda abierta (opera 100% offline en Dexie).
  4. **Órdenes:** revisar pedidos de WhatsApp (`PENDIENTE_PAGO` → abrir visor de comprobante → validar en app bancaria → confirmar pago con tiempo de espera sugerido de 15–20 min y aviso automático por WhatsApp, o rechazar con motivo), abrir ubicación de entrega en **"📍 Abrir en Maps"**, imprimir tickets térmicos **58mm** (perfil por defecto) u **80mm** (configurable en el panel de impresora) y solicitar cancelaciones con PIN de supervisor.
  5. **Caja:** verificar aviso de pagos pendientes, realizar arqueo y cerrar turno.
- **Gerente (`gerente`):** Todo lo anterior + autorizar cancelaciones/movimientos de caja con su PIN + pestaña **Admin → Productos y Precios** (alta/edición de precios, descripciones, menús y galería de fotos con marca `★ Default`) + **Admin → 📦 Inventario** (insumos, alertas de stock bajo, compras con conversión automática `kg→g`/`L→ml` y promedio ponderado, ajustes y Kardex) + **Admin → 📖 Recetas** (recetas por producto `simple` con costo y margen en vivo, empaques por canal e insumos de modificadores) + **Admin → 💸 Finanzas** (mermas de insumo/producto con descuento automático de inventario y gastos fijos/variables con retiro opcional de caja abierta) + **Admin → 📊 Reportes** (estado de resultados P&L, ventas por canal/método de pago, Top 10 productos y exportación CSV compatible con Excel).
- **Administrador (`administrador`):** Todo lo anterior + pestaña **Admin → Usuarios y PIN** (alta/edición de usuarios, roles y rotación de contraseñas/PINs) + **Admin → ⚙️ Configuración** (datos del negocio, coordenadas GPS, tarifas de envío, toggle `Ofrecer envíos a domicilio` y cuenta bancaria para depósitos/transferencias).
