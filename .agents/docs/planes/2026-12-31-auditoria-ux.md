# Auditoría integral UX/UI — POS PWA y Landing

> **Estado al 2027-01-01.** Las puntuaciones y mediciones describen el sistema **antes** de estos cambios.
> - **Atendido:** §2.0 completo (`TKT-062` a `TKT-064`) y, de §2.1, la barra de cobro, el efectivo en un toque y el cambio a la vista (`TKT-065`). `TKT-062` y `TKT-063` salieron en `v1.24.0`; `TKT-064` y `TKT-065` están en `v1.25.0`, pendiente de publicar.
> - **Pendiente:** el resto del plan del POS y todo el plan de la landing.


**Fecha:** 2026-12-30. **Base:** `develop` (v1.23.0). **No se modificó código.**

## Cómo leer este documento

**Método:** `/impeccable critique` + `audit` y criterios de `frontend-design`, con tres evaluaciones independientes (diseño POS, diseño landing y medición técnica con Playwright y el detector).

**Límites:**

- El POS se midió sobre el build del QA local (`:8190`), que puede no ser idéntico a `develop` (14 entradas de precache contra 21 del build actual). La evaluación de diseño del POS usó sesión y respuestas simuladas.
- El táctil fue emulado: no hubo dispositivo físico, Lighthouse, red 3G, lector de pantalla ni impresión real.
- No se midieron Admin ni Reparto, ni se completaron escrituras reales (se interceptaron).
- Los ahorros en segundos son **estimaciones**, no cronometrajes.
- **NotebookLM:** se consultó «Restaurante — proyecto (docs vigentes 2026-11)», pero describe otro sistema (MySQL, sin POS ni PWA). No se usó como fuente.
- `/impeccable simplify` no existe; su equivalente es `/impeccable distill`.
- No existe `PRODUCT.md` ni `DESIGN.md`. Conviene correr `/impeccable init` antes del rediseño.

## Puntuaciones

| | POS | Landing |
|---|---|---|
| Heurísticas de Nielsen (/40) | 19 | 18 |
| Auditoría técnica (/20) | 10 | 12 |
| Accesibilidad / Rendimiento / Theming / Responsive / Integridad (0–4) | 2 / 2 / 2 / 1 / 3 | 2 / 2 / 2 / 3 / 3 |

**Detector:** POS 2 avisos `gray-on-color`, ambos falsos positivos (`CampanasAdminPanel.vue:215`, `ConfiguracionPanel.vue:375`); landing 0. El detector no ve los problemas de layout de este informe.

---

## 1. Top 5 Quick Wins

| # | Mejora | Frente | Impacto | Archivo |
|---|---|---|---|---|
| 1 | **Barra fija con total y «Cobrar»** (y sacar el botón «Ayuda» de encima) | POS | 5–8 s por venta | `frontend/src/components/CatalogoView.vue:380,570,698`; `frontend/src/App.vue:511` |
| 2 | **Timeout en la API, estado «Cobrando…» y Cancelar bloqueado** | POS | Evita caja congelada y posible cobro duplicado | `frontend/src/services/api.ts:112`; `CatalogoView.vue:825-880` |
| 3 | **Modal de producto con scroll y botones fijos** | Landing | Hoy no se puede pedir ni cerrar a 360×640 | `landing/src/App.vue:745-842` |
| 4 | **Horario, estado abierto/cerrado, Cuautla y WhatsApp de respaldo arriba** | Landing | El cliente nuevo decide sin hacer scroll y puede pedir aunque falle la API | `landing/src/App.vue:199-327` |
| 5 | **Efectivo en un toque** (Exacto, $100, $200, $500; cambio grande) | POS | Unos 8 toques menos por cobro con cambio | `frontend/src/components/CatalogoView.vue:825-846` |

> Según `AGENTS.md`, cada cambio pasa por ticket, TDD y QA. Los puntos que agregan funciones (notas por platillo, ampliar comandas, domicilio en mostrador) necesitan primero validación de negocio.

---

