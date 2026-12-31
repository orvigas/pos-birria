import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { encodeEscPosCP850, escapeHtml, extractMapsUrl, generarEscPosTicket, type TicketOrden } from '../services/printer'
import { posDb, type PendingSaleRecord } from '../db/dexie'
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
    vi.spyOn(posDb.pending_sales, 'get').mockImplementation(((key: string) => Promise.resolve(queue.get(key))) as never)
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
    store.mesaId = 1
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
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const data = String(input).includes('/pos/ordenes?') ? [] : { id: 99, folio: 'ORD-99' }
      return new Response(JSON.stringify({ data }), { status: 200 })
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

describe('cola de ventas offline (TKT-059)', () => {
  const queue = new Map<string, PendingSaleRecord>()

  const venta = (clientUuid: string): PendingSaleRecord => ({
    clientUuid,
    payload: { client_uuid: clientUuid, items: [] },
    createdAt: '2026-12-30T18:30:00.000Z',
    attempts: 0,
  })

  const problema = (status: number, detail = 'rechazo') =>
    new Response(JSON.stringify({ detail }), { status })

  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    queue.clear()
    useAuthStore().token = 'tok-ord'
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    vi.spyOn(posDb.pending_sales, 'toArray').mockImplementation((() => Promise.resolve([...queue.values()])) as never)
    vi.spyOn(posDb.pending_sales, 'get').mockImplementation(((key: string) => Promise.resolve(queue.get(key))) as never)
    vi.spyOn(posDb.pending_sales, 'delete').mockImplementation(((key: string) => {
      queue.delete(key)
      return Promise.resolve()
    }) as never)
    vi.spyOn(posDb.pending_sales, 'update').mockImplementation(((key: string, changes: Partial<PendingSaleRecord>) => {
      queue.set(key, { ...queue.get(key)!, ...changes })
      return Promise.resolve(1)
    }) as never)
  })

  it.each([
    [400, true],
    [403, true],
    [409, true],
    [422, true],
    [401, false],
    [408, false],
    [429, false],
    [500, false],
  ])('un HTTP %i al sincronizar deja rechazada=%s sin borrar la venta', async (status, rechazada) => {
    queue.set('v1', venta('v1'))
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(problema(status, 'El precio cambió'))

    await useOrdenesStore().sincronizarPendientes()

    expect(queue.get('v1')).toMatchObject({ rechazada, attempts: 1, lastError: 'El precio cambió' })
  })

  it('un error de red no marca la venta como rechazada y sigue reintentando las rechazadas', async () => {
    queue.set('v1', { ...venta('v1'), rechazada: true })
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockRejectedValue(new TypeError('Failed to fetch'))

    await useOrdenesStore().sincronizarPendientes()

    expect(fetchSpy).toHaveBeenCalledTimes(1)
    expect(queue.get('v1')?.rechazada).toBe(false)
  })

  it.each([404, 422])('un HTTP %i sin cuerpo de problema no marca la venta como rechazada', async (status) => {
    queue.set('v1', venta('v1'))
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response('<html>Not found</html>', { status }))

    await useOrdenesStore().sincronizarPendientes()

    expect(queue.get('v1')).toMatchObject({ rechazada: false, attempts: 1 })
  })

  it('guarda el error_code del rechazo', async () => {
    queue.set('v1', venta('v1'))
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ detail: 'PIN', error_code: 'PIN_AUTORIZACION_REQUERIDO' }), { status: 403 }),
    )

    await useOrdenesStore().sincronizarPendientes()

    expect(queue.get('v1')).toMatchObject({ errorCode: 'PIN_AUTORIZACION_REQUERIDO', rechazada: true })
  })

  it('descartarPendiente borra la venta local si el servidor ya la tenía registrada', async () => {
    queue.set('v1', venta('v1'))
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((url) =>
      Promise.resolve(
        String(url).includes('descartar')
          ? new Response(JSON.stringify({ detail: 'Ya registrada', error_code: 'VENTA_YA_REGISTRADA' }), { status: 409 })
          : new Response(JSON.stringify({ data: [] }), { status: 200 }),
      ),
    )
    const store = useOrdenesStore()

    await expect(store.descartarPendiente('v1', 'x')).resolves.toBe('ya-registrada')

    expect(queue.has('v1')).toBe(false)
    expect(store.pendientes).toEqual([])
    expect(store.error).toBeNull()
    expect(store.syncing).toBe(false)
    expect(store.porRecapturar).toEqual([])
    expect(fetchSpy).toHaveBeenCalledTimes(1)
  })

  it('no encola sin conexión una venta de un canal que requiere mesa sin mesa', async () => {
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
    const put = vi.spyOn(posDb.pending_sales, 'put').mockResolvedValue('v1' as never)
    const store = useOrdenesStore()
    store.catalogos.canales_venta = [{ id: 1, codigo: 'SALON', nombre: 'Salón', requiere_mesa: true }]
    store.canalVentaId = 1
    store.agregarAlCarrito({
      producto_id: 17,
      nombre: 'Molote',
      menu_id: null,
      cantidad: 1,
      precio_unitario_mxn: '30.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })

    await expect(store.enviarOrden()).rejects.toThrow('Elige una mesa')
    expect(put).not.toHaveBeenCalled()
    expect(store.carrito).toHaveLength(1)
    expect(store.error).toContain('Elige una mesa')

    store.mesaId = 4
    await expect(store.enviarOrden()).resolves.toMatchObject({ encoladaOffline: true })
    expect(put).toHaveBeenCalledOnce()
  })

  it('descartarPendiente envía motivo, PIN y payload, y borra solo con 200', async () => {
    queue.set('v1', { ...venta('v1'), totalCentavos: 7000, lastError: 'x'.repeat(1500) })
    const fetchSpy = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValue(new Response(JSON.stringify({ data: { client_uuid: 'v1', descartada: true } }), { status: 200 }))
    const store = useOrdenesStore()

    await expect(store.descartarPendiente('v1', 'Se cobró aparte', '8899')).resolves.toBe(true)

    const [url, init] = fetchSpy.mock.calls[0]!
    expect(String(url)).toContain('/pos/ventas-offline/descartar')
    expect(JSON.parse(String(init?.body))).toEqual({
      client_uuid: 'v1',
      motivo: 'Se cobró aparte',
      pin_autorizacion: '8899',
      payload: { client_uuid: 'v1', items: [] },
      created_at: '2026-12-30T18:30:00.000Z',
      total_centavos: 7000,
      last_error: 'x'.repeat(1000),
    })
    expect(queue.has('v1')).toBe(false)
    expect(store.pendientes).toEqual([])
    expect(store.porRecapturar.map((v) => v.clientUuid)).toEqual(['v1'])
    store.descartarAvisoRecaptura('v1')
    expect(store.porRecapturar).toEqual([])
  })

  it.each([
    ['un 403', () => Promise.resolve(problema(403, 'PIN inválido'))],
    ['un 409', () => Promise.resolve(problema(409, 'La venta ya quedó registrada'))],
    ['un error de red', () => Promise.reject(new TypeError('Failed to fetch'))],
    ['un 200 que no viene de la API', () => Promise.resolve(new Response('<html></html>', { status: 200 }))],
  ])('descartarPendiente conserva la venta ante %s', async (_caso, respuesta) => {
    queue.set('v1', venta('v1'))
    vi.spyOn(globalThis, 'fetch').mockImplementation(respuesta)
    const store = useOrdenesStore()

    await expect(store.descartarPendiente('v1', 'x')).resolves.toBe(false)

    expect(queue.has('v1')).toBe(true)
    expect(store.error).toBeTruthy()
    expect(store.porRecapturar).toEqual([])
  })

  it('descartarPendiente no llama a la API si la venta ya no está en la cola o se está sincronizando', async () => {
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    const store = useOrdenesStore()

    await expect(store.descartarPendiente('no-existe', 'x')).resolves.toBe(false)
    queue.set('v1', venta('v1'))
    store.syncing = true
    await expect(store.descartarPendiente('v1', 'x')).resolves.toBe(false)

    expect(fetchSpy).not.toHaveBeenCalled()
    expect(queue.has('v1')).toBe(true)
  })

  it('TURNO_NO_ABIERTO no marca la venta como rechazada', async () => {
    queue.set('v1', venta('v1'))
    vi.spyOn(globalThis, 'fetch').mockResolvedValue(
      new Response(JSON.stringify({ detail: 'Abre un turno', error_code: 'TURNO_NO_ABIERTO' }), { status: 409 }),
    )

    await useOrdenesStore().sincronizarPendientes()

    expect(queue.get('v1')).toMatchObject({ rechazada: false, lastError: 'Abre un turno' })
  })

  it('no sincroniza mientras un descarte está en curso y libera el candado al terminar', async () => {
    queue.set('v1', { ...venta('v1'), rechazada: true })
    let responder!: (res: Response) => void
    const fetchSpy = vi
      .spyOn(globalThis, 'fetch')
      .mockImplementation(() => new Promise<Response>((resolve) => (responder = resolve)))
    const store = useOrdenesStore()

    const descarte = store.descartarPendiente('v1', 'x')
    await vi.waitFor(() => expect(fetchSpy).toHaveBeenCalledTimes(1))
    await expect(store.sincronizarPendientes()).resolves.toBe(0)

    expect(fetchSpy.mock.calls.map(([url]) => String(url)).filter((url) => url.endsWith('/pos/ordenes'))).toEqual([])
    responder(new Response('{}', { status: 500 }))
    await expect(descarte).resolves.toBe(false)
    expect(store.syncing).toBe(false)
  })

  it('la sincronización omite una venta que ya salió de la cola', async () => {
    queue.set('v1', venta('v1'))
    vi.spyOn(posDb.pending_sales, 'get').mockResolvedValue(undefined)
    const fetchSpy = vi.spyOn(globalThis, 'fetch')

    await expect(useOrdenesStore().sincronizarPendientes()).resolves.toBe(0)

    expect(fetchSpy).not.toHaveBeenCalled()
  })

  it('guarda el total de la venta al encolarla', async () => {
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
    vi.spyOn(posDb.pending_sales, 'put').mockImplementation(((rec: PendingSaleRecord) => {
      queue.set(rec.clientUuid, rec)
      return Promise.resolve(rec.clientUuid)
    }) as never)
    const store = useOrdenesStore()
    store.canalVentaId = 1
    store.agregarAlCarrito({
      producto_id: 1,
      nombre: 'Taco',
      menu_id: 1,
      cantidad: 2,
      precio_unitario_mxn: '30.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })

    await store.enviarOrden()

    expect(store.pendientes[0]?.totalCentavos).toBe(6000)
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

describe('PIN para precio libre y descuento manual (TKT-060)', () => {
  const queue = new Map<string, PendingSaleRecord>()

  const especial = {
    producto_id: 90,
    nombre: 'Encargo',
    menu_id: null,
    cantidad: 1,
    precio_unitario_mxn: '30.00',
    nombre_custom: 'Encargo',
    precio_unitario_custom_mxn: '30.00',
    modificador_ids: [],
    modificadores_nombres: [],
    opciones_combo: [],
  }
  const normal = { ...especial, producto_id: 1, nombre_custom: undefined, precio_unitario_custom_mxn: undefined }

  const creada = () => new Response(JSON.stringify({ data: { id: 1 } }), { status: 201 })
  const cuerpos = (spy: { mock: { calls: unknown[][] } }) =>
    spy.mock.calls.map((c) => JSON.parse(String((c[1] as RequestInit).body)) as Record<string, unknown>)

  function preparar(permisos = ['pos.ordenes.crear', 'pos.ordenes.cobrar']) {
    useAuthStore().usuario = { id: 1, nombre: 'U', email: 'u@test.com', activo: true, roles: [], permisos }
    const store = useOrdenesStore()
    store.canalVentaId = 1
    return store
  }

  function sinConexion() {
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
  }

  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    queue.clear()
    useAuthStore().token = 'tok-ord'
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    vi.spyOn(posDb.pending_sales, 'put').mockImplementation(((rec: PendingSaleRecord) => {
      queue.set(rec.clientUuid, rec)
      return Promise.resolve(rec.clientUuid)
    }) as never)
    vi.spyOn(posDb.pending_sales, 'toArray').mockImplementation((() => Promise.resolve([...queue.values()])) as never)
  })

  it.each([
    ['ítem de precio libre', especial, '0.00'],
    ['descuento manual', normal, '5.00'],
  ])('cajero sin red con %s: error, nada en la cola y el carrito se conserva', async (_caso, item, descuento) => {
    const store = preparar()
    store.agregarAlCarrito(item)
    store.descuentoMxn = descuento
    store.pinAutorizacion = '4321'
    sinConexion()

    await expect(store.enviarOrden()).rejects.toThrow('requieren conexión')

    expect(queue.size).toBe(0)
    expect(store.carrito).toHaveLength(1)
    expect(store.error).toContain('requieren conexión')
  })

  it('fallo de red con PIN: no encola, conserva el carrito y reintenta con el mismo client_uuid', async () => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    store.pinAutorizacion = '4321'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))

    await expect(store.enviarOrden()).rejects.toThrow()

    expect(queue.size).toBe(0)
    expect(store.carrito).toHaveLength(1)
    expect(store.pinAutorizacion).toBe('4321')
    expect(store.error).toContain('requieren conexión')

    fetchSpy.mockResolvedValueOnce(creada())
    await store.enviarOrden()

    const [primero, segundo] = cuerpos(fetchSpy)
    expect(primero!.pin_autorizacion).toBe('4321')
    expect(segundo!.client_uuid).toBe(primero!.client_uuid)

    // Al registrarse se borra el PIN y la siguiente venta estrena client_uuid
    expect(store.pinAutorizacion).toBe('')
    store.agregarAlCarrito(normal)
    fetchSpy.mockResolvedValueOnce(creada())
    await store.enviarOrden()
    expect(cuerpos(fetchSpy)[2]!.client_uuid).not.toBe(primero!.client_uuid)
  })

  const lista = () => new Response(JSON.stringify({ data: [{ id: 7, folio: 'ORD-7' }] }), { status: 200 })
  const rechazo = (status: number) => new Response(JSON.stringify({ detail: 'rechazo' }), { status })

  it.each([
    ['fallo de red', () => Promise.reject(new TypeError('Failed to fetch'))],
    ['HTTP 500', () => Promise.resolve(rechazo(500))],
    ['HTTP 408', () => Promise.resolve(rechazo(408))],
  ])('tras %s, si el carrito cambia avisa sin enviar, refresca Órdenes y solo el siguiente intento estrena client_uuid', async (_caso, fallo) => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    store.pinAutorizacion = '4321'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementationOnce(fallo)
    await expect(store.enviarOrden()).rejects.toThrow()

    store.agregarAlCarrito(normal)
    fetchSpy.mockResolvedValueOnce(lista())
    await expect(store.enviarOrden()).rejects.toThrow('pudo haberse registrado')

    expect(fetchSpy).toHaveBeenCalledTimes(2)
    expect(String(fetchSpy.mock.calls[1]![0])).toContain('/pos/ordenes?')
    expect((fetchSpy.mock.calls[1]![1] as RequestInit).method ?? 'GET').toBe('GET')
    expect(store.ordenes).toHaveLength(1)
    expect(store.error).toContain('Revisa Órdenes antes de cobrar de nuevo')
    expect(store.loading).toBe(false)
    expect(store.carrito).toHaveLength(2)
    expect(queue.size).toBe(0)

    fetchSpy.mockResolvedValueOnce(creada())
    await store.enviarOrden()
    const envios = fetchSpy.mock.calls.filter((c) => (c[1] as RequestInit).method === 'POST')
    const [primero, segundo] = envios.map((c) => JSON.parse(String((c[1] as RequestInit).body)))
    expect(segundo.client_uuid).not.toBe(primero.client_uuid)
  })

  it('cambiar la forma de pago también cuenta como contenido distinto', async () => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))
    await expect(store.enviarOrden()).rejects.toThrow()

    fetchSpy.mockResolvedValueOnce(lista())
    await expect(store.enviarOrden([{ metodo_pago_id: 1, monto_mxn: '30.00' }])).rejects.toThrow('pudo haberse registrado')
  })

  it('corregir solo el PIN no cambia el contenido y conserva el client_uuid', async () => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    store.pinAutorizacion = '4321'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))
    await expect(store.enviarOrden()).rejects.toThrow()

    store.pinAutorizacion = '9999'
    fetchSpy.mockResolvedValueOnce(creada())
    await store.enviarOrden()
    const [primero, segundo] = cuerpos(fetchSpy)
    expect(segundo!.client_uuid).toBe(primero!.client_uuid)
  })

  it.each([
    ['ítem por ítem', (s: ReturnType<typeof useOrdenesStore>) => s.actualizarCantidad(s.carrito[0]!.uid, -1)],
    ['con Vaciar', (s: ReturnType<typeof useOrdenesStore>) => s.limpiarCarrito()],
  ])('vaciar el carrito %s tras un intento incierto borra el PIN pero no olvida el intento', async (_caso, vaciar) => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    store.pinAutorizacion = '4321'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))
    await expect(store.enviarOrden()).rejects.toThrow()

    vaciar(store)
    expect(store.pinAutorizacion).toBe('')

    store.agregarAlCarrito(normal)
    fetchSpy.mockResolvedValueOnce(lista())
    await expect(store.enviarOrden()).rejects.toThrow('pudo haberse registrado')
  })

  it.each([
    ['ítem por ítem', (s: ReturnType<typeof useOrdenesStore>) => s.actualizarCantidad(s.carrito[0]!.uid, -1)],
    ['con Vaciar', (s: ReturnType<typeof useOrdenesStore>) => s.limpiarCarrito()],
  ])('vaciar %s y rearmar el mismo ítem tras un intento incierto avisa y no hace POST', async (_caso, vaciar) => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))
    await expect(store.enviarOrden()).rejects.toThrow()

    vaciar(store)
    store.agregarAlCarrito(especial)
    fetchSpy.mockResolvedValueOnce(lista())
    await expect(store.enviarOrden()).rejects.toThrow('pudo haberse registrado')
    expect(fetchSpy.mock.calls.filter((c) => (c[1] as RequestInit).method === 'POST')).toHaveLength(1)

    fetchSpy.mockResolvedValueOnce(creada())
    await store.enviarOrden()
    const [primero, segundo] = fetchSpy.mock.calls
      .filter((c) => (c[1] as RequestInit).method === 'POST')
      .map((c) => JSON.parse(String((c[1] as RequestInit).body)))
    expect(segundo.client_uuid).not.toBe(primero.client_uuid)
  })

  it('solo pide revisar Órdenes por falta de conexión si la petición llegó a salir', async () => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    sinConexion()
    await expect(store.enviarOrden()).rejects.toThrow()
    expect(store.error).toContain('requieren conexión')
    expect(store.error).not.toContain('Órdenes')

    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))
    await expect(store.enviarOrden()).rejects.toThrow()
    expect(store.error).toContain('requieren conexión')
    expect(store.error).toContain('Revisa Órdenes antes de cobrar de nuevo')
  })

  it.each([
    ['al cerrar sesión', null],
    ['al cambiar de usuario', { id: 2, nombre: 'Otro', email: 'o@test.com', activo: true, roles: [], permisos: [] }],
  ])('borra el PIN de supervisor %s', (_caso, usuario) => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    store.pinAutorizacion = '4321'

    useAuthStore().usuario = usuario

    expect(store.pinAutorizacion).toBe('')
  })

  it('un rechazo definitivo no registró nada: se puede cambiar el carrito y reintentar sin aviso', async () => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    store.pinAutorizacion = '0000'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(rechazo(403))
    await expect(store.enviarOrden()).rejects.toThrow('rechazo')

    store.agregarAlCarrito(normal)
    fetchSpy.mockResolvedValueOnce(creada())
    await expect(store.enviarOrden()).resolves.toMatchObject({ encoladaOffline: false })
  })

  it('un intento que no salió por falta de red no deja nada pendiente', async () => {
    const store = preparar()
    store.agregarAlCarrito(especial)
    sinConexion()
    await expect(store.enviarOrden()).rejects.toThrow()

    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    store.agregarAlCarrito(normal)
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(creada())
    await expect(store.enviarOrden()).resolves.toMatchObject({ encoladaOffline: false })
  })

  it('quien puede cancelar no necesita PIN: no lo envía y sin red sí encola', async () => {
    const store = preparar(['pos.ordenes.crear', 'pos.ordenes.cancelar'])
    store.agregarAlCarrito(especial)
    store.pinAutorizacion = '4321'
    expect(store.requiereAutorizacion).toBe(false)
    sinConexion()

    await expect(store.enviarOrden()).resolves.toMatchObject({ encoladaOffline: true })

    expect(JSON.stringify([...queue.values()])).not.toContain('pin_autorizacion')
    expect(queue.size).toBe(1)
  })

  it('un carrito sin precio libre ni descuento no envía el PIN ni lo guarda al encolar', async () => {
    const store = preparar()
    store.agregarAlCarrito(normal)
    store.pinAutorizacion = '4321'
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))

    await store.enviarOrden()

    expect(queue.size).toBe(1)
    expect(JSON.stringify([...queue.values()])).not.toContain('4321')
  })

  it('TKT-060: cargarOrdenes incluye las órdenes sin terminar aunque no estén en la primera página', async () => {
    useAuthStore().token = 'tok-ord'
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation(async (input) => {
      const url = new URL(String(input), 'http://localhost')
      const estado = url.searchParams.get('estado')
      const pagina = url.searchParams.get('page') ?? '1'
      const ids = estado === 'ABIERTA' ? (pagina === '1' ? [50] : [2]) : estado === 'EN_COCINA' ? [3] : [51, 50]
      const meta = { current_page: Number(pagina), last_page: estado === 'ABIERTA' ? 2 : estado ? 1 : 9 }
      return new Response(JSON.stringify({ data: ids.map((id) => ({ id })), meta }), { status: 200 })
    })
    const store = useOrdenesStore()

    await store.cargarOrdenes(7)

    expect(store.ordenes.map((o) => o.id)).toEqual([51, 50, 2, 3])
    const urls = fetchSpy.mock.calls.map((c) => String(c[0]))
    expect(urls).toHaveLength(4)
    expect(urls.every((u) => u.includes('turno_caja_id=7'))).toBe(true)
  })
})
