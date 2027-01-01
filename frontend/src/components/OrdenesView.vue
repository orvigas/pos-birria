<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import AvisoCambio from './AvisoCambio.vue'
import CobroEfectivo from './CobroEfectivo.vue'
import MetodosPago from './MetodosPago.vue'
import {
  AlertTriangle,
  Bike,
  Bluetooth,
  CheckCircle2,
  ChefHat,
  MapPin,
  MessageSquare,
  PackageCheck,
  Printer,
  Receipt,
  ShoppingBag,
  Utensils,
  X,
} from '@lucide/vue'
import CajaResumenBarra from './CajaResumenBarra.vue'
import ComprobanteViewer from './ComprobanteViewer.vue'
import MapaRepartoModal from './MapaRepartoModal.vue'
import WhatsappHandoffDrawer from './WhatsappHandoffDrawer.vue'
import { API_BASE_URL, buildHeaders } from '../services/api'
import {
  conectarBluetooth,
  conectarImpresoraUsb,
  desconectarBluetooth,
  desconectarImpresoraUsb,
  detectarImpresoraDisponible,
  extractMapsUrl,
  generarTicketPrueba,
  getBluetoothPrinterStatus,
  getWebSerialPrinterStatus,
  getWebUsbAuthorizedStatus,
  getWebUsbPrinterStatus,
  imprimirTicket,
  imprimirTicketHtml,
  imprimirTicketPrueba,
  imprimirWebSerial,
  isAndroidDevice,
  isWebBluetoothSupported,
  isWebSerialSupported,
  isWebUsbSupported,
  loadPrinterSettings,
  onBluetoothStatusChange,
  onPrinterDevicesChange,
  savePrinterSettings,
  type BluetoothPrinterStatus,
  type DetectedPrinter,
  type PrinterSettings,
  type TicketOrden,
  type WebSerialPrinterStatus,
  type WebUsbAuthorizedStatus,
  type WebUsbPrinterStatus,
} from '../services/printer'
import { useAuthStore } from '../stores/auth'
import { useCajaStore } from '../stores/caja'
import {
  centavosAPesos,
  faltaReferencia, pesosACentavos,
  useOrdenesStore,
  type EstadoOperativoOrden,
  type OrdenDetalle,
  type PagoInput,
} from '../stores/ordenes'
import { useSystemStore } from '../stores/system'
import type { PendingSaleRecord } from '../db/dexie'
import { useWhatsappHandoffStore } from '../stores/whatsappHandoff'
import { useRepartoStore } from '../stores/reparto'
import { useCatalogoStore } from '../stores/catalogo'

const authStore = useAuthStore()
const ordenesStore = useOrdenesStore()
const cajaStore = useCajaStore()
const handoffStore = useWhatsappHandoffStore()
const repartoStore = useRepartoStore()
const catalogoStore = useCatalogoStore()
const showHandoffDrawer = ref(false)
const showMapaReparto = ref(false)
const ordenAsignandoReparto = ref<OrdenDetalle | null>(null)
const repartidorSeleccionadoId = ref<number | null>(null)

const printerSettings = ref<PrinterSettings>(loadPrinterSettings())
const showPrinterConfig = ref(false)
const bleStatus = ref<BluetoothPrinterStatus>(getBluetoothPrinterStatus())
const usbStatus = ref<WebUsbPrinterStatus>(getWebUsbPrinterStatus())
const usbAuthorizedStatus = ref<WebUsbAuthorizedStatus>({
  supported: isWebUsbSupported(),
  authorized: false,
  deviceCount: 0,
  deviceName: null,
})
const serialStatus = ref<WebSerialPrinterStatus>({
  supported: isWebSerialSupported(),
  authorized: false,
  portCount: 0,
})
const detectedPrinter = ref<DetectedPrinter>({
  method: 'html',
  label: 'Auto: Navegador HTML',
  ready: true,
})
const bleConnecting = ref(false)
const usbConnecting = ref(false)
const serialConnecting = ref(false)
const printerError = ref<string | null>(null)
const lastFailedTicket = ref<TicketOrden | null>(null)
const webSerialSupported = isWebSerialSupported()
const webUsbSupported = isWebUsbSupported()
const webBluetoothSupported = isWebBluetoothSupported()
const androidDevice = isAndroidDevice()

const bleModePreset = computed<string>({
  get() {
    if (printerSettings.value.bleWriteMode === 'without-response') return '20-no-resp'
    if (printerSettings.value.bleWriteMode === 'with-response') return '64-with-resp'
    return 'auto'
  },
  set(val: string) {
    if (val === '20-no-resp') {
      printerSettings.value.bleWriteMode = 'without-response'
      printerSettings.value.bleChunkSize = 20
    } else if (val === '64-with-resp') {
      printerSettings.value.bleWriteMode = 'with-response'
      printerSettings.value.bleChunkSize = 64
    } else {
      printerSettings.value.bleWriteMode = 'auto'
      printerSettings.value.bleChunkSize = 64
    }
    updatePrinterSettings()
  },
})

function refreshBleStatus(): void {
  bleStatus.value = getBluetoothPrinterStatus()
}

function refreshUsbStatus(): void {
  usbStatus.value = getWebUsbPrinterStatus()
}

async function refreshPrinterDetection(): Promise<void> {
  refreshBleStatus()
  refreshUsbStatus()
  const [usbAuth, serial, detected] = await Promise.all([
    getWebUsbAuthorizedStatus(),
    getWebSerialPrinterStatus(),
    detectarImpresoraDisponible(),
  ])
  usbAuthorizedStatus.value = usbAuth
  serialStatus.value = serial
  detectedPrinter.value = detected
}

const usbAutorizadaLista = computed(
  () => usbStatus.value.connected || usbAuthorizedStatus.value.authorized,
)

const usbLabel = computed(() => {
  if (usbStatus.value.connected) {
    return `Autorizada (lista) · ${usbStatus.value.deviceName ?? 'USB'}`
  }
  if (usbAuthorizedStatus.value.authorized) {
    return `Autorizada (lista) · ${usbAuthorizedStatus.value.deviceName ?? 'USB'}`
  }
  return 'Sin autorizar'
})

async function handleConectarBluetooth(): Promise<void> {
  printerError.value = null
  lastFailedTicket.value = null
  mensaje.value = null
  bleConnecting.value = true
  try {
    bleStatus.value = await conectarBluetooth()
    await refreshPrinterDetection()
    mensaje.value = `Impresora Bluetooth conectada: ${bleStatus.value.deviceName ?? 'BLE'}.`
  } catch (err) {
    printerError.value =
      err instanceof Error ? err.message : 'No se pudo conectar la impresora Bluetooth.'
    await refreshPrinterDetection()
  } finally {
    bleConnecting.value = false
  }
}

async function handleDesconectarBluetooth(): Promise<void> {
  desconectarBluetooth()
  await refreshPrinterDetection()
  printerError.value = null
  lastFailedTicket.value = null
  mensaje.value = 'Impresora Bluetooth desconectada.'
}

async function handleConectarUsb(includeAllDevices = false): Promise<void> {
  printerError.value = null
  lastFailedTicket.value = null
  mensaje.value = null
  usbConnecting.value = true
  try {
    usbStatus.value = await conectarImpresoraUsb({ includeAllDevices })
    await refreshPrinterDetection()
    mensaje.value = `Impresora USB autorizada (lista): ${usbStatus.value.deviceName ?? 'USB'}.`
  } catch (err) {
    printerError.value =
      err instanceof Error ? err.message : 'No se pudo autorizar la impresora USB.'
    await refreshPrinterDetection()
  } finally {
    usbConnecting.value = false
  }
}

async function handleDesconectarUsb(): Promise<void> {
  desconectarImpresoraUsb()
  await refreshPrinterDetection()
  printerError.value = null
  lastFailedTicket.value = null
  mensaje.value = 'Referencia USB de sesión liberada.'
}

async function handleAutorizarSerial(): Promise<void> {
  printerError.value = null
  lastFailedTicket.value = null
  mensaje.value = null
  serialConnecting.value = true
  try {
    const result = await imprimirWebSerial(
      generarTicketPrueba(),
      { ...printerSettings.value, includeLogo: false },
      { forceRequestPort: true },
    )
    await refreshPrinterDetection()
    if (!result.ok) {
      printerError.value = result.message ?? 'No se pudo autorizar el puerto serial.'
      if (result.methodUsed !== 'html') lastFailedTicket.value = generarTicketPrueba()
    } else {
      mensaje.value = 'Puerto Serial autorizado y ticket de prueba enviado.'
    }
  } finally {
    serialConnecting.value = false
  }
}