## 2. Plan de Acción POS

Rutas relativas a `frontend/src/`.

### 2.0 Antes que la velocidad: dinero y datos en riesgo

| P | Archivo | Problema | Solución | Comando |
|---|---|---|---|---|
| P0 | `services/api.ts:112` | No hay `AbortSignal`. A los 20 s sin respuesta el cobro sigue atenuado, sin progreso; «Cancelar» cierra el modal con el POST en vuelo y solo queda recargar. | Timeout de 8–10 s; tratar el aborto como resultado incierto y encolar con el mismo `client_uuid`; texto «Cobrando…». | `/impeccable harden services/api.ts` |
| P0 | `stores/ordenes.ts:193,206` | Carrito y `client_uuid` viven solo en memoria: se pierden al recargar. Recapturar puede duplicar la venta si el servidor sí la guardó (inferido). | Persistir el borrador y su UUID en Dexie. | `/impeccable harden stores/ordenes.ts` |
| P0 | `main.ts:10`; `sw.ts:48-49` | `autoUpdate` + `skipWaiting` + `clientsClaim`: un despliegue puede recargar la app a media venta (mecanismo leído, no reproducido). | `registerType: 'prompt'`, o actualizar solo con carrito vacío y sin modal. | `/impeccable harden sw.ts` |
| P1 | `services/api.ts:112-147` | Sin manejo global del 401: la interfaz sigue «autenticada» y la cola reintenta sin pedir login. | Reautenticar conservando carrito y cola. | `/impeccable harden` |
| P1 | `App.vue:437`; `stores/auth.ts` | «Salir» es de un toque. Sin red cierra la sesión y no se puede volver a entrar. | Confirmar; bloquear sin red o con ventas pendientes. | `/impeccable harden App.vue` |
| P1 | `stores/caja.ts:128-147` | Recargar sin red muestra «Abrir Turno de Caja» aunque haya turno abierto. | Hidratar el turno desde Dexie, marcado «sin verificar». | `/impeccable harden stores/caja.ts` |
| P1 | `App.vue:244-285` | Las ventas pendientes se sincronizan con el evento `online`, no al abrir la app; los fallos 5xx esperan un botón manual. | Sincronizar al montar, al volver a primer plano y con backoff; indicador accionable. | `/impeccable harden App.vue` |

### 2.1 Ordenado por ahorro de tiempo en mostrador

| # | P | Archivo | Problema | Solución | Ahorro estimado | Comando |
|---|---|---|---|---|---|---|
| 1 | P1 | `components/CatalogoView.vue:380,570,698` | «Cobrar Ahora» queda en y≈2820 en un celular de 844 px de alto y en y≈1523 en tablet 1024×768. | Celular: barra inferior fija y comanda como hoja. Tablet: `aside` sticky de altura `100dvh` con lista propia y pie fijo. | 5–8 s por venta | `/impeccable layout` |
| 2 | P1 | `CatalogoView.vue:825-846` | Método en un `select`; dos campos sin etiqueta con el mismo valor («aplicado» y «recibido»); cambio en 12 px. | Métodos como 3 botones; chips de billete; monto aplicado solo en pago mixto; cambio ≥24 px; etiquetas visibles. | 4–6 s | `/impeccable distill` |
| 3 | P1 | `CatalogoView.vue:299-309,706` | No existe «Enviar a cocina»: «Comanda Abierta» no imprime. Hay que ir a Órdenes, imprimir y volver. | Renombrar a «Enviar a cocina» e imprimir la comanda automáticamente. | 3 toques, ~4 s | `/impeccable clarify` |
| 4 | P1 | `stores/ordenes.ts:294-297` | Cada toque crea una línea nueva (3 tacos = 3 líneas) en una lista de `max-h-72`. | Fusionar por producto, modificadores y notas; contador en la tarjeta. | 3–5 s | `/impeccable distill` |
| 5 | P1 | `CatalogoView.vue:721-822` | 12 de 26 productos abren modal, incluidos los molotes por un «Extra de queso» opcional. | Agregar directo; editar extras desde la línea de la comanda. | 1–2 toques por platillo | `/impeccable distill` |
| 6 | P1 | `CatalogoView.vue:335-342,407` | El aviso de éxito sale arriba, fuera de vista, y no muestra el cambio. Riesgo de recapturar. | Hoja de éxito con folio, cambio grande, reimprimir y «Nueva venta». | 3–5 s | `/impeccable harden` |
| 7 | P1 | `App.vue:323-460`; `CatalogoView.vue:381-490` | El primer producto empieza en y≈742–804 de 844. El resumen de caja muestra el efectivo frente al cliente. | Cabecera de una línea, filtros con scroll horizontal, resumen solo en Caja. | 1–2 deslizamientos | `/impeccable adapt` |
| 8 | P2 | `stores/ordenes.ts` (canal por defecto) | El canal inicial es el primero del catálogo (Mesa), que exige elegir mesa. | Recordar el último canal o predeterminar «Para llevar» (decisión de negocio). | ~2 toques | `/impeccable distill` |
| 9 | P2 | `components/OrdenesView.vue:1131-1360` | Lista muy larga; acciones de 40 px con pesos similares; dos botones de impresión; a 390 px hay scroll horizontal (`scrollWidth` 437). | Acción primaria de 48 px a todo lo ancho; imprimir y cancelar en menú; filtros en una fila que envuelva. | 2–4 s | `/impeccable layout` |

