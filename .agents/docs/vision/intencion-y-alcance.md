# Intención Principal del Proyecto y Alcance Modular

## 1. Intención Principal

Construir un **Sistema de Punto de Venta (POS) PWA** robusto, modular e independiente para **Birriería El Muñeco**, diseñado desde cero para operar sin interrupciones en punto de venta físico (*Offline-First*) sobre infraestructura propia (**VPS + Docker + Traefik**).

### Principio Rector: Todo gira en torno a Productos y POS
1. **`catalogo.productos` es la entidad central del negocio:** Cada ítem vendible es un producto atómico (`1 producto = 1 fila`, sin tabla compleja de variantes; por ejemplo, `Agua 1L` y `Agua 1/2L` son productos independientes para agilizar el POS táctil y permitir recetas 1:1 en fases posteriores).
2. **`pos` es el eje de movimiento:** Toda salida comercial, comanda, cobro, cancelación y futuro descuento de materia prima nace de las operaciones del POS.
3. **Independencia modular:** Cada módulo vive en su propio esquema de base de datos y contexto de aplicación, comunicándose mediante contratos claros y eventos (*Transactional Outbox*), sin que el núcleo inicial dependa de módulos futuros.

---

## 2. Alcance por Fases

### Fase 1 — Núcleo Operativo Obligatorio (MVP en Producción `v0.1.0`–`v0.2.0`)
Únicamente **4 módulos activos e independientes** para operar ventas sin interrupciones:

1. **Catálogo de Productos (`catalogo`):**
   - **Horarios** (`horarios`, `horario_dias`): ej. *Fin de semana (8:30–15:00)*, *Martes a Viernes*.
   - **Menús** (`menus`, `horario_menus`): menús asociados a uno o varios horarios sin duplicar productos (productos compartidos como agua/refresco aparecen en cada menú con su `precio_menu_mxn` y `menu_id` propios).
   - **Categorías** (`categorias`, `producto_categorias`): ej. *Alimentos, Bebidas, Promociones, Extras*.
   - **Productos** (`productos`, `menu_productos`, `combo_items`, `combo_grupos`, `modificadores`, `imagenes`, `producto_imagenes`): precios base o por menú, combos fijos/elegibles, modificadores, galería multi-imagen con default y Landing Pública Dinámica (`birriaelmuneco.com`).
2. **Usuarios y Seguridad (`seguridad`):**
   - Roles granulares (**Administrador**, **Gerente/Supervisor**, **Cajero/Operador**), permisos, autenticación por token (Sanctum), suscripciones Web Push VAPID (`push_subscriptions`) y **PIN de autorización hasheado** para cancelaciones y acciones sensibles.
3. **Terminal POS y Caja (`pos`):**
   - Apertura/cierre de turno por terminal, movimientos de efectivo (entradas/retiros), arqueo con aviso de pagos pendientes.
   - Catálogo POS táctil agrupado y filtrable por **Menú** (con preselección por turno/horario vigente) + Categoría + Búsqueda.
   - Generación de comandas/órdenes (`MESA`, `PARA_LLEVAR`, `WHATSAPP`), soporte de **pagos mixtos**, **cancelaciones totales o parciales** auditadas con motivo y PIN, e impresión térmica configurable **58mm** (rasgado manual `ESC d 4`) y **80mm** (WebSerial ESC/POS y `@media print`).
4. **Logs y Auditoría (`auditoria`):**
   - Trazabilidad completa inmutable por `correlation_id` de inicio a fin (usuario, rol, módulo, acción, paso, estado, diffs JSONB y payload).

---

