# Manual de Usuario — Gerente (`gerente`)

> **Versión:** `v1.16.0` · **Acceso POS:** `https://pos.birriaelmuneco.com` · **Webmail:** `https://webmail.birriaelmuneco.com` · Incluye **todo lo del [Manual del Cajero](./manual-cajero.md)** más las funciones operativas y de administración descritas aquí.

---

## 1. Autorizaciones con PIN
Tu PIN de supervisor autoriza:
- **Cancelaciones totales o parciales** de órdenes en curso o cobradas.
- **Movimientos manuales de efectivo** en caja (entradas o retiros).
- Define si el producto cancelado **reingresa a stock** (`reingresa_stock = true`) o si debe registrarse como merma operativa.

> Nunca compartas tu PIN personal; todas las autorizaciones quedan registradas en `auditoria.audit_logs` con tu usuario y fecha.

---

## 2. Catálogo, Precios y Galería (`Admin → Productos y Precios`)
1. **Crear / editar productos:** asigna nombre, descripción, SKU, tipo (`simple` o `combo`), precio base y tasa de IVA.
2. **Menús y horarios:** asigna un producto a uno o varios menús (ej. *Agua 1L* en menú de entre semana y fin de semana) con su `precio_menu_mxn` y orden de despliegue.
3. **Galería de imágenes:** sube múltiples fotos por platillo y marca una como **`★ Default`**. Las fotos se reflejan automáticamente en la Landing Pública (`https://birriaelmuneco.com`).

> **Venta por kilo:** `Birria 1 Kilo` y `1/2 Kilo` están desactivados; no aparecen en el POS, la landing ni el bot.

4. **Venta sugerida en WhatsApp:** en esta misma pestaña defines qué ofrece el bot cuando el cliente pulsa *Finalizar pedido* (máximo **una** sugerencia por pedido).
   - Cada regla indica *"Si el pedido lleva…"* (categoría o producto), *qué ofrecer* (solo productos simples), el mensaje y la **prioridad** (el número menor va primero).
   - En *"No ofrecer si el pedido ya incluye"* marca lo que ya trae ese complemento (ej. la Orden de 3 Quesabirrias ya incluye consomé). Una bebida en el pedido ya cubre la sugerencia de bebida.
   - No se ofrecen productos agotados ni fuera del menú vigente. Puedes **Pausar**, editar o eliminar reglas.
   - Arriba se muestra la conversión de los últimos 30 días.

5. **Publicar en Facebook (`v1.18.0`):** desde **Admin → Productos y Precios** puedes publicar avisos o promociones directamente en la Página oficial de Facebook:
   - Pulsa **Publicar en Facebook** en la cabecera del catálogo para redactar un aviso libre, o pulsa **Facebook** en la fila de cualquier producto/promoción para precargar su nombre, precio, descripción y fotografía pública (`https://`).
   - Verifica la vista previa antes de enviar. Al publicarse con éxito, el sistema limpia automáticamente la caché del feed de la Landing Pública y muestra el enlace directo al post.
   - Si el servidor aún no tiene configuradas las credenciales de Meta (`META_FACEBOOK_PAGE_ID` y `META_FACEBOOK_PAGE_TOKEN`), el modal mostrará un aviso informativo y mantendrá deshabilitado el envío.

![Administración de productos, precios, menús y galería multi-imagen](./imagenes/08-admin-productos-galeria.png)

![Venta sugerida en WhatsApp: reglas y conversión de 30 días](./imagenes/17-admin-venta-sugerida.png)

---

## 3. Inventario y Compras (`Admin → Inventario`)
1. **Alertas de stock bajo:** el panel destaca los insumos cuyo saldo está en o por debajo de su mínimo configurado.
2. **Registrar entrada por compra:**
   - Elige el insumo y la unidad/presentación comprada (ej. `kg`, `L`, `bolsa 500 g`, `caja 24 pzas`).
   - El sistema realiza la **conversión automática a unidad base SI** (`kg → g`, `L → ml`) y recalcula el **costo promedio ponderado** con precisión decimal exacta (`bcmath`).
