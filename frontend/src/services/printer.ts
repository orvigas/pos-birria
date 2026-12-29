import { loadBusinessConfig } from './businessConfig'

export interface TicketItem {
  nombre_snapshot: string
  cantidad: number
  precio_unitario_mxn: string
  subtotal_mxn: string
  estado: string
  notas?: string | null
  componentes?: Array<{ nombre_snapshot: string; cantidad: number }>
  modificadores?: Array<{ nombre_snapshot: string; precio_extra_mxn: string }>
}

export interface TicketContactoWhatsapp {
  tipo_entrega: 'RECOGER' | 'DOMICILIO' | 'COMER_AQUI'
  referencia_pago_esperada?: string
  direccion_entrega?: string | null
  referencias_domicilio?: string | null
  maps_url?: string | null
  distancia_km?: string | null
}

export interface TicketPago {
  metodo_pago: string | null
  monto_mxn: string
  monto_recibido_mxn: string
  cambio_mxn: string
  referencia: string | null
}

export interface TicketOrden {
  folio: string
  creado_en: string
  cobrado_en: string | null
  canal_venta: { codigo: string; nombre: string } | null
  mesa: { codigo: string; nombre: string } | null
  referencia_cliente: string | null
  subtotal_mxn: string
  descuento_mxn: string
  total_mxn: string
  notas?: string | null
  contacto_whatsapp?: TicketContactoWhatsapp | null
  estado: { codigo: string; nombre: string } | null
  items: TicketItem[]
  pagos: TicketPago[]
}

export type PaperWidth = '58mm' | '80mm'
export type PrintMethod = 'auto' | 'bluetooth' | 'webusb' | 'webserial' | 'rawbt' | 'html'
export type EscPosFont = 'A' | 'B'
export type SerialBaudRate = 9600 | 19200 | 38400 | 115200
export type BleWriteMode = 'auto' | 'without-response' | 'with-response'

export interface PrinterSettings {
  paperWidth: PaperWidth
  printMethod: PrintMethod
  escPosFont: EscPosFont
  baudRate: SerialBaudRate
  autoCut: boolean
  autoPrintOnCharge: boolean
  includeLogo?: boolean
  bleWriteMode?: BleWriteMode
  bleChunkSize?: number
}

export interface PrintResult {
  ok: boolean
  methodUsed: PrintMethod
  fallbackUsed: boolean
  message?: string
}

export interface BluetoothPrinterStatus {
  supported: boolean
  connected: boolean
  deviceName: string | null
  serviceUuid?: string | null
  characteristicUuid?: string | null
  writeMode?: 'with-response' | 'without-response' | null
}

export interface WebUsbPrinterStatus {
  supported: boolean
  connected: boolean
  deviceName: string | null
  vendorId: number | null
  productId: number | null
}

export interface WebUsbAuthorizedStatus {
  supported: boolean
  authorized: boolean
  deviceCount: number
  deviceName: string | null
}

export interface WebSerialPrinterStatus {
  supported: boolean
  authorized: boolean
  portCount: number
}

export interface LastPrinterHint {
  lastMethod: 'webusb' | 'webserial' | 'bluetooth'
  usbVendorId?: number
  usbProductId?: number
  usbProductName?: string
  serialVendorId?: number
  serialProductId?: number
}

export interface DetectedPrinter {
  method: 'bluetooth' | 'webusb' | 'webserial' | 'html'
  label: string
  ready: boolean
  usbName?: string
}

interface BleCharacteristicProperties {
  write?: boolean
  writeWithoutResponse?: boolean
}

interface BleGattCharacteristic {
  uuid?: string
  properties?: BleCharacteristicProperties
  writeValueWithoutResponse?: (value: BufferSource) => Promise<void>
  writeValueWithResponse?: (value: BufferSource) => Promise<void>
  writeValue?: (value: BufferSource) => Promise<void>
}

interface BleGattService {
  uuid?: string
  getCharacteristics: () => Promise<BleGattCharacteristic[]>
}

interface BleGattServer {
  connected: boolean
  connect: () => Promise<BleGattServer>
  disconnect: () => void
  getPrimaryServices?: () => Promise<BleGattService[]>
  getPrimaryService?: (service: string) => Promise<BleGattService>
}

interface BleDevice {
  id?: string
  name?: string | null
  gatt?: BleGattServer
  addEventListener?: (type: string, listener: () => void) => void
  removeEventListener?: (type: string, listener: () => void) => void
}

interface WebBluetoothApi {
  requestDevice: (options: {
    acceptAllDevices: boolean
    optionalServices?: string[]
  }) => Promise<BleDevice>
}

interface WebSerialWriter {
  write: (chunk: Uint8Array) => Promise<void>
  releaseLock: () => void
  close?: () => Promise<void>
}

interface WebSerialPort {
  open: (opts: { baudRate: number }) => Promise<void>
  writable: { getWriter: () => WebSerialWriter } | null
  close: () => Promise<void>
  getInfo?: () => { usbVendorId?: number; usbProductId?: number }
}

interface WebSerialApi {
  getPorts?: () => Promise<WebSerialPort[]>
  requestPort: () => Promise<WebSerialPort>
  addEventListener?: (type: 'connect' | 'disconnect', listener: (ev: Event) => void) => void
  removeEventListener?: (type: 'connect' | 'disconnect', listener: (ev: Event) => void) => void
}

interface UsbEndpoint {
  endpointNumber: number
  direction: 'in' | 'out'
  packetSize?: number
}

interface UsbAlternateInterface {
  interfaceClass: number
  endpoints: UsbEndpoint[]
}

interface UsbInterface {
  interfaceNumber: number
  alternate?: UsbAlternateInterface | null
  alternates?: UsbAlternateInterface[]
}

interface UsbConfiguration {
  configurationValue: number
  interfaces: UsbInterface[]
}

interface UsbDevice {
  vendorId?: number
  productId?: number
  productName?: string | null
  opened?: boolean
  configuration?: UsbConfiguration | null
  open: () => Promise<void>
  close: () => Promise<void>
  selectConfiguration: (configurationValue: number) => Promise<void>
  claimInterface: (interfaceNumber: number) => Promise<void>
  releaseInterface: (interfaceNumber: number) => Promise<void>
  transferOut: (endpointNumber: number, data: BufferSource) => Promise<{ status?: string; bytesWritten?: number }>
}

interface WebUsbApi {
  getDevices?: () => Promise<UsbDevice[]>
  requestDevice: (options: { filters: Array<{ classCode?: number; vendorId?: number; productId?: number }> }) => Promise<UsbDevice>
  addEventListener?: (type: 'connect' | 'disconnect', listener: (ev: Event & { device?: UsbDevice }) => void) => void
  removeEventListener?: (type: 'connect' | 'disconnect', listener: (ev: Event & { device?: UsbDevice }) => void) => void
}

type NavigatorWithHardware = Navigator & {
  bluetooth?: WebBluetoothApi
  serial?: WebSerialApi
  usb?: WebUsbApi
}

export const BLE_PRINTER_SERVICE_UUIDS = [
  '000018f0-0000-1000-8000-00805f9b34fb',
  '49535343-fe7d-4ae5-8fa9-9fafd205e455',
  'e7810a71-73ae-499d-8c15-faa9aef0c3f2',
  '0000ffe0-0000-1000-8000-00805f9b34fb',
  '0000ff00-0000-1000-8000-00805f9b34fb',
  '0000af30-0000-1000-8000-00805f9b34fb',
] as const

export const BLE_PRINTER_CHAR_UUIDS = [
  '00002af1-0000-1000-8000-00805f9b34fb',
  '49535343-8841-43f4-a8d4-ecbe34729bb3',
  'bef8d6c9-496c-4c86-8b58-96942a596c00',
  '0000ffe1-0000-1000-8000-00805f9b34fb',
  '0000ff02-0000-1000-8000-00805f9b34fb',
] as const

export const DEFAULT_BLE_CHUNK_SIZE = 20
export const DEFAULT_BLE_WRITE_CHUNK_SIZE = 64
export const DEFAULT_WEB_SERIAL_CHUNK_SIZE = 64
export const DEFAULT_WEB_USB_CHUNK_SIZE = 64

export const DEFAULT_PRINTER_SETTINGS: PrinterSettings = {
  paperWidth: '58mm',
  printMethod: 'auto',
  escPosFont: 'A',
  baudRate: 9600,
  autoCut: false,
  autoPrintOnCharge: true,
  includeLogo: true,
  bleWriteMode: 'auto',
  bleChunkSize: DEFAULT_BLE_WRITE_CHUNK_SIZE,
}