function imprimirFallbackHtml(): void {
  if (!lastFailedTicket.value) return
  const ok = imprimirTicketHtml(lastFailedTicket.value, printerSettings.value)
  if (ok) {
    printerError.value = null
    lastFailedTicket.value = null
    mensaje.value = 'Diálogo de impresión del navegador (HTML) abierto.'
  } else {
    printerError.value = 'El navegador bloqueó la ventana emergente de impresión.'
  }
}

async function imprimirOrden(orden: OrdenDetalle): Promise<void> {
  printerError.value = null
  lastFailedTicket.value = null
  const result = await imprimirTicket(orden, printerSettings.value)
  await refreshPrinterDetection()
  if (!result.ok) {
    mensaje.value = null
    printerError.value = result.message ?? 'No se pudo imprimir el ticket.'
    if (result.methodUsed !== 'html') lastFailedTicket.value = orden
  } else if (result.fallbackUsed && result.message) {
    mensaje.value = null
    printerError.value = result.message
  } else if (result.message) {
    mensaje.value = result.message
  }
}

async function imprimirPrueba(): Promise<void> {
  printerError.value = null
  lastFailedTicket.value = null
  const result = await imprimirTicketPrueba(printerSettings.value)
  await refreshPrinterDetection()
  if (!result.ok) {
    mensaje.value = null
    printerError.value = result.message ?? 'No se pudo imprimir el ticket de prueba.'
    if (result.methodUsed !== 'html') lastFailedTicket.value = generarTicketPrueba()
  } else if (result.fallbackUsed && result.message) {
    mensaje.value = null
    printerError.value = result.message
  } else {
    mensaje.value = result.message ?? 'Ticket de prueba (solo texto) enviado.'
  }
}

// Modal Validación de Comprobante WhatsApp
const ordenValidando = ref<OrdenDetalle | null>(null)
const comprobanteBlobUrl = ref<string | null>(null)
const comprobanteMime = ref<string>('')
const cargandoComprobante = ref(false)
const claveRastreo = ref('')
const tiempoEstimadoMin = ref<number>(15)
const motivoRechazo = ref('')
const cancelarAlRechazar = ref(false)

function cerrarValidacion(): void {
  if (comprobanteBlobUrl.value) {
    URL.revokeObjectURL(comprobanteBlobUrl.value)
    comprobanteBlobUrl.value = null
  }
  ordenValidando.value = null
}

async function abrirValidacion(orden: OrdenDetalle): Promise<void> {
  cerrarValidacion()
  ordenValidando.value = orden
  claveRastreo.value = ''
  motivoRechazo.value = ''
  cancelarAlRechazar.value = false
  tiempoEstimadoMin.value = orden.tiempo_espera_sugerido?.min_minutos ?? 15
  comprobanteMime.value = orden.comprobante_pago?.mime_type ?? ''

  if (!authStore.token || !orden.comprobante_pago) return
  cargandoComprobante.value = true
  try {
    const resp = await fetch(`${API_BASE_URL}/pos/ordenes/${orden.id}/comprobante`, {
      headers: buildHeaders({ token: authStore.token, terminalId: authStore.terminal?.id ?? null }),
    })
    if (resp.ok) {
      const blob = await resp.blob()
      comprobanteMime.value = blob.type || orden.comprobante_pago.mime_type
      comprobanteBlobUrl.value = URL.createObjectURL(blob)
    }
  } finally {
    cargandoComprobante.value = false
  }
}

async function aprobarPago(): Promise<void> {
  if (!ordenValidando.value) return
  try {
    const aprobada = await ordenesStore.validarPagoWhatsapp(
      ordenValidando.value.id,
      claveRastreo.value,
      tiempoEstimadoMin.value,
    )
    mensaje.value = `Pago validado para ${aprobada.folio}. Cliente notificado por WhatsApp.`
    cerrarValidacion()
    if (printerSettings.value.autoPrintOnCharge) {
      printerError.value = null
      lastFailedTicket.value = null
      const printRes = await imprimirTicket(aprobada, printerSettings.value)
      await refreshPrinterDetection()
      if (!printRes.ok || printRes.fallbackUsed) {
        printerError.value = printRes.message ?? 'No se pudo imprimir el ticket automáticamente.'
        if (!printRes.ok && printRes.methodUsed !== 'html') {
          lastFailedTicket.value = aprobada
        }
      }
    }
  } catch {
    // Error visible en ordenesStore.error
  }
}

async function rechazarPago(): Promise<void> {
  if (!ordenValidando.value || !motivoRechazo.value.trim()) return
  try {
    const res = await ordenesStore.rechazarPagoWhatsapp(
      ordenValidando.value.id,
      motivoRechazo.value,
      cancelarAlRechazar.value,
    )
    mensaje.value = cancelarAlRechazar.value
      ? `Orden ${res.folio} cancelada y cliente notificado.`
      : `Comprobante rechazado en ${res.folio}; se solicitó reenvío al cliente.`
    cerrarValidacion()
  } catch {
    // Error visible en ordenesStore.error
  }
}

let stopBleStatusWatch: (() => void) | null = null
let stopPrinterDevicesWatch: (() => void) | null = null
let isUnmounted = false

onUnmounted(() => {
  isUnmounted = true
  cerrarValidacion()
  stopBleStatusWatch?.()
  stopBleStatusWatch = null
  stopPrinterDevicesWatch?.()
  stopPrinterDevicesWatch = null
})

function updatePrinterSettings(): void {
  printerError.value = null
  savePrinterSettings(printerSettings.value)
}

const mensaje = ref<string | null>(null)
const filtroVista = ref<'todas' | 'en_cocina' | 'lista' | 'en_reparto' | 'COMER_AQUI' | 'DOMICILIO' | 'RECOGER'>('todas')

const ordenesFiltradas = computed(() => {
  const f = filtroVista.value
  if (f === 'todas') return ordenesStore.ordenes
  if (f === 'COMER_AQUI' || f === 'DOMICILIO' || f === 'RECOGER') {
    return ordenesStore.ordenes.filter((o) => o.contacto_whatsapp?.tipo_entrega === f)
  }
  return ordenesStore.ordenes.filter((o) => o.estado_operativo === f)
})

function etiquetaEstadoOperativo(estado?: EstadoOperativoOrden): string {
  switch (estado) {
    case 'pendiente_validacion':
      return 'Pendiente pago'
    case 'en_cocina':
      return 'En cocina'
    case 'lista':
      return 'Lista'
    case 'en_reparto':
      return 'En reparto'
    case 'entregada':
      return 'Entregada'
    case 'cancelada':
      return 'Cancelada'
    default:
      return 'En cocina'
  }
}

function claseEstadoOperativo(estado?: EstadoOperativoOrden): string {
  switch (estado) {
    case 'en_cocina':
      return 'bg-amber-950/90 text-amber-200 border border-amber-600/60'
    case 'lista':
      return 'bg-sky-950/90 text-sky-200 border border-sky-600/60'
    case 'en_reparto':
      return 'bg-indigo-950/90 text-indigo-200 border border-indigo-500/60'
    case 'entregada':
      return 'bg-emerald-950/90 text-emerald-300 border border-emerald-700/60'
    case 'cancelada':
      return 'bg-red-950/90 text-red-300 border border-red-700/60'
    default:
      return 'bg-stone-800 text-stone-300 border border-stone-700'
  }
}

function etiquetaTipoEntrega(tipo?: 'RECOGER' | 'DOMICILIO' | 'COMER_AQUI'): string {
  if (tipo === 'DOMICILIO') return 'A domicilio'
  if (tipo === 'COMER_AQUI') return 'Comer aquí'
  return 'Recoger en local'
}

function resolveOrdenMapsUrl(orden: OrdenDetalle): string | null {
  return orden.contacto_whatsapp?.maps_url || extractMapsUrl(orden.notas)
}

async function avanzarEstadoOperativo(orden: OrdenDetalle, nuevoEstado: EstadoOperativoOrden): Promise<void> {
  if (nuevoEstado === 'en_reparto') {
    await abrirModalAsignarRepartidor(orden)
    return
  }
  try {
    const actualizada = await ordenesStore.actualizarEstadoOperativo(orden.id, nuevoEstado)
    mensaje.value = `Orden ${actualizada.folio} actualizada a "${etiquetaEstadoOperativo(actualizada.estado_operativo)}".`
  } catch {
    // Error visible en ordenesStore.error
  }
}

async function abrirModalAsignarRepartidor(orden: OrdenDetalle): Promise<void> {
  ordenesStore.error = null
  ordenAsignandoReparto.value = orden
  repartidorSeleccionadoId.value = null
  await repartoStore.cargarDisponibles()
  const elegible = repartoStore.disponibles.find((r) => r.elegible)
  repartidorSeleccionadoId.value = elegible?.id ?? null
}

