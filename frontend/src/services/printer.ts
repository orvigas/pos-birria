import { loadBusinessConfig } from './businessConfig'

export interface TicketItem {
  nombre_snapshot: string
  cantidad: number
  precio_unitario_mxn: string
  subtotal_mxn: string
  estado: string
  componentes?: Array<{ nombre_snapshot: string; cantidad: number }>
  modificadores?: Array<{ nombre_snapshot: string; precio_extra_mxn: string }>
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
  estado: { codigo: string; nombre: string } | null
  items: TicketItem[]
  pagos: TicketPago[]
}

export type PaperWidth = '58mm' | '80mm'
export type PrintMethod = 'html' | 'webserial'
export type EscPosFont = 'A' | 'B'
export type SerialBaudRate = 9600 | 19200 | 38400 | 115200

export interface PrinterSettings {
  paperWidth: PaperWidth
  printMethod: PrintMethod
  escPosFont: EscPosFont
  baudRate: SerialBaudRate
  autoCut: boolean
  autoPrintOnCharge: boolean
}

export const DEFAULT_PRINTER_SETTINGS: PrinterSettings = {
  paperWidth: '58mm',
  printMethod: 'html',
  escPosFont: 'A',
  baudRate: 9600,
  autoCut: false,
  autoPrintOnCharge: true,
}

const PRINTER_STORAGE_KEY = 'pos_birria_printer_settings_v1'
const ESC = 0x1b
const GS = 0x1d

export function loadPrinterSettings(): PrinterSettings {
  if (typeof localStorage === 'undefined') {
    return { ...DEFAULT_PRINTER_SETTINGS }
  }
  try {
    const raw = localStorage.getItem(PRINTER_STORAGE_KEY)
    if (!raw) return { ...DEFAULT_PRINTER_SETTINGS }
    const parsed = JSON.parse(raw) as Partial<PrinterSettings>
    return {
      paperWidth: parsed.paperWidth === '80mm' ? '80mm' : '58mm',
      printMethod: parsed.printMethod === 'webserial' ? 'webserial' : 'html',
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
    }
  } catch {
    return { ...DEFAULT_PRINTER_SETTINGS }
  }
}

export function savePrinterSettings(settings: PrinterSettings): void {
  if (typeof localStorage === 'undefined') return
  localStorage.setItem(PRINTER_STORAGE_KEY, JSON.stringify(settings))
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

function toAsciiText(text: string): string {
  return text
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7e\n]/g, ' ')
}

function toAsciiBytes(text: string): number[] {
  const normalized = toAsciiText(text)
  const bytes: number[] = []
  for (let i = 0; i < normalized.length; i++) {
    bytes.push(normalized.charCodeAt(i))
  }
  return bytes
}