const VALID_PRINT_METHODS: readonly PrintMethod[] = [
  'auto',
  'bluetooth',
  'webusb',
  'webserial',
  'rawbt',
  'html',
]
const VALID_BLE_WRITE_MODES: readonly BleWriteMode[] = ['auto', 'without-response', 'with-response']
const PRINTER_STORAGE_KEY = 'pos_birria_printer_settings_v1'
const LAST_PRINTER_HINT_KEY = 'pos_birria_last_printer_hint_v1'
const ESC = 0x1b
const GS = 0x1d

const CP850_MAP: Record<string, number> = {
  '\u00a0': 0x20,
  '\u202f': 0x20,
  á: 0xa0,
  é: 0x82,
  í: 0xa1,
  ó: 0xa2,
  ú: 0xa3,
  ü: 0x81,
  ñ: 0xa4,
  Á: 0xb5,
  É: 0x90,
  Í: 0xd6,
  Ó: 0xe0,
  Ú: 0xe9,
  Ü: 0x9a,
  Ñ: 0xa5,
  '¿': 0xa8,
  '¡': 0xad,
  '°': 0xf8,
}

let connectedDevice: BleDevice | null = null
let connectedCharacteristic: BleGattCharacteristic | null = null
let connectedServiceUuid: string | null = null
let connectedWriteMode: 'with-response' | 'without-response' | null = null
let disconnectListener: (() => void) | null = null
let connectedUsbDevice: UsbDevice | null = null
let bleWriteQueue: Promise<void> = Promise.resolve()
const bleStatusListeners = new Set<(status: BluetoothPrinterStatus) => void>()
const logoRasterCache = new Map<string, Uint8Array>()

function notifyBluetoothStatusListeners(): void {
  const status = getBluetoothPrinterStatus()
  for (const listener of bleStatusListeners) {
    listener(status)
  }
}

export function onBluetoothStatusChange(
  listener: (status: BluetoothPrinterStatus) => void,
): () => void {
  bleStatusListeners.add(listener)
  return () => {
    bleStatusListeners.delete(listener)
  }
}

function resolveOptionalBleChunkSize(value: unknown): number | undefined {
  if (typeof value === 'number' && Number.isFinite(value) && value >= 1 && value <= 512) {
    return Math.floor(value)
  }
  return undefined
}

export function isWebBluetoothSupported(): boolean {
  if (typeof navigator === 'undefined') return false
  const nav = navigator as NavigatorWithHardware
  return typeof nav.bluetooth?.requestDevice === 'function'
}

export function isWebSerialSupported(): boolean {
  if (typeof navigator === 'undefined') return false
  const nav = navigator as NavigatorWithHardware
  return typeof nav.serial?.requestPort === 'function'
}

export function isWebUsbSupported(): boolean {
  if (typeof navigator === 'undefined') return false
  const nav = navigator as NavigatorWithHardware
  return typeof nav.usb?.requestDevice === 'function'
}

export function isAndroidDevice(): boolean {
  if (typeof navigator === 'undefined') return false
  return /android/i.test(navigator.userAgent ?? '')
}

export function isMobileDevice(): boolean {
  if (typeof navigator === 'undefined') return false
  return /android|iphone|ipad|ipod/i.test(navigator.userAgent ?? '')
}

export function loadPrinterSettings(): PrinterSettings {
  if (typeof localStorage === 'undefined') {
    return { ...DEFAULT_PRINTER_SETTINGS }
  }
  try {
    const raw = localStorage.getItem(PRINTER_STORAGE_KEY)
    if (!raw) return { ...DEFAULT_PRINTER_SETTINGS }
    const parsed = JSON.parse(raw) as Partial<PrinterSettings> & { _v?: number }
    const printMethod: PrintMethod =
      typeof parsed.printMethod === 'string' &&
      (VALID_PRINT_METHODS as readonly string[]).includes(parsed.printMethod)
        ? (parsed.printMethod as PrintMethod)
        : DEFAULT_PRINTER_SETTINGS.printMethod
    const bleWriteMode: BleWriteMode =
      typeof parsed.bleWriteMode === 'string' &&
      (VALID_BLE_WRITE_MODES as readonly string[]).includes(parsed.bleWriteMode)
        ? (parsed.bleWriteMode as BleWriteMode)
        : 'auto'
    const isLegacyV1DefaultChunk =
      parsed._v !== 2 && parsed.bleChunkSize === DEFAULT_BLE_CHUNK_SIZE
    const bleChunkSize = isLegacyV1DefaultChunk
      ? DEFAULT_BLE_WRITE_CHUNK_SIZE
      : (resolveOptionalBleChunkSize(parsed.bleChunkSize) ?? DEFAULT_BLE_WRITE_CHUNK_SIZE)
    const settings: PrinterSettings = {
      paperWidth: parsed.paperWidth === '80mm' ? '80mm' : '58mm',
      printMethod,
      escPosFont: parsed.escPosFont === 'B' ? 'B' : 'A',
      baudRate:
        parsed.baudRate === 19200 || parsed.baudRate === 38400 || parsed.baudRate === 115200
          ? parsed.baudRate
          : 9600,
      autoCut: typeof parsed.autoCut === 'boolean' ? parsed.autoCut : DEFAULT_PRINTER_SETTINGS.autoCut,
      autoPrintOnCharge:
        typeof parsed.autoPrintOnCharge === 'boolean'
          ? parsed.autoPrintOnCharge
          : DEFAULT_PRINTER_SETTINGS.autoPrintOnCharge,
      includeLogo:
        typeof parsed.includeLogo === 'boolean'
          ? parsed.includeLogo
          : DEFAULT_PRINTER_SETTINGS.includeLogo,
      bleWriteMode,
      bleChunkSize,
    }
    return settings
  } catch {
    return { ...DEFAULT_PRINTER_SETTINGS }
  }
}

export function savePrinterSettings(settings: PrinterSettings): void {
  if (typeof localStorage === 'undefined') return
  localStorage.setItem(PRINTER_STORAGE_KEY, JSON.stringify({ ...settings, _v: 2 }))
}

function loadLastPrinterHint(): LastPrinterHint | null {
  if (typeof localStorage === 'undefined') return null
  try {
    const raw = localStorage.getItem(LAST_PRINTER_HINT_KEY)
    if (!raw) return null
    const parsed = JSON.parse(raw) as Partial<LastPrinterHint>
    if (
      parsed.lastMethod !== 'webusb' &&
      parsed.lastMethod !== 'webserial' &&
      parsed.lastMethod !== 'bluetooth'
    ) {
      return null
    }
    return {
      lastMethod: parsed.lastMethod,
      usbVendorId: typeof parsed.usbVendorId === 'number' ? parsed.usbVendorId : undefined,
      usbProductId: typeof parsed.usbProductId === 'number' ? parsed.usbProductId : undefined,
      usbProductName: typeof parsed.usbProductName === 'string' ? parsed.usbProductName : undefined,
      serialVendorId: typeof parsed.serialVendorId === 'number' ? parsed.serialVendorId : undefined,
      serialProductId: typeof parsed.serialProductId === 'number' ? parsed.serialProductId : undefined,
    }
  } catch {
    return null
  }
}

function saveLastPrinterHint(hint: LastPrinterHint): void {
  if (typeof localStorage === 'undefined') return
  try {
    const prev = loadLastPrinterHint()
    localStorage.setItem(LAST_PRINTER_HINT_KEY, JSON.stringify({ ...(prev ?? {}), ...hint }))
  } catch {
    // Ignorar errores de almacenamiento (modo privado / cuota)
  }
}

export function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
}

export function extractMapsUrl(notas: string | null | undefined): string | null {
  if (!notas) return null
  const match = notas.match(/https:\/\/maps\.google\.com\/\?q=[-0-9.,]+/)
  return match ? match[0] : null
}

function resolveColumns(settings: PrinterSettings): number {
  if (settings.paperWidth === '80mm') {
    return settings.escPosFont === 'B' ? 64 : 48
  }
  return settings.escPosFont === 'B' ? 42 : 32
}

export function encodeEscPosCP850(str: string): Uint8Array {
  const s = String(str ?? '')
  const out = new Uint8Array(s.length)
  for (let i = 0; i < s.length; i++) {
    const ch = s[i]
    const code = ch.charCodeAt(0)
    if (code < 0x80) {
      out[i] = code
    } else if (CP850_MAP[ch] !== undefined) {
      out[i] = CP850_MAP[ch]
    } else {
      const ascii = ch.normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      out[i] = ascii ? ascii.charCodeAt(0) & 0x7f : 0x3f
    }
  }
  return out
}

function sanitizeEscPosText(text: string): string {
  let result = ''
  for (let i = 0; i < text.length; i++) {
    const ch = text[i]
    const code = ch.charCodeAt(0)
    if ((code >= 0x20 && code <= 0x7e) || ch === '\n' || CP850_MAP[ch] !== undefined) {
      result += ch
    } else {
      const ascii = ch
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[^\x20-\x7e\n]/g, ' ')
      result += ascii || ' '
    }
  }
  return result
}