async function confirmarAsignacionRepartidor(): Promise<void> {
  if (!ordenAsignandoReparto.value) return
  try {
    const actualizada = await ordenesStore.actualizarEstadoOperativo(
      ordenAsignandoReparto.value.id,
      'en_reparto',
      repartidorSeleccionadoId.value,
    )
    mensaje.value = `Orden ${actualizada.folio} asignada y en reparto.`
    ordenAsignandoReparto.value = null
  } catch {
    // Error visible en ordenesStore.error
  }
}

const ordenCancelando = ref<OrdenDetalle | null>(null)
const motivoId = ref<number | null>(null)
const pinAutorizacion = ref('')
const reingresaStock = ref(true)
const detalleCancelacion = ref('')

const ordenCobrando = ref<OrdenDetalle | null>(null)
const system = useSystemStore()
watch(ordenCobrando, (orden) => system.marcarCobro('ordenes', orden !== null))
onUnmounted(() => system.marcarCobro('ordenes', false))
const metodoPagoId = ref<number | null>(null)
const montoRecibido = ref('')
const referenciaPago = ref('')
const cambioPorEntregar = ref<{ cambio: string; detalle: string } | null>(null)
const cobroEsEfectivo = computed(
  () => ordenesStore.catalogos.metodos_pago.find((m) => m.id === metodoPagoId.value)?.es_efectivo ?? false,
)

onMounted(async () => {
  stopBleStatusWatch = onBluetoothStatusChange((status) => {
    bleStatus.value = status
    if (!isUnmounted) void refreshPrinterDetection()
  })
  stopPrinterDevicesWatch = onPrinterDevicesChange(() => {
    if (!isUnmounted) void refreshPrinterDetection()
  })
  await refreshPrinterDetection()
  if (isUnmounted) return
  await ordenesStore.hidratarCatalogosPos()
  // Nombres de producto para detallar las ventas sin sincronizar
  if (!catalogoStore.snapshot) await catalogoStore.hidratarDesdeDexie()
  await ordenesStore.sincronizarCatalogosPos()
  await ordenesStore.cargarOrdenes(cajaStore.turnoActivo?.id)
})

// Si el turno llega después de montar, la lista aún no incluye sus órdenes sin terminar.
watch(
  () => cajaStore.turnoActivo?.id,
  (turnoId) => {
    if (turnoId) void ordenesStore.cargarOrdenes(turnoId)
  },
)

function abrirCancelacion(orden: OrdenDetalle): void {
  ordenCancelando.value = orden
  const primero = ordenesStore.catalogos.motivos_cancelacion[0]
  motivoId.value = primero?.id ?? null
  reingresaStock.value = primero?.reingresa_stock_default ?? false
  pinAutorizacion.value = ''
  detalleCancelacion.value = ''
}

async function confirmarCancelacion(): Promise<void> {
  if (!ordenCancelando.value || motivoId.value === null) return
  try {
    await ordenesStore.cancelarOrden(
      ordenCancelando.value.id,
      motivoId.value,
      pinAutorizacion.value,
      reingresaStock.value,
      detalleCancelacion.value,
    )
    mensaje.value = `Orden ${ordenCancelando.value.folio} cancelada.`
    ordenCancelando.value = null
  } catch {
    // El error queda visible en ordenesStore.error
  }
}

function abrirCobro(orden: OrdenDetalle): void {
  ordenesStore.error = null
  cambioPorEntregar.value = null
  ordenCobrando.value = orden
  const efectivo = ordenesStore.catalogos.metodos_pago.find((m) => m.es_efectivo) ?? ordenesStore.catalogos.metodos_pago[0]
  metodoPagoId.value = efectivo?.id ?? null
  montoRecibido.value = orden.total_mxn
  referenciaPago.value = ''
}

const cobroSinReferencia = computed(() =>
  faltaReferencia(ordenesStore.catalogos.metodos_pago, metodoPagoId.value, referenciaPago.value),
)

async function confirmarCobro(): Promise<void> {
  if (!ordenCobrando.value || metodoPagoId.value === null) return
  const metodo = ordenesStore.catalogos.metodos_pago.find((m) => m.id === metodoPagoId.value)
  const pagos: PagoInput[] = [
    {
      metodo_pago_id: metodoPagoId.value,
      monto_mxn: ordenCobrando.value.total_mxn,
      monto_recibido_mxn: metodo?.es_efectivo ? centavosAPesos(pesosACentavos(montoRecibido.value || ordenCobrando.value.total_mxn)) : ordenCobrando.value.total_mxn,
      referencia: referenciaPago.value.trim() || undefined,
    },
  ]
  try {
    const cobrada = await ordenesStore.registrarPagos(ordenCobrando.value.id, pagos)
    mensaje.value = `Orden ${cobrada.folio} cobrada ($${cobrada.total_mxn}).`
    const vuelto = pesosACentavos(pagos[0]!.monto_recibido_mxn ?? '') - pesosACentavos(pagos[0]!.monto_mxn)
    cambioPorEntregar.value =
      vuelto > 0 ? { cambio: centavosAPesos(vuelto), detalle: `Orden ${cobrada.folio} cobrada` } : null
    ordenCobrando.value = null
    // El cobro ya quedó registrado: un fallo al imprimir se avisa aparte
    if (printerSettings.value.autoPrintOnCharge) {
      printerError.value = null
      lastFailedTicket.value = null
      try {
        const printRes = await imprimirTicket(cobrada, printerSettings.value)
        await refreshPrinterDetection()
        if (!printRes.ok || printRes.fallbackUsed) {
          printerError.value = printRes.message ?? 'No se pudo imprimir el ticket automáticamente.'
          if (!printRes.ok && printRes.methodUsed !== 'html') {
            lastFailedTicket.value = cobrada
          }
        }
      } catch {
        printerError.value = 'No se pudo imprimir el ticket automáticamente.'
        lastFailedTicket.value = cobrada
      }
    }
  } catch {
    ordenesStore.error ||= 'No se pudo cobrar la orden.'
  }
}

async function imprimirEscPos(orden: OrdenDetalle): Promise<void> {
  printerError.value = null
  lastFailedTicket.value = null
  const configured = printerSettings.value.printMethod
  let targetMethod: 'webusb' | 'webserial' | 'bluetooth'
  if (configured === 'webusb' || configured === 'webserial' || configured === 'bluetooth') {
    targetMethod = configured
  } else if (configured === 'auto') {
    const detected = await detectarImpresoraDisponible()
    if (detected.method === 'bluetooth' || detected.method === 'webusb' || detected.method === 'webserial') {
      targetMethod = detected.method
    } else {
      targetMethod = webUsbSupported ? 'webusb' : 'webserial'
    }
  } else {
    targetMethod = webUsbSupported ? 'webusb' : 'webserial'
  }
  const result = await imprimirTicket(orden, { ...printerSettings.value, printMethod: targetMethod })
  await refreshPrinterDetection()
  if (!result.ok || result.fallbackUsed) {
    mensaje.value = null
    printerError.value = result.message ?? 'No se pudo imprimir por ESC/POS.'
    if (result.methodUsed !== 'html') lastFailedTicket.value = orden
  } else if (result.message) {
    mensaje.value = result.message
  }
}

const ventaDescartando = ref<PendingSaleRecord | null>(null)
const motivoDescarte = ref('')
const pinDescarte = ref('')
const descartando = ref(false)
const requierePinDescarte = computed(() => !authStore.hasPermission('pos.ordenes.cancelar'))
const puedeConfirmarDescarte = computed(
  () =>
    !descartando.value &&
    motivoDescarte.value.trim() !== '' &&
    (!requierePinDescarte.value || pinDescarte.value.length >= 4),
)

function horaPendiente(iso: string): string {
  return new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' })
}

function totalPendiente(venta: PendingSaleRecord): string {
  const pagos = (venta.payload as { pagos?: PagoInput[] }).pagos
  const centavos = venta.totalCentavos ?? pagos?.reduce((suma, p) => suma + pesosACentavos(p.monto_mxn), 0)
  return centavos === undefined ? 'Total no disponible' : `$${centavosAPesos(centavos)}`
}

/** Lo vendido y lo cobrado, para poder recapturar una venta que no llegó al servidor. */
function detallePendiente(venta: PendingSaleRecord): { items: string[]; pagos: string[] } {
  const { items = [], pagos = [] } = venta.payload as {
    items?: Array<{ producto_id: number; cantidad: number; nombre_custom?: string }>
    pagos?: PagoInput[]
  }
  return {
    items: items.map((i) => {
      const nombre =
        i.nombre_custom ||
        catalogoStore.snapshot?.productos.find((p) => p.id === i.producto_id)?.nombre ||
        `Producto #${i.producto_id}`
      return `${i.cantidad} × ${nombre}`
    }),
    pagos: pagos.map((p) => {
      const metodo = ordenesStore.catalogos.metodos_pago.find((m) => m.id === p.metodo_pago_id)
      return `${metodo?.nombre ?? `Método #${p.metodo_pago_id}`} $${centavosAPesos(pesosACentavos(p.monto_mxn))}`
    }),
  }
}