### 2.2 Ergonomía y prevención de errores

| P | Archivo | Problema | Solución | Comando |
|---|---|---|---|---|
| P1 | `CatalogoView.vue:551-562` | «86 Agotado» (36 px) pegado al área de agregar, visible para cajero y sin confirmación. | Modo «Disponibilidad» o pulsación larga, con deshacer. | `/impeccable distill` |
| P1 | `CatalogoView.vue:577,621-627,654` | «Limpiar» (16 px) borra todo sin deshacer; `−`/`+` de 32 px; quitar cupón 28 px. | 44–48 px y «Deshacer». | `/impeccable adapt` |
| P2 | `OrdenesView.vue`, `CajaView.vue` | 95 de 106 controles de Órdenes y 21 de 59 de Catálogo miden menos de 44 px. | Altura mínima de 44 px en el sistema de botones. | `/impeccable adapt` |
| P2 | `CatalogoView.vue:825`; `OrdenesView.vue:1464` | Modales de cobro sin `max-h` ni scroll; casi sin `aria-modal` ni Escape. | Un solo componente de diálogo accesible para todo el POS. | `/impeccable harden` |
| P2 | `stores/ordenes.ts:610-625`; `OrdenesView.vue:1131` | Sin red dice «Aún no hay órdenes» y muestra «Failed to fetch». | Cachear órdenes; mensajes en español con el siguiente paso. | `/impeccable clarify` |
| P2 | `stores/catalogo.ts`; `stores/system.ts:15` | No se muestra la antigüedad del menú; «En línea» depende de `navigator.onLine`. | «Menú de hace X» y comprobación real de la API (inferido el fallo con API caída). | `/impeccable harden` |
| P2 | `stores/caja.ts:~200-266` | `registrarMovimiento` sin clave de idempotencia (inferido: un reintento podría duplicar un retiro). | Enviar `Idempotency-Key` y verificar el backend. | `/impeccable harden` |
| P2 | `stores/ordenes.ts:378` | `enviarOrden` sin guarda de reentrada (la UI y el backend ya lo contienen). | `if (loading) return`. | `/impeccable harden` |
| P2 | `App.vue:16-22` | Un solo chunk de 867 KB (250 KB gzip) con Admin y Reparto incluidos. | `defineAsyncComponent` por pestaña. | `/impeccable optimize` |
| P3 | `CajaView.vue:305`; `CatalogoView.vue:602` | Contraste 3.65–3.69:1 en texto de 10–12 px. | `text-stone-400` y mínimo 12 px. | `/impeccable typeset` |
| P3 | `App.vue:335`; `CatalogoView.vue:338`; `OrdenesView.vue:1524` | Jerga visible: «Dexie», «Fase 2», «ESC/POS». | Lenguaje de mostrador. | `/impeccable clarify` |