export function wrapText(text: string, cols: number): string[] {
  const clean = sanitizeEscPosText(text).replace(/\s+/g, ' ').trim()
  if (!clean) return []
  const lines: string[] = []
  let current = ''
  for (const word of clean.split(' ')) {
    if (word.length > cols) {
      if (current) {
        lines.push(current)
        current = ''
      }
      for (let i = 0; i < word.length; i += cols) {
        lines.push(word.slice(i, i + cols))
      }
      continue
    }
    const candidate = current ? `${current} ${word}` : word
    if (candidate.length <= cols) {
      current = candidate
    } else {
      lines.push(current)
      current = word
    }
  }
  if (current) lines.push(current)
  return lines
}

export function formatRow(left: string, right: string, cols: number): string {
  const l = sanitizeEscPosText(left).trim()
  const r = sanitizeEscPosText(right).trim()
  if (l.length + r.length + 1 <= cols) {
    return `${l}${' '.repeat(cols - l.length - r.length)}${r}`
  }
  const wrapped = wrapText(l, Math.max(8, cols - r.length - 1))
  if (wrapped.length === 0) {
    return r.padStart(cols, ' ')
  }
  const last = wrapped[wrapped.length - 1]
  const pad = Math.max(1, cols - last.length - r.length)
  wrapped[wrapped.length - 1] = `${last}${' '.repeat(pad)}${r}`
  return wrapped.join('\n')
}

export function generarTicketPrueba(): TicketOrden {
  const now = new Date().toISOString()
  return {
    folio: 'PRUEBA-001',
    creado_en: now,
    cobrado_en: now,
    canal_venta: { codigo: 'MOSTRADOR', nombre: 'Mostrador' },
    mesa: null,
    referencia_cliente: 'Ticket de prueba',
    subtotal_mxn: '0.00',
    descuento_mxn: '0.00',
    total_mxn: '0.00',
    notas: 'Prueba de impresion termica POS Birria.',
    estado: { codigo: 'COBRADA', nombre: 'Cobrada' },
    items: [
      {
        nombre_snapshot: 'Prueba de impresora termica',
        cantidad: 1,
        precio_unitario_mxn: '0.00',
        subtotal_mxn: '0.00',
        estado: 'activo',
      },
    ],
    pagos: [
      {
        metodo_pago: 'Prueba',
        monto_mxn: '0.00',
        monto_recibido_mxn: '0.00',
        cambio_mxn: '0.00',
        referencia: null,
      },
    ],
  }
}

export function generarEscPosTicket(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
): Uint8Array {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const business = loadBusinessConfig()
  const cols = resolveColumns(settings)
  const divider = '-'.repeat(cols)
  const out: number[] = []

  // Init printer + CP850 (ESC t 2) + font selection (ESC M 0=Font A, 1=Font B)
  out.push(ESC, 0x40, ESC, 0x74, 0x02, ESC, 0x4d, settings.escPosFont === 'B' ? 0x01 : 0x00)
  // Center + Bold
  out.push(ESC, 0x61, 0x01, ESC, 0x45, 0x01)
  for (const line of wrapText(business.nombre.toUpperCase(), cols)) {
    out.push(...encodeEscPosCP850(`${line}\n`))
  }
  out.push(ESC, 0x45, 0x00)
  if (business.direccion !== '') {
    for (const line of wrapText(business.direccion, cols)) {
      out.push(...encodeEscPosCP850(`${line}\n`))
    }
  }
  out.push(...encodeEscPosCP850(`Folio: ${orden.folio}\n`))
  out.push(...encodeEscPosCP850(`Fecha: ${new Date(orden.creado_en).toLocaleString('es-MX')}\n`))
  if (orden.canal_venta) {
    const mesa = orden.mesa ? ` - ${orden.mesa.nombre}` : ''
    out.push(...encodeEscPosCP850(`Canal: ${orden.canal_venta.nombre}${mesa}\n`))
  }
  if (orden.referencia_cliente) {
    for (const line of wrapText(`Cliente: ${orden.referencia_cliente}`, cols)) {
      out.push(...encodeEscPosCP850(`${line}\n`))
    }
  }
  out.push(...encodeEscPosCP850(`${divider}\n`))
  // Left align
  out.push(ESC, 0x61, 0x00)

  for (const item of orden.items.filter((i) => i.estado !== 'cancelado')) {
    out.push(
      ...encodeEscPosCP850(
        `${formatRow(`${item.cantidad}x ${item.nombre_snapshot}`, `$${item.subtotal_mxn}`, cols)}\n`,
      ),
    )
    for (const comp of item.componentes ?? []) {
      for (const line of wrapText(`  - ${comp.cantidad}x ${comp.nombre_snapshot}`, cols)) {
        out.push(...encodeEscPosCP850(`${line}\n`))
      }
    }
    for (const mod of item.modificadores ?? []) {
      for (const line of wrapText(`  + ${mod.nombre_snapshot} ($${mod.precio_extra_mxn})`, cols)) {
        out.push(...encodeEscPosCP850(`${line}\n`))
      }
    }
    if (item.notas && item.notas.trim() !== '') {
      for (const line of wrapText(`  * Nota: ${item.notas.trim()}`, cols)) {
        out.push(...encodeEscPosCP850(`${line}\n`))
      }
    }
  }

  out.push(...encodeEscPosCP850(`${divider}\n`))
  out.push(...encodeEscPosCP850(`${formatRow('Subtotal:', `$${orden.subtotal_mxn}`, cols)}\n`))
  if (Number(orden.descuento_mxn) > 0) {
    out.push(...encodeEscPosCP850(`${formatRow('Descuento:', `-$${orden.descuento_mxn}`, cols)}\n`))
  }
  out.push(ESC, 0x45, 0x01)
  out.push(...encodeEscPosCP850(`${formatRow('TOTAL:', `$${orden.total_mxn} MXN`, cols)}\n`))
  out.push(ESC, 0x45, 0x00)

  for (const pago of orden.pagos) {
    out.push(...encodeEscPosCP850(`${formatRow(`Pago ${pago.metodo_pago ?? ''}:`, `$${pago.monto_mxn}`, cols)}\n`))
    if (Number(pago.cambio_mxn) > 0) {
      out.push(...encodeEscPosCP850(`${formatRow('Cambio:', `$${pago.cambio_mxn}`, cols)}\n`))
    }
  }

  if (orden.contacto_whatsapp) {
    const wa = orden.contacto_whatsapp
    const entregaLabel =
      wa.tipo_entrega === 'DOMICILIO'
        ? 'A domicilio'
        : wa.tipo_entrega === 'COMER_AQUI'
          ? 'Comer aquí'
          : 'Recoger en local'
    out.push(...encodeEscPosCP850(`${divider}\n`))
    out.push(...encodeEscPosCP850(`Entrega: ${entregaLabel}\n`))
    if (wa.direccion_entrega && wa.direccion_entrega.trim() !== '') {
      for (const line of wrapText(`Dir: ${wa.direccion_entrega.trim()}`, cols)) {
        out.push(...encodeEscPosCP850(`${line}\n`))
      }
    }
    if (wa.referencias_domicilio && wa.referencias_domicilio.trim() !== '') {
      for (const line of wrapText(`Ref: ${wa.referencias_domicilio.trim()}`, cols)) {
        out.push(...encodeEscPosCP850(`${line}\n`))
      }
    }
  }

  if (orden.notas && orden.notas.trim() !== '') {
    out.push(...encodeEscPosCP850(`${divider}\n`))
    for (const line of wrapText(`Notas: ${orden.notas}`, cols)) {
      out.push(...encodeEscPosCP850(`${line}\n`))
    }
  }

  out.push(ESC, 0x61, 0x01)
  out.push(...encodeEscPosCP850('\n¡Gracias por su preferencia!\n'))

  if (settings.autoCut) {
    out.push(...encodeEscPosCP850('\n\n'))
    // Partial cut (GS V 66 0)
    out.push(GS, 0x56, 0x42, 0x00)
  } else {
    // Feed 4 lines for manual tear-off (ESC d 4)
    out.push(ESC, 0x64, 0x04)
  }

  return new Uint8Array(out)
}

export function clearLogoRasterCache(): void {
  logoRasterCache.clear()
}

