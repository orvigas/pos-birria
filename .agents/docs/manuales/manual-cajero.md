# Manual de Usuario — Cajero (`cajero`)

> **Versión:** `v1.25.0` · **Acceso POS:** `https://pos.birriaelmuneco.com` · **Webmail:** `https://webmail.birriaelmuneco.com` · **Soporte interactivo:** botón **`? Ayuda`** en la esquina inferior derecha.

---

## 1. Inicio de Sesión y Activación de Alertas
1. Abre `https://pos.birriaelmuneco.com` (instálalo como PWA en tu tablet/PC si aún no lo has hecho).
2. Selecciona o confirma tu terminal (por defecto **`CAJA-01`**).
3. Ingresa tu correo y contraseña asignados por el Administrador.
4. Haz clic en **Alertas** (ícono de campana) en la barra superior y acepta permisos de notificación para recibir timbre sonoro y notificaciones Push cuando llegue un pedido de WhatsApp o un comprobante de pago.

![Pantalla de inicio de sesión del POS PWA con logo oficial y terminal CAJA-01](./imagenes/01-pos-login.png)

![Asistente interactivo offline-first bajo demanda (? Ayuda)](./imagenes/06-pos-asistente-ayuda.png)

---

## 2. Abrir Turno de Caja (`Caja`)
1. Ve a la pestaña **Caja**.
2. Selecciona el **horario vigente** del turno (ej. *Fin de semana* o *Entre semana*).
3. Captura el **fondo inicial en efectivo** (ej. `$500.00`).
4. Presiona **Abrir Turno**. El POS descargará y sincronizará el catálogo vigente en local (IndexedDB) para operar incluso si se cae el internet.

![Pestaña Caja: barra superior de alertas/estado de red y apertura de turno](./imagenes/02a-pos-caja-abrir.png)

---

## 3. Tomar Pedidos y Cobrar (`Catálogo`)
1. El sistema preselecciona automáticamente el **menú vigente del turno**.
   - Puedes cambiar a **`Todos los menús`** o a cualquier otro menú con un toque.
   - Combina el filtro de menú con **Alimentos / Bebidas / Promociones / Extras** y la barra de búsqueda.
   - Los productos compartidos (como agua o refresco) aparecen en cada menú al que pertenecen.
2. Toca un producto para agregarlo al carrito:
   - Si es **combo**, elige las opciones de cada grupo. Las que cuestan más suman la diferencia (ej. **Molote de Birria +$5**).
   - Si aparece **«Cambió el precio»**, la comanda ya se actualizó: confirma el total con el cliente antes de cobrar.
   - Si tiene **modificadores** (ej. *sin cebolla*, *extra salsa*), selecciónalos.
   - **Extra de queso ($5):** solo en molotes sueltos. No se ofrece en birria ni dentro de un combo.
   - **Orden de 3 Quesabirrias ($135):** incluye **consomé de cortesía (8 oz)**; entrégalo sin cobrarlo aparte. Aplica también a las órdenes de los combos.
   - **Botón `86 Agotado` (1 clic, sin PIN):** si se termina un guiso o bebida durante el turno, presiona **`86 Agotado`** en su tarjeta para ocultarlo al instante del POS, combos, Landing Pública y Bot de WhatsApp. Puedes reactivarlo con **`Disponible`** (además se reinicia automáticamente a las `05:00`).
   - Para cargos especiales usa **Pedido Especial** (`SYS-CUSTOM`) y para el envío manual **Envío a domicilio** (`SYS-DELIVERY`); ambos piden autorización (ver abajo).
3. Selecciona el canal de venta (**`MESA`**, **`PARA_LLEVAR`** o referencia de cliente). Si el canal usa mesa, **elige la mesa**: sin ella no se puede cobrar.
4. En **celular o tablet vertical**, abajo tienes siempre el número de artículos, el total y **`Cobrar`**. Toca el total (**Ver comanda**) para cambiar cantidades, canal, mesa o cupón, y **`Seguir agregando`** para regresar. En **tablet horizontal** la comanda queda fija a la derecha.

