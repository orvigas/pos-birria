# Manual de Usuario — Gerente (`gerente`)

> **Versión:** `v1.26.0` · **Acceso POS:** `https://pos.birriaelmuneco.com` · **Webmail:** `https://webmail.birriaelmuneco.com` · Incluye **todo lo del [Manual del Cajero](./manual-cajero.md)** más las funciones operativas y de administración descritas aquí.

---

## 1. Autorizaciones con PIN
Tu PIN de supervisor autoriza:
- **Cancelaciones** de órdenes en curso o cobradas.
- **Precio libre** (`Pedido Especial`) y **envío manual** (`Envío a domicilio`) capturados por un cajero. Requiere conexión. Con tu sesión no se te pide PIN.
- **Descartar una venta offline rechazada** (motivo obligatorio; queda en la bitácora con quién autorizó).
- **Movimientos manuales de efectivo** en caja (entradas o retiros).
- Define si el producto cancelado **reingresa a stock** (`reingresa_stock = true`) o si debe registrarse como merma operativa.

> Nunca compartas tu PIN personal; todas las autorizaciones quedan registradas en `auditoria.audit_logs` con tu usuario y fecha.

### Ventas offline que dependen de ti
- Si una venta guardada sin conexión fue rechazada porque **pide PIN de supervisor**, no se descarta: **inicia sesión en ese dispositivo** y en `Órdenes` pulsa **`Sync offline`**.
- Las ventas en cola **se envían solas** con la sesión que esté abierta. Si una lleva precio libre, la capturaste tú y en ese momento hay un cajero en el dispositivo, se rechaza por PIN: inicia sesión y pulsa **`Sync offline`**.
- Para los demás rechazos, el orden es **descartar y luego recapturar**, y solo si el dinero se recibió. El aviso de recaptura se pierde al recargar.
- Antes del cierre, revisa que ningún dispositivo tenga ventas sin sincronizar (el bloqueo solo ve el equipo donde se cierra) y que no queden órdenes `ABIERTA` o `EN_COCINA`.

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

5. **Publicar y programar en Facebook (`v1.18.0` / `v1.19.0`):** desde **Admin → Productos y Precios** puedes publicar o programar avisos y promociones directamente en la Página oficial de Facebook:
   - Al crear o editar un producto/combo, pulsa **Guardar y Publicar en Facebook** (o el botón **Facebook** en su fila) para precargar nombre, precio, descripción y fotografía pública (`https://`).
   - Activa **Programar publicación** para agendar fecha/hora entre **+10 minutos y +30 días** (usa flujo oficial de 2 pasos de Meta Graph API v26.0 con cola Redis) y pulsa **Insertar disclaimer Meta** cuando publiques dinámicas/sorteos.
   - Consulta el historial reciente de publicaciones/programaciones y sus estados (`pendiente`, `programada`, `publicada`, `error`).

6. **Campañas, Club Birriero y Referidos (`Admin → Campañas`, `v1.19.0`):**
   - Gestiona las campañas activas (`Club Birriero`, `Referidos`, `Dinámica Facebook`), ajustando producto regalo, vigencia y consumo mínimo diferenciado para **entre semana** (`$100`) y **fin de semana** (`$135`).
   - Usa **Emitir cupón manual** para entregar un código único de un solo uso al ganador de una dinámica *"Comenta tu favorito"* en Facebook.
   - Los clientes en WhatsApp pueden escribir **`CLUB`**, **`REFERIDO`** o **`MIS CUPONES`** (respuestas ultracompactas de 1 mensaje).
   - En **Catálogo**, el canje de cupones funciona **exclusivamente en línea**; el backend agrega el producto regalo como ítem real (descontando receta en inventario) y refleja `ventas_brutas_mxn` vs `descuentos_mxn` en Finanzas/P&L.

![Administración de productos, precios, menús y galería multi-imagen](./imagenes/08-admin-productos-galeria.png)

![Venta sugerida en WhatsApp: reglas y conversión de 30 días](./imagenes/17-admin-venta-sugerida.png)

### Combos: el extra se calcula solo (`Admin → Combos`)
- Cada grupo de molotes tiene un **precio incluido** ($30). El cliente paga la diferencia: un molote de $35 suma $5 y uno de $36 suma $6; uno más barato no descuenta.
- Si **subes el precio de los molotes normales**, sube también el precio incluido; si no, todos empezarían a cobrar extra.
- Dejar el campo vacío usa el extra capturado a mano (así funcionan las bebidas: Refresco +$8).
- Para que un producto nuevo aparezca en un combo, márcalo en **Opción en combos** al crearlo o editarlo; ahí mismo ves el extra que cobrará. En bebidas, un producto nuevo entra **sin extra**.

![Casilla «Opción en combos» con el extra que cobrará el producto](./imagenes/08b-admin-producto-combos.png)

![Admin → Combos: precio incluido por grupo](./imagenes/08c-admin-combos.png)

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
   - Un gasto pagado con la caja (y cualquier retiro) **no puede superar el efectivo esperado** del turno; las propinas en efectivo no cuentan.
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