export async function rasterizarLogoEscPos(
  src = '/logo-ticket-lineart.svg',
  size = 96,
): Promise<Uint8Array> {
  const safeSize = Number.isFinite(size) ? Math.floor(size) : 0
  if (safeSize <= 0) return new Uint8Array(0)

  const key = `${src}:${safeSize}`
  const cached = logoRasterCache.get(key)
  if (cached) return cached

  if (typeof Image === 'undefined' || typeof document === 'undefined') {
    return new Uint8Array(0)
  }

  try {
    const w = Math.ceil(safeSize / 8) * 8
    const h = safeSize
    const canvas = document.createElement('canvas')
    canvas.width = w
    canvas.height = h
    const ctx = canvas.getContext('2d')
    if (!ctx) return new Uint8Array(0)

    const img = new Image()
    img.crossOrigin = 'anonymous'
    await new Promise<void>((resolve, reject) => {
      const timer = setTimeout(() => reject(new Error('Logo load timeout')), 2000)
      img.onload = () => {
        clearTimeout(timer)
        resolve()
      }
      img.onerror = (err) => {
        clearTimeout(timer)
        reject(err)
      }
      img.src = src
    })

    ctx.fillStyle = '#ffffff'
    ctx.fillRect(0, 0, w, h)
    ctx.drawImage(img, 0, 0, w, h)
    const { data } = ctx.getImageData(0, 0, w, h)
    const widthBytes = w / 8
    const raster = new Uint8Array(8 + widthBytes * h)
    raster.set([
      GS,
      0x76,
      0x30,
      0x00,
      widthBytes & 0xff,
      (widthBytes >> 8) & 0xff,
      h & 0xff,
      (h >> 8) & 0xff,
    ])
    for (let y = 0; y < h; y++) {
      for (let xByte = 0; xByte < widthBytes; xByte++) {
        let byte = 0
        for (let bit = 0; bit < 8; bit++) {
          const idx = (y * w + xByte * 8 + bit) * 4
          const lum = 0.299 * data[idx] + 0.587 * data[idx + 1] + 0.114 * data[idx + 2]
          if (lum < 160 && data[idx + 3] > 128) byte |= 0x80 >> bit
        }
        raster[8 + y * widthBytes + xByte] = byte
      }
    }
    logoRasterCache.set(key, raster)
    return raster
  } catch {
    return new Uint8Array(0)
  }
}

export async function generarEscPosTicketConLogo(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
  logoSrc = '/logo-ticket-lineart.svg',
): Promise<Uint8Array> {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const textBytes = generarEscPosTicket(orden, settings)
  if (settings.includeLogo === false) return textBytes

  const logoBytes = await rasterizarLogoEscPos(logoSrc, 96)
  if (logoBytes.length === 0) return textBytes

  // Evitar doble ESC @: textBytes ya inicia con [0x1b, 0x40]
  const bodyBytes =
    textBytes.length >= 2 && textBytes[0] === ESC && textBytes[1] === 0x40
      ? textBytes.slice(2)
      : textBytes

  const initCenter = new Uint8Array([ESC, 0x40, ESC, 0x74, 0x02, ESC, 0x61, 0x01])
  const out = new Uint8Array(initCenter.length + logoBytes.length + 1 + bodyBytes.length)
  out.set(initCenter, 0)
  out.set(logoBytes, initCenter.length)
  out[initCenter.length + logoBytes.length] = 0x0a
  out.set(bodyBytes, initCenter.length + logoBytes.length + 1)
  return out
}

export function uint8ArrayToBase64(bytes: Uint8Array): string {
  let binary = ''
  for (let i = 0; i < bytes.length; i++) {
    binary += String.fromCharCode(bytes[i])
  }
  return btoa(binary)
}

export function buildRawBtIntentUrl(bytes: Uint8Array): string {
  const base64 = uint8ArrayToBase64(bytes)
  return `intent:base64,${base64}#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`
}

export function getBluetoothPrinterStatus(): BluetoothPrinterStatus {
  const connected = Boolean(connectedDevice?.gatt?.connected && connectedCharacteristic)
  return {
    supported: isWebBluetoothSupported(),
    connected,
    deviceName: connected ? (connectedDevice?.name ?? 'Impresora BLE') : null,
    serviceUuid: connected ? connectedServiceUuid : null,
    characteristicUuid: connected ? (connectedCharacteristic?.uuid ?? null) : null,
    writeMode: connected ? connectedWriteMode : null,
  }
}

export function getWebUsbPrinterStatus(): WebUsbPrinterStatus {
  const connected = Boolean(connectedUsbDevice)
  return {
    supported: isWebUsbSupported(),
    connected,
    deviceName: connected ? (connectedUsbDevice?.productName ?? 'Impresora USB') : null,
    vendorId: connected ? (connectedUsbDevice?.vendorId ?? null) : null,
    productId: connected ? (connectedUsbDevice?.productId ?? null) : null,
  }
}

export async function getWebUsbAuthorizedStatus(): Promise<WebUsbAuthorizedStatus> {
  const supported = isWebUsbSupported()
  if (!supported) {
    return { supported: false, authorized: false, deviceCount: 0, deviceName: null }
  }
  const nav = navigator as NavigatorWithHardware
  if (typeof nav.usb?.getDevices !== 'function') {
    return { supported: true, authorized: false, deviceCount: 0, deviceName: null }
  }
  try {
    const devices = await nav.usb.getDevices()
    const best = pickBestUsbDevice(devices, loadLastPrinterHint())
    return {
      supported: true,
      authorized: devices.length > 0,
      deviceCount: devices.length,
      deviceName: best ? (best.productName ?? 'Impresora USB') : null,
    }
  } catch {
    return { supported: true, authorized: false, deviceCount: 0, deviceName: null }
  }
}

export async function getWebSerialPrinterStatus(): Promise<WebSerialPrinterStatus> {
  const supported = isWebSerialSupported()
  if (!supported) {
    return { supported: false, authorized: false, portCount: 0 }
  }
  const nav = navigator as NavigatorWithHardware
  if (typeof nav.serial?.getPorts !== 'function') {
    return { supported: true, authorized: false, portCount: 0 }
  }
  try {
    const ports = await nav.serial.getPorts()
    return { supported: true, authorized: ports.length > 0, portCount: ports.length }
  } catch {
    return { supported: true, authorized: false, portCount: 0 }
  }
}

function pickBestUsbDevice(devices: UsbDevice[], hint: LastPrinterHint | null): UsbDevice | null {
  if (devices.length === 0) return null
  if (
    hint &&
    typeof hint.usbVendorId === 'number' &&
    typeof hint.usbProductId === 'number'
  ) {
    const byHint = devices.find(
      (d) => d.vendorId === hint.usbVendorId && d.productId === hint.usbProductId,
    )
    if (byHint) return byHint
  }
  const byPrinterClass = devices.find((d) =>
    d.configuration?.interfaces?.some((iface) => {
      const alts = iface.alternate
        ? [iface.alternate, ...(iface.alternates ?? [])]
        : (iface.alternates ?? [])
      return alts.some((alt) => alt.interfaceClass === 7)
    }),
  )
  if (byPrinterClass) return byPrinterClass
  return devices.find((d) => findUsbOutEndpoint(d) !== null) ?? devices[0] ?? null
}

function pickBestSerialPort(ports: WebSerialPort[], hint: LastPrinterHint | null): WebSerialPort | null {
  if (ports.length === 0) return null
  if (
    hint &&
    typeof hint.serialVendorId === 'number' &&
    typeof hint.serialProductId === 'number'
  ) {
    const byHint = ports.find((p) => {
      const info = typeof p.getInfo === 'function' ? p.getInfo() : undefined
      return (
        info?.usbVendorId === hint.serialVendorId &&
        info?.usbProductId === hint.serialProductId
      )
    })
    if (byHint) return byHint
  }
  return ports[0] ?? null
}

export async function detectarImpresoraDisponible(): Promise<DetectedPrinter> {
  if (connectedDevice?.gatt?.connected && connectedCharacteristic) {
    const bleName = connectedDevice?.name ?? 'BLE'
    return {
      method: 'bluetooth',
      label: `Auto: BLE conectada (${bleName})`,
      ready: true,
    }
  }

  if (typeof navigator !== 'undefined') {
    const nav = navigator as NavigatorWithHardware
    const hint = loadLastPrinterHint()

    if (typeof nav.usb?.getDevices === 'function') {
      try {
        const devices = await nav.usb.getDevices()
        const bestUsb = pickBestUsbDevice(devices, hint)
        if (bestUsb) {
          const usbName = bestUsb.productName ?? 'Impresora USB'
          return {
            method: 'webusb',
            label: `Auto: USB lista (${usbName})`,
            ready: true,
            usbName,
          }
        }
      } catch {
        // Ignorar fallo de enumeración USB y seguir con la prioridad
      }
    }

    if (typeof nav.serial?.getPorts === 'function') {
      try {
        const ports = await nav.serial.getPorts()
        const bestPort = pickBestSerialPort(ports, hint)
        if (bestPort) {
          return {
            method: 'webserial',
            label: 'Auto: Serial lista',
            ready: true,
          }
        }
      } catch {
        // Ignorar fallo de enumeración Serial y seguir con la prioridad
      }
    }
  }

  if (isMobileDevice() && isWebBluetoothSupported()) {
    return {
      method: 'bluetooth',
      label: 'Auto: BLE disponible (sin conectar)',
      ready: false,
    }
  }

  return {
    method: 'html',
    label: 'Auto: Navegador HTML',
    ready: true,
  }
}