### Fase 1.5 — Canal Digital WhatsApp, Prepago y Configuración Dinámica (En Producción `v0.3.0`–`v0.6.0`)
- **Bot WhatsApp Meta Cloud API (`whatsapp`):** flujo rápido de 3–5 pasos sin IA (`QuickOrderParser`), menú numerado del turno abierto en `CAJA-01`, ubicación GPS nativa (`location_request_message`) o dirección escrita, cálculo de distancia y tarifa de envío en Cuautla (0–8 km en tramos de 2 km: \$20 / \$35 / \$50 / \$70 MXN, 100% gratuito sin tarjeta), toggle `bot.envios_activos`, prepago obligatorio por depósito/transferencia con comprobante privado (`pos-private`, detección SHA-256 de duplicados), validación manual en `OrdenesView.vue`, ETA dinámico (15–20 min base) y notificación automática al cliente.
- **Alertas 100% Open Source para Cajeros:** polling condicional (`ETag`/`304`), timbre Web Audio y Web Push nativo VAPID (`minishlink/web-push` + `sw.ts`).
- **Configuración Dinámica 5FN (`configuracion`):** secciones y parámetros tipados en BD con caché Redis Octane-safe y panel dinámico por bloques en `Admin → ⚙️ Configuración` que alimenta Landing, POS, tickets, envíos y Bot sin valores hardcodeados.

---

### Fase 2 — Recetas e Inventario de Materia Prima (En Producción `v0.6.0`–`v0.7.0`)
Se acopla al núcleo de Fase 1 consumiendo `pos.outbox_events` (`pos.orden.cobrada`, `pos.orden.cancelada`, `pos.orden_item.cancelado`) sin modificar la lógica del POS:

- **Inventario (`inventario` — `TKT-F2-01`):** Materia prima e insumos agrupados por categorías (*Ingrediente, Topping, Aditivo, Embalaje, Bebida*), unidades de medida, conversiones globales (SI) y presentaciones específicas por insumo (`Bolsa 500 g`, `Caja 24 pzas`), proveedores, costos y ledger inmutable de movimientos (`saldos` + `movimientos` + puente idempotente 5FN `movimiento_origen_pos`).
- **Recetas (`recetas` — `TKT-F2-02`):** Composición exacta de cada producto `simple` (`recetas`, `receta_items`), empaque condicional por canal de venta (`receta_empaque_canal` con precedencia de empaque para combos), delta de insumos para modificadores (`modificador_insumos`) y consumidor programado `pos:procesar-outbox-inventario` (`FOR UPDATE SKIP LOCKED`, `bcmath`, reversos solo cuando `reingresa_stock = true`).
- **API y UI Operativa (`TKT-F2-03`):** API RESTful HATEOAS paginada y vistas administrativas `📦 Inventario` y `📖 Recetas` en el POS.

---

### Fase 3 — Finanzas Operativas: Mermas, Gastos y Reportes (En Producción `v0.8.0`–`v1.0.0`)
- **Mermas (`finanzas.mermas`):** Mermas de materia prima (`merma_insumos`) o de producto preparado (`merma_productos`, que descuenta ingredientes vía `recetas`).
- **Gastos Fijos y Variables (`finanzas.gastos`):** Clasificación normalizada por categoría, tipo (*Fijo / Variable*) y periodicidad, con puente `gasto_caja_movimientos` cuando se pagan desde efectivo de caja.
- **Reportes y KPIs (`TKT-F3-02`):** Dashboard financiero P&L exacto con `bcmath`, ventas por canal/método de pago, Top 10 productos y exportación CSV UTF-8 BOM.

---

## Evolución posterior (`v1.1.0` → `v1.12.0`)
- Asistente de ayuda en el POS, impresión Bluetooth en Android, correo propio, alertas de fallos y reportes por correo.
- Bot de WhatsApp: "86 Agotado", paso a una persona, estados de cocina, venta sugerida, sinónimos, extras y notas, y una capa de **IA opcional** para lo que no entiende (el flujo sin IA sigue siendo la base).
- Fuera de alcance por decisión del negocio: alérgenos, lectura automática de comprobantes (OCR) y notas de voz.
- La venta por kilo no se ofrece actualmente.
