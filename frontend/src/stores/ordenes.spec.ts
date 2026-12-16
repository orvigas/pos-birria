import { describe, expect, it } from 'vitest'
import { generarEscPosTicket, type TicketOrden } from '../services/printer'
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

  it('genera stream ESC/POS válido con encabezado, folio, ítems y corte de papel', () => {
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

    const bytes = generarEscPosTicket(orden)
    expect(bytes[0]).toBe(0x1b)
    expect(bytes[1]).toBe(0x40)
    const text = new TextDecoder().decode(bytes)
    expect(text).toContain('BIRRIERIA EL MUNECO')
    expect(text).toContain('ORD-20261216-000001')
    expect(text).toContain('TOTAL:    $95.00 MXN')
    expect(text).toContain('Cambio: $5.00')
  })
})