export function onPrinterDevicesChange(listener: () => void): () => void {
  if (typeof navigator === 'undefined') return () => undefined
  const nav = navigator as NavigatorWithHardware

  const handleUsbConnect = (): void => {
    listener()
  }
  const handleUsbDisconnect = (ev: Event & { device?: UsbDevice }): void => {
    const disconnected = ev?.device
    if (
      connectedUsbDevice &&
      disconnected &&
      (disconnected === connectedUsbDevice ||
        (typeof disconnected.vendorId === 'number' &&
          typeof disconnected.productId === 'number' &&
          disconnected.vendorId === connectedUsbDevice.vendorId &&
          disconnected.productId === connectedUsbDevice.productId))
    ) {
      connectedUsbDevice = null
    }
    listener()
  }
  const handleSerialChange = (): void => {
    listener()
  }

  nav.usb?.addEventListener?.('connect', handleUsbConnect)
  nav.usb?.addEventListener?.('disconnect', handleUsbDisconnect)
  nav.serial?.addEventListener?.('connect', handleSerialChange)
  nav.serial?.addEventListener?.('disconnect', handleSerialChange)

  return () => {
    nav.usb?.removeEventListener?.('connect', handleUsbConnect)
    nav.usb?.removeEventListener?.('disconnect', handleUsbDisconnect)
    nav.serial?.removeEventListener?.('connect', handleSerialChange)
    nav.serial?.removeEventListener?.('disconnect', handleSerialChange)
  }
}

function clearCachedBluetoothConnection(): void {
  if (connectedDevice && disconnectListener && typeof connectedDevice.removeEventListener === 'function') {
    connectedDevice.removeEventListener('gattserverdisconnected', disconnectListener)
  }
  connectedDevice = null
  connectedCharacteristic = null
  connectedServiceUuid = null
  connectedWriteMode = null
  disconnectListener = null
}

function normalizeUuid(uuid?: string): string {
  return (uuid ?? '').trim().toLowerCase()
}

function getServiceRank(uuid?: string): number {
  const norm = normalizeUuid(uuid)
  const idx = BLE_PRINTER_SERVICE_UUIDS.findIndex((known) => known === norm)
  return idx === -1 ? BLE_PRINTER_SERVICE_UUIDS.length : idx
}

function getCharRank(uuid?: string): number {
  const norm = normalizeUuid(uuid)
  const idx = BLE_PRINTER_CHAR_UUIDS.findIndex((known) => {
    if (norm === known) return true
    const short = known.slice(4, 8)
    return norm === short || norm === `0x${short}`
  })
  return idx === -1 ? BLE_PRINTER_CHAR_UUIDS.length : idx
}

interface FoundBleCharacteristic {
  serviceUuid: string | null
  characteristic: BleGattCharacteristic
}

async function findWritableCharacteristic(server: BleGattServer): Promise<FoundBleCharacteristic | null> {
  const services: BleGattService[] = []
  if (typeof server.getPrimaryServices === 'function') {
    try {
      const discovered = await server.getPrimaryServices()
      services.push(...discovered)
    } catch {
      // Fallback a búsqueda por UUID conocido
    }
  }
  if (services.length === 0 && typeof server.getPrimaryService === 'function') {
    for (const uuid of BLE_PRINTER_SERVICE_UUIDS) {
      try {
        const svc = await server.getPrimaryService(uuid)
        services.push(svc)
      } catch {
        // Servicio no presente en esta impresora
      }
    }
  }

  const orderedServices = [...services].sort((a, b) => getServiceRank(a.uuid) - getServiceRank(b.uuid))
  for (const service of orderedServices) {
    try {
      const characteristics = await service.getCharacteristics()
      const writableChars = characteristics.filter(
        (c) => Boolean(c.properties?.write) || Boolean(c.properties?.writeWithoutResponse),
      )
      if (writableChars.length === 0) continue

      const rankedKnown = [...writableChars]
        .filter((c) => getCharRank(c.uuid) < BLE_PRINTER_CHAR_UUIDS.length)
        .sort((a, b) => getCharRank(a.uuid) - getCharRank(b.uuid))

      const best =
        rankedKnown[0] ??
        writableChars.find((c) => Boolean(c.properties?.write)) ??
        writableChars.find((c) => Boolean(c.properties?.writeWithoutResponse))

      if (best) {
        return {
          serviceUuid: service.uuid ?? null,
          characteristic: best,
        }
      }
    } catch {
      // Continuar con el siguiente servicio
    }
  }
  return null
}

export async function conectarBluetooth(): Promise<BluetoothPrinterStatus> {
  if (!isWebBluetoothSupported()) {
    throw new Error('Este navegador no soporta Web Bluetooth (BLE). Usa Chrome en Android o el método RawBT.')
  }

  const nav = navigator as NavigatorWithHardware
  const device = await nav.bluetooth!.requestDevice({
    acceptAllDevices: true,
    optionalServices: [...BLE_PRINTER_SERVICE_UUIDS],
  })

  if (!device.gatt) {
    throw new Error('El dispositivo seleccionado no soporta BLE GATT. Si es Bluetooth Classic (SPP), usa el método RawBT.')
  }

  const server = await device.gatt.connect()
  const found = await findWritableCharacteristic(server)
  if (!found) {
    device.gatt.disconnect()
    throw new Error(
      'No se encontró un servicio BLE de impresión en esta impresora. Si es Classic SPP (ej. BlueTooth Printer), cambia al método Android RawBT.',
    )
  }

  if (connectedDevice && connectedDevice !== device) {
    desconectarBluetooth()
  } else {
    clearCachedBluetoothConnection()
  }

  const onDisconnected = (): void => {
    connectedCharacteristic = null
    connectedServiceUuid = null
    connectedWriteMode = null
    notifyBluetoothStatusListeners()
  }
  connectedDevice = device
  connectedCharacteristic = found.characteristic
  connectedServiceUuid = found.serviceUuid
  connectedWriteMode = resolveEffectiveWriteMode(
    found.characteristic,
    loadPrinterSettings().bleWriteMode ?? 'auto',
  )
  disconnectListener = onDisconnected
  device.addEventListener?.('gattserverdisconnected', onDisconnected)

  notifyBluetoothStatusListeners()
  return getBluetoothPrinterStatus()
}

export function desconectarBluetooth(): void {
  const deviceToDisconnect = connectedDevice
  const hadDevice = deviceToDisconnect !== null
  clearCachedBluetoothConnection()
  if (deviceToDisconnect?.gatt?.connected) {
    deviceToDisconnect.gatt.disconnect()
  }
  if (hadDevice) {
    notifyBluetoothStatusListeners()
  }
}

function resolveEffectiveWriteMode(
  characteristic: BleGattCharacteristic,
  preferred: BleWriteMode = 'auto',
): 'with-response' | 'without-response' | null {
  const canWithResp =
    typeof characteristic.writeValueWithResponse === 'function' ||
    typeof characteristic.writeValue === 'function'
  const canWithoutResp = typeof characteristic.writeValueWithoutResponse === 'function'

  if (preferred === 'without-response' && canWithoutResp) return 'without-response'
  if (preferred === 'with-response' && canWithResp) return 'with-response'
  if (characteristic.properties?.write && canWithResp) return 'with-response'
  if (characteristic.properties?.writeWithoutResponse && canWithoutResp) return 'without-response'
  if (canWithResp) return 'with-response'
  if (canWithoutResp) return 'without-response'
  return null
}