const AVISO_PIN_PENDIENTE =
  'No la vuelvas a capturar ni la descartes: pide a un supervisor que inicie sesión en este dispositivo y presione "Sync offline".'

function abrirDescarte(venta: PendingSaleRecord | null): void {
  ventaDescartando.value = venta
  motivoDescarte.value = ''
  pinDescarte.value = ''
  ordenesStore.error = null
}

async function confirmarDescarte(venta: PendingSaleRecord): Promise<void> {
  descartando.value = true
  const ok = await ordenesStore.descartarPendiente(
    venta.clientUuid,
    motivoDescarte.value.trim(),
    requierePinDescarte.value ? pinDescarte.value : undefined,
  )
  descartando.value = false
  if (ok === 'ya-registrada') {
    abrirDescarte(null)
    await ordenesStore.cargarOrdenes(cajaStore.turnoActivo?.id)
    mensaje.value = 'La venta ya estaba registrada en el servidor; se quitó de la cola. No la vuelvas a capturar.'
  } else if (ok) {
    abrirDescarte(null)
    mensaje.value = 'Venta offline descartada.'
  }
}

async function sincronizarAhora(): Promise<void> {
  const count = await ordenesStore.sincronizarPendientes()
  const sincronizado = count > 0 ? `Se sincronizaron ${count} venta(s) offline.` : ''
  const restantes = ordenesStore.pendientesCount
  mensaje.value =
    restantes > 0
      ? `${sincronizado} Quedan ${restantes} venta(s) pendiente(s) sin sincronizar.`.trim()
      : sincronizado || 'No hay ventas pendientes por sincronizar.'
  await ordenesStore.cargarOrdenes(cajaStore.turnoActivo?.id)
}
</script>

