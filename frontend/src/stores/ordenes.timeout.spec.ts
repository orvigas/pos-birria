import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { posDb, type PendingSaleRecord } from '../db/dexie'
import { useAuthStore } from './auth'
import { useOrdenesStore } from './ordenes'

const cola = new Map<string, PendingSaleRecord>()

function fetchColgado() {
  return vi.fn(
    (_url: string, init?: RequestInit) =>
      new Promise<Response>((_resolve, reject) => {
        init?.signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')))
      }),
  )
}

const TACO = {
  producto_id: 1,
  nombre: 'Taco',
  menu_id: 1,
  menu_nombre: 'Birria',
  cantidad: 1,
  precio_unitario_mxn: '30.00',
  modificador_ids: [],
  modificadores_nombres: [],
  opciones_combo: [],
}

describe('cobro con el servidor sin responder', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    cola.clear()
    vi.spyOn(posDb.pending_sales, 'put').mockImplementation((async (r: PendingSaleRecord) => {
      cola.set(r.clientUuid, r)
      return r.clientUuid
    }) as never)
    vi.spyOn(posDb.pending_sales, 'toArray').mockImplementation((async () => [...cola.values()]) as never)
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.usuario = { id: 1, nombre: 'C', email: 'c@test.com', activo: true, roles: ['cajero'], permisos: [] }
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  function storeConTaco() {
    const store = useOrdenesStore()
    store.canalVentaId = 1
    store.agregarAlCarrito(TACO)
    return store
  }

  it('encola la venta con el mismo client_uuid que ya viajó al servidor', async () => {
    const fetchMock = fetchColgado()
    vi.stubGlobal('fetch', fetchMock)
    const store = storeConTaco()

    const envio = store.enviarOrden()
    await vi.advanceTimersByTimeAsync(10_000)

    await expect(envio).resolves.toEqual({ encoladaOffline: true, orden: null })
    const enviado = JSON.parse(fetchMock.mock.calls[0]?.[1]?.body as string) as { client_uuid: string }
    expect([...cola.keys()]).toEqual([enviado.client_uuid])
    expect(store.carrito).toHaveLength(0)
    expect(store.loading).toBe(false)
  })

  it('con precio libre conserva el carrito y avisa que el resultado es incierto', async () => {
    vi.stubGlobal('fetch', fetchColgado())
    const store = useOrdenesStore()
    store.canalVentaId = 1
    store.agregarAlCarrito({ ...TACO, precio_unitario_custom_mxn: '10.00' })

    const envio = store.enviarOrden().catch((e: Error) => e.message)
    await vi.advanceTimersByTimeAsync(10_000)

    expect(await envio).toContain('pudo haberse registrado')
    expect(store.carrito).toHaveLength(1)
    expect(cola.size).toBe(0)
  })

  it('al cobrar una orden abierta refresca la lista antes de liberar el botón', async () => {
    const colgado = fetchColgado()
    const fetchMock = vi.fn((url: string, init?: RequestInit) =>
      init?.method === 'POST'
        ? colgado(url, init)
        : Promise.resolve(new Response(JSON.stringify({ data: [] }), { status: 200 })),
    )
    vi.stubGlobal('fetch', fetchMock)
    const store = useOrdenesStore()

    const cobro = store.registrarPagos(7, []).catch((e: Error) => e.message)
    await vi.advanceTimersByTimeAsync(10_000)

    expect(await cobro).toContain('Revisa')
    expect(fetchMock.mock.calls.some(([url, init]) => init?.method === 'GET' && url.includes('/pos/ordenes'))).toBe(true)
    expect(store.error).toContain('Revisa')
    expect(store.loading).toBe(false)
  })

  it('una venta pendiente que no responde no deja la sincronización trabada', async () => {
    cola.set('uuid-1', { clientUuid: 'uuid-1', payload: {}, createdAt: '', attempts: 0 })
    vi.spyOn(posDb.pending_sales, 'get').mockImplementation((async (k: string) => cola.get(k)) as never)
    const update = vi.spyOn(posDb.pending_sales, 'update').mockResolvedValue(1 as never)
    vi.stubGlobal('fetch', fetchColgado())
    const store = useOrdenesStore()

    const sync = store.sincronizarPendientes()
    await vi.advanceTimersByTimeAsync(10_000)

    await expect(sync).resolves.toBe(0)
    expect(store.syncing).toBe(false)
    expect(update).toHaveBeenCalledWith('uuid-1', expect.objectContaining({ attempts: 1, rechazada: false }))
  })
})
