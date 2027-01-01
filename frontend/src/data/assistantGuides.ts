import MiniSearch from 'minisearch'

export type PosRol = 'repartidor' | 'cajero' | 'gerente' | 'administrador'
export type PosTab = 'caja' | 'catalogo' | 'ordenes' | 'reparto' | 'admin'

export interface TourStep {
  element: string
  title: string
  description: string
}

export interface AssistantGuide {
  id: string
  title: string
  summary: string
  tab: PosTab | 'general'
  roles: PosRol[]
  keywords: string[]
  steps: string[]
  tour?: TourStep[]
}

export const ASSISTANT_GUIDES: AssistantGuide[] = [
  {
    id: 'extra-en-combos',
    title: 'Precio incluido y opciones de combo',
    summary: 'El extra de cada molote es su precio menos el precio incluido del combo.',
    tab: 'admin',
    roles: ['gerente', 'administrador'],
    keywords: ['combo', 'extra', 'molote', 'birria', 'precio', 'incluido', 'diferencia', 'opcion'],
    steps: [
      'Ve a Admin y abre Combos para ver el precio incluido de cada grupo.',
      'El cliente paga la diferencia entre el precio del producto elegido y ese precio; nunca hay descuento.',
      'Si subes el precio de los molotes normales, sube también el precio incluido.',
      'Para agregar un producto nuevo a un combo, márcalo en "Opción en combos" al crearlo o editarlo.',
    ],
  },
  {
    id: 'abrir-turno',
    title: 'Abrir turno de caja',
    summary: 'Inicia operaciones seleccionando horario vigente y fondo inicial.',
    tab: 'caja',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['apertura', 'turno', 'fondo', 'iniciar', 'horario', 'caja', 'efectivo'],
    steps: [
      'Ve a la pestaña Caja.',
      'Selecciona el horario vigente del turno (ej. Fin de semana o Entre semana).',
      'Captura el fondo inicial en efectivo.',
      'Presiona Abrir Turno para sincronizar el catálogo en local (offline-first).',
    ],
    tour: [
      {
        element: '[data-tour="nav-caja"]',
        title: 'Pestaña Caja',
        description: 'Desde aquí abres y cierras tu turno y registras el fondo inicial.',
      },
      {
        element: '[data-tour="status-red"]',
        title: 'Estado de conexión',
        description: 'Indica si el POS está En línea o trabajando en modo Offline seguro.',
      },
    ],
  },
  {
    id: 'cerrar-turno',
    title: 'Cerrar turno y arqueo',
    summary: 'Revisa pagos pendientes, cuenta efectivo y genera el corte.',
    tab: 'caja',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['cerrar', 'corte', 'arqueo', 'turno', 'sobrante', 'faltante', 'pendiente'],
    steps: [
      'El turno no se cierra con órdenes ABIERTA o EN_COCINA: cóbralas o cancélalas en Órdenes.',
      'Tampoco se cierra con ventas sin sincronizar en este dispositivo: ve a Órdenes y pulsa "Sync offline"; las rechazadas se resuelven ahí mismo.',
      'Verifica en Caja si hay órdenes PENDIENTE_PAGO antes de cerrar (solo avisan, no bloquean).',
      'Cuenta el efectivo físico y captúralo en el campo de arqueo.',
      'Agrega notas si existe alguna diferencia y presiona Cerrar Turno.',
      'Conserva el ticket impreso para entrega de turno.',
    ],
    tour: [
      {
        element: '[data-tour="nav-caja"]',
        title: 'Cierre de Caja',
        description: 'Entra a Caja para revisar el aviso de pagos pendientes y realizar el arqueo.',
      },
    ],
  },
  {
    id: 'tomar-pedido-menu',
    title: 'Tomar pedido y filtrar por menú',
    summary: 'Usa menús agrupados, categorías, combos y modificadores.',
    tab: 'catalogo',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['pedido', 'orden', 'venta', 'menu', 'menú', 'combo', 'modificador', 'bebida', 'agua', 'refresco', 'buscar', 'cobrar', 'mixto', 'consomé', 'cortesía', 'queso', 'extra'],
    steps: [
      'En Catálogo, el POS preselecciona el menú vigente del turno abierto.',
      'Cambia a "Todos los menús" o a otro menú cuando lo necesites; bebidas compartidas aparecen en cada menú al que pertenecen.',
      'Combina con Alimentos, Bebidas, Promociones o Extras y usa el buscador.',
      'Agrega productos, elige modificadores o componentes de combo y cobra con pago simple o mixto.',
      'En un combo, las opciones más caras suman la diferencia (ej. Molote de Birria +$5). Si aparece "Cambió el precio", confirma el total antes de cobrar.',
      'En celular, el total y "Cobrar" están siempre abajo; toca el total para ver la comanda.',
      'En efectivo toca "Exacto", "$100", "$200" o "$500" y confirma: el cambio se muestra en grande. En pago mixto el segundo monto se calcula solo.',
      'Tarjeta y transferencia piden referencia, y los canales con mesa piden elegir mesa antes de cobrar.',
      'Si un cobro falló o no sabes si quedó registrado, revisa Órdenes antes de volver a cobrar.',
      'La Orden de 3 Quesabirrias incluye un consomé de cortesía (8 oz): entrégalo sin cobrarlo aparte.',
      'El Extra de queso solo existe para molotes sueltos; no aplica dentro de un combo.',
    ],
    tour: [
      {
        element: '[data-tour="nav-catalogo"]',
        title: 'Catálogo por Menú',
        description: 'Arma comandas filtrando por menú vigente, categorías y modificadores.',
      },
    ],
  },
  {
    id: 'validar-comprobante-wa',
    title: 'Validar comprobante de WhatsApp',
    summary: 'Usa zoom/rotación, revisa duplicados y confirma en la app bancaria.',
    tab: 'ordenes',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['whatsapp', 'comprobante', 'pago', 'transferencia', 'deposito', 'depósito', 'zoom', 'rotar', 'duplicado', 'validar', 'rechazar', 'eta', 'tiempo'],
    steps: [
      'Abre la pestaña Órdenes y ubica el pedido en estado PENDIENTE_PAGO.',
      'Haz clic en "Validar comprobante" para abrir el visor con zoom (50%–400%), arrastre y rotación 90°.',
      'Revisa la alerta automática si el archivo ya se había usado (hash duplicado).',
      'Verifica SIEMPRE en tu app bancaria que el pago haya ingresado a la cuenta del negocio.',
      'Confirma el pago (el POS sugiere 15–20 min y avisa al cliente por WhatsApp) o rechaza indicando el motivo.',
    ],
    tour: [
      {
        element: '[data-tour="nav-ordenes"]',
        title: 'Órdenes y WhatsApp',
        description: 'Aquí aparecen las comandas abiertas y los pedidos nuevos de WhatsApp.',
      },
      {
        element: '[data-tour="btn-alertas"]',
        title: 'Alertas y Push',
        description: 'Mantén activas las alertas para escuchar el timbre cuando llegue un pedido.',
      },
    ],
  },
  {
    id: 'impresion-bluetooth-android',
    title: 'Imprimir tickets 58mm/80mm (macOS, Windows, Linux y Android)',
    summary: 'Configura Bluetooth (BLE), USB Directo (WebUSB), WebSerial (Classic SPP), RawBT o HTML sin fallback silencioso ni basura en el papel.',
    tab: 'ordenes',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: [
      'imprimir',
      'impresion',
      'impresión',
      'impresora',
      'bluetooth',
      'auto',
      '58mm',
      '80mm',
      'android',
      'macos',
      'mac',
      'windows',
      'linux',
      'usb',
      'webusb',
      'webserial',
      'cups',
      'rawbt',
      'ble',
      'spp',
      'ticket',
      'prueba',
      'basura',
      'caracteres',
      'logo',
      'termica',
      'térmica',
    ],
    steps: [
      'Ve a la pestaña Órdenes y toca el botón de impresora (58mm/80mm) arriba a la derecha.',
      'El modo "Auto (detecta BLE / USB / Serial / Navegador)" revisa en orden: 1) Bluetooth BLE conectado en sesión, 2) WebUSB autorizada, 3) WebSerial autorizada, 4) móvil BLE y 5) Navegador HTML. Una vez autorizada una impresora USB o Serial una sola vez, se detecta automáticamente tras recargar.',
      'En Bluetooth (BLE), si no imprime o saca caracteres raros, desactiva "Imprimir logo (GS v 0)" y cambia "Modo / Chunk BLE" a "20B sin respuesta".',
      'Por cable USB en macOS/Linux/Android usa "Autorizar USB" (WebUSB). Si macOS/CUPS bloquea la interfaz (SecurityError/NetworkError), libera la impresora en el sistema o prueba WebSerial / Bluetooth.',
      'Si tu impresora USB o Bluetooth Classic expone un puerto serial (/dev/cu.*, COMx o /dev/ttyUSB*), usa "Autorizar Serial" (WebSerial). El modo Auto nunca hace fallback silencioso a HTML para evitar metros de caracteres basura.',
      'En Android con impresoras Classic SPP sin BLE, usa "Android Bluetooth / RawBT (SPP + BLE)".',
      'Presiona "Ticket de prueba (solo texto)" para diagnosticar tu conexión antes de activar "Imprimir al cobrar". Si falla un método directo, usa el botón explícito "Imprimir por navegador (HTML)".',
    ],
    tour: [
      {
        element: '[data-tour="nav-ordenes"]',
        title: 'Configurar Impresora en Órdenes',
        description: 'Desde Órdenes eliges Bluetooth BLE, WebUSB, WebSerial o RawBT, ajustas logo/chunk BLE y emites un Ticket de prueba (solo texto).',
      },
    ],
  },
  {
    id: 'precio-libre-pin',
    title: 'Vender a precio libre o cobrar envío manual',
    summary: 'Pedido Especial y Envío a domicilio piden PIN de supervisor y conexión.',
    tab: 'catalogo',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['precio libre', 'especial', 'pedido especial', 'envio', 'envío', 'domicilio', 'pin', 'supervisor', 'sys-custom', 'sys-delivery', 'manual'],
    steps: [
      'En Catálogo, toca "Pedido Especial" o "Envío a domicilio".',
      'Escribe la descripción y un precio mayor a cero.',
      'Si eres cajero, pide el PIN de supervisor. Requiere conexión a internet: sin conexión no se puede usar.',
      'Si el POS vuelve a pedir el PIN al cobrar, captúralo en el campo "PIN de supervisor". Los gerentes y administradores no necesitan PIN.',
    ],
  },
  {
    id: 'retiro-efectivo',
    title: 'Retirar efectivo de la caja',
    summary: 'El retiro no puede superar el efectivo esperado.',
    tab: 'caja',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['retiro', 'retirar', 'efectivo', 'saldo', 'insuficiente', 'gasto', 'propina', 'entrada'],
    steps: [
      'En Caja, elige "- Retiro" y captura concepto y monto (el cajero necesita PIN de supervisor).',
      'El monto no puede superar el efectivo esperado; las propinas en efectivo no cuentan para ese saldo.',
      'El mismo límite aplica a los gastos de Finanzas que se pagan con la caja.',
    ],
  },
  {
    id: 'ventas-offline-rechazadas',
    title: 'Resolver una venta offline rechazada',
    summary: 'Descarta con PIN y recaptura solo si recibiste el dinero.',
    tab: 'ordenes',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['rechazada', 'rechazo', 'descartar', 'recapturar', 'sin sincronizar', 'offline', 'pendiente', 'sync', 'agotado', 'error'],
    steps: [
      'En Órdenes revisa "Ventas sin sincronizar": hora, total, productos, pagos y el motivo del error.',
      'Si el motivo pide PIN de supervisor, no la descartes ni la captures de nuevo: un supervisor inicia sesión en este dispositivo y pulsa "Sync offline".',
      'Para cualquier otro rechazo, pulsa "Descartar", escribe el motivo y el PIN de supervisor (requiere conexión).',
      'Después del descarte captura la venta de nuevo en Catálogo, solo si ya recibiste el dinero.',
      'El aviso "Por volver a capturar" se pierde al recargar o cerrar la app: captura la venta de inmediato.',
      'Si el POS avisa que la venta ya estaba registrada, no la vuelvas a capturar.',
    ],
    tour: [
      {
        element: '[data-tour="nav-ordenes"]',
        title: 'Ventas sin sincronizar',
        description: 'En Órdenes aparecen las ventas guardadas en este dispositivo y las rechazadas.',
      },
    ],
  },
  {
    id: 'cancelar-orden-pin',
    title: 'Cancelar orden o ítem con PIN',
    summary: 'Solicita autorización de gerente o administrador para cancelar.',
    tab: 'ordenes',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['cancelar', 'cancelacion', 'cancelación', 'pin', 'supervisor', 'motivo', 'anular', 'reingresa', 'stock'],
    steps: [
      'En Órdenes, pulsa "Cancelar (PIN)" en la orden a cancelar.',
      'Escribe el motivo obligatorio de la cancelación.',
      'Solicita a un Gerente o Administrador que ingrese su PIN de autorización.',
      'Indica si los productos reingresan a stock o se registran como pérdida.',
    ],
  },
  {
    id: 'modo-offline',
    title: 'Trabajar sin internet (Offline-First)',
    summary: 'Sigue cobrando; después confirma que las ventas se hayan enviado.',
    tab: 'general',
    roles: ['repartidor', 'cajero', 'gerente', 'administrador'],
    keywords: ['offline', 'internet', 'red', 'conexion', 'conexión', 'sincronizar', 'pendiente', 'dexie', 'ticket'],
    steps: [
      'Si el indicador superior cambia a "Offline", no detengas la operación.',
      'Las ventas se guardan en este dispositivo. No hay precio libre para cajero ni cupones sin conexión.',
      'Los tickets térmicos (58mm/80mm) se imprimen localmente con la configuración guardada.',
      'Con conexión, las ventas en cola se envían solas cada 30 segundos; en Órdenes puedes pulsar "Sync offline" para no esperar. No se duplican.',
      'Si recargas sin red verás "Turno abierto (sin verificar)": puedes vender, no abras otro turno. Sin conexión no se puede cerrar sesión.',
      'Si el servidor no responde en 10 segundos al cobrar, la venta queda en cola y se envía sola: no la captures de nuevo. Con cupón o PIN, revisa Órdenes antes de cobrar otra vez.',
      'Si la app se recarga, el carrito se recupera. Una versión nueva se instala sola al terminar la venta.',
      'No borres los datos del navegador mientras haya ventas sin sincronizar.',
    ],
    tour: [
      {
        element: '[data-tour="status-red"]',
        title: 'Indicador de Red',
        description: 'En verde estás En línea; en ámbar operas Offline. Al reconectar, revisa en Órdenes que no queden ventas pendientes.',
      },
    ],
  },
  {
    id: 'alertas-push-sonido',
    title: 'Activar timbre y notificaciones Push',
    summary: 'Recibe alertas inmediatas de pedidos WhatsApp y comprobantes.',
    tab: 'general',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['alerta', 'alertas', 'sonido', 'timbre', 'push', 'notificacion', 'notificación', 'campana'],
    steps: [
      'Haz clic en el botón "Alertas" en la barra superior.',
      'Acepta el permiso de notificaciones en el navegador.',
      'Escucharás un timbre de confirmación indicando que las alertas quedaron activas.',
    ],
    tour: [
      {
        element: '[data-tour="btn-alertas"]',
        title: 'Botón de Alertas',
        description: 'Activa aquí las notificaciones Push y el aviso sonoro de WhatsApp.',
      },
    ],
  },
  {
    id: 'inventario-y-compras',
    title: 'Registrar compras e inventario',
    summary: 'Conversión automática SI (kg→g, L→ml) y promedio ponderado.',
    tab: 'admin',
    roles: ['gerente', 'administrador'],
    keywords: ['inventario', 'insumo', 'compra', 'stock', 'kardex', 'conversion', 'conversión', 'promedio', 'ponderado', 'kg', 'litro'],
    steps: [
      'Ve a Admin → Inventario.',
      'Revisa los insumos marcados con alerta de stock bajo.',
      'Pulsa Registrar compra, elige presentación o unidad y captura cantidad y costo total.',
      'El sistema convierte automáticamente a unidad base y actualiza el costo promedio ponderado.',
    ],
    tour: [
      {
        element: '[data-tour="nav-admin"]',
        title: 'Panel Admin',
        description: 'Gestiona catálogo, inventario, recetas, finanzas, reportes y configuración.',
      },
    ],
  },
  {
    id: 'recetas-y-costeo',
    title: 'Configurar recetas y márgenes',
    summary: 'Vincula insumos a productos simples, empaques y modificadores.',
    tab: 'admin',
    roles: ['gerente', 'administrador'],
    keywords: ['receta', 'recetas', 'costo', 'margen', 'empaque', 'modificador', 'combo', 'ingrediente'],
    steps: [
      'Entra a Admin → Recetas.',
      'Selecciona un producto simple (los combos se descomponen automáticamente).',
      'Agrega insumos de receta base, empaques por canal y deltas de modificadores.',
      'Verifica el costo teórico y el margen de ganancia en tiempo real.',
    ],
  },
  {
    id: 'finanzas-mermas-gastos',
    title: 'Registrar mermas y gastos',
    summary: 'Descuenta mermas del inventario y cuadra gastos pagados de caja.',
    tab: 'admin',
    roles: ['gerente', 'administrador'],
    keywords: ['merma', 'mermas', 'gasto', 'gastos', 'finanzas', 'fijo', 'variable', 'retiro', 'perdida', 'pérdida'],
    steps: [
      'Abre Admin → Finanzas.',
      'Para merma: elige insumo o producto preparado (explota receta) y el motivo.',
      'Para gasto: selecciona categoría, tipo (fijo/variable) y monto.',
      'Un gasto pagado de la caja no puede superar el efectivo esperado.',
      'Si se pagó desde caja abierta, marca el retiro de caja (o desde Caja → Retiro activa "Registrar también como gasto en Finanzas" con PIN) para cuadrar el arqueo sin duplicar.',
    ],
  },
  {
    id: 'reportes-pl-csv',
    title: 'Consultar P&L, exportar CSV y enviar por correo',
    summary: 'Revisa utilidad real, Top 10 productos, descarga CSV o envíalos a tu correo.',
    tab: 'admin',
    roles: ['gerente', 'administrador'],
    keywords: ['reporte', 'reportes', 'utilidad', 'pl', 'p&l', 'ganancia', 'csv', 'excel', 'exportar', 'ventas', 'top', 'correo', 'email', 'enviar'],
    steps: [
      'Ve a Admin → Reportes.',
      'Selecciona el rango de fechas del periodo (hasta 366 días para envío por correo).',
      'Analiza ventas por canal/método de pago, costos, mermas, gastos y utilidad real.',
      'Descarga los CSV (resumen, ventas, gastos o mermas) compatibles con Excel (UTF-8) o usa "Enviar a mi correo" para recibir el resumen P&L en HTML y los CSV adjuntos en tu propio correo de usuario.',
    ],
  },
  {
    id: 'config-envios-banco',
    title: 'Configurar envíos, CLABE, retención y alertas críticas',
    summary: 'Administra parámetros dinámicos del bot, comprobantes y alertas por correo.',
    tab: 'admin',
    roles: ['administrador'],
    keywords: ['configuracion', 'configuración', 'clabe', 'banco', 'titular', 'envio', 'envíos', 'domicilio', 'toggle', 'rotacion', 'rotación', 'retencion', 'retención', '60', '30', 'dias', 'días', 'alertas', 'criticas', 'críticas', 'fallos', 'cooldown', 'notificaciones'],
    steps: [
      'Ve a Admin → Configuración.',
      'En Bot WhatsApp y Envíos puedes encender o apagar "Ofrecer envíos a domicilio".',
      'En Cuenta para Depósito / Transferencia actualiza Banco, Titular y CLABE.',
      'Ajusta "Rotación de comprobantes (días de retención)" (60 bimestral o 30 mensual).',
      'En "Notificaciones y Alertas" controla las alertas por correo ante fallos críticos, el cooldown en minutos y correos adicionales de respaldo.',
    ],
  },
  {
    id: 'datos-contacto',
    title: 'Cambiar teléfonos y correo de contacto',
    summary: 'Diferencia el teléfono del bot de órdenes del contacto del negocio.',
    tab: 'admin',
    roles: ['administrador'],
    keywords: ['contacto', 'telefono', 'teléfono', 'bot', 'whatsapp', 'correo', 'landing', 'ticket', 'negocio'],
    steps: [
      'Ve a Admin → Configuración → Datos del Negocio.',
      '"Teléfono del bot de órdenes": a este número llegan los pedidos de la página web. Solo dígitos con lada.',
      '"Teléfono WhatsApp del negocio": contacto directo con el negocio. Solo dígitos con lada.',
      '"Teléfono visible en landing y tickets" y "Correo de contacto": lo que ve el cliente.',
      'Guarda cambios. La página web tarda hasta un minuto; la PWA lo toma al volver a abrirse.',
    ],
  },
  {
    id: 'usuarios-roles-pin',
    title: 'Gestionar usuarios, roles y PIN',
    summary: 'Da de alta personal, asigna permisos y rota PINs de supervisor.',
    tab: 'admin',
    roles: ['administrador'],
    keywords: ['usuario', 'usuarios', 'rol', 'roles', 'permiso', 'permisos', 'pin', 'password', 'contraseña', 'alta'],
    steps: [
      'Abre Admin → Usuarios y PIN.',
      'Crea o edita el usuario asignando el rol mínimo necesario (cajero, gerente o administrador).',
      'Configura un PIN numérico para gerentes y administradores (se almacena hasheado).',
      'Si cambias roles, pide al usuario cerrar sesión e ingresar nuevamente.',
    ],
  },
  {
    id: 'agotado-86',
    title: 'Marcar o reactivar un producto como "86 Agotado"',
    summary: 'Oculta en 1 clic un platillo agotado en el POS, la Landing y el Bot de WhatsApp.',
    tab: 'catalogo',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['86', 'agotado', 'disponible', 'sin stock', 'acabo', 'acabó', 'ocultar', 'platillo', 'guiso'],
    steps: [
      'En la pestaña Catálogo, ubica la tarjeta del producto que se terminó.',
      'Presiona el botón "86 Agotado" (requiere conexión a internet y no pide PIN).',
      'El producto se oculta al instante del Bot de WhatsApp y la Landing Pública, y queda bloqueado en el POS y en opciones de combos.',
      'Si vuelves a preparar más, pulsa "Disponible". Además, todos los agotados se reinician automáticamente cada madrugada a las 05:00.',
    ],
  },
  {
    id: 'venta-sugerida',
    title: 'Configurar la venta sugerida del bot de WhatsApp',
    summary: 'Define qué complemento ofrece el bot al finalizar el pedido y revisa cuántos clientes lo aceptan.',
    tab: 'admin',
    roles: ['gerente', 'administrador'],
    keywords: ['upsell', 'venta sugerida', 'sugerencia', 'complemento', 'bebida', 'consome', 'consomé', 'conversion', 'whatsapp', 'bot', 'ofrecer'],
    steps: [
      'En Admin → Productos y Precios, baja al panel "Venta sugerida en WhatsApp".',
      'Elige con qué pedido aplica, qué producto ofrecer, el mensaje y la prioridad (el número menor va primero).',
      'Marca en "No ofrecer si el pedido ya incluye" lo que ya trae ese complemento.',
      'El bot ofrece como máximo una sugerencia por pedido; puedes pausar cualquier regla y ver la conversión de 30 días.',
    ],
  },
  {
    id: 'ia-bot-modelo',
    title: 'Probar y cambiar el modelo de IA del bot',
    summary: 'Cambia el modelo sin desplegar, pruébalo antes de guardarlo y enciende o apaga la IA.',
    tab: 'admin',
    roles: ['administrador'],
    keywords: ['ia', 'inteligencia artificial', 'modelo', 'openrouter', 'llave', 'token', 'probar', 'nlu', 'gemini', 'bot'],
    steps: [
      'En Admin → Configuración, busca el bloque del Bot de WhatsApp.',
      'Escribe el modelo y pulsa "Probar modelo" para ver cómo interpreta una frase de ejemplo.',
      'Si el resultado es correcto, pulsa "Guardar cambios" y enciende "Usar IA para mensajes que el bot no entienda".',
      'La llave se instala en el servidor, nunca en esta pantalla. Si vence o se agota, llega un correo de alerta.',
    ],
  },
  {
    id: 'handoff-whatsapp',
    title: 'Atender chats de WhatsApp derivados a humano y avanzar estados',
    summary: 'Responde directamente desde el POS cuando un cliente pide hablar con una persona y actualiza el avance de cocina.',
    tab: 'ordenes',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['handoff', 'humano', 'chat', 'whatsapp', 'persona', 'queja', 'bandeja', 'devolver', 'bot', 'cocina', 'lista', 'reparto', 'entregada', 'comer aqui', 'referencias'],
    steps: [
      'Cuando un cliente pide hablar con una persona o reporta una queja, sonará alerta y aparecerá un contador en el botón de Chats WhatsApp en Órdenes.',
      'Abre la bandeja de chats, pulsa "Tomar chat" y responde (puedes usar las respuestas rápidas); el bot permanece en silencio mientras atiendes.',
      'Al terminar, pulsa "Devolver al bot" para que el cliente vuelva al menú automático.',
      'Para pedidos cobrados, usa los botones 1-clic (Lista → En reparto → Entregada) para avisar automáticamente al cliente por WhatsApp.',
    ],
  },
  {
    id: 'entregas-reparto',
    title: 'Entregas a domicilio (Reparto y Maps)',
    summary: 'Toma pedidos listos, abre la ubicación en Maps y marca la entrega.',
    tab: 'reparto',
    roles: ['repartidor', 'cajero', 'gerente', 'administrador'],
    keywords: ['reparto', 'repartidor', 'domicilio', 'entrega', 'maps', 'ubicacion', 'ubicación', 'llamar', 'whatsapp', 'entregada'],
    steps: [
      'Entra a la pestaña Reparto y confirma que tu estado esté en "Disponible".',
      'Revisa los pedidos sugeridos o disponibles, productos, notas, dirección y referencias del cliente.',
      'Pulsa "Tomar y salir a entregar" para pasar a "En ruta", calcular el ETA dinámico y enviar al cliente el enlace de rastreo por WhatsApp.',
      'Usa "Abrir en Maps", "Llamar" o "WhatsApp" si necesitas contactar al cliente en ruta (opcional: vincula Traccar Client con tu token para rastreo en segundo plano).',
      'Al entregar el pedido, pulsa "Marcar Entregada" para volver a "Disponible" y cerrar la entrega.',
    ],
    tour: [
      {
        element: '[data-tour="nav-reparto"]',
        title: 'Pestaña Reparto',
        description: 'Consulta aquí los pedidos a domicilio listos para salir y márcalos como entregados.',
      },
    ],
  },
  {
    id: 'publicar-facebook-redes',
    title: 'Publicar promociones en Facebook y configurar redes sociales',
    summary: 'Publica avisos o platillos directo a la Página oficial de Facebook desde Admin y administra los enlaces de Facebook e Instagram.',
    tab: 'admin',
    roles: ['gerente', 'administrador'],
    keywords: ['facebook', 'instagram', 'meta', 'redes', 'sociales', 'publicar', 'promocion', 'promoción', 'feed', 'landing', 'post'],
    steps: [
      'En Admin → Productos y Precios, pulsa "Publicar en Facebook" (o "Facebook" en la fila de cualquier producto/promoción para precargar nombre, precio, descripción y foto).',
      'Edita el texto, verifica la vista previa y la URL https:// de imagen (opcional) y pulsa "Publicar en Facebook".',
      'Al confirmarse, el sistema limpia la caché del feed público y muestra el enlace directo al post en Facebook.',
      'Solo Administrador: en Admin → Configuración (bloque Datos del Negocio) puedes editar las URLs públicas https:// de "Página de Facebook" y "Perfil de Instagram" que aparecen en la Landing Pública.',
    ],
  },
  {
    id: 'correo-corporativo',
    title: 'Acceder al correo corporativo (@birriaelmuneco.com)',
    summary: 'Consulta tu buzón desde el webmail o configúralo en tu celular.',
    tab: 'general',
    roles: ['repartidor', 'cajero', 'gerente', 'administrador'],
    keywords: ['correo', 'email', 'mail', 'webmail', 'snappymail', 'imap', 'smtp', 'outlook', 'gmail', 'buzon', 'buzón', 'ordenes'],
    steps: [
      'Desde cualquier navegador entra a https://webmail.birriaelmuneco.com.',
      'Inicia sesión con tu correo completo (@birriaelmuneco.com) y tu contraseña de correo (distinta a la del POS).',
      'Para apps móviles/PC usa IMAP mail.birriaelmuneco.com puerto 993 (SSL/TLS) y SMTP puerto 465 (SSL/TLS) o 587 (STARTTLS).',
      'Si olvidaste tu contraseña de correo, solicítala al Administrador (Orlando).',
    ],
  },
  {
    id: 'campanas-cupones-club',
    title: 'Campañas, Club Birriero y cupones',
    summary: 'Canjea cupones online en caja, programa posts de Facebook y gestiona referidos.',
    tab: 'admin',
    roles: ['cajero', 'gerente', 'administrador'],
    keywords: ['cupon', 'cupón', 'club', 'birriero', 'referido', 'campaña', 'facebook', 'programar', 'gratis', 'descuento', 'dinamica', 'dinámica'],
    steps: [
      'En Catálogo (solo con conexión a internet), ingresa el código del cupón (ej. CLUB-XXXX) y pulsa Aplicar para validar compra mínima y producto regalo.',
      'El descuento se calcula automáticamente en el servidor; si la orden se cancela o expira, el cupón vuelve a quedar disponible.',
      'En Admin → Campañas puedes activar/pausar campañas, ajustar consumos mínimos (entre semana vs fin de semana) y emitir cupones manuales para ganadores de dinámicas en Facebook.',
      'En Admin → Productos y Precios puedes usar "Guardar y Publicar en Facebook" y programar la fecha/hora (+10 min a +30 días) con el disclaimer legal de Meta.',
    ],
  },
]

