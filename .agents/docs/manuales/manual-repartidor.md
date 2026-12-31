# Manual de Usuario — Repartidor (`repartidor`)

> **Versión:** `v1.24.0` · **Acceso POS:** `https://pos.birriaelmuneco.com` · **Webmail:** `https://webmail.birriaelmuneco.com` · **Soporte interactivo:** botón **`? Ayuda`** en la esquina inferior derecha.

---

## 1. Inicio de Sesión y Vista Directa de Reparto
1. Abre `https://pos.birriaelmuneco.com` en tu teléfono (instálalo como PWA para recibir alertas Push y acceso rápido).
2. Ingresa tu correo y contraseña asignados por el Administrador.
3. Si tienes únicamente el rol **`repartidor`**, entrarás directamente a la pestaña **Reparto** (sin acceso a Caja ni Admin). Si tienes múltiples roles (por ejemplo `cajero + repartidor` o `gerente + repartidor`), verás la pestaña **Reparto** junto a tus demás pestañas.
4. Activa **`🔔 Alertas`** en la barra superior para recibir notificaciones Push cuando el sistema te sugiera un pedido listo para entrega.

---

## 2. Tu Estado de Disponibilidad y Límite `En ruta`
En la parte superior de **Reparto** selecciona tu estado actual:
- **Disponible:** estás en turno y listo para recibir pedidos. El sistema asigna el trabajo de forma **equitativa** entre los repartidores disponibles (priorizando quien lleva menos entregas en el turno y más tiempo esperando).
- **En ruta:** se activa automáticamente cuando tomas un pedido (`Tomar y salir a entregar`). Mientras estés **En ruta** con un pedido activo, el sistema **bloquea nuevas tomas** para evitar sobre-asignación.
- **En pausa:** úsalo durante un descanso o carga de gasolina para que no te sugieran pedidos nuevos.
- **Fuera de turno:** úsalo al terminar tu jornada.

![Pestaña Reparto: estado del repartidor, pedidos asignados, ETA y botones de contacto/Maps](./imagenes/13-pos-reparto.png)

---

## 3. Tomar un Pedido, Navegar y Entregar (`Reparto`)
1. Cuando un pedido `DOMICILIO` pasa a **Lista**, el repartidor más equitativo recibe una notificación Push exclusiva durante **2 minutos** (si no lo toma a tiempo, se libera al resto de repartidores disponibles).
2. Revisa en la tarjeta del pedido:
   - Folio, cliente, **productos y notas** de cocina.
   - **Dirección de entrega** y **referencias** del domicilio.
   - Botones rápidos: **📍 Abrir en Maps** (abre Google Maps con las coordenadas/dirección), **📞 Llamar** y **💬 WhatsApp**.
3. Pulsa **Tomar y salir a entregar**:
   - Tu estado cambia a **En ruta**.
   - El sistema calcula el **tiempo estimado de entrega (ETA dinámico)** con buffer realista y envía automáticamente al cliente por WhatsApp su rango estimado de llegada junto con el **enlace de rastreo en vivo** (`https://birriaelmuneco.com/rastreo/...`).
4. Al entregar el pedido al cliente, pulsa **Marcar Entregada**:
   - Tu estado regresa automáticamente a **Disponible** para el siguiente turno equitativo.
   - El enlace público de rastreo expira al instante y el bot envía al cliente un mensaje de **pedido entregado con éxito**.

---

## 4. Seguimiento GPS en Vivo (`PWA` y `Traccar Client`)
- **Modo PWA (sin apps extra):** mientras tengas abierta la pestaña **Reparto** en tu teléfono, la app mantiene activa la pantalla (`Wake Lock`) y reporta tu ubicación GPS automáticamente cada ~12 segundos (y al regresar desde Google Maps).
- **Modo segundo plano con Traccar Client (recomendado si usas Google Maps o apagas la pantalla):**
  1. Instala la app gratuita **Traccar Client** (Android / iOS).
  2. En **Reparto**, toca **Configurar Traccar / Token GPS** para copiar tu **URL de servidor OsmAnd** y tu **Identificador (`tracking_token`)** personal.
  3. Pega esos datos en Traccar Client y actívalo al iniciar tu turno; así Caja y el cliente verán tu ubicación en tiempo real aunque cambies a Google Maps o bloquees la pantalla.

---

## Preguntas Frecuentes (FAQ)
- **¿Por qué no me deja tomar otro pedido?** Mientras tengas un pedido activo (`En ruta`), el sistema bloquea nuevas tomas para no saturarte; al marcar **Entregada**, vuelves a **Disponible**.
- **¿Puedo cambiar mi estado a Disponible si tengo un pedido en curso?** No; primero marca **Entregada** la orden actual.
- **¿Qué pasa si no tomo un pedido sugerido en 2 minutos?** El pedido se libera automáticamente para que otro repartidor disponible pueda tomarlo.
