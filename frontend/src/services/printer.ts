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
  estado: { codigo: string; nombre: string } | null
  items: TicketItem[]
  pagos: TicketPago[]
}

const ESC = 0x1b
const GS = 0x1d

function toAsciiBytes(text: string): number[] {
  const normalized = text
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7e\n]/g, ' ')
  const bytes: number[] = []
  for (let i = 0; i < normalized.length; i++) {
    bytes.push(normalized.charCodeAt(i))
  }
  return bytes
}

export function generarEscPosTicket(orden: TicketOrden): Uint8Array {
  const out: number[] = []
  // Init printer
  out.push(ESC, 0x40)
  // Center + Bold
  out.push(ESC, 0x61, 0x01, ESC, 0x45, 0x01)
  out.push(...toAsciiBytes('BIRRIERIA EL MUNECO\n'))
  out.push(ESC, 0x45, 0x00)
  out.push(...toAsciiBytes(`Folio: ${orden.folio}\n`))
  out.push(...toAsciiBytes(`Fecha: ${new Date(orden.creado_en).toLocaleString('es-MX')}\n`))
  if (orden.canal_venta) {
    const mesa = orden.mesa ? ` - ${orden.mesa.nombre}` : ''
    out.push(...toAsciiBytes(`Canal: ${orden.canal_venta.nombre}${mesa}\n`))
  }
  if (orden.referencia_cliente) {
    out.push(...toAsciiBytes(`Cliente: ${orden.referencia_cliente}\n`))
  }
  out.push(...toAsciiBytes('--------------------------------\n'))
  // Left align
  out.push(ESC, 0x61, 0x00)

  for (const item of orden.items.filter((i) => i.estado !== 'cancelado')) {
    out.push(...toAsciiBytes(`${item.cantidad}x ${item.nombre_snapshot}  $${item.subtotal_mxn}\n`))
    for (const comp of item.componentes ?? []) {
      out.push(...toAsciiBytes(`   - ${comp.cantidad}x ${comp.nombre_snapshot}\n`))
    }
    for (const mod of item.modificadores ?? []) {
      out.push(...toAsciiBytes(`   + ${mod.nombre_snapshot} ($${mod.precio_extra_mxn})\n`))
    }
  }

  out.push(...toAsciiBytes('--------------------------------\n'))
  out.push(...toAsciiBytes(`Subtotal: $${orden.subtotal_mxn}\n`))
  if (Number(orden.descuento_mxn) > 0) {
    out.push(...toAsciiBytes(`Descuento: -$${orden.descuento_mxn}\n`))
  }
  out.push(ESC, 0x45, 0x01)
  out.push(...toAsciiBytes(`TOTAL:    $${orden.total_mxn} MXN\n`))
  out.push(ESC, 0x45, 0x00)

  for (const pago of orden.pagos) {
    out.push(...toAsciiBytes(`Pago ${pago.metodo_pago ?? ''}: $${pago.monto_mxn}\n`))
    if (Number(pago.cambio_mxn) > 0) {
      out.push(...toAsciiBytes(`Cambio: $${pago.cambio_mxn}\n`))
    }
  }

  out.push(ESC, 0x61, 0x01)
  out.push(...toAsciiBytes('\nGracias por su preferencia!\n\n\n'))
  // Partial cut
  out.push(GS, 0x56, 0x42, 0x00)

  return new Uint8Array(out)
}

export async function imprimirWebSerial(orden: TicketOrden): Promise<boolean> {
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
  await port.open({ baudRate: 9600 })
  try {
    const writer = port.writable?.getWriter()
    if (!writer) return false
    await writer.write(generarEscPosTicket(orden))
    writer.releaseLock()
    return true
  } finally {
    await port.close()
  }
}

export function imprimirTicketHtml(orden: TicketOrden): void {
  const win = window.open('', '_blank', 'width=340,height=600')
  if (!win) return

  const itemsHtml = orden.items
    .filter((i) => i.estado !== 'cancelado')
    .map((i) => {
      const comps = (i.componentes ?? [])
        .map((c) => `<div style="font-size:11px;padding-left:10px;">· ${c.cantidad}x ${c.nombre_snapshot}</div>`)
        .join('')
      const mods = (i.modificadores ?? [])
        .map((m) => `<div style="font-size:11px;padding-left:10px;">+ ${m.nombre_snapshot} ($${m.precio_extra_mxn})</div>`)
        .join('')
      return `<div style="margin-bottom:4px;"><div style="display:flex;justify-content:space-between;"><span>${i.cantidad}x ${i.nombre_snapshot}</span><span>$${i.subtotal_mxn}</span></div>${comps}${mods}</div>`
    })
    .join('')

  const pagosHtml = orden.pagos
    .map(
      (p) =>
        `<div style="display:flex;justify-content:space-between;font-size:12px;"><span>${p.metodo_pago ?? 'Pago'}</span><span>$${p.monto_mxn}</span></div>` +
        (Number(p.cambio_mxn) > 0
          ? `<div style="display:flex;justify-content:space-between;font-size:12px;"><span>Cambio</span><span>$${p.cambio_mxn}</span></div>`
          : ''),
    )
    .join('')

  win.document.write(`<!doctype html><html><head><title>${orden.folio}</title><style>
    @page { size: 80mm auto; margin: 2mm; }
    body { font-family: monospace; width: 74mm; margin: 0 auto; font-size: 13px; color: #000; }
    hr { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
  </style></head><body>
    <div style="text-align:center;">
      <strong>BIRRIERÍA EL MUÑECO</strong><br/>
      Folio: ${orden.folio}<br/>
      ${new Date(orden.creado_en).toLocaleString('es-MX')}<br/>
      ${orden.canal_venta?.nombre ?? ''}${orden.mesa ? ` · ${orden.mesa.nombre}` : ''}
      ${orden.referencia_cliente ? `<br/>Cliente: ${orden.referencia_cliente}` : ''}
    </div>
    <hr/>
    ${itemsHtml}
    <hr/>
    <div style="display:flex;justify-content:space-between;"><span>Subtotal</span><span>$${orden.subtotal_mxn}</span></div>
    ${Number(orden.descuento_mxn) > 0 ? `<div style="display:flex;justify-content:space-between;"><span>Descuento</span><span>-$${orden.descuento_mxn}</span></div>` : ''}
    <div style="display:flex;justify-content:space-between;font-weight:bold;font-size:15px;margin-top:4px;"><span>TOTAL</span><span>$${orden.total_mxn}</span></div>
    ${pagosHtml ? `<hr/>${pagosHtml}` : ''}
    <hr/>
    <div style="text-align:center;font-size:11px;">¡Gracias por su preferencia!</div>
  </body></html>`)
  win.document.close()
  win.focus()
  win.print()
}