async function writeBleChunk(
  characteristic: BleGattCharacteristic,
  chunk: Uint8Array,
  writeMode: BleWriteMode = 'auto',
): Promise<void> {
  if (writeMode === 'without-response') {
    if (typeof characteristic.writeValueWithoutResponse === 'function') {
      await characteristic.writeValueWithoutResponse(chunk)
      return
    }
    if (typeof characteristic.writeValueWithResponse === 'function') {
      await characteristic.writeValueWithResponse(chunk)
      return
    }
    if (typeof characteristic.writeValue === 'function') {
      await characteristic.writeValue(chunk)
      return
    }
  }

  if (writeMode === 'with-response') {
    if (typeof characteristic.writeValueWithResponse === 'function') {
      await characteristic.writeValueWithResponse(chunk)
      return
    }
    if (typeof characteristic.writeValue === 'function') {
      await characteristic.writeValue(chunk)
      return
    }
    if (typeof characteristic.writeValueWithoutResponse === 'function') {
      await characteristic.writeValueWithoutResponse(chunk)
      return
    }
  }

  if (characteristic.properties?.write) {
    if (typeof characteristic.writeValueWithResponse === 'function') {
      await characteristic.writeValueWithResponse(chunk)
      return
    }
    if (typeof characteristic.writeValue === 'function') {
      await characteristic.writeValue(chunk)
      return
    }
  }
  if (characteristic.properties?.writeWithoutResponse && typeof characteristic.writeValueWithoutResponse === 'function') {
    await characteristic.writeValueWithoutResponse(chunk)
    return
  }
  if (typeof characteristic.writeValueWithResponse === 'function') {
    await characteristic.writeValueWithResponse(chunk)
    return
  }
  if (typeof characteristic.writeValue === 'function') {
    await characteristic.writeValue(chunk)
    return
  }
  throw new Error('La característica BLE no expone un método de escritura compatible.')
}

function delay(ms: number): Promise<void> {
  return new Promise((resolve) => setTimeout(resolve, ms))
}

async function ensureBluetoothCharacteristic(): Promise<BleGattCharacteristic> {
  if (connectedDevice?.gatt?.connected && connectedCharacteristic) {
    return connectedCharacteristic
  }

  if (connectedDevice?.gatt) {
    try {
      const server = connectedDevice.gatt.connected
        ? connectedDevice.gatt
        : await connectedDevice.gatt.connect()
      const found = await findWritableCharacteristic(server)
      if (!found) {
        connectedDevice.gatt.disconnect()
        clearCachedBluetoothConnection()
        notifyBluetoothStatusListeners()
        throw new Error('No se encontró un servicio BLE de impresión al reconectar.')
      }
      connectedCharacteristic = found.characteristic
      connectedServiceUuid = found.serviceUuid
      connectedWriteMode = resolveEffectiveWriteMode(
        found.characteristic,
        loadPrinterSettings().bleWriteMode ?? 'auto',
      )
      notifyBluetoothStatusListeners()
      return found.characteristic
    } catch (err) {
      if (connectedDevice?.gatt?.connected) {
        connectedDevice.gatt.disconnect()
      }
      clearCachedBluetoothConnection()
      notifyBluetoothStatusListeners()
      if (err instanceof Error && err.message.includes('al reconectar')) {
        throw err
      }
    }
  }

  await conectarBluetooth()
  if (!connectedCharacteristic) {
    throw new Error('Impresora Bluetooth no conectada.')
  }
  return connectedCharacteristic
}

export async function imprimirWebBluetooth(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
  options?: { chunkDelayMs?: number },
): Promise<PrintResult> {
  if (!isWebBluetoothSupported()) {
    return {
      ok: false,
      methodUsed: 'bluetooth',
      fallbackUsed: false,
      message: 'Web Bluetooth (BLE) no está disponible en este navegador. Usa Android RawBT o Diálogo HTML.',
    }
  }

  let characteristic: BleGattCharacteristic
  try {
    characteristic = await ensureBluetoothCharacteristic()
  } catch (err) {
    const errName = (err as { name?: string } | null)?.name
    if (errName === 'NotFoundError') {
      return {
        ok: false,
        methodUsed: 'bluetooth',
        fallbackUsed: false,
        message: 'Selección de impresora Bluetooth cancelada.',
      }
    }
    const detail = err instanceof Error ? err.message : 'No se pudo conectar la impresora Bluetooth.'
    return {
      ok: false,
      methodUsed: 'bluetooth',
      fallbackUsed: false,
      message: `Error al conectar impresora Bluetooth: ${detail}`,
    }
  }

  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const writeMode: BleWriteMode = settings.bleWriteMode ?? 'auto'
  const effectiveWriteMode = resolveEffectiveWriteMode(characteristic, writeMode)
  if (effectiveWriteMode) {
    connectedWriteMode = effectiveWriteMode
    notifyBluetoothStatusListeners()
  }

  const bytes = await generarEscPosTicketConLogo(orden, settings)
  const defaultChunkSize =
    effectiveWriteMode === 'with-response'
      ? DEFAULT_BLE_WRITE_CHUNK_SIZE
      : DEFAULT_BLE_CHUNK_SIZE
  const configuredChunk = resolveOptionalBleChunkSize(settings.bleChunkSize)
  const chunkSize =
    writeMode === 'auto' &&
    effectiveWriteMode === 'without-response' &&
    (configuredChunk === undefined || configuredChunk === DEFAULT_BLE_WRITE_CHUNK_SIZE)
      ? DEFAULT_BLE_CHUNK_SIZE
      : configuredChunk ??
        (writeMode === 'without-response' ? DEFAULT_BLE_CHUNK_SIZE : defaultChunkSize)
  const chunkDelayMs = options?.chunkDelayMs ?? 20
  const deviceName = connectedDevice?.name ?? 'Impresora BLE'

  const run = bleWriteQueue.then(async () => {
    for (let offset = 0; offset < bytes.length; offset += chunkSize) {
      if (!connectedDevice?.gatt?.connected || connectedCharacteristic !== characteristic) {
        throw new Error('La impresora Bluetooth se desconectó durante la impresión.')
      }
      const chunk = bytes.slice(offset, offset + chunkSize)
      await writeBleChunk(characteristic, chunk, writeMode)
      if (chunkDelayMs > 0 && offset + chunkSize < bytes.length) {
        await delay(chunkDelayMs)
      }
    }
  })

  bleWriteQueue = run.then(
    () => undefined,
    () => undefined,
  )

  try {
    await run
    saveLastPrinterHint({ lastMethod: 'bluetooth' })
    return {
      ok: true,
      methodUsed: 'bluetooth',
      fallbackUsed: false,
      message: `Ticket enviado por Bluetooth (${deviceName}).`,
    }
  } catch (err) {
    const detail = err instanceof Error ? err.message : 'Error de escritura BLE.'
    return {
      ok: false,
      methodUsed: 'bluetooth',
      fallbackUsed: false,
      message: `Error al imprimir por Bluetooth: ${detail}`,
    }
  }
}

export function imprimirRawBt(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
  openUri?: (uri: string) => void,
  prebuiltBytes?: Uint8Array,
): PrintResult {
  try {
    const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
    const bytes = prebuiltBytes ?? generarEscPosTicket(orden, settings)
    const intentUrl = buildRawBtIntentUrl(bytes)
    if (openUri) {
      openUri(intentUrl)
    } else if (typeof window !== 'undefined') {
      window.location.href = intentUrl
    } else {
      return {
        ok: false,
        methodUsed: 'rawbt',
        fallbackUsed: false,
        message: 'No hay entorno de navegador para abrir RawBT.',
      }
    }
    return {
      ok: true,
      methodUsed: 'rawbt',
      fallbackUsed: false,
      message: 'Ticket enviado a RawBT (Android Bluetooth).',
    }
  } catch (err) {
    const detail = err instanceof Error ? err.message : 'Error al generar Intent RawBT.'
    return {
      ok: false,
      methodUsed: 'rawbt',
      fallbackUsed: false,
      message: `Error al enviar a RawBT: ${detail}`,
    }
  }
}

function findUsbOutEndpoint(
  device: UsbDevice,
): { interfaceNumber: number; endpointNumber: number; packetSize: number } | null {
  const interfaces = device.configuration?.interfaces ?? []
  let fallback: { interfaceNumber: number; endpointNumber: number; packetSize: number } | null = null

  for (const iface of interfaces) {
    const alternates = iface.alternate
      ? [iface.alternate, ...(iface.alternates ?? [])]
      : (iface.alternates ?? [])
    for (const alt of alternates) {
      const outEp = alt.endpoints?.find((ep) => ep.direction === 'out')
      if (!outEp) continue
      const candidate = {
        interfaceNumber: iface.interfaceNumber,
        endpointNumber: outEp.endpointNumber,
        packetSize: Math.min(DEFAULT_WEB_USB_CHUNK_SIZE, Math.max(1, outEp.packetSize ?? DEFAULT_WEB_USB_CHUNK_SIZE)),
      }
      if (alt.interfaceClass === 7) return candidate
      if (!fallback) fallback = candidate
    }
  }
  return fallback
}

export async function conectarImpresoraUsb(options?: {
  includeAllDevices?: boolean
}): Promise<WebUsbPrinterStatus> {
  if (!isWebUsbSupported()) {
    throw new Error('Este navegador no soporta WebUSB. Usa Chrome/Edge en macOS, Linux, Windows o Android.')
  }

  const nav = navigator as NavigatorWithHardware
  const filters = options?.includeAllDevices ? [] : [{ classCode: 7 }]
  const device = await nav.usb!.requestDevice({ filters })
  connectedUsbDevice = device
  return getWebUsbPrinterStatus()
}