### 2.3 Funciones que faltan (requieren validar regla de negocio)

| Archivo | Vacío | Comando |
|---|---|---|
| `CatalogoView.vue:721-822` | No hay notas por platillo ni por orden («sin cebolla»), aunque el store y los tickets ya soportan `notas`. | `/impeccable shape` |
| `backend/routes/api.php:166-178`; `OrdenesView.vue:1291-1360` | Una comanda abierta no se puede ampliar: la segunda ronda de una mesa genera otra cuenta. No hay UI para cancelar un solo artículo. | `/impeccable shape` |
| `CatalogoView.vue:583-598`; `OrdenesView.vue:1318` | No se puede capturar un domicilio en mostrador (sin dirección ni envío tarifado). | `/impeccable shape` |

### 2.4 Toques actuales (sin login)

`P` = toques para armar la orden (producto simple 1; con modificador 2–3).

| Flujo | Toques |
|---|---|
| Mostrador, efectivo exacto | P + 2, más 3–4 deslizamientos en celular |
| Efectivo con cambio | P + 2 + 10 o más pulsaciones |
| Tarjeta o transferencia | P + 5 + referencia |
| Mesa: enviar a cocina | P + 3, más 3 para imprimir y volver |
| Cobrar una orden abierta | 3, más buscarla en la lista |
| Domicilio por WhatsApp | 6 |
| Domicilio en mostrador | No existe |

### 2.5 Lo que ya está bien (conservar)

- `client_uuid` estable por carrito, deduplicación en el backend y `lockForUpdate` al cobrar. El doble toque rápido produjo una sola petición en los cuatro botones probados.
- La cola offline guarda la venta en Dexie, no guarda el PIN y bloquea el cierre de caja con pendientes.
- Shell y catálogo sobreviven a una recarga sin red; el contraste general es muy bueno.

---

## 3. Plan de Acción Landing & PWA

Rutas relativas a `landing/`.

### 3.1 Primeros 3 segundos (360–414 px)

| Pregunta | Resultado |
|---|---|
| ¿Qué se vende? | Sí, birria. Los molotes no aparecen en el hero. |
| ¿Días y horarios? | **No.** Están dentro del acordeón del menú. |
| ¿Ubicación? | **No.** «Cuautla, Morelos» solo aparece en el aviso de privacidad. |
| ¿Botón para pedir sin scroll? | Sí, en el header, pero de 32 px de alto y solo si responde la API. |
| ¿Foto de comida? | **Ninguna.** El hero usa el logo. |
| ¿Scroll horizontal? | No se observó en 360, 390 ni 414. |

### 3.2 Ordenado por impacto en conversión

Aplicar rediseño con `/frontend-design:frontend-design` y cerrar con `/impeccable polish`.