![Celular: barra fija con artículos, total y Cobrar](./imagenes/03e-pos-celular-barra.png)

5. Opciones de cierre:
   - **Cobrar ahora:** admite **pago mixto** (dos métodos, ej. efectivo + tarjeta). El sistema calcula el cambio (ver **Montos exactos** abajo).
   - **Guardar comanda abierta:** déjala pendiente en **Órdenes** para agregar más productos o cobrar después.
6. Al confirmar el cobro, se imprime el ticket térmico (**58mm** por defecto, configurable a **80mm** en el panel de impresora).

![Catálogo agrupado por menú, categorías, buscador y carrito táctil](./imagenes/03-pos-catalogo-menu.png)

### Precio libre y envío manual: PIN de supervisor
- **Pedido Especial** y **Envío a domicilio** piden descripción y un precio **mayor a cero**. Como cajero, además necesitas el **PIN de supervisor**; los gerentes y administradores no.
- **Requiere conexión a internet.** Sin conexión, un cajero no puede vender a precio libre ni cobrar envío manual: la venta no se guarda y el POS lo avisa.
- El PIN no se guarda en el equipo. Si lo vacías (cambio de usuario o carrito nuevo), o el POS lo vuelve a pedir, captúralo en el campo **PIN de supervisor** del catálogo o de la ventana de cobro.

![Precio libre: descripción, precio y PIN de supervisor](./imagenes/03c-pos-precio-libre-pin.png)

### Montos exactos, referencia y mesa
- Elige el método tocando su botón. En **efectivo**, toca **`Exacto`**, **`$100`**, **`$200`** o **`$500`** (o escribe en **Recibido**). Tocar un billete **no cobra**: confirma después.

![Cobro en efectivo: billetes, recibido y cambio en grande](./imagenes/03d-pos-cobro-efectivo.png)

- El **cambio** se ve en grande al capturar y, ya cobrada la venta, en un aviso verde. Entrégalo y toca **`Listo`**.
- Si el canal usa mesa y no la has elegido, **`Cobrar`** abre la comanda para elegirla.
- En **pago mixto**, escribe el primer **Monto aplicado** (mayor a cero y menor al total); el segundo se calcula solo y no se puede editar.
- Los métodos como **tarjeta** y **transferencia** exigen **referencia**. El botón de cobro queda deshabilitado hasta que los montos cuadren, haya referencia y, si aplica, mesa.

![Cobro con tarjeta: el botón queda deshabilitado hasta capturar la referencia](./imagenes/03b-pos-cobro-referencia.png)

> **Si un cobro falla o no sabes si quedó registrado, revisa `Órdenes` antes de volver a cobrar.** Si cambias el carrito después de un intento dudoso, el POS avisa *"El intento anterior pudo haberse registrado"*: confirma en `Órdenes` que no exista y solo entonces cobra de nuevo. Ese aviso se pierde si recargas la página.

---

## 4. Pedidos de WhatsApp, Chats Humanos y Estados Operativos (`Órdenes`)
1. Los pedidos confirmados del bot crean su folio **`PENDIENTE_PAGO`** con vigencia automática (por defecto **30 minutos**). **La alerta sonora en caja suena únicamente cuando el cliente sube su comprobante**, evitando falsas alarmas.
2. Estado **`PENDIENTE_PAGO` (con comprobante):**
   - Abre el botón **Validar comprobante**.
   - En el visor puedes usar **zoom (50%–400%)**, arrastrar (pan), **rotar 90°** y **pantalla completa** para leer folios o claves rastreo pequeñas.
   - El sistema alerta automáticamente si el comprobante tiene un hash **duplicado**.
   - **Verifica SIEMPRE en la app bancaria** que el dinero haya caído en la cuenta de *Birriería El Muñeco*.
   - Si el pago es real: confirma el pago (la orden pasa a **`COBRADA`** + **`En cocina`**, el POS sugiere un tiempo estimado dinámico de **15–20 min** y notifica automáticamente al cliente por WhatsApp, sea **Domicilio**, **Recoger** o **Comer aquí**).
   - Si no coincide o es falso: rechaza el pedido indicando el motivo (renueva el tiempo límite si pides reenvío, o cancela la orden definitivamente).
