/**
 * IndexedDB aplica clonación estructurada a todo lo que se escribe y rechaza los
 * proxies reactivos de Vue (DataCloneError). Aquí los `put`/`update` mockeados
 * clonan de verdad para que ese fallo no vuelva a esconderse detrás de un mock.
 */
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { reactive } from 'vue'
import { posDb, type PendingSaleRecord } from '../db/dexie'
import { useAuthStore } from './auth'
import { useCajaStore } from './caja'
import { useCatalogoStore } from './catalogo'
import { useOrdenesStore, type PagoInput } from './ordenes'

const cola = new Map<string, PendingSaleRecord>()
const catalogoDb: unknown[] = []
const turnoDb: unknown[] = []

function mockDexieConClonacion(): void {
  cola.clear()
  catalogoDb.length = 0
  turnoDb.length = 0
  vi.spyOn(posDb.pending_sales, 'put').mockImplementation((async (r: PendingSaleRecord) => {
    cola.set(r.clientUuid, structuredClone(r))
    return r.clientUuid
  }) as never)
  vi.spyOn(posDb.pending_sales, 'update').mockImplementation((async (k: string, c: Partial<PendingSaleRecord>) => {
    cola.set(k, { ...cola.get(k)!, ...structuredClone(c) })
    return 1
  }) as never)
  vi.spyOn(posDb.pending_sales, 'get').mockImplementation((async (k: string) => cola.get(k)) as never)
  vi.spyOn(posDb.pending_sales, 'toArray').mockImplementation((async () => [...cola.values()]) as never)
  vi.spyOn(posDb.pending_sales, 'delete').mockImplementation((async (k: string) => {
    cola.delete(k)
  }) as never)
  vi.spyOn(posDb.catalog, 'put').mockImplementation((async (r: unknown) => {
    catalogoDb.push(structuredClone(r))
  }) as never)
  vi.spyOn(posDb.active_shift, 'clear').mockResolvedValue(undefined as never)
  vi.spyOn(posDb.active_shift, 'put').mockImplementation((async (r: unknown) => {
    turnoDb.push(structuredClone(r))
  }) as never)
}

function enLinea(valor: boolean): void {
  Object.defineProperty(navigator, 'onLine', { value: valor, configurable: true })
}

function prepararVenta() {
  const store = useOrdenesStore()
  store.catalogos.canales_venta = [{ id: 1, codigo: 'LLEVAR', nombre: 'Para llevar', requiere_mesa: false }]
  store.canalVentaId = 1
  // Igual que CatalogoView: los arreglos salen de refs reactivos
  store.agregarAlCarrito({
    producto_id: 25,
    nombre: 'Combo',
    menu_id: 2,
    cantidad: 2,
    precio_unitario_mxn: '90.00',
    modificador_ids: reactive([7, 8]),
    modificadores_nombres: reactive(['Extra Queso', 'Sin cebolla']),
    opciones_combo: reactive([{ grupo_id: 1, producto_id: 17, nombre: 'Molote', precio_extra_mxn: '0.00' }]),
    notas: 'bien dorado',
  })
  return store
}

const pagosMixtos = (): PagoInput[] =>
  reactive([
    { metodo_pago_id: 1, monto_mxn: '100.00', monto_recibido_mxn: '200.00' },
    { metodo_pago_id: 2, monto_mxn: '80.00', monto_recibido_mxn: '80.00', referencia: 'AUTH-1' },
  ])