| # | P | Archivo | Problema | Propuesta | Comando |
|---|---|---|---|---|---|
| 1 | P0 | `src/App.vue:745-842` | Modal de producto sin scroll: a 360×640 mide 831 px, «Cerrar» y los tres botones quedan fuera de pantalla. | Hoja inferior `max-h-[92dvh]`, cuerpo con scroll, cerrar y CTA fijos, fondo bloqueado. | `/impeccable adapt` |
| 2 | P1 | `src/App.vue:199-220`; `src/catalog.ts:124-132` | Teléfono y WhatsApp vienen de la API: si falla, desaparecen todos los botones. Sin timeout ni reintento. | Contacto y horario de respaldo en el build, última carta en caché, «Reintentar», errores en español. | `/impeccable harden` |
| 3 | P1 | `src/App.vue:249-327,494-515` | Sin horario, estado ni ubicación escrita. | Línea «Abierto/Cerrado» calculada del catálogo, ciudad y «Cómo llegar». | `/frontend-design:frontend-design` |
| 4 | P1 | `src/catalog.ts:84-90`; `src/App.vue:420` | Fuera de horario se abre el menú de fin de semana y deja agregarlo (observado un miércoles). | Elegir menú por día y etiquetar «Solo sáb y dom». | `/impeccable clarify` |
| 5 | P1 | `src/App.vue:74-86,802-825` | Combos se agregan sin elegir sabores ni bebida; los extras son solo texto. | Selector por `combo_grupos` y extras, incluidos en el mensaje de WhatsApp. | `/impeccable shape` |
| 6 | P1 | `src/App.vue:437-476,568` | Promociones sin foto y al final (y≈6100), tras todo el menú. | Combos con foto justo después del hero. | `/frontend-design:frontend-design` |
| 7 | P1 | `src/App.vue:420,857-866,759,506-514` | «Agregar» 81×27, `−`/`+` 28×28, enlaces de contacto de 18 px. | Mínimo 44–48 px. | `/impeccable adapt` |
| 8 | P1 | `src/views/RastreoView.vue:92-105,168,195` | `renderMap()` corre con `loading=true`: el mapa tarda 10 s. Un error de polling lo borra, no vuelve y oculta folio y ETA. | `loading=false` antes de `nextTick`, conservar los últimos datos y recrear el mapa. | `/impeccable harden` |
| 9 | P1 | `src/App.vue:258,318,391,490`; `public/img/` | Unos 3 MB de imágenes: 14 fotos de 1152×864 pintadas a 314×176; logo de 102 KB para 33×40; `quesabirria.webp` sin `lazy`; sin `srcset` ni `width`/`height`. | Variantes 480/800 px bajo 60 KB; `preload` de la foto del hero; `lazy` al resto. | `/impeccable optimize` |
| 10 | P2 | `src/App.vue:64,848` | El carrito no persiste, tapa el pie, ocupa 26 % expandido y no confirma lo agregado. El botón del header ignora el carrito. | `localStorage` con caducidad, aviso «Agregado», total en el mensaje y CTA del header que envíe el carrito. | `/impeccable harden` |
| 11 | P2 | `src/App.vue:345-432` | La página mide ~9,000 px, sin salto por categoría. | Chips pegajosos y filas compactas con foto de 104 px. | `/impeccable layout` |
| 12 | P2 | `src/App.vue:420,814,893` | Con el negocio cerrado, «Agregar» sigue activo y el botón gris no explica por qué. | Motivo visible y próximo día de servicio. | `/impeccable clarify` |
| 13 | P2 | `src/App.vue:351,384-389,449-450,745` | Tarjetas clicables sin teclado, acordeón sin `aria-expanded`, modal sin `role="dialog"` ni Escape, sin `<main>` ni `reduced-motion`. | Botones y `<dialog>` semánticos. | `/impeccable harden` |
| 14 | P2 | `index.html` | Sin «Cuautla» ni JSON-LD `Restaurant`; la imagen OG es el logo. | SEO local y OG con foto de platillo. | `/impeccable polish` |
| 15 | P3 | `src/App.vue:331-334,658` | Copy («Haz clic», «en tiempo real»); pie con contraste 4.13:1. | «Toca un platillo para ver fotos»; subir contraste. | `/impeccable polish` |

### 3.3 Propuesta de rediseño

**Identidad actual:** especificidad media-baja. La mascota, las fotos y el guinda son propios; la estructura es de plantilla (píldora sobre el título, etiquetas en mayúsculas sobre cada sección, tres tarjetas iguales, halo difuminado, flechas «Ver detalle»).

**Color** (tokens que ya existen en `src/style.css`):

| Token | Hex | Uso |
|---|---|---|
| guinda | `#650E0E` | fondo de marca |
| guinda oscura (nueva, sobre `#4A0808`) | `#2B0505` | fondo base |
| adobo | `#871414` | bloque de promociones |
| ámbar | `#F59E0B` | precios y categorías |
| crema | `#FFF8F0` | texto y franja de horario |
| petróleo | `#003040` | ubicación y rastreo |