3. **Avance operativo en 1 clic:** sobre cada orden cobrada usa los botones **`Lista` → `En reparto` (solo domicilio) → `Entregada`** para avisar automáticamente al cliente por WhatsApp.
4. **Domicilio y referencias:** en pedidos a domicilio verás el bloque con la **dirección, referencias de fachada/entre calles** y el botón **Abrir en Maps**; tanto las referencias como las notas de cada platillo se imprimen automáticamente en el ticket térmico 58mm/80mm.
   - **Extras y notas del bot (`v1.11.0`):** el cliente puede pedir *extra queso* o notas como *sin cebolla*. Los **extras** (con `+`) y las **notas** (con `*`) se ven debajo de cada platillo en la pestaña `Órdenes` y salen en el **ticket impreso**.
   - **Venta sugerida (`v1.11.0`):** al finalizar, el bot puede ofrecer una bebida o un consomé; si el cliente acepta, ya viene incluido en la orden.
5. **Chats derivados a humano (Handoff):** cuando un cliente solicita hablar con una persona o reporta una queja, aparece una insignia en la bandeja de **Chats WhatsApp** (incluso fuera de turno). Abre el chat, pulsa **Tomar chat**, responde desde el POS (el bot queda silenciado mientras atiendes) y al finalizar pulsa **Devolver al bot**. Si pasaron más de 24 horas del último mensaje del cliente, el POS te muestra el enlace directo `wa.me` para continuar por WhatsApp.

![Pestaña Órdenes y panel desplegable de impresora térmica 58mm/80mm](./imagenes/04-pos-ordenes-impresora.png)

![Visor interactivo de comprobantes con zoom, rotación 90° y validación](./imagenes/05-pos-comprobante-visor.png)

---

## 5. Cancelaciones y Modo Offline
- **Cancelaciones:** en `Órdenes`, botón **Cancelar (PIN)** sobre la orden. Requiere motivo y el **PIN de autorización** de un Gerente o Administrador.

### Vender sin internet (Offline)
- Si el indicador muestra **`Offline`**, puedes seguir tomando pedidos y cobrando. La venta queda guardada **en ese dispositivo** y el POS lo avisa.
- Sin conexión **no** hay cupones ni (para cajeros) precio libre o envío manual.
- Con conexión, las ventas en cola **se envían solas** cada 30 segundos, y también al abrir la app. Para no esperar, abre **`Órdenes`** y pulsa **`Sync offline (n)`**. No se duplican. Las **rechazadas** no se reenvían solas.
- No borres los datos del navegador mientras haya ventas sin sincronizar. Si no hay turno abierto, quedan en espera: abre turno y se envían solas.

### Si el internet está lento o la app se recarga
- Al cobrar verás **`Cobrando…`**. Si el servidor no responde en 10 segundos, la venta queda guardada en la cola y **se envía sola**. No la captures de nuevo; puedes confirmarlo en **`Órdenes`**.
- Con **cupón** o **PIN de supervisor** la venta no se puede guardar así: el carrito se conserva y debes revisar **`Órdenes`** antes de volver a cobrar.
- Si recargas la pantalla o se cierra la app, el carrito se recupera. El PIN se vuelve a pedir. Se descarta si entra otro usuario o si el turno ya se cerró.
- Si aparece **`Hay una versión nueva`**, termina la venta: se instala sola.

### Salir, recargar sin internet y sesión vencida
- **`Salir`** pide confirmación. Sin conexión, o si el servidor no responde, la sesión **no se cierra** porque no podrías volver a entrar. Si hay ventas sin sincronizar te avisa cuántas son; se quedan en el equipo.
- Si recargas sin internet con un turno abierto verás **`Turno abierto (sin verificar)`**: puedes vender, pero los totales, movimientos y cierre vuelven con la conexión (o pulsa **`Reintentar`**). **No abras otro turno.**
- Si aparece **`Tu sesión venció`**, inicia sesión de nuevo: el carrito y las ventas pendientes se conservan. Si entra otro usuario, el carrito se descarta.