describe('escrituras a Dexie con datos clonables', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
    mockDexieConClonacion()
    enLinea(false)
  })

  it.each([
    ['Comanda abierta', undefined],
    ['Cobrar ahora', reactive<PagoInput[]>([{ metodo_pago_id: 1, monto_mxn: '180.00' }])],
    ['Cobrar ahora con pago mixto', pagosMixtos()],
  ])('encola offline: %s', async (_nombre, pagos) => {
    const store = prepararVenta()

    const res = await store.enviarOrden(pagos)

    expect(res.encoladaOffline).toBe(true)
    expect(store.carrito).toHaveLength(0)
    expect(store.pendientesCount).toBe(1)
    const payload = [...cola.values()][0]!.payload as Record<string, any>
    expect(payload.items[0]).toMatchObject({
      modificador_ids: [7, 8],
      opciones_combo: [{ grupo_id: 1, producto_id: 17 }],
      notas: 'bien dorado',
    })
    expect(payload.pagos).toEqual(pagos ? JSON.parse(JSON.stringify(pagos)) : undefined)
  })

  it('encola si la petición en línea falla por red y después sincroniza lo encolado', async () => {
    enLinea(true)
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))
    const store = prepararVenta()

    const res = await store.enviarOrden(pagosMixtos())
    expect(res.encoladaOffline).toBe(true)
    const [encolada] = [...cola.values()]

    fetchSpy.mockResolvedValueOnce(new Response(JSON.stringify({ data: { id: 9 } }), { status: 201 }))
    expect(await store.sincronizarPendientes()).toBe(1)
    expect(cola.size).toBe(0)
    expect(JSON.parse(String(fetchSpy.mock.calls[1]![1]!.body))).toEqual(encolada!.payload)
  })

  it('si no se puede guardar, avisa, conserva el carrito y reintenta con el mismo client_uuid', async () => {
    const put = vi.mocked(posDb.pending_sales.put)
    put.mockRejectedValueOnce(new DOMException('quota', 'QuotaExceededError'))
    const store = prepararVenta()

    await expect(store.enviarOrden()).rejects.toThrow('No se pudo guardar la venta')
    expect(store.error).toContain('No se pudo guardar la venta')
    expect(store.error).not.toContain('pudo haberse registrado')
    expect(store.carrito).toHaveLength(1)
    expect(store.loading).toBe(false)

    await store.enviarOrden()
    const uuids = put.mock.calls.map((c) => (c[0] as PendingSaleRecord).clientUuid)
    expect(uuids[1]).toBe(uuids[0])
    expect(store.error).toBeNull()
  })

  it('si falla el guardado tras un intento incierto, además pide revisar Órdenes', async () => {
    enLinea(true)
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new TypeError('Failed to fetch'))
    vi.mocked(posDb.pending_sales.put).mockRejectedValueOnce(new Error('idb'))
    const store = prepararVenta()

    await expect(store.enviarOrden()).rejects.toThrow('pudo haberse registrado')
    expect(store.carrito).toHaveLength(1)
  })

  it('da la venta por encolada aunque falle la relectura de la cola', async () => {
    vi.mocked(posDb.pending_sales.toArray).mockRejectedValueOnce(new Error('idb'))
    const store = prepararVenta()

    expect((await store.enviarOrden()).encoladaOffline).toBe(true)
    expect(store.carrito).toHaveLength(0)
    expect(store.pendientesCount).toBe(1)
  })

  it('sin canal de venta deja el motivo en store.error', async () => {
    const store = prepararVenta()
    store.canalVentaId = null

    await expect(store.enviarOrden()).rejects.toThrow('canal de venta')
    expect(store.error).toContain('canal de venta')
  })

  it('guarda los catálogos POS en Dexie', async () => {
    enLinea(true)
    const data = {
      canales_venta: [{ id: 1, codigo: 'LLEVAR', nombre: 'Para llevar', requiere_mesa: false }],
      mesas: [],
      metodos_pago: [],
      motivos_cancelacion: [],
      estados_orden: [],
    }
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(JSON.stringify({ data })))

    await useOrdenesStore().sincronizarCatalogosPos()

    expect(catalogoDb).toHaveLength(1)
  })

  it('guarda en Dexie el catálogo al marcar un producto agotado', async () => {
    enLinea(true)
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(JSON.stringify({ data: {} })))
    const store = useCatalogoStore()
    store.snapshot = {
      mode: 'full',
      sync_version: 1,
      synced_at: '2026-12-30T12:00:00Z',
      menus: [{ id: 1, nombre: 'Birria', descripcion: null, productos: [] }],
      horarios: [],
      categorias: [],
      productos: [{ id: 5, agotado_hoy: false, combo_grupos: [] } as never],
      modificadores: [],
    }

    await store.toggleAgotadoHoy(5, true)

    expect(catalogoDb).toHaveLength(1)
    expect((catalogoDb[0] as any).payload.productos[0].agotado_hoy).toBe(true)
  })

  it('guarda el turno activo en Dexie', async () => {
    enLinea(true)
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: { id: 2, terminal_id: 1, horario_id: 3, estado: 'abierto', abierto_en: null, fondo_inicial_mxn: '500.00' },
        }),
      ),
    )

    await useCajaStore().cargarTurnoActivo()

    await vi.waitFor(() => expect(turnoDb).toHaveLength(1))
  })
})