El verde `#25D366` se reserva para pedir.

**Tipografía:** probar Alfa Slab One (autoalojada) en H1 y títulos, como eco del rótulo del logo, y conservar Plus Jakarta Sans para texto y precios tabulares.

**Elemento memorable:** una foto de quesabirria con consomé a todo el ancho, con la mascota como sello. Lo demás, sobrio y sin animaciones de entrada.

**Primera pantalla a 390 px** (a 360×640 la foto baja a ~190 px):

```
┌──────────────────────────────┐
│[logo] El Muñeco      [Llamar]│ 56
│● Cerrado, abre jue 8:30      │ 32  calculado
│██████ FOTO quesabirria ██████│ 240
│██████████████████████ (sello)│
│ Birria, quesabirrias         │
│ y molotes en Cuautla         │
│ Horario por día (catálogo)   │
│ [ Pedir por WhatsApp ]       │ 52
│ [ Ver el menú ][Cómo llegar] │ 48
└──────────────────────────────┘
```

**Resto de la página:**

```
Combos de hoy      [foto, nombre, precio, Elegir]
[Birria][Molotes][Bebidas]          categorías pegajosas
  [104px] Quesabirria    $45  [ + ]
Cómo se hace       1 foto y 2 líneas
Visítanos          dirección, horario, mapa, teléfono
──────────────────────────────
[3 artículos  $105   Ver pedido]    barra fija con safe-area
```

**Confirmar con el negocio antes de publicar:** dirección exacta (solo hay «Cuautla, Morelos» y coordenadas), horario por día (no escribirlo a mano: derivarlo del catálogo) y si se aceptan pedidos fuera de horario. Los textos, precios y horarios del wireframe son ilustrativos.

### 3.4 PWA y configuración

| P | Archivo | Observación | Acción |
|---|---|---|---|
| P0 | `frontend/src/main.ts:10`; `frontend/src/sw.ts:48-49` | Actualización automática a media venta (ver 2.0). | `/impeccable harden` |
| P2 | `frontend/vite.config.ts:14-62` | El manifest tiene iconos 192, 512 y maskable, pero no `id`, `shortcuts` ni `screenshots`. | Agregar atajos a «Nueva venta», «Órdenes» y «Caja». |
| P3 | `frontend/vite.config.ts:58-60` | Precache de ~1.5 MB. | Revisar tras dividir el bundle. |
| — | `landing/public/sw.js` | Es un *kill-switch* intencional del SW antiguo. | Conservar. |

---

## Mapa de archivos

| Flujo | Archivos |
|---|---|
| Shell, pestañas, sincronización y alertas | `frontend/src/App.vue`, `main.ts` |
| Abrir orden, personalizar y cobrar | `frontend/src/components/CatalogoView.vue`, `stores/catalogo.ts`, `stores/ordenes.ts` |
| Órdenes, cocina y cobro posterior | `frontend/src/components/OrdenesView.vue`, `services/printer.ts` |
| Caja y reparto | `CajaView.vue`, `CajaResumenBarra.vue`, `RepartoView.vue`, `stores/caja.ts`, `stores/reparto.ts` |
| Offline y PWA | `db/dexie.ts`, `sw.ts`, `services/api.ts`, `frontend/vite.config.ts`, `frontend/index.html` |
| Landing | `landing/src/App.vue`, `views/RastreoView.vue`, `catalog.ts`, `contacto.ts`, `style.css`, `landing/index.html`, `landing/public/` |

## Orden de ejecución sugerido

1. `/impeccable harden`: timeout, carrito persistente y actualización del SW.
2. `/impeccable adapt` + `layout`: modal de la landing y barra de cobro del POS.
3. `/impeccable distill`: efectivo rápido, fusión de líneas y modificadores.
4. `/frontend-design:frontend-design`: primera pantalla y promociones de la landing.
5. `/impeccable optimize`: imágenes y bundle.
6. `/impeccable polish`, y repetir `critique` + `audit` para comparar puntuaciones.