### Ventas rechazadas por el servidor
En `Órdenes → Ventas sin sincronizar` ves hora, total, productos, pagos y el motivo (por ejemplo, producto agotado).

![Venta offline rechazada: detalle, motivo y botón Descartar](./imagenes/04b-pos-ventas-offline.png)

1. **Si el motivo pide PIN de supervisor** (precio libre o envío manual), **no la descartes ni la captures de nuevo**: pide a un supervisor que inicie sesión **en ese mismo dispositivo** y pulse **`Sync offline`**.
2. **En cualquier otro rechazo:** primero **Descartar** (con conexión), escribe el **motivo** y el **PIN de supervisor**. El descarte queda en la bitácora.
3. **Después**, captura la venta de nuevo en `Catálogo`, **solo si ya recibiste el dinero**.
4. El aviso **"Por volver a capturar"** se pierde al recargar o cerrar la app: captura la venta de inmediato.
5. Si al descartar el POS dice que la venta **ya estaba registrada**, la quita de la cola: no la captures otra vez.

![Descartar una venta rechazada: motivo y PIN de supervisor](./imagenes/04c-pos-descartar-venta.png)

---

## 6. Impresión Térmica (58mm / 80mm) y Detección Automática
- Perfil predeterminado: **58mm** (papel angosto con avance de rasgado manual `ESC d 4`), con **logo monocromático oficial** (*Birriería El Muñeco*) y codificación española **CP850** (`á, é, í, ó, ú, ñ, ¿, ¡`). Perfil opcional: **80mm** (impresoras anchas con corte automático).
- Métodos disponibles en el panel **Impresora** (botón **`58mm`** en la pestaña **Órdenes**):
  1. **Auto (detecta BLE / USB / Serial / Navegador) — Predeterminado:** detecta automáticamente la impresora lista con esta prioridad: **BLE conectada en sesión → WebUSB autorizada → WebSerial autorizada → (móvil BLE) → Navegador HTML**. Una vez autorizas una impresora **USB** o **Serial** una sola vez en Chrome/Edge, el sistema la recuerda y la usa automáticamente tras recargar o reiniciar el equipo. Si un transporte directo falla, **no** hace fallback silencioso a HTML (evita caracteres basura en el papel) y muestra el botón explícito **Imprimir por navegador (HTML)**.
  2. **Bluetooth Directo (BLE):** fuerza impresión directa vía Web Bluetooth GATT en Android o Escritorio (con estado en vivo y botones **Conectar / Desconectar**).
  3. **USB Directo (WebUSB — macOS / Linux / Windows / Android):** para impresoras USB Printer Class (`0x07`). Usa el botón **Autorizar USB** (o **Mostrar todos USB** si no aparece). El puerto se libera limpiamente tras cada ticket, por lo que su estado se muestra como **Autorizada (lista)**.
  4. **USB / Bluetooth Classic SPP (WebSerial — Escritorio):** para impresoras que exponen puerto serial (`/dev/cu.*`, `COMx` o `/dev/ttyUSB*`). Usa **Autorizar Serial** una sola vez.
  5. **Android Bluetooth / RawBT (SPP + BLE):** respaldo opcional para impresoras Bluetooth Classic sin BLE mediante la app gratuita **RawBT**.
  6. **Diálogo del Navegador (HTML):** respaldo universal en cualquier dispositivo (también incluye el logo oficial del negocio).
- Usa el botón **Ticket de prueba (solo texto)** en el panel de impresora para validar tu conexión antes de abrir turno. Si la impresión automática al cobrar o al validar un pago falla, aparece el aviso con botón explícito **Imprimir por navegador (HTML)** en **Órdenes** (o **Reimprimir ticket** en **Catálogo**).

---