export function wrapText(text: string, cols: number): string[] {
  const clean = toAsciiText(text).replace(/\s+/g, ' ').trim()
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
  const l = toAsciiText(left).trim()
  const r = toAsciiText(right).trim()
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

export function generarEscPosTicket(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
): Uint8Array {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const business = loadBusinessConfig()
  const cols = resolveColumns(settings)
  const divider = '-'.repeat(cols)
  const out: number[] = []

  // Init printer + font selection (ESC M 0=Font A, 1=Font B)
  out.push(ESC, 0x40, ESC, 0x4d, settings.escPosFont === 'B' ? 0x01 : 0x00)
  // Center + Bold
  out.push(ESC, 0x61, 0x01, ESC, 0x45, 0x01)
  for (const line of wrapText(business.nombre.toUpperCase(), cols)) {
    out.push(...toAsciiBytes(`${line}\n`))
  }
  out.push(ESC, 0x45, 0x00)
  if (business.direccion !== '') {
    for (const line of wrapText(business.direccion, cols)) {
      out.push(...toAsciiBytes(`${line}\n`))
    }
  }
  out.push(...toAsciiBytes(`Folio: ${orden.folio}\n`))
  out.push(...toAsciiBytes(`Fecha: ${new Date(orden.creado_en).toLocaleString('es-MX')}\n`))
  if (orden.canal_venta) {
    const mesa = orden.mesa ? ` - ${orden.mesa.nombre}` : ''
    out.push(...toAsciiBytes(`Canal: ${orden.canal_venta.nombre}${mesa}\n`))
  }
  if (orden.referencia_cliente) {
    for (const line of wrapText(`Cliente: ${orden.referencia_cliente}`, cols)) {
      out.push(...toAsciiBytes(`${line}\n`))
    }
  }
  out.push(...toAsciiBytes(`${divider}\n`))
  // Left align
  out.push(ESC, 0x61, 0x00)

  for (const item of orden.items.filter((i) => i.estado !== 'cancelado')) {
    out.push(...toAsciiBytes(`${formatRow(`${item.cantidad}x ${item.nombre_snapshot}`, `$${item.subtotal_mxn}`, cols)}\n`))
    for (const comp of item.componentes ?? []) {
      for (const line of wrapText(`  - ${comp.cantidad}x ${comp.nombre_snapshot}`, cols)) {
        out.push(...toAsciiBytes(`${line}\n`))
      }
    }
    for (const mod of item.modificadores ?? []) {
      for (const line of wrapText(`  + ${mod.nombre_snapshot} ($${mod.precio_extra_mxn})`, cols)) {
        out.push(...toAsciiBytes(`${line}\n`))
      }
    }
  }

  out.push(...toAsciiBytes(`${divider}\n`))
  out.push(...toAsciiBytes(`${formatRow('Subtotal:', `$${orden.subtotal_mxn}`, cols)}\n`))
  if (Number(orden.descuento_mxn) > 0) {
    out.push(...toAsciiBytes(`${formatRow('Descuento:', `-$${orden.descuento_mxn}`, cols)}\n`))
  }
  out.push(ESC, 0x45, 0x01)
  out.push(...toAsciiBytes(`${formatRow('TOTAL:', `$${orden.total_mxn} MXN`, cols)}\n`))
  out.push(ESC, 0x45, 0x00)

  for (const pago of orden.pagos) {
    out.push(...toAsciiBytes(`${formatRow(`Pago ${pago.metodo_pago ?? ''}:`, `$${pago.monto_mxn}`, cols)}\n`))
    if (Number(pago.cambio_mxn) > 0) {
      out.push(...toAsciiBytes(`${formatRow('Cambio:', `$${pago.cambio_mxn}`, cols)}\n`))
    }
  }

  if (orden.notas && orden.notas.trim() !== '') {
    out.push(...toAsciiBytes(`${divider}\n`))
    for (const line of wrapText(`Notas: ${orden.notas}`, cols)) {
      out.push(...toAsciiBytes(`${line}\n`))
    }
  }

  out.push(ESC, 0x61, 0x01)
  out.push(...toAsciiBytes('\nGracias por su preferencia!\n'))

  if (settings.autoCut) {
    out.push(...toAsciiBytes('\n\n'))
    // Partial cut (GS V 66 0)
    out.push(GS, 0x56, 0x42, 0x00)
  } else {
    // Feed 4 lines for manual tear-off (ESC d 4)
    out.push(ESC, 0x64, 0x04)
  }

  return new Uint8Array(out)
}

export async function imprimirWebSerial(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
): Promise<boolean> {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const nav = navigator as Navigator & {
    serial?: {
      requestPort: () => Promise<{
        open: (opts: { baudRate: number }) => Promise<void>
        writable: WritableStream<Uint8Array> | null
        close: () => Promise<void>
      }>
    }
  }
  if (!nav.serial) {
    return false
  }

  const port = await nav.serial.requestPort()
  await port.open({ baudRate: settings.baudRate })
  try {
    const writer = port.writable?.getWriter()
    if (!writer) return false
    await writer.write(generarEscPosTicket(orden, settings))
    writer.releaseLock()
    return true
  } finally {
    await port.close()
  }
}

export function imprimirTicketHtml(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
): void {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  const business = loadBusinessConfig()
  const is58 = settings.paperWidth === '58mm'
  const winWidth = is58 ? 240 : 340
  const pageSize = is58 ? '58mm auto' : '80mm auto'
  const pageMargin = is58 ? '0' : '2mm'
  const bodyWidth = is58 ? '48mm' : '74mm'
  const fontSize = is58 ? '11px' : '13px'
  const subFontSize = is58 ? '10px' : '11px'
  const totalFontSize = is58 ? '13px' : '15px'

  const win = window.open('', '_blank', `width=${winWidth},height=600`)
  if (!win) return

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
      return `<div style="margin-bottom:4px;"><div style="display:flex;justify-content:space-between;gap:4px;"><span style="word-break:break-word;">${i.cantidad}x ${escapeHtml(i.nombre_snapshot)}</span><span style="white-space:nowrap;">$${escapeHtml(i.subtotal_mxn)}</span></div>${comps}${mods}</div>`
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

  const notasHtml =
    orden.notas && orden.notas.trim() !== ''
      ? `<hr/><div style="font-size:${subFontSize};word-break:break-word;"><strong>Notas:</strong> ${escapeHtml(orden.notas)}</div>`
      : ''

  win.document.write(`<!doctype html><html><head><title>${escapeHtml(orden.folio)}</title><style>
    @page { size: ${pageSize}; margin: ${pageMargin}; }
    body { font-family: monospace; width: ${bodyWidth}; max-width: ${bodyWidth}; margin: 0 auto; padding: ${is58 ? '1mm' : '0'}; font-size: ${fontSize}; line-height: 1.25; color: #000; }
    hr { border: 0; border-top: 1px dashed #000; margin: 5px 0; }
  </style></head><body>
    <div style="text-align:center;">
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
    ${notasHtml}
    <hr/>
    <div style="text-align:center;font-size:${subFontSize};">¡Gracias por su preferencia!</div>
  </body></html>`)
  win.document.close()
  win.focus()
  win.print()
}

export async function imprimirTicket(
  orden: TicketOrden,
  overrideSettings?: Partial<PrinterSettings>,
): Promise<void> {
  const settings: PrinterSettings = { ...loadPrinterSettings(), ...overrideSettings }
  if (settings.printMethod === 'webserial') {
    try {
      const ok = await imprimirWebSerial(orden, settings)
      if (ok) return
    } catch {
      // Fallback silencioso a impresión del navegador si falla WebSerial
    }
  }
  imprimirTicketHtml(orden, settings)
}