export function desconectarImpresoraUsb(): void {
  connectedUsbDevice = null
}

export async function imprimirWebUsb(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
  options?: { forceRequestDevice?: boolean; includeAllDevices?: boolean; allowPrompt?: boolean },
): Promise<PrintResult> {
  if (!isWebUsbSupported()) {
    return {
      ok: false,
      methodUsed: 'webusb',
      fallbackUsed: false,
      message: 'WebUSB no está disponible en este navegador. Usa Chrome/Edge o cambia a Bluetooth/WebSerial.',
    }
  }

  const allowPrompt = options?.allowPrompt ?? true
  const nav = navigator as NavigatorWithHardware
  const hint = loadLastPrinterHint()
  let device: UsbDevice | null =
    options?.forceRequestDevice || !allowPrompt ? null : connectedUsbDevice

  if (!device && !options?.forceRequestDevice && typeof nav.usb?.getDevices === 'function') {
    try {
      const devices = await nav.usb.getDevices()
      device = pickBestUsbDevice(devices, hint)
      if (!allowPrompt && !device) {
        connectedUsbDevice = null
      }
    } catch {
      device = null
      if (!allowPrompt) {
        connectedUsbDevice = null
      }
    }
  }

  if (!device && !allowPrompt) {
    if (connectedUsbDevice) {
      device = connectedUsbDevice
    } else {
      return {
        ok: false,
        methodUsed: 'webusb',
        fallbackUsed: false,
        message: 'No hay ninguna impresora USB autorizada y lista.',
      }
    }
  }

  if (!device) {
    try {
      await conectarImpresoraUsb({ includeAllDevices: options?.includeAllDevices })
      device = connectedUsbDevice
    } catch (err) {
      const errName = (err as { name?: string } | null)?.name
      if (errName === 'NotFoundError') {
        return {
          ok: false,
          methodUsed: 'webusb',
          fallbackUsed: false,
          message: 'Selección de impresora USB cancelada.',
        }
      }
      const detail = err instanceof Error ? err.message : 'No se pudo seleccionar la impresora USB.'
      return {
        ok: false,
        methodUsed: 'webusb',
        fallbackUsed: false,
        message: `Error al seleccionar impresora USB: ${detail}`,
      }
    }
  }

  if (!device) {
    return {
      ok: false,
      methodUsed: 'webusb',
      fallbackUsed: false,
      message: 'No hay impresora USB disponible.',
    }
  }

  connectedUsbDevice = device
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  let claimedInterface: number | null = null

  try {
    if (!device.opened) {
      await device.open()
    }
    if (!device.configuration) {
      await device.selectConfiguration(1)
    }

    const endpoint = findUsbOutEndpoint(device)
    if (!endpoint) {
      return {
        ok: false,
        methodUsed: 'webusb',
        fallbackUsed: false,
        message: 'La impresora USB no expone un endpoint de salida (OUT) compatible.',
      }
    }

    await device.claimInterface(endpoint.interfaceNumber)
    claimedInterface = endpoint.interfaceNumber

    const bytes = await generarEscPosTicketConLogo(orden, settings)
    for (let offset = 0; offset < bytes.length; offset += endpoint.packetSize) {
      const chunk = bytes.slice(offset, offset + endpoint.packetSize)
      await device.transferOut(endpoint.endpointNumber, chunk)
    }

    saveLastPrinterHint({
      lastMethod: 'webusb',
      usbVendorId: device.vendorId,
      usbProductId: device.productId,
      usbProductName: device.productName ?? undefined,
    })

    return {
      ok: true,
      methodUsed: 'webusb',
      fallbackUsed: false,
      message: `Ticket enviado por USB Directo (${device.productName ?? 'Impresora USB'}).`,
    }
  } catch (err) {
    const errName = (err as { name?: string } | null)?.name
    if (errName === 'SecurityError' || errName === 'NetworkError') {
      return {
        ok: false,
        methodUsed: 'webusb',
        fallbackUsed: false,
        message:
          'El sistema (macOS/CUPS o driver instalado) bloquea el acceso directo USB. Elimina/libera la impresora en el sistema o prueba WebSerial / Bluetooth.',
      }
    }
    const detail = err instanceof Error ? err.message : 'Error de escritura USB.'
    return {
      ok: false,
      methodUsed: 'webusb',
      fallbackUsed: false,
      message: `Error al imprimir por USB (WebUSB): ${detail}`,
    }
  } finally {
    if (claimedInterface !== null) {
      try {
        await device.releaseInterface(claimedInterface)
      } catch {
        // Ignorar si ya fue liberada
      }
    }
    try {
      await device.close()
    } catch {
      // Ignorar si ya fue cerrada
    }
  }
}

export async function imprimirWebSerial(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
  options?: { forceRequestPort?: boolean; allowPrompt?: boolean },
): Promise<PrintResult> {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const allowPrompt = options?.allowPrompt ?? true
  const nav = navigator as NavigatorWithHardware
  if (!nav.serial || typeof nav.serial.requestPort !== 'function') {
    return {
      ok: false,
      methodUsed: 'webserial',
      fallbackUsed: false,
      message: 'WebSerial no está disponible en este navegador. Prueba WebUSB, Bluetooth o el botón HTML.',
    }
  }

  const hint = loadLastPrinterHint()
  let port: WebSerialPort | null = null
  if (!options?.forceRequestPort && typeof nav.serial.getPorts === 'function') {
    try {
      const ports = await nav.serial.getPorts()
      port = pickBestSerialPort(ports, hint)
    } catch {
      port = null
    }
  }

  if (!port && !allowPrompt) {
    return {
      ok: false,
      methodUsed: 'webserial',
      fallbackUsed: false,
      message: 'No hay ningún puerto serial autorizado y listo.',
    }
  }

  if (!port) {
    try {
      port = await nav.serial.requestPort()
    } catch (err) {
      const errName = (err as { name?: string } | null)?.name
      if (errName === 'NotFoundError') {
        return {
          ok: false,
          methodUsed: 'webserial',
          fallbackUsed: false,
          message: 'Selección de puerto serial cancelada (si tu impresora USB no aparece, prueba WebUSB).',
        }
      }
      const detail = err instanceof Error ? err.message : 'No se pudo abrir el selector serial.'
      return {
        ok: false,
        methodUsed: 'webserial',
        fallbackUsed: false,
        message: `Error al seleccionar puerto WebSerial: ${detail}`,
      }
    }
  }

  try {
    await port.open({ baudRate: settings.baudRate })
    const writer = port.writable?.getWriter()
    if (!writer) {
      return {
        ok: false,
        methodUsed: 'webserial',
        fallbackUsed: false,
        message: 'El puerto serial no expone un stream de escritura.',
      }
    }

    try {
      const bytes = await generarEscPosTicketConLogo(orden, settings)
      for (let offset = 0; offset < bytes.length; offset += DEFAULT_WEB_SERIAL_CHUNK_SIZE) {
        const chunk = bytes.slice(offset, offset + DEFAULT_WEB_SERIAL_CHUNK_SIZE)
        await writer.write(chunk)
      }
      if (typeof writer.close === 'function') {
        try {
          await writer.close()
        } catch {
          // Algunos drivers seriales no requieren close() antes de port.close()
        }
      }
    } finally {
      try {
        writer.releaseLock()
      } catch {
        // Lock ya liberado
      }
    }

    const info = typeof port.getInfo === 'function' ? port.getInfo() : undefined
    saveLastPrinterHint({
      lastMethod: 'webserial',
      serialVendorId: info?.usbVendorId,
      serialProductId: info?.usbProductId,
    })

    return {
      ok: true,
      methodUsed: 'webserial',
      fallbackUsed: false,
      message: 'Ticket enviado por USB / Serial (WebSerial).',
    }
  } catch (err) {
    const detail = err instanceof Error ? err.message : 'Error de escritura en puerto serial.'
    return {
      ok: false,
      methodUsed: 'webserial',
      fallbackUsed: false,
      message: `Error al imprimir por WebSerial: ${detail}`,
    }
  } finally {
    try {
      await port.close()
    } catch {
      // Ignorar si ya fue cerrado
    }
  }
}

