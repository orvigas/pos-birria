# Intención Principal del Proyecto y Alcance Modular

## 1. Intención Principal

Construir un **Sistema de Punto de Venta (POS) PWA** robusto, modular e independiente para **Birriería El Muñeco**, diseñado desde cero para operar sin interrupciones en punto de venta físico (*Offline-First*) sobre infraestructura propia (**VPS + Docker + Traefik**).

### Principio Rector: Todo gira en torno a Productos y POS
1. **`catalogo.productos` es la entidad central del negocio:** Cada ítem vendible es un producto atómico (`1 producto = 1 fila`, sin tabla compleja de variantes; por ejemplo, `Agua 1L` y `Agua 1/2L` son productos independientes para agilizar el POS táctil y permitir recetas 1:1 en fases posteriores).
2. **`pos` es el eje de movimiento:** Toda salida comercial, comanda, cobro, cancelación y futuro descuento de materia prima nace de las operaciones del POS.
3. **Independencia modular:** Cada módulo vive en su propio esquema de base de datos y contexto de aplicación, comunicándose mediante contratos claros y eventos (*Transactional Outbox*), sin que el núcleo inicial dependa de módulos futuros.

---

## 2. Alcance por Fases

### Fase 1 — Núcleo Operativo Obligatorio (MVP de Producción)
Únicamente **4 módulos activos e independientes** para salir a operar ventas lo antes posible:

1. **Catálogo de Productos (`catalogo`):**
   - **Horarios** (`horarios`, `horario_dias`): ej. *Fin de semana (8:00–15:00)*, *Martes a Viernes*.
   - **Menús** (`menus`, `horario_menus`): menús asociados a uno o varios horarios sin duplicar productos.
   - **Categorías** (`categorias`, `producto_categorias`): ej. *Alimentos, Bebidas, Promociones, Extras*.
   - **Productos** (`productos`, `menu_productos`, `combo_items`, `combo_grupos`, `modificadores`, `imagenes`, `producto_imagenes`): precios base o por menú, combos fijos/elegibles, modificadores, galería multi-imagen con default y Landing Pública Dinámica (`birriaelmuneco.com`).
2. **Usuarios y Seguridad (`seguridad`):**
   - Roles granulares (**Administrador**, **Gerente/Supervisor**, **Cajero/Operador**), permisos, autenticación por token (Sanctum) y **PIN de autorización hasheado** para cancelaciones y acciones sensibles.
3. **Terminal POS y Caja (`pos`):**
   - Apertura/cierre de turno por terminal, movimientos de efectivo (entradas/retiros), arqueo.
   - Generación de comandas/órdenes (`MESA`, `PARA_LLEVAR`, `WHATSAPP`), soporte de **pagos mixtos** (efectivo con cálculo de cambio, tarjeta, transferencia), **cancelaciones totales o parciales** auditadas con motivo y PIN, e impresión térmica (Bluetooth BLE, WebSerial y `@media print`).
4. **Logs y Auditoría (`auditoria`):**
   - Trazabilidad completa por `correlation_id` de inicio a fin (usuario, rol, módulo, acción, paso, estado y payload JSONB).

> **Nota de arranque:** La Fase 1 inicia con base limpia (solo catálogos mínimos de sistema: roles, permisos, métodos de pago, canales, estados de orden y motivos de cancelación). Los seeders de productos se cargarán posteriormente.

---

### Fase 2 — Recetas e Inventario de Materia Prima (Enchufable)
Se acopla al núcleo de Fase 1 escuchando el evento `pos.orden.cobrada` sin modificar la lógica del POS:

- **Inventario (`inventario`):** Materia prima e insumos agrupados por categorías (*Ingrediente, Topping, Aditivo, Embalaje, Bebida*), unidades de medida, conversiones globales (SI) y presentaciones específicas por insumo (`Bolsa 500 g`, `Caja 24 pzas`), proveedores, costos y ledger de movimientos (`saldos` + `movimientos` + puente 5FN `movimiento_origen_pos`).
- **Recetas (`recetas`):** Composición exacta de cada producto (`receta_items` con ingredientes y cantidades), empaque condicional por canal de venta (`receta_empaque_canal`) y delta de insumos para modificadores (`modificador_insumos`).

---

### Fase 3 — Finanzas Operativas: Mermas y Gastos (Enchufable)
- **Mermas (`finanzas.mermas`):** Mermas de materia prima (`merma_insumos`) o de producto preparado (`merma_productos`, que descuenta ingredientes vía `recetas`).
- **Gastos Fijos y Variables (`finanzas.gastos`):** Clasificación normalizada por categoría, tipo (*Fijo / Variable*) y periodicidad, con puente `gasto_caja_movimientos` cuando se pagan desde efectivo de caja.
- **Reportes y KPIs:** Punto de equilibrio, P&L y rentabilidad real por producto (cruzando ventas de `pos` con costo de `recetas`, `mermas` y `gastos`).
