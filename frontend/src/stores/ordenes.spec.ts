import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { encodeEscPosCP850, escapeHtml, extractMapsUrl, generarEscPosTicket, type TicketOrden } from '../services/printer'
import { posDb } from '../db/dexie'
import { useAuthStore } from './auth'
import { calcularTotalCarritoCentavos, centavosAPesos, pesosACentavos, useOrdenesStore, type CartItem } from './ordenes'

describe('useOrdenesStore actions', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    const auth = useAuthStore()
    auth.token = 'tok-ord'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
    auth.usuario = {
      id: 1,
      nombre: 'Cajero',
      email: 'c@test.com',
      activo: true,
      roles: ['cajero'],
      permisos: ['pos.ordenes.crear', 'pos.ordenes.cobrar'],
    }
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
  })

  it('sincroniza catálogos POS, gestiona carrito, envía y cobra órdenes', async () => {
    const queue = new Map<string, { clientUuid: string; payload: unknown; createdAt: string; attempts: number }>()
    vi.spyOn(posDb.pending_sales, 'put').mockImplementation(((rec: { clientUuid: string; payload: unknown; createdAt: string; attempts: number }) => {
      queue.set(rec.clientUuid, rec)
      return Promise.resolve(rec.clientUuid)
    }) as never)
    vi.spyOn(posDb.pending_sales, 'toArray').mockImplementation((() => Promise.resolve(Array.from(queue.values()))) as never)
    vi.spyOn(posDb.pending_sales, 'delete').mockImplementation(((key: string) => {
      queue.delete(String(key))
      return Promise.resolve()
    }) as never)
    const store = useOrdenesStore()
    expect(pesosACentavos('')).toBe(0)
    expect(pesosACentavos('12.34')).toBe(1234)

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            canales_venta: [{ id: 1, codigo: 'MESA', nombre: 'Mesa', requiere_mesa: true }],
            mesas: [{ id: 1, codigo: 'M1', nombre: 'Mesa 1', capacidad: 4 }],
            metodos_pago: [{ id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', requiere_referencia: false, es_efectivo: true }],
            motivos_cancelacion: [{ id: 1, nombre: 'Error', reingresa_stock_default: true }],
            estados_orden: [{ id: 1, codigo: 'ABIERTA', nombre: 'Abierta' }],
          },
        }),
        { status: 200, headers: { ETag: 'W/"pos1"' } },
      ),
    )
    vi.spyOn(posDb.catalog, 'get').mockResolvedValue({
      key: 'pos_catalogos_v1',
      payload: {
        canales_venta: [{ id: 1, codigo: 'MESA', nombre: 'Mesa', requiere_mesa: true }],
        mesas: [],
        metodos_pago: [],
        motivos_cancelacion: [],
        estados_orden: [],
      },
      updatedAt: '2026-12-21T00:00:00Z',
    } as never)
    await store.hidratarCatalogosPos()
    await store.sincronizarCatalogosPos()
    expect(store.canalVentaId).toBe(1)
    expect(store.canalActual?.codigo).toBe('MESA')

    // Carrito
    store.agregarAlCarrito({
      producto_id: 1,
      nombre: 'Taco',
      menu_id: 1,
      menu_nombre: 'Menú Birria',
      cantidad: 1,
      precio_unitario_mxn: '30.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    const uid = store.carrito[0].uid
    store.actualizarCantidad(uid, 2)
    expect(store.carrito[0].cantidad).toBe(3)
    expect(store.totalesCarrito.totalCentavos).toBe(9000)

    // Enviar orden online
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: { id: 99, folio: 'ORD-99', total_mxn: '90.00' } }), { status: 201 }),
      )
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: [] }), { status: 200 }))
    const envio = await store.enviarOrden()
    expect(envio.encoladaOffline).toBe(false)
    expect(envio.orden?.folio).toBe('ORD-99')
    expect(store.carrito).toHaveLength(0)

    // Enviar orden offline -> encola en Dexie
    store.agregarAlCarrito({
      producto_id: 1,
      nombre: 'Taco',
      menu_id: 1,
      cantidad: 1,
      precio_unitario_mxn: '30.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
    const envioOffline = await store.enviarOrden()
    expect(envioOffline.encoladaOffline).toBe(true)
    expect(store.carrito).toHaveLength(0)

    // Reconectar y sincronizar cola pendiente
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { id: 100 } }), { status: 201 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: [] }), { status: 200 }))
    const syncCount = await store.sincronizarPendientes()
    expect(syncCount).toBeGreaterThanOrEqual(1)

    // Cobrar, cancelar, validar y rechazar comprobante
    vi.spyOn(globalThis, 'fetch').mockImplementation(async () => {
      return new Response(JSON.stringify({ data: { id: 99, folio: 'ORD-99' } }), { status: 200 })
    })
    await store.registrarPagos(99, [{ metodo_pago_id: 1, monto_mxn: '90.00' }])
    await store.cancelarOrden(99, 1, '1234', true, 'Error')
    await store.validarPagoWhatsapp(99, 'SPEI-1', 15)
    await store.rechazarPagoWhatsapp(99, 'No aparece', false)
    const opRes = await store.actualizarEstadoOperativo(99, 'lista')
    expect(opRes.id).toBe(99)
    await store.cargarOrdenes(1)
    store.agregarAlCarrito({
      producto_id: 2,
      nombre: 'Agua',
      menu_id: 1,
      cantidad: 1,
      precio_unitario_mxn: '20.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    store.actualizarCantidad(store.carrito[0].uid, -1)
    expect(store.carrito).toHaveLength(0)
    store.agregarAlCarrito({
      producto_id: 2,
      nombre: 'Agua',
      menu_id: 1,
      cantidad: 1,
      precio_unitario_mxn: '20.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    store.limpiarCarrito()
    expect(store.carrito).toHaveLength(0)
    expect(store.error).toBeNull()

    // Error y falta de token en actualizarEstadoOperativo
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'Transición inválida' }), { status: 409 }),
    )
    await expect(store.actualizarEstadoOperativo(99, 'en_reparto')).rejects.toThrow()
    expect(store.error).toBeTruthy()

    const auth = useAuthStore()
    auth.token = null
    await expect(store.actualizarEstadoOperativo(99, 'lista')).rejects.toThrow('Sesión no iniciada.')
  })

  it('aplica y quita cupones solo cuando está online y bloquea envío offline con cupón', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-cupon'
    auth.terminal = { id: 1, codigo: 'T1', nombre: 'Caja 1', activa: true }
    const store = useOrdenesStore()
    store.canalVentaId = 1
    store.agregarAlCarrito({
      producto_id: 1,
      nombre: 'Orden Quesabirrias',
      menu_id: 1,
      cantidad: 2,
      precio_unitario_mxn: '100.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })

    // Offline bloquea aplicar cupón
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
    await expect(store.aplicarCupon('CLUB-1234')).rejects.toThrow('conexión')
    expect(store.cuponError).toContain('conexión')

    // Online valida y aplica cupón
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            codigo: 'CLUB-1234',
            estado: 'emitido',
            campana_id: 1,
            campana_nombre: 'Club Birriero',
            campana_tipo: 'BIENVENIDA_CLUB',
            producto_regalo_id: 19,
            producto_regalo_nombre: 'Agua Fresca 1/2 L',
            descuento_mxn: '25.00',
            consumo_minimo_mxn: '100.00',
            expira_en: null,
          },
        }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      ),
    )

    const validado = await store.aplicarCupon('club-1234')
    expect(validado.codigo).toBe('CLUB-1234')
    expect(store.cuponAplicado?.codigo).toBe('CLUB-1234')

    // Si pierde conexión con cupón aplicado, no encola offline
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
    await expect(store.enviarOrden()).rejects.toThrow('conexión')
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })

    store.quitarCupon()
    expect(store.cuponAplicado).toBeNull()
    expect(store.cuponCodigo).toBe('')
  })

  it('remueve cupón automáticamente cuando el carrito se vacía o baja del consumo mínimo', async () => {
    const auth = useAuthStore()
    auth.token = 'tok-123'
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })

    vi.stubGlobal(
      'fetch',
      vi.fn().mockImplementation(
        async () =>
          new Response(
            JSON.stringify({
              data: {
                codigo: 'CLUB-MIN1',
                estado: 'emitido',
                campana_id: 1,
                campana_nombre: 'Club Birriero',
                campana_tipo: 'BIENVENIDA_CLUB',
                producto_regalo_id: 19,
                producto_regalo_nombre: 'Agua Fresca 1/2 L',
                descuento_mxn: '25.00',
                consumo_minimo_mxn: '100.00',
                expira_en: null,
              },
            }),
            { status: 200, headers: { 'Content-Type': 'application/json' } },
          ),
      ),
    )

    const store = useOrdenesStore()
    store.agregarAlCarrito({
      producto_id: 1,
      nombre: 'Orden',
      menu_id: 1,
      cantidad: 2,
      precio_unitario_mxn: '60.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })

    await store.aplicarCupon('CLUB-MIN1')
    expect(store.cuponAplicado?.codigo).toBe('CLUB-MIN1')

    // Baja de $120 a $60 (< $100 mínimo)
    const uid = store.carrito[0]!.uid
    store.actualizarCantidad(uid, -1)
    expect(store.cuponAplicado).toBeNull()
    expect(store.cuponError).toContain('$100.00')

    // Al volver a aplicar y vaciar el carrito, se limpia sin error
    store.actualizarCantidad(uid, 1)
    await store.aplicarCupon('CLUB-MIN1')
    expect(store.cuponAplicado?.codigo).toBe('CLUB-MIN1')
    store.actualizarCantidad(uid, -2)
    expect(store.cuponAplicado).toBeNull()
    expect(store.cuponError).toBeNull()
  })
})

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
    // Encabezado codificado en CP850 (ESC t 2): "BIRRIERÍA EL MUÑECO"
    const brandBytes = Array.from(encodeEscPosCP850('BIRRIERÍA EL MUÑECO'))
    const rawBytes = Array.from(bytes58)
    expect(
      rawBytes.some((_, idx) => brandBytes.every((b, offset) => rawBytes[idx + offset] === b)),
    ).toBe(true)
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