export function guidesForRole(roles: string[]): AssistantGuide[] {
  const effectiveRoles = roles.length > 0 ? roles : ['cajero']
  return ASSISTANT_GUIDES.filter((guide) =>
    guide.roles.some((allowedRole) => effectiveRoles.includes(allowedRole)),
  )
}

export function contextualGuides(tab: PosTab, roles: string[]): AssistantGuide[] {
  const allowed = guidesForRole(roles)
  return allowed.filter((guide) => guide.tab === tab || guide.tab === 'general')
}

export function createAssistantSearch(guides: AssistantGuide[]): MiniSearch<AssistantGuide> {
  const miniSearch = new MiniSearch<AssistantGuide>({
    fields: ['title', 'summary', 'keywordsText', 'stepsText'],
    storeFields: ['id'],
    searchOptions: {
      boost: { title: 4, keywordsText: 3, summary: 2, stepsText: 1 },
      prefix: true,
      fuzzy: 0.25,
    },
    extractField: (document, fieldName) => {
      if (fieldName === 'keywordsText') return document.keywords.join(' ')
      if (fieldName === 'stepsText') return document.steps.join(' ')
      const val = document[fieldName as keyof AssistantGuide]
      return typeof val === 'string' ? val : ''
    },
  })

  miniSearch.addAll(guides)
  return miniSearch
}

export function searchAssistantGuides(
  query: string,
  tab: PosTab,
  roles: string[],
): AssistantGuide[] {
  const allowed = guidesForRole(roles)
  const trimmed = query.trim()
  if (!trimmed) {
    return contextualGuides(tab, roles)
  }

  const index = createAssistantSearch(allowed)
  const hits = index.search(trimmed)
  const byId = new Map(allowed.map((g) => [g.id, g]))
  return hits
    .map((hit) => byId.get(String(hit.id)))
    .filter((guide): guide is AssistantGuide => Boolean(guide))
}