export function imprimirTicketHtml(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
): boolean {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const business = loadBusinessConfig()
  const is58 = settings.paperWidth === '58mm'
  const winWidth = is58 ? 240 : 340
  const pageMargin = is58 ? '0' : '2mm'
  const bodyWidth = is58 ? '48mm' : '74mm'
  const fontSize = is58 ? '11px' : '13px'
  const subFontSize = is58 ? '10px' : '11px'
  const totalFontSize = is58 ? '13px' : '15px'

  const win = window.open('', '_blank', `width=${winWidth},height=600`)
  if (!win) return false

  const itemsHtml = orden.items
    .filter((i) => i.estado !== 'cancelado')
    .map((i) => {
      const comps = (i.componentes ?? [])
        .map(
          (c) =>
            `<div style="font-size:${subFontSize};padding-left:8px;word-break:break-word;">· ${c.cantidad}x ${escapeHtml(c.nombre_snapshot)}</div>`,
        )
        .join('')
      const mods = (i.modificadores ?? [])
        .map(
          (m) =>
            `<div style="font-size:${subFontSize};padding-left:8px;word-break:break-word;">+ ${escapeHtml(m.nombre_snapshot)} ($${escapeHtml(m.precio_extra_mxn)})</div>`,
        )
        .join('')
      const itemNota =
        i.notas && i.notas.trim() !== ''
          ? `<div style="font-size:${subFontSize};padding-left:8px;word-break:break-word;font-style:italic;">* Nota: ${escapeHtml(i.notas.trim())}</div>`
          : ''
      return `<div style="margin-bottom:4px;"><div style="display:flex;justify-content:space-between;gap:4px;"><span style="word-break:break-word;">${i.cantidad}x ${escapeHtml(i.nombre_snapshot)}</span><span style="white-space:nowrap;">$${escapeHtml(i.subtotal_mxn)}</span></div>${comps}${mods}${itemNota}</div>`
    })
    .join('')

  const pagosHtml = orden.pagos
    .map(
      (p) =>
        `<div style="display:flex;justify-content:space-between;font-size:${subFontSize};"><span>${escapeHtml(p.metodo_pago ?? 'Pago')}</span><span style="white-space:nowrap;">$${escapeHtml(p.monto_mxn)}</span></div>` +
        (Number(p.cambio_mxn) > 0
          ? `<div style="display:flex;justify-content:space-between;font-size:${subFontSize};"><span>Cambio</span><span style="white-space:nowrap;">$${escapeHtml(p.cambio_mxn)}</span></div>`
          : ''),
    )
    .join('')

  const entregaHtml = (() => {
    const wa = orden.contacto_whatsapp
    if (!wa) return ''
    const entregaLabel =
      wa.tipo_entrega === 'DOMICILIO'
        ? 'A domicilio'
        : wa.tipo_entrega === 'COMER_AQUI'
          ? 'Comer aquí'
          : 'Recoger en local'
    const dirLine =
      wa.direccion_entrega && wa.direccion_entrega.trim() !== ''
        ? `<div><strong>Dir:</strong> ${escapeHtml(wa.direccion_entrega.trim())}</div>`
        : ''
    const refLine =
      wa.referencias_domicilio && wa.referencias_domicilio.trim() !== ''
        ? `<div><strong>Ref:</strong> ${escapeHtml(wa.referencias_domicilio.trim())}</div>`
        : ''
    return `<hr/><div style="font-size:${subFontSize};word-break:break-word;"><div><strong>Entrega:</strong> ${escapeHtml(entregaLabel)}</div>${dirLine}${refLine}</div>`
  })()

  const notasHtml =
    orden.notas && orden.notas.trim() !== ''
      ? `<hr/><div style="font-size:${subFontSize};word-break:break-word;"><strong>Notas:</strong> ${escapeHtml(orden.notas)}</div>`
      : ''

  const logoHtml =
    settings.includeLogo !== false
      ? `<img src="/logo-ticket-lineart.svg" alt="Logo" style="width:68px;height:auto;margin:0 auto 4px;display:block;" />`
      : ''

  win.document.write(`<!doctype html><html><head><title>${escapeHtml(orden.folio)}</title><style>
    @page { margin: ${pageMargin}; }
    body { font-family: monospace; width: ${bodyWidth}; max-width: ${bodyWidth}; margin: 0 auto; padding: ${is58 ? '1mm' : '0'}; font-size: ${fontSize}; line-height: 1.25; color: #000; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
  </style></head><body>
    <div style="text-align:center;">
      ${logoHtml}
      <strong>${escapeHtml(business.nombre.toUpperCase())}</strong><br/>
      ${business.direccion ? `<span style="font-size:${subFontSize};">${escapeHtml(business.direccion)}</span><br/>` : ''}
      Folio: ${escapeHtml(orden.folio)}<br/>
      ${escapeHtml(new Date(orden.creado_en).toLocaleString('es-MX'))}<br/>
      ${escapeHtml(orden.canal_venta?.nombre ?? '')}${orden.mesa ? ` · ${escapeHtml(orden.mesa.nombre)}` : ''}
      ${orden.referencia_cliente ? `<br/>Cliente: ${escapeHtml(orden.referencia_cliente)}` : ''}
    </div>
    <hr/>
    ${itemsHtml}
    <hr/>
    <div style="display:flex;justify-content:space-between;"><span>Subtotal</span><span style="white-space:nowrap;">$${escapeHtml(orden.subtotal_mxn)}</span></div>
    ${Number(orden.descuento_mxn) > 0 ? `<div style="display:flex;justify-content:space-between;"><span>Descuento</span><span style="white-space:nowrap;">-$${escapeHtml(orden.descuento_mxn)}</span></div>` : ''}
    <div style="display:flex;justify-content:space-between;font-weight:bold;font-size:${totalFontSize};margin-top:4px;"><span>TOTAL</span><span style="white-space:nowrap;">$${escapeHtml(orden.total_mxn)}</span></div>
    ${pagosHtml ? `<hr/>${pagosHtml}` : ''}
    ${entregaHtml}
    ${notasHtml}
    <hr/>
    <div style="text-align:center;font-size:${subFontSize};">¡Gracias por su preferencia!</div>
    <script>
      (function () {
        var printed = false;
        function doPrint() {
          if (printed) return;
          printed = true;
          window.focus();
          window.print();
        }
        var imgs = Array.prototype.slice.call(document.images || []);
        if (imgs.length === 0) { doPrint(); return; }
        var pending = 0;
        imgs.forEach(function (img) {
          if (!img.complete) {
            pending++;
            var done = function () { pending--; if (pending <= 0) doPrint(); };
            img.addEventListener('load', done, { once: true });
            img.addEventListener('error', done, { once: true });
          }
        });
        if (pending === 0) { doPrint(); return; }
        setTimeout(doPrint, 600);
      })();
    </script>
  </body></html>`)
  win.document.close()
  return true
}

export async function imprimirTicketPrueba(
  overrideSettings?: Partial<PrinterSettings>,
  options?: { rawbtOpenUri?: (uri: string) => void; bleChunkDelayMs?: number },
): Promise<PrintResult> {
  return imprimirTicket(
    generarTicketPrueba(),
    { ...overrideSettings, includeLogo: false },
    options,
  )
}

export async function imprimirTicket(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
  options?: { rawbtOpenUri?: (uri: string) => void; bleChunkDelayMs?: number },
): Promise<PrintResult> {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }

  if (settings.printMethod === 'auto') {
    const detected = await detectarImpresoraDisponible()
    if (detected.method === 'bluetooth') {
      return imprimirWebBluetooth(orden, settings, { chunkDelayMs: options?.bleChunkDelayMs })
    }
    if (detected.method === 'webusb') {
      return imprimirWebUsb(orden, settings, { allowPrompt: false })
    }
    if (detected.method === 'webserial') {
      return imprimirWebSerial(orden, settings, { allowPrompt: false })
    }
    const htmlOk = imprimirTicketHtml(orden, settings)
    return {
      ok: htmlOk,
      methodUsed: 'html',
      fallbackUsed: false,
      message: htmlOk
        ? 'Diálogo de impresión del navegador abierto.'
        : 'El navegador bloqueó la ventana emergente de impresión.',
    }
  }

  if (settings.printMethod === 'rawbt') {
    const bytes = await generarEscPosTicketConLogo(orden, settings)
    return imprimirRawBt(orden, settings, options?.rawbtOpenUri, bytes)
  }

  if (settings.printMethod === 'bluetooth') {
    return imprimirWebBluetooth(orden, settings, { chunkDelayMs: options?.bleChunkDelayMs })
  }

  if (settings.printMethod === 'webusb') {
    return imprimirWebUsb(orden, settings)
  }

  if (settings.printMethod === 'webserial') {
    return imprimirWebSerial(orden, settings)
  }

  const htmlOk = imprimirTicketHtml(orden, settings)
  return {
    ok: htmlOk,
    methodUsed: 'html',
    fallbackUsed: false,
    message: htmlOk
      ? 'Diálogo de impresión del navegador abierto.'
      : 'El navegador bloqueó la ventana emergente de impresión.',
  }
}