## 7. Cierre de Turno (`Caja`) y Entregas (`Reparto`)
1. Antes de cerrar, resuelve lo que **bloquea el cierre** (también el anticipado):
   - **Órdenes abiertas o en cocina** sin cobrar (`ABIERTA` / `EN_COCINA`): cóbralas o cancélalas en `Órdenes`. El mensaje enlista los folios.
   - **Ventas sin sincronizar en este dispositivo:** el botón **Cerrar Turno** queda deshabilitado. Ve a `Órdenes`, pulsa **`Sync offline`** y resuelve las rechazadas.
   - Revisa además **todos los demás dispositivos** que hayan vendido sin conexión: el bloqueo solo ve el equipo donde cierras.

   Las órdenes `PENDIENTE_PAGO` solo generan aviso.

![Cierre bloqueado por ventas sin sincronizar](./imagenes/02c-pos-cierre-bloqueado.png)
2. Captura el **conteo real de efectivo** (arqueo).
3. **Finalizar turno anticipadamente (si cierras temprano o te quedaste sin producto):** activa el switch **"Finalizar turno anticipadamente (ya no habrá servicio hoy)"**, elige el motivo (*Sin producto*, *Cierre temprano* u *Otro*) y escribe un mensaje o deja el mensaje genérico. El Bot de WhatsApp y la Landing Pública informarán al instante que ya no hay servicio hoy, mientras los pedidos ya cobrados siguen activos para entregarse.
4. Agrega notas si existe algún faltante o sobrante y presiona **Cerrar Turno**.
5. Conserva el ticket de cierre para entrega de turno.

### Movimientos de Efectivo y Retiros como Gasto (`Caja`)
- Si necesitas retirar efectivo de la caja (por ejemplo para comprar insumos del día como hielo, masa o refrescos), registra un **Retiro** con el PIN de supervisor.
- **El retiro no puede superar el efectivo esperado.** Las propinas en efectivo no cuentan para ese saldo. Lo mismo aplica a los gastos pagados de caja desde Finanzas.
- Activa el switch **"Registrar también como gasto en Finanzas"** y elige categoría, tipo y periodicidad para que el egreso quede reflejado automáticamente en **Admin → Finanzas** y en el **Estado de Resultados (P&L)** sin duplicar el movimiento de caja.

### Pestaña `Reparto` (Cajero / Repartidor)
- En la pestaña **Reparto** ves tu estado actual (**Disponible**, **En ruta**, **En pausa**, **Fuera de turno**) y los pedidos `DOMICILIO` listos o asignados equitativamente para ti, con dirección, referencias, botón **Abrir en Maps** y lista de productos.
- Mientras estés **En ruta** con un pedido activo, el sistema bloquea nuevas tomas para evitar sobre-asignación.
- Pulsa **Tomar y salir a entregar** (envía automáticamente al cliente su tiempo estimado de entrega con buffer y el enlace de rastreo en vivo) y mantén la pestaña abierta o configura **Traccar Client** con tu token de rastreo para reportar tu ubicación GPS.
- Al entregar, pulsa **Marcar Entregada** para volver a **Disponible** y enviar al cliente el mensaje de entrega exitosa.

![Turno abierto en Caja: movimientos de efectivo, aviso de pagos pendientes y arqueo de cierre](./imagenes/02b-pos-caja-cierre.png)

---

## Preguntas Frecuentes (FAQ)
- **¿Por qué no puedo cancelar una orden?** Las cancelaciones requieren el PIN de un Gerente o Administrador.
- **¿Se pierden las ventas si se va el internet?** Quedan guardadas en el dispositivo. Al volver la red confirma en `Órdenes` que no quede **`Sync offline`** pendiente.
- **¿Por qué no puedo cerrar turno?** Hay órdenes abiertas o en cocina, o ventas sin sincronizar en el equipo (sección 7).
- **¿No llegan alertas sonoras de WhatsApp?** Presiona **Alertas** en la barra superior y verifica que el navegador no tenga silenciada la pestaña.
- **¿Cómo entro a mi correo `@birriaelmuneco.com`?** Abre `https://webmail.birriaelmuneco.com` con tu correo completo y tu **contraseña de correo** (es distinta a la del POS).

![Acceso al webmail corporativo SnappyMail](./imagenes/07-webmail-snappymail.png)