3. **Ajustes manuales y Kardex:** consulta el historial inmutable de entradas, salidas por venta (Outbox automático cada minuto), mermas y ajustes de conteo físico.

![Panel de Inventario: insumos, alertas de stock bajo, compras SI y Kardex](./imagenes/09-admin-inventario.png)

---

## 4. Recetas y Costeo (`Admin → Recetas`)
1. Selecciona un producto de tipo **`simple`** para definir su receta base.
2. Agrega insumos y cantidades exactas por porción.
3. Configura **empaques por canal** (ej. vaso/bolsa térmica para `PARA_LLEVAR` y `WHATSAPP`).
4. Configura deltas de **insumos para modificadores** (ej. *extra queso*, *extra carne*).
5. El POS muestra el **costo teórico** y el **margen de ganancia en vivo** con base en el promedio ponderado actual de inventario.

> Los combos no llevan receta propia: al cobrarse, el sistema explota automáticamente los productos simples que lo componen y descuenta sus recetas.

![Panel de Recetas: ingredientes por porción, empaques por canal y margen en vivo](./imagenes/10-admin-recetas.png)

---

## 5. Finanzas Operativas: Mermas y Gastos (`Admin → Finanzas`)
1. **Registrar merma:**
   - **Merma de insumo:** descuenta directamente materia prima de `inventario.movimientos` (`salida_merma`).
   - **Merma de producto preparado:** explota la receta del platillo y descuenta sus ingredientes automáticamente.
   - Selecciona el motivo correspondiente para análisis de pérdidas.
2. **Registrar gasto (fijo o variable):**
   - Clasifica por categoría, tipo (`fijo` / `variable`), periodicidad y monto.
   - Si se pagó con efectivo de la caja abierta, activa la opción de **retiro de caja** para crear el movimiento atómico en `pos.caja_movimientos` y cuadrar el arqueo automáticamente (también puede registrarse directo desde **Caja → Retiro** marcando **"Registrar también como gasto en Finanzas"** con tu PIN de supervisor).
   - Los gastos vinculados a un retiro de caja conservan método de pago `EFECTIVO` para mantener la integridad con el arqueo.
   - Todas las fechas y cortes operan en hora local de México (`America/Mexico_City`), incluso después de las `18:00` hrs.

![Panel de Finanzas: registro de mermas y gastos fijos/variables](./imagenes/11-admin-finanzas.png)

---

## 6. Reportes Financieros P&L y CSV (`Admin → Reportes`)
1. Selecciona el rango de fechas a consultar.
2. Revisa el **Estado de Resultados (P&L)**:
   - Ingresos netos por ventas (desglosados por **canal** y **método de pago**).
   - Costo teórico de ventas (COGS), mermas, gastos fijos/variables y **utilidad operativa real**.
   - **Top 10 productos** más vendidos.
3. Exporta a **CSV compatible con Excel** (codificación UTF-8 con BOM y protección contra inyección de fórmulas):
   - `resumen` (P&L consolidado)
   - `ventas` (detalle de órdenes)
   - `gastos` (registro de egresos)
   - `mermas` (pérdidas operativas)
4. **Enviar reportes a tu correo de usuario:** en la tarjeta **Enviar a mi correo** dentro de **Admin → Reportes**, selecciona los CSV que deseas adjuntar (individuales o los 4 juntos) y presiona **Enviar a mi correo**.
   - El correo se envía **exclusivamente a tu correo registrado de usuario** (mostrado en solo lectura por seguridad) desde `admin@birriaelmuneco.com`, incluyendo la **tabla HTML del resumen P&L** en el cuerpo y los archivos CSV adjuntos.
   - Requiere conexión a internet (se deshabilita automáticamente en modo offline) y soporta rangos de hasta **366 días** (máximo 5 envíos/minuto por usuario).

![Dashboard de Reportes Financieros P&L, Top 10 y exportación CSV](./imagenes/12-admin-reportes-pl.png)
