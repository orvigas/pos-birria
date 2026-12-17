import { describe, expect, it } from 'vitest'
import { escapeHtml, extractMapsUrl, generarEscPosTicket, type TicketOrden } from '../services/printer'
import { calcularTotalCarritoCentavos, centavosAPesos, type CartItem } from './ordenes'

describe('ordenes store & thermal printer helpers', () => {
  it('calcula totales de carrito en centavos exactos sin deriva de punto flotante', () => {
    const items: CartItem[] = [
      {
        uid: '1',
        producto_id: 1,
        nombre: 'Orden de Quesabirrias',
        menu_id: 1,
        cantidad: 2,
        precio_unitario_mxn: '100.00',
        modificador_ids: [1],
        modificadores_nombres: ['Queso extra'],
        opciones_combo: [],
      },
      {
        uid: '2',
        producto_id: 2,
        nombre: 'Refresco',
        menu_id: 1,
        cantidad: 1,
        precio_unitario_mxn: '28.50',
        modificador_ids: [],
        modificadores_nombres: [],
        opciones_combo: [],
      },
    ]

    const res = calcularTotalCarritoCentavos(items, '10.00')
    expect(centavosAPesos(res.subtotalCentavos)).toBe('228.50')
    expect(centavosAPesos(res.descuentoCentavos)).toBe('10.00')
    expect(centavosAPesos(res.totalCentavos)).toBe('218.50')
  })

  it('genera stream ESC/POS 58mm sin cuchilla (por defecto) y 80mm con corte automático', () => {
    const orden: TicketOrden = {
      folio: 'ORD-20261216-000001',
      creado_en: '2026-12-16T14:30:00Z',
      cobrado_en: '2026-12-16T14:30:00Z',
      canal_venta: { codigo: 'PARA_LLEVAR', nombre: 'Para llevar' },
      mesa: null,
      referencia_cliente: 'Luis',
      subtotal_mxn: '95.00',
      descuento_mxn: '0.00',
      total_mxn: '95.00',
      notas: 'Envío a domicilio | https://maps.google.com/?q=18.8182,-98.9691',
      estado: { codigo: 'COBRADA', nombre: 'Cobrada' },
      items: [
        {
          nombre_snapshot: 'Orden de Quesabirrias',
          cantidad: 1,
          precio_unitario_mxn: '95.00',
          subtotal_mxn: '95.00',
          estado: 'activo',
        },
      ],
      pagos: [
        {
          metodo_pago: 'Efectivo',
          monto_mxn: '95.00',
          monto_recibido_mxn: '100.00',
          cambio_mxn: '5.00',
          referencia: null,
        },
      ],
    }

    const bytes58 = generarEscPosTicket(orden)
    expect(bytes58[0]).toBe(0x1b)
    expect(bytes58[1]).toBe(0x40)
    // Termina en ESC d 4 (rasgado manual sin cuchilla)
    expect(bytes58.slice(-3)).toEqual(new Uint8Array([0x1b, 0x64, 0x04]))
    const text58 = new TextDecoder().decode(bytes58)
    expect(text58).toContain('BIRRIERIA EL MUNECO')
    expect(text58).toContain('ORD-20261216-000001')
    expect(text58).toContain('$95.00 MXN')
    expect(text58).toContain('Cambio:')
    expect(text58).toContain('Notas:')

    const bytes80 = generarEscPosTicket(orden, { paperWidth: '80mm', autoCut: true })
    // Termina en GS V 66 0 (corte parcial)
    expect(bytes80.slice(-4)).toEqual(new Uint8Array([0x1d, 0x56, 0x42, 0x00]))
  })

  it('escapa HTML y extrae enlace de Google Maps desde notas', () => {
    expect(escapeHtml('<script>alert("x")</script>')).toBe('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;')
    expect(extractMapsUrl('Domicilio | https://maps.google.com/?q=18.8182,-98.9691')).toBe(
      'https://maps.google.com/?q=18.8182,-98.9691',
    )
    expect(extractMapsUrl('Sin mapa')).toBeNull()
  })
})