<template>
  <section class="w-full max-w-5xl space-y-4">
    <CajaResumenBarra />
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-stone-800 bg-stone-900/90 p-4">
      <div>
        <h2 class="text-base font-bold text-stone-100">Órdenes del Turno</h2>
        <p class="text-xs text-stone-400">Comandas abiertas, cobradas, cancelaciones con PIN y cola offline.</p>
      </div>
      <div class="flex items-center gap-2">
        <button
          v-if="ordenesStore.pendientesCount > 0"
          type="button"
          :disabled="ordenesStore.syncing"
          class="min-h-11 rounded-xl border border-amber-500/60 bg-amber-950 px-3.5 text-xs font-bold text-amber-200 cursor-pointer"
          @click="sincronizarAhora"
        >
          {{ ordenesStore.syncing ? 'Sincronizando...' : `Sync offline (${ordenesStore.pendientesCount})` }}
        </button>
        <button
          v-if="handoffStore.puedeAtender"
          type="button"
          class="relative inline-flex min-h-11 items-center gap-1.5 rounded-xl border px-3 text-xs font-bold cursor-pointer transition"
          :class="
            handoffStore.handoffsUrgentes > 0
              ? 'border-red-500/80 bg-red-950/70 text-red-100 hover:bg-red-900/70'
              : handoffStore.handoffsPendientes > 0
                ? 'border-birria-dorado/70 bg-birria-guinda/80 text-amber-100 hover:bg-birria-guinda'
                : 'border-stone-700 bg-stone-800 text-stone-200 hover:bg-stone-700'
          "
          @click="showHandoffDrawer = true"
        >
          <MessageSquare class="h-4 w-4 shrink-0" />
          <span>Chats WA</span>
          <span
            v-if="handoffStore.handoffsPendientes > 0"
            class="inline-flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-extrabold tabular-nums"
            :class="
              handoffStore.handoffsUrgentes > 0
                ? 'bg-red-500 text-white'
                : 'bg-birria-dorado text-stone-950'
            "
          >
            {{ handoffStore.handoffsPendientes }}
          </span>
        </button>
        <button
          type="button"
          class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-sky-200 hover:border-sky-400 cursor-pointer"
          @click="showMapaReparto = true"
        >
          <MapPin class="h-4 w-4 shrink-0" />
          <span>Mapa Reparto</span>
        </button>
        <button
          type="button"
          class="inline-flex min-h-11 items-center gap-1.5 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-amber-200 cursor-pointer"
          @click="showPrinterConfig = !showPrinterConfig"
        >
          <Printer class="h-4 w-4 shrink-0" />
          <span>
            {{ printerSettings.paperWidth }}
            <template v-if="printerSettings.printMethod === 'auto'"> · {{ detectedPrinter.label }}</template>
          </span>
        </button>
        <button
          type="button"
          :disabled="ordenesStore.loading"
          class="min-h-11 rounded-xl border border-stone-700 bg-stone-800 px-3.5 text-xs font-semibold text-stone-200 cursor-pointer"
          @click="ordenesStore.cargarOrdenes(cajaStore.turnoActivo?.id)"
        >
          Actualizar
        </button>
      </div>
    </div>

    <div
      v-if="showPrinterConfig"
      class="rounded-2xl border border-birria-ambar/40 bg-stone-900/95 p-4 text-xs text-stone-200 space-y-3"
    >
      <div class="flex items-center justify-between">
        <strong class="text-birria-dorado">Configuración de Impresora Térmica</strong>
        <button type="button" class="text-stone-400 hover:text-stone-200 cursor-pointer" @click="showPrinterConfig = false">
          Cerrar
        </button>
      </div>
      <div class="grid gap-3 sm:grid-cols-2 md:grid-cols-5">
        <label class="block space-y-1">
          <span class="text-stone-400">Ancho rollo</span>
          <select
            v-model="printerSettings.paperWidth"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option value="58mm">58mm (32 cols)</option>
            <option value="80mm">80mm (48 cols)</option>
          </select>
        </label>
        <label class="block space-y-1">
          <span class="text-stone-400">Método al cobrar</span>
          <select
            v-model="printerSettings.printMethod"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option value="auto">Auto (detecta BLE / USB / Serial / Navegador)</option>
            <option value="bluetooth">Bluetooth Directo (BLE)</option>
            <option value="webusb">USB Directo (WebUSB — macOS / Linux / Android)</option>
            <option value="webserial">USB / Bluetooth Classic SPP (WebSerial)</option>
            <option value="rawbt">Android Bluetooth / RawBT (SPP + BLE)</option>
            <option value="html">Diálogo del Navegador (HTML)</option>
          </select>
        </label>
        <label class="block space-y-1">
          <span class="text-stone-400">Fuente ESC/POS</span>
          <select
            v-model="printerSettings.escPosFont"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option value="A">Font A (Normal)</option>
            <option value="B">Font B (Compacta)</option>
          </select>
        </label>
        <label class="block space-y-1">
          <span class="text-stone-400">Baud rate USB</span>
          <select
            v-model.number="printerSettings.baudRate"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
            @change="updatePrinterSettings"
          >
            <option :value="9600">9600</option>
            <option :value="19200">19200</option>
            <option :value="38400">38400</option>
            <option :value="115200">115200</option>
          </select>
        </label>
        <div class="flex flex-col justify-center gap-2 pt-3">
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input v-model="printerSettings.includeLogo" type="checkbox" @change="updatePrinterSettings" />
            <span>Imprimir logo (GS v 0)</span>
          </label>
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input v-model="printerSettings.autoCut" type="checkbox" @change="updatePrinterSettings" />
            <span>Corte automático</span>
          </label>
          <label class="inline-flex items-center gap-2 cursor-pointer">
            <input v-model="printerSettings.autoPrintOnCharge" type="checkbox" @change="updatePrinterSettings" />
            <span>Imprimir al cobrar</span>
          </label>
        </div>
      </div>

      <div class="grid gap-3 sm:grid-cols-2">
        <label class="block space-y-1">
          <span class="text-stone-400">Modo / Chunk BLE</span>
          <select
            v-model="bleModePreset"
            class="min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-2.5 text-xs text-stone-100"
          >
            <option value="auto">Auto (64B con resp. / 20B sin resp.)</option>
            <option value="20-no-resp">20B sin respuesta (máx. compatibilidad)</option>
            <option value="64-with-resp">64B con respuesta (más rápido)</option>
          </select>
        </label>
      </div>

      <!-- Estado detectado en modo Auto -->
      <div
        v-if="printerSettings.printMethod === 'auto'"
        class="rounded-xl border border-emerald-700/40 bg-emerald-950/30 p-3 text-[11px] text-emerald-100 space-y-1"
      >
        <p class="font-semibold">
          Detección activa: <strong class="text-emerald-300">{{ detectedPrinter.label }}</strong>
        </p>
        <p class="text-stone-300">
          Una vez autorizada una impresora <strong>WebUSB</strong> o <strong>WebSerial</strong> una sola vez en este navegador, el modo <strong>Auto</strong> la detectará y usará automáticamente en cada recarga o cobro (BLE conectado en sesión tiene prioridad). Si falla un transporte directo, no hará fallback silencioso a HTML.
        </p>
      </div>

      <!-- Controles y guía contextual por método -->
      <div
        v-if="printerSettings.printMethod === 'bluetooth' || (printerSettings.printMethod === 'auto' && webBluetoothSupported)"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-stone-800 bg-stone-950/70 p-3"
      >
        <div class="space-y-0.5">
          <p class="inline-flex items-center gap-1.5 font-semibold text-stone-100">
            <Bluetooth class="h-4 w-4 shrink-0" :class="bleStatus.connected ? 'text-emerald-400' : 'text-stone-400'" />
            <span>
              Estado BLE:
              <strong :class="bleStatus.connected ? 'text-emerald-300' : 'text-amber-300'">
                {{ bleStatus.connected ? `Conectada (${bleStatus.deviceName})` : 'Desconectada' }}
              </strong>
            </span>
          </p>
          <p v-if="bleStatus.connected" class="text-[11px] font-mono text-emerald-200/80 break-all">
            SVC: {{ bleStatus.serviceUuid ?? '—' }} · CHAR: {{ bleStatus.characteristicUuid ?? '—' }} · Modo: {{ bleStatus.writeMode ?? '—' }}
          </p>
          <p class="text-[11px] text-stone-400">
            <template v-if="!webBluetoothSupported">
              Este navegador no soporta Web Bluetooth. En Android usa Chrome o cambia a <strong>RawBT</strong>.
            </template>
            <template v-else>
              Si la impresora BLE está conectada, el modo <strong>Auto</strong> la usará en macOS, Windows, Linux o Android. Si no imprime o saca basura, desactiva el logo y prueba <strong>20B sin respuesta</strong>.
            </template>
          </p>
        </div>
        <div class="flex items-center gap-2">
          <button
            v-if="!bleStatus.connected"
            type="button"
            :disabled="!webBluetoothSupported || bleConnecting"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-birria-guinda px-3.5 text-xs font-bold text-amber-100 hover:bg-birria-guinda/90 cursor-pointer disabled:opacity-50"
            @click="handleConectarBluetooth"
          >
            <Bluetooth class="h-3.5 w-3.5 shrink-0" />
            <span>{{ bleConnecting ? 'Conectando...' : 'Conectar Bluetooth' }}</span>
          </button>
          <button
            v-else
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-700 cursor-pointer"
            @click="handleDesconectarBluetooth"
          >
            Desconectar
          </button>
        </div>
      </div>

      <div
        v-if="printerSettings.printMethod === 'webusb' || (printerSettings.printMethod === 'auto' && webUsbSupported)"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-stone-800 bg-stone-950/70 p-3"
      >
        <div class="space-y-0.5">
          <p class="font-semibold text-stone-100">
            Estado WebUSB:
            <strong :class="usbAutorizadaLista ? 'text-emerald-300' : 'text-amber-300'">
              {{ usbLabel }}
            </strong>
          </p>
          <p class="text-[11px] text-stone-400">
            <template v-if="!webUsbSupported">
              Este navegador no soporta WebUSB. Usa Chrome/Edge en macOS, Linux, Windows o Android.
            </template>
            <template v-else>
              Recomendado para impresoras USB Printer Class (0x07). El puerto se libera limpiamente tras cada ticket; si macOS/CUPS bloquea la interfaz, libera la impresora en el sistema o usa WebSerial/Bluetooth.
            </template>
          </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
          <template v-if="!usbStatus.connected">
            <button
              type="button"
              :disabled="!webUsbSupported || usbConnecting"
              class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-birria-guinda px-3.5 text-xs font-bold text-amber-100 hover:bg-birria-guinda/90 cursor-pointer disabled:opacity-50"
              @click="handleConectarUsb(false)"
            >
              <span>{{ usbConnecting ? 'Autorizando...' : 'Autorizar USB' }}</span>
            </button>
            <button
              v-if="webUsbSupported"
              type="button"
              :disabled="usbConnecting"
              class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-700 cursor-pointer disabled:opacity-50"
              @click="handleConectarUsb(true)"
            >
              Mostrar todos USB
            </button>
          </template>
          <button
            v-else
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-700 cursor-pointer"
            @click="handleDesconectarUsb"
          >
            Liberar USB
          </button>
        </div>
      </div>

      <div
        v-if="printerSettings.printMethod === 'webserial' || (printerSettings.printMethod === 'auto' && webSerialSupported)"
        class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-stone-800 bg-stone-950/70 p-3"
      >
        <div class="space-y-0.5">
          <p class="font-semibold text-stone-100">
            Estado WebSerial:
            <strong :class="serialStatus.authorized ? 'text-emerald-300' : 'text-amber-300'">
              {{ serialStatus.authorized ? `Autorizada (lista) · ${serialStatus.portCount} puerto(s)` : 'Sin autorizar' }}
            </strong>
          </p>
          <p class="text-[11px] text-stone-400">
            <template v-if="!webSerialSupported">
              WebSerial solo está disponible en Chrome/Edge de escritorio. En macOS/Linux/Android prueba <strong>WebUSB</strong>, <strong>Bluetooth (BLE)</strong> o <strong>RawBT</strong>.
            </template>
            <template v-else>
              Para impresoras USB o Bluetooth Classic SPP que exponen un puerto serial (/dev/cu.*, COMx o /dev/ttyUSB*). El puerto se libera tras cada ticket.
            </template>
          </p>
        </div>
        <div v-if="webSerialSupported" class="flex items-center gap-2">
          <button
            type="button"
            :disabled="serialConnecting"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-birria-guinda px-3.5 text-xs font-bold text-amber-100 hover:bg-birria-guinda/90 cursor-pointer disabled:opacity-50"
            @click="handleAutorizarSerial"
          >
            <span>{{ serialConnecting ? 'Autorizando...' : 'Autorizar Serial' }}</span>
          </button>
        </div>
      </div>

      <div
        v-if="printerSettings.printMethod === 'rawbt'"
        class="rounded-xl border border-stone-800 bg-stone-950/70 p-3 text-[11px] text-stone-300"
      >
        <strong class="text-birria-dorado">RawBT (Recomendado para impresoras Bluetooth 58mm Classic SPP / "BlueTooth Printer"):</strong>
        Empareja tu impresora en Ajustes → Bluetooth de Android, selecciónala en la app <strong>RawBT</strong> y presiona <em>Ticket de prueba (solo texto)</em>.
        <span v-if="!androidDevice" class="text-amber-300"> (Este método está diseñado para Chrome en Android.)</span>
      </div>

      <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
        <button
          type="button"
          class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border border-birria-ambar/50 bg-stone-800 px-3.5 text-xs font-bold text-amber-200 hover:bg-stone-700 cursor-pointer"
          @click="imprimirPrueba"
        >
          <Printer class="h-3.5 w-3.5 shrink-0" />
          <span>Ticket de prueba (solo texto)</span>
        </button>
      </div>
    </div>

    <div
      v-if="printerError"
      class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-700/60 bg-amber-950/50 px-4 py-2.5 text-xs text-amber-200"
    >
      <span class="flex items-start gap-2">
        <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-amber-300" />
        <span>{{ printerError }}</span>
      </span>
      <button
        v-if="lastFailedTicket"
        type="button"
        class="min-h-8 shrink-0 rounded-lg border border-amber-400/60 bg-amber-900/60 px-2.5 text-xs font-semibold text-amber-100 hover:bg-amber-800/70 cursor-pointer"
        @click="imprimirFallbackHtml"
      >
        Imprimir por navegador (HTML)
      </button>
    </div>

    <p v-if="mensaje" class="rounded-xl border border-emerald-700/60 bg-emerald-950/50 px-4 py-2.5 text-xs text-emerald-200">
      {{ mensaje }}
    </p>
    <p v-if="ordenesStore.error" class="rounded-xl border border-red-700/60 bg-red-950/50 px-4 py-2.5 text-xs text-red-200">
      {{ ordenesStore.error }}
    </p>

    <div
      v-for="venta in ordenesStore.porRecapturar"
      :key="venta.clientUuid"
      data-testid="por-recapturar"
      role="status"
      class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-amber-600/70 bg-amber-950/60 p-4 text-xs text-amber-100"
    >
      <div class="min-w-0">
        <h3 class="font-bold">Por volver a capturar · {{ horaPendiente(venta.createdAt) }} · {{ totalPendiente(venta) }}</h3>
        <ul class="break-words">
          <li v-for="(linea, i) in detallePendiente(venta).items" :key="i">{{ linea }}</li>
        </ul>
        <p v-if="detallePendiente(venta).pagos.length" class="tabular-nums">{{ detallePendiente(venta).pagos.join(' · ') }}</p>
        <p class="text-amber-200">Captúrala de nuevo en Catálogo solo si ya recibiste el dinero.</p>
      </div>
      <button
        type="button"
        class="min-h-11 shrink-0 rounded-xl border border-amber-500/60 px-3 font-bold cursor-pointer"
        @click="ordenesStore.descartarAvisoRecaptura(venta.clientUuid)"
      >
        Entendido
      </button>
    </div>

    <div v-if="ordenesStore.pendientesCount > 0" class="rounded-2xl border border-amber-700/60 bg-amber-950/40 p-4">
      <h3 class="text-xs font-bold text-amber-200">Ventas sin sincronizar</h3>
      <ul class="mt-2 divide-y divide-amber-900/60">
        <li
          v-for="venta in ordenesStore.pendientes"
          :key="venta.clientUuid"
          data-testid="venta-pendiente"
          class="flex items-center justify-between gap-3 py-2 text-xs"
        >
          <div class="min-w-0">
            <p class="text-stone-100">
              {{ horaPendiente(venta.createdAt) }} · <span class="font-bold">{{ totalPendiente(venta) }}</span>
            </p>
            <ul class="break-words text-stone-300">
              <li v-for="(linea, i) in detallePendiente(venta).items" :key="i">{{ linea }}</li>
            </ul>
            <p v-if="detallePendiente(venta).pagos.length" class="break-words tabular-nums text-stone-400">
              {{ detallePendiente(venta).pagos.join(' · ') }}
            </p>
            <p v-if="venta.lastError" class="break-words" :class="venta.rechazada ? 'text-red-300' : 'text-stone-400'">
              {{ venta.lastError }}
            </p>
            <p v-if="venta.errorCode === 'PIN_AUTORIZACION_REQUERIDO'" class="text-amber-200">{{ AVISO_PIN_PENDIENTE }}</p>
          </div>
          <button
            v-if="venta.rechazada"
            type="button"
            :disabled="ordenesStore.syncing"
            class="min-h-11 shrink-0 rounded-xl border border-red-700/70 px-3 font-bold text-red-200 cursor-pointer disabled:opacity-50"
            @click="abrirDescarte(venta)"
          >
            Descartar
          </button>
        </li>
      </ul>
    </div>

    <div v-if="ordenesStore.ordenes.length === 0" class="rounded-2xl border border-stone-800 bg-stone-900/60 p-8 text-center text-sm text-stone-400">
      Aún no hay órdenes registradas en este turno.
    </div>

    <template v-else>
      <div class="flex flex-wrap items-center gap-1.5">
        <button
          v-for="tab in [
            { id: 'todas', label: 'Todas' },
            { id: 'en_cocina', label: 'En cocina' },
            { id: 'lista', label: 'Listas' },
            { id: 'en_reparto', label: 'En reparto' },
            { id: 'COMER_AQUI', label: 'Comer aquí' },
            { id: 'DOMICILIO', label: 'Domicilio' },
            { id: 'RECOGER', label: 'Recoger' },
          ] as const"
          :key="tab.id"
          type="button"
          class="min-h-9 rounded-full border px-3 text-xs font-semibold cursor-pointer transition"
          :class="
            filtroVista === tab.id
              ? 'border-birria-dorado/80 bg-birria-guinda text-amber-100'
              : 'border-stone-800 bg-stone-900 text-stone-300 hover:bg-stone-800'
          "
          @click="filtroVista = tab.id"
        >
          {{ tab.label }}
        </button>
      </div>

      <div v-if="ordenesFiltradas.length === 0" class="rounded-2xl border border-stone-800 bg-stone-900/60 p-6 text-center text-xs text-stone-400">
        No hay órdenes que coincidan con este filtro.
      </div>

      <div v-else class="space-y-3">
      <article
        v-for="orden in ordenesFiltradas"
        :key="orden.id"
        class="rounded-2xl border border-stone-800 bg-stone-900/95 p-4 space-y-3"
      >
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-1.5">
            <span class="font-mono text-sm font-bold text-birria-dorado">{{ orden.folio }}</span>
            <span class="text-xs text-stone-400">
              {{ orden.canal_venta?.nombre }}{{ orden.mesa ? ` · ${orden.mesa.nombre}` : '' }}
              {{ orden.referencia_cliente ? ` · ${orden.referencia_cliente}` : '' }}
            </span>
            <span
              v-if="orden.contacto_whatsapp"
              class="inline-flex items-center gap-1 rounded-full border border-stone-700 bg-stone-800 px-2 py-0.5 text-[10px] font-bold uppercase text-amber-200"
            >
              <Bike v-if="orden.contacto_whatsapp.tipo_entrega === 'DOMICILIO'" class="h-3 w-3 shrink-0" />
              <Utensils v-else-if="orden.contacto_whatsapp.tipo_entrega === 'COMER_AQUI'" class="h-3 w-3 shrink-0" />
              <ShoppingBag v-else class="h-3 w-3 shrink-0" />
              <span>{{ etiquetaTipoEntrega(orden.contacto_whatsapp.tipo_entrega) }}</span>
            </span>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <span
              v-if="
                orden.estado_operativo &&
                  orden.estado_operativo !== 'pendiente_validacion' &&
                  orden.estado_operativo !== 'cancelada'
              "
              class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase"
              :class="claseEstadoOperativo(orden.estado_operativo)"
            >
              {{ etiquetaEstadoOperativo(orden.estado_operativo) }}
            </span>
            <span
              class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase"
              :class="
                orden.estado?.codigo === 'COBRADA'
                  ? 'bg-emerald-950 text-emerald-300 border border-emerald-700/50'
                  : orden.estado?.codigo === 'CANCELADA'
                    ? 'bg-red-950 text-red-300 border border-red-700/50'
                    : 'bg-amber-950 text-amber-300 border border-amber-700/50'
              "
            >
              {{ orden.estado?.nombre }}
            </span>
            <span class="text-base font-extrabold tabular-nums text-stone-100">${{ orden.total_mxn }}</span>
          </div>
        </div>

        <ul class="space-y-1 text-xs text-stone-300">
          <li v-for="item in orden.items" :key="item.id" :class="item.estado === 'cancelado' ? 'line-through text-stone-500' : ''">
            <div class="flex justify-between">
              <span>{{ item.cantidad }}x {{ item.nombre_snapshot }}</span>
              <span class="tabular-nums">${{ item.subtotal_mxn }}</span>
            </div>
            <p v-for="mod in item.modificadores ?? []" :key="mod.modificador_id" class="pl-3 text-[11px] font-semibold text-amber-200">
              + {{ mod.nombre_snapshot }}
            </p>
            <p v-if="item.notas" class="pl-3 text-[11px] italic text-amber-300/90">
              * {{ item.notas }}
            </p>
          </li>
        </ul>

        <div
          v-if="orden.contacto_whatsapp?.direccion_entrega || orden.contacto_whatsapp?.referencias_domicilio"
          class="flex flex-wrap items-start justify-between gap-2 rounded-xl border border-amber-700/50 bg-amber-950/30 px-3 py-2 text-xs text-amber-100"
        >
          <div class="space-y-0.5 min-w-0 flex-1">
            <p v-if="orden.contacto_whatsapp.direccion_entrega" class="break-words">
              <strong class="text-amber-300">Dirección:</strong> {{ orden.contacto_whatsapp.direccion_entrega }}
              <span v-if="orden.contacto_whatsapp.distancia_km" class="text-amber-300/80">
                ({{ orden.contacto_whatsapp.distancia_km }} km)
              </span>
            </p>
            <p v-if="orden.contacto_whatsapp.referencias_domicilio" class="break-words">
              <strong class="text-amber-300">Referencias:</strong> {{ orden.contacto_whatsapp.referencias_domicilio }}
            </p>
          </div>
          <a
            v-if="resolveOrdenMapsUrl(orden)"
            :href="resolveOrdenMapsUrl(orden) ?? '#'"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex min-h-8 items-center gap-1 rounded-lg border border-emerald-700/60 bg-emerald-950/80 px-2.5 text-[11px] font-bold text-emerald-300 hover:bg-emerald-900/70"
          >
            <MapPin class="h-3.5 w-3.5 shrink-0" />
            <span>Abrir en Maps</span>
          </a>
        </div>

        <div
          v-if="orden.notas"
          class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-stone-800 bg-stone-950/70 px-3 py-2 text-xs text-stone-300"
        >
          <span class="break-words">{{ orden.notas }}</span>
          <a
            v-if="
              !orden.contacto_whatsapp?.direccion_entrega &&
                !orden.contacto_whatsapp?.referencias_domicilio &&
                extractMapsUrl(orden.notas)
            "
            :href="extractMapsUrl(orden.notas) ?? '#'"
            target="_blank"
            rel="noopener noreferrer"
            class="inline-flex min-h-8 items-center gap-1 rounded-lg border border-emerald-700/60 bg-emerald-950/70 px-2.5 text-[11px] font-bold text-emerald-300 hover:bg-emerald-900/70"
          >
            <MapPin class="h-3.5 w-3.5 shrink-0" />
            <span>Abrir en Maps</span>
          </a>
        </div>

        <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-stone-800">
          <button
            v-if="orden.estado?.codigo === 'PENDIENTE_PAGO' && orden.comprobante_pago?.estado === 'pendiente'"
            type="button"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-amber-500 px-3.5 text-xs font-extrabold text-stone-950 hover:bg-amber-400 cursor-pointer"
            @click="abrirValidacion(orden)"
          >
            <Receipt class="h-4 w-4 shrink-0" />
            <span>Validar comprobante</span>
          </button>
          <span
            v-else-if="orden.estado?.codigo === 'PENDIENTE_PAGO'"
            class="inline-flex min-h-10 items-center rounded-xl border border-stone-700 bg-stone-950/80 px-3 text-[11px] font-semibold text-stone-400"
          >
            Esperando comprobante del cliente
          </span>
          <button
            v-if="orden.estado?.codigo === 'ABIERTA' || orden.estado?.codigo === 'EN_COCINA'"
            type="button"
            class="min-h-10 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold text-white hover:bg-emerald-600 cursor-pointer"
            @click="abrirCobro(orden)"
          >
            Cobrar
          </button>
          <button
            v-if="orden.estado?.codigo === 'COBRADA' && orden.estado_operativo === 'en_cocina'"
            type="button"
            :disabled="ordenesStore.loading"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-sky-700 px-3.5 text-xs font-bold text-white hover:bg-sky-600 cursor-pointer disabled:opacity-50"
            @click="avanzarEstadoOperativo(orden, 'lista')"
          >
            <ChefHat class="h-4 w-4 shrink-0" />
            <span>Marcar Lista</span>
          </button>
          <button
            v-if="orden.estado?.codigo === 'COBRADA' && orden.estado_operativo === 'lista' && orden.contacto_whatsapp?.tipo_entrega === 'DOMICILIO'"
            type="button"
            :disabled="ordenesStore.loading"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-indigo-700 px-3.5 text-xs font-bold text-white hover:bg-indigo-600 cursor-pointer disabled:opacity-50"
            @click="avanzarEstadoOperativo(orden, 'en_reparto')"
          >
            <Bike class="h-4 w-4 shrink-0" />
            <span>En reparto</span>
          </button>
          <button
            v-if="
              orden.estado?.codigo === 'COBRADA' &&
                (orden.estado_operativo === 'en_reparto' ||
                  (orden.estado_operativo === 'lista' && orden.contacto_whatsapp?.tipo_entrega !== 'DOMICILIO'))
            "
            type="button"
            :disabled="ordenesStore.loading"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl bg-emerald-700 px-3.5 text-xs font-bold text-white hover:bg-emerald-600 cursor-pointer disabled:opacity-50"
            @click="avanzarEstadoOperativo(orden, 'entregada')"
          >
            <PackageCheck class="h-4 w-4 shrink-0" />
            <span>Entregada</span>
          </button>
          <button
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-700 cursor-pointer"
            @click="imprimirOrden(orden)"
          >
            Ticket {{ printerSettings.paperWidth }}
          </button>
          <button
            v-if="webUsbSupported || webSerialSupported"
            type="button"
            class="min-h-10 rounded-xl border border-stone-700 bg-stone-800 px-3 text-xs font-semibold text-stone-200 hover:bg-stone-700 cursor-pointer"
            @click="imprimirEscPos(orden)"
          >
            ESC/POS USB
          </button>
          <button
            v-if="orden.estado?.codigo !== 'CANCELADA'"
            type="button"
            class="ml-auto min-h-10 rounded-xl border border-red-800/70 bg-red-950/60 px-3 text-xs font-semibold text-red-200 hover:bg-red-900/60 cursor-pointer"
            @click="abrirCancelacion(orden)"
          >
            Cancelar (PIN)
          </button>
        </div>
      </article>
      </div>
    </template>

    <!-- Modal Validación Manual de Comprobante WhatsApp -->
    <div v-if="ordenValidando" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4">
      <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-amber-500/50 bg-stone-900 p-5 space-y-4">
        <div class="flex items-start justify-between gap-2">
          <div>
            <h3 class="text-base font-bold text-amber-200">Validar Comprobante · {{ ordenValidando.folio }}</h3>
            <p class="text-xs text-stone-300">
              Monto esperado: <strong class="text-emerald-300">${{ ordenValidando.total_mxn }} MXN</strong>
              <span v-if="ordenValidando.contacto_whatsapp?.referencia_pago_esperada">
                · Ref: <strong class="font-mono text-amber-300">{{ ordenValidando.contacto_whatsapp.referencia_pago_esperada }}</strong>
              </span>
            </p>
          </div>
          <button type="button" class="inline-flex items-center gap-1 text-xs text-stone-400 hover:text-stone-200 cursor-pointer" @click="cerrarValidacion">
            <X class="h-3.5 w-3.5 shrink-0" />
            <span>Cerrar</span>
          </button>
        </div>

        <p
          v-if="ordenValidando.comprobante_pago?.hash_duplicado"
          class="flex items-start gap-2 rounded-xl border border-red-600/80 bg-red-950/80 px-3.5 py-2.5 text-xs font-bold text-red-200"
        >
          <AlertTriangle class="mt-0.5 h-4 w-4 shrink-0 text-red-300" />
          <span>ALERTA: Este mismo archivo de comprobante ya fue utilizado anteriormente en otra orden. Verifica con cuidado en tu app bancaria.</span>
        </p>

        <ComprobanteViewer
          :blob-url="comprobanteBlobUrl"
          :mime-type="comprobanteMime"
          :loading="cargandoComprobante"
        />

        <div class="grid gap-3 sm:grid-cols-2">
          <label class="block text-xs text-stone-300">
            Tiempo de espera aproximado (min)
            <input
              v-model.number="tiempoEstimadoMin"
              type="number"
              min="5"
              max="120"
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
            <span class="mt-0.5 block text-[11px] text-stone-400">
              Se avisará al cliente: {{ tiempoEstimadoMin }} a {{ tiempoEstimadoMin + 5 }} min.
            </span>
          </label>

          <label class="block text-xs text-stone-300">
            Clave de rastreo bancaria (opcional)
            <input
              v-model="claveRastreo"
              type="text"
              placeholder="Ej. SPEI-123456"
              class="mt-1 min-h-10 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100"
            />
          </label>
        </div>

        <div class="flex justify-end gap-2">
          <button
            type="button"
            :disabled="ordenesStore.loading"
            class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-emerald-600 px-5 text-xs font-extrabold text-white hover:bg-emerald-500 cursor-pointer"
            @click="aprobarPago"
          >
            <CheckCircle2 class="h-4 w-4 shrink-0" />
            <span>Aprobar pago y avisar cliente</span>
          </button>
        </div>

        <div class="border-t border-stone-800 pt-3 space-y-2">
          <p class="text-xs font-semibold text-red-300">¿El pago no aparece en tu app bancaria?</p>
          <div class="flex flex-wrap items-center gap-2">
            <input
              v-model="motivoRechazo"
              type="text"
              placeholder="Motivo (ej. No se refleja el depósito / monto incompleto)"
              class="min-h-10 flex-1 rounded-xl border border-stone-700 bg-stone-950 px-3 text-xs text-stone-100"
            />
            <label class="inline-flex items-center gap-1.5 text-xs text-stone-300">
              <input v-model="cancelarAlRechazar" type="checkbox" />
              Cancelar orden
            </label>
            <button
              type="button"
              :disabled="ordenesStore.loading || !motivoRechazo.trim()"
              class="min-h-10 rounded-xl border border-red-700 bg-red-950 px-3.5 text-xs font-bold text-red-200 hover:bg-red-900 cursor-pointer disabled:opacity-50"
              @click="rechazarPago"
            >
              Rechazar comprobante
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- Modal Cobro Orden Abierta -->
    <div v-if="ordenCobrando" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
      <div class="max-h-[92dvh] w-full max-w-md overflow-y-auto rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4">
        <h3 class="text-base font-bold text-stone-100">Cobrar {{ ordenCobrando.folio }}</h3>
        <p class="text-2xl font-extrabold text-birria-dorado tabular-nums">${{ ordenCobrando.total_mxn }} MXN</p>

        <div class="space-y-3">
          <MetodosPago v-model="metodoPagoId" :metodos="ordenesStore.catalogos.metodos_pago" etiqueta="Método de pago" />
          <CobroEfectivo v-if="cobroEsEfectivo" v-model="montoRecibido" :a-pagar-centavos="pesosACentavos(ordenCobrando.total_mxn)" />
          <label v-if="!cobroEsEfectivo || faltaReferencia(ordenesStore.catalogos.metodos_pago, metodoPagoId, '')" class="block text-xs text-stone-300">
            Referencia (Tarjeta / Transferencia)
            <input v-model="referenciaPago" type="text" placeholder="Ej. AUTH-1234" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
        </div>

        <p v-if="cobroSinReferencia" role="status" class="text-xs text-amber-300">Captura la referencia del pago.</p>
        <p v-if="ordenesStore.error" role="alert" data-testid="error-cobro-orden" class="rounded-xl border border-red-700/60 bg-red-950/60 px-3 py-2 text-xs text-red-200">
          {{ ordenesStore.error }}
        </p>

        <div class="flex justify-end gap-2">
          <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer disabled:cursor-not-allowed disabled:opacity-50" :disabled="ordenesStore.loading" @click="ordenCobrando = null">
            Cancelar
          </button>
          <button type="button" :disabled="ordenesStore.loading || cobroSinReferencia" class="min-h-11 rounded-xl bg-emerald-700 px-5 text-xs font-bold text-white cursor-pointer disabled:cursor-not-allowed disabled:opacity-50" @click="confirmarCobro">
            {{ ordenesStore.loading ? 'Cobrando…' : 'Confirmar Cobro' }}
          </button>
        </div>
      </div>
    </div>

    <AvisoCambio v-if="cambioPorEntregar" v-bind="cambioPorEntregar" @cerrar="cambioPorEntregar = null" />

    <!-- Modal Cancelación con PIN -->
    <Teleport to="body">
      <div v-if="ordenCancelando" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
      <div class="w-full max-w-md rounded-2xl border border-red-800/60 bg-stone-900 p-5 space-y-4">
        <h3 class="text-base font-bold text-red-200">Cancelar {{ ordenCancelando.folio }}</h3>
        <div class="space-y-3">
          <label class="block text-xs text-stone-300">
            Motivo de cancelación
            <select v-model="motivoId" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100">
              <option v-for="m in ordenesStore.catalogos.motivos_cancelacion" :key="m.id" :value="m.id">
                {{ m.nombre }}
              </option>
            </select>
          </label>
          <label class="flex items-center gap-2 text-xs text-stone-200">
            <input v-model="reingresaStock" type="checkbox" class="h-4 w-4" />
            Reingresar insumos al stock (Fase 2)
          </label>
          <label class="block text-xs text-stone-300">
            Detalle opcional
            <input v-model="detalleCancelacion" type="text" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
          <label class="block text-xs text-stone-300">
            PIN de Supervisor
            <input v-model="pinAutorizacion" type="password" inputmode="numeric" placeholder="••••" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
        </div>
        <div class="flex justify-end gap-2">
          <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer" @click="ordenCancelando = null">
            Volver
          </button>
          <button type="button" :disabled="ordenesStore.loading || pinAutorizacion.length < 4" class="min-h-11 rounded-xl bg-red-700 px-5 text-xs font-bold text-white cursor-pointer disabled:opacity-50" @click="confirmarCancelacion">
            Autorizar Cancelación
          </button>
        </div>
      </div>
      </div>
    </Teleport>
    <!-- Modal Descartar venta offline -->
    <Teleport to="body">
      <div v-if="ventaDescartando" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
        <div data-testid="descarte-modal" class="max-h-[90vh] w-full max-w-md overflow-y-auto rounded-2xl border border-red-800/60 bg-stone-900 p-5 space-y-4">
          <h3 class="text-base font-bold text-red-200">
            Descartar venta de {{ totalPendiente(ventaDescartando) }} · {{ horaPendiente(ventaDescartando.createdAt) }}
          </h3>
          <div class="text-xs text-stone-200">
            <ul>
              <li v-for="(linea, i) in detallePendiente(ventaDescartando).items" :key="i">{{ linea }}</li>
            </ul>
            <p v-if="detallePendiente(ventaDescartando).pagos.length" class="mt-1 tabular-nums">
              {{ detallePendiente(ventaDescartando).pagos.join(' · ') }}
            </p>
          </div>
          <p class="text-xs text-stone-400">
            La venta no se registrará en el sistema; solo quedará en la bitácora. <template v-if="ventaDescartando.errorCode !== 'PIN_AUTORIZACION_REQUERIDO'">Si ya cobraste, primero descarta ésta y después vuelve a capturar la venta en Catálogo.</template>
          </p>
          <p v-if="ventaDescartando.errorCode === 'PIN_AUTORIZACION_REQUERIDO'" class="text-xs text-amber-200">{{ AVISO_PIN_PENDIENTE }}</p>
          <label class="block text-xs text-stone-300">
            Motivo del descarte
            <input v-model="motivoDescarte" data-testid="descarte-motivo" type="text" maxlength="500" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
          <label v-if="requierePinDescarte" class="block text-xs text-stone-300">
            PIN de Supervisor
            <input v-model="pinDescarte" data-testid="descarte-pin" type="password" inputmode="numeric" placeholder="••••" class="mt-1 min-h-11 w-full rounded-xl border border-stone-700 bg-stone-950 px-3 text-sm text-stone-100" />
          </label>
          <p v-if="ordenesStore.error" data-testid="descarte-error" class="text-xs text-red-300">{{ ordenesStore.error }}</p>
          <div class="flex justify-end gap-2">
            <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer disabled:opacity-50" :disabled="descartando" @click="abrirDescarte(null)">
              Volver
            </button>
            <button type="button" :disabled="!puedeConfirmarDescarte" class="min-h-11 rounded-xl bg-red-700 px-5 text-xs font-bold text-white cursor-pointer disabled:opacity-50" @click="confirmarDescarte(ventaDescartando)">
              Confirmar descarte
            </button>
          </div>
        </div>
      </div>
    </Teleport>
    <!-- Modal Asignar Repartidor -->
    <Teleport to="body">
      <div v-if="ordenAsignandoReparto" class="fixed inset-0 z-50 flex items-center justify-center bg-black/70 p-4">
        <div class="w-full max-w-md rounded-2xl border border-stone-700 bg-stone-900 p-5 space-y-4">
          <h3 class="text-base font-bold text-amber-200">Asignar repartidor · {{ ordenAsignandoReparto.folio }}</h3>
          <p class="text-xs text-stone-400">Selecciona al repartidor (preseleccionado por equidad del turno):</p>
          <div class="space-y-2 max-h-64 overflow-y-auto">
            <label
              v-for="rep in repartoStore.disponibles"
              :key="rep.id"
              class="flex items-center justify-between gap-2 rounded-xl border p-3 text-xs cursor-pointer"
              :class="
                repartidorSeleccionadoId === rep.id
                  ? 'border-birria-dorado bg-birria-guinda/40 text-amber-100'
                  : 'border-stone-800 bg-stone-950 text-stone-200'
              "
            >
              <div class="flex items-center gap-2">
                <input
                  v-model="repartidorSeleccionadoId"
                  type="radio"
                  :value="rep.id"
                  :disabled="!rep.elegible"
                />
                <span class="font-bold">{{ rep.nombre }}</span>
              </div>
              <span class="text-[11px] text-stone-400">{{ rep.estado }} · {{ rep.entregas_turno }} ent.</span>
            </label>
            <p v-if="repartoStore.disponibles.length === 0" class="text-xs text-amber-300">
              No hay repartidores disponibles en este momento.
            </p>
          </div>
          <div class="flex justify-end gap-2">
            <button type="button" class="min-h-11 rounded-xl border border-stone-700 px-4 text-xs text-stone-300 cursor-pointer" @click="ordenAsignandoReparto = null">
              Cancelar
            </button>
            <button
              type="button"
              :disabled="ordenesStore.loading || !repartidorSeleccionadoId"
              class="min-h-11 rounded-xl bg-indigo-700 px-5 text-xs font-bold text-white cursor-pointer disabled:opacity-50"
              @click="confirmarAsignacionRepartidor"
            >
              Confirmar envío
            </button>
          </div>
          <p v-if="ordenesStore.error" class="rounded-lg border border-red-500/40 bg-red-950/60 px-3 py-2 text-xs text-red-200">
            {{ ordenesStore.error }}
          </p>
        </div>
      </div>
    </Teleport>

    <MapaRepartoModal :open="showMapaReparto" @close="showMapaReparto = false" />
    <WhatsappHandoffDrawer :open="showHandoffDrawer" @close="showHandoffDrawer = false" />
  </section>
</template>
