import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { posDb, type PendingSaleRecord } from '../db/dexie'
import { useAuthStore } from './auth'
import { useCajaStore } from './caja'
import { useOrdenesStore } from './ordenes'

const cola = new Map<string, PendingSaleRecord>()

function venta(clientUuid: string, extra: Partial<PendingSaleRecord> = {}): PendingSaleRecord {
  return { clientUuid, payload: { client_uuid: clientUuid }, createdAt: '2026-12-31T18:30:00.000Z', attempts: 0, ...extra }
}

function responder(status: number, body: unknown) {
  return vi.fn(async (_url: string, _init?: RequestInit) =>
    new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } }),
  )
}

const creada = () => responder(201, { data: { id: 9, client_uuid: 'a' } })
const enviados = (mock: ReturnType<typeof responder>) =>
  mock.mock.calls.filter(([url]) => url.endsWith('/pos/ordenes')).map(([, init]) => JSON.parse(String(init?.body)).client_uuid)

function sesion(permisos = ['pos.ordenes.crear', 'pos.ordenes.cobrar']) {
  const auth = useAuthStore()
  auth.token = 'tok'
  auth.usuario = { id: 1, nombre: 'C', email: 'c@test.com', activo: true, roles: ['cajero'], permisos }
  return auth
}

describe('envío automático de la cola', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    cola.clear()
    vi.spyOn(posDb.pending_sales, 'toArray').mockImplementation((async () => [...cola.values()]) as never)
    vi.spyOn(posDb.pending_sales, 'get').mockImplementation((async (id: string) => cola.get(id)) as never)
    vi.spyOn(posDb.pending_sales, 'delete').mockImplementation((async (id: string) => void cola.delete(id)) as never)
    vi.spyOn(posDb.pending_sales, 'update').mockImplementation((async (id: string, c: Partial<PendingSaleRecord>) => {
      cola.set(id, { ...cola.get(id)!, ...c })
      return 1
    }) as never)
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
    vi.useFakeTimers()
  })

  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it('envía al abrir la app lo que quedó en cola', async () => {
    const fetchMock = creada()
    vi.stubGlobal('fetch', fetchMock)
    cola.set('a', venta('a'))
    sesion()
    await useOrdenesStore().sincronizarAutomatico()
    expect(enviados(fetchMock)).toEqual(['a'])
    expect(cola.size).toBe(0)
  })

  it('reintenta a los 30 s y no deja temporizador al vaciar la cola', async () => {
    const fetchMock = vi.fn(creada())
    fetchMock.mockRejectedValueOnce(new TypeError('Failed to fetch'))
    vi.stubGlobal('fetch', fetchMock)
    cola.set('a', venta('a'))
    sesion()
    await useOrdenesStore().sincronizarAutomatico()
    expect(cola.size).toBe(1)
    await vi.advanceTimersByTimeAsync(30_000)
    expect(cola.size).toBe(0)
    expect(vi.getTimerCount()).toBe(0)
  })

  it('omite las ventas rechazadas y el botón manual las sigue enviando', async () => {
    const fetchMock = creada()
    vi.stubGlobal('fetch', fetchMock)
    cola.set('r', venta('r', { rechazada: true }))
    sesion()
    const store = useOrdenesStore()
    await store.sincronizarAutomatico()
    await nextTick()
    expect(enviados(fetchMock)).toEqual([])
    expect(vi.getTimerCount()).toBe(0)
    await store.sincronizarPendientes()
    expect(enviados(fetchMock)).toEqual(['r'])
  })

  it('no envía con un usuario que no puede vender', async () => {
    const fetchMock = creada()
    vi.stubGlobal('fetch', fetchMock)
    cola.set('a', venta('a'))
    sesion([])
    await useOrdenesStore().sincronizarAutomatico()
    expect(enviados(fetchMock)).toEqual([])
    expect(vi.getTimerCount()).toBe(0)
  })

  it('no envía una venta cobrada sin permiso de cobro', async () => {
    const fetchMock = creada()
    vi.stubGlobal('fetch', fetchMock)
    cola.set('p', venta('p', { payload: { client_uuid: 'p', pagos: [{ metodo_pago_id: 1, monto_mxn: '30.00' }] } }))
    sesion(['pos.ordenes.crear'])
    await useOrdenesStore().sincronizarAutomatico()
    expect(enviados(fetchMock)).toEqual([])
  })

  it('con 401 deja de reintentar hasta que cambia la sesión', async () => {
    const fetchMock = responder(401, { title: 'No autenticado' })
    vi.stubGlobal('fetch', fetchMock)
    cola.set('a', venta('a'))
    const auth = sesion()
    await useOrdenesStore().sincronizarAutomatico()
    await vi.advanceTimersByTimeAsync(90_000)
    expect(enviados(fetchMock)).toEqual(['a'])
    auth.token = 'nuevo'
    await nextTick()
    await vi.advanceTimersByTimeAsync(30_000)
    expect(enviados(fetchMock)).toEqual(['a', 'a'])
  })

  it('actualiza el turno al sincronizar una venta cobrada', async () => {
    vi.stubGlobal('fetch', creada())
    cola.set('p', venta('p', { payload: { client_uuid: 'a', pagos: [{ metodo_pago_id: 1, monto_mxn: '30.00' }] } }))
    sesion()
    const cargar = vi.spyOn(useCajaStore(), 'cargarTurnoActivo').mockResolvedValue(undefined as never)
    await useOrdenesStore().sincronizarAutomatico()
    expect(cargar).toHaveBeenCalledOnce()
  })
})
