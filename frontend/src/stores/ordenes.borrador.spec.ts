import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import { posDb, type CartDraftRecord } from '../db/dexie'
import { useAuthStore } from './auth'
import { useCajaStore } from './caja'
import { useOrdenesStore } from './ordenes'

let guardado: CartDraftRecord | undefined

const TACO = {
  producto_id: 1,
  nombre: 'Taco',
  menu_id: 1,
  menu_nombre: 'Birria',
  cantidad: 2,
  precio_unitario_mxn: '30.00',
  modificador_ids: [],
  modificadores_nombres: [],
  opciones_combo: [],
}

/** Simula abrir la app de nuevo: memoria limpia, IndexedDB intacto. */
function recargar(usuarioId = 1) {
  setActivePinia(createPinia())
  const auth = useAuthStore()
  auth.token = 'tok'
  auth.usuario = { id: usuarioId, nombre: 'C', email: 'c@test.com', activo: true, roles: ['cajero'], permisos: [] }
  return useOrdenesStore()
}

async function escrituras() {
  await nextTick()
  await new Promise((r) => setTimeout(r, 0))
}

function respuesta(status: number, body: unknown) {
  return new Response(JSON.stringify(body), { status })
}

describe('borrador del carrito', () => {
  beforeEach(() => {
    guardado = undefined
    // structuredClone rechaza proxies de Vue igual que IndexedDB
    vi.spyOn(posDb.cart_draft, 'put').mockImplementation((async (r: CartDraftRecord) => {
      guardado = structuredClone(r)
    }) as never)
    vi.spyOn(posDb.cart_draft, 'get').mockImplementation((async () => structuredClone(guardado)) as never)
    vi.spyOn(posDb.cart_draft, 'delete').mockImplementation((async () => {
      guardado = undefined
    }) as never)
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
  })

  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  async function capturar() {
    const store = recargar()
    store.canalVentaId = 3
    store.mesaId = 5
    store.referenciaCliente = 'Ana'
    store.notas = 'sin cebolla'
    store.agregarAlCarrito(TACO)
    await escrituras()
    return store
  }

  it('recupera carrito, canal, mesa, referencia y notas tras recargar', async () => {
    await capturar()

    const store = recargar()
    await store.restaurarBorrador()

    expect(store.carrito).toHaveLength(1)
    expect(store.carrito[0]?.cantidad).toBe(2)
    expect([store.canalVentaId, store.mesaId, store.referenciaCliente, store.notas]).toEqual([3, 5, 'Ana', 'sin cebolla'])
  })

  it('guarda el client_uuid antes de enviar y lo reutiliza tras recargar', async () => {
    const enviados: string[] = []
    let uuidAlEnviar: string | null | undefined
    vi.stubGlobal(
      'fetch',
      vi.fn((_url: string, init?: RequestInit) => {
        enviados.push((JSON.parse(init?.body as string) as { client_uuid: string }).client_uuid)
        uuidAlEnviar ??= guardado?.clientUuid
        return new Promise<Response>(() => undefined)
      }),
    )
    const antes = await capturar()
    void antes.enviarOrden()
    await escrituras()

    const store = recargar()
    await store.restaurarBorrador()
    void store.enviarOrden()
    await escrituras()

    expect(uuidAlEnviar).toBe(enviados[0])
    expect(enviados[1]).toBe(enviados[0])
  })

  it('recuerda el intento incierto: cambiar el carrito tras recargar obliga a revisar Órdenes', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => respuesta(500, { detail: 'boom' })))
    const antes = await capturar()
    await antes.enviarOrden().catch(() => undefined)
    await escrituras()

    const store = recargar()
    await store.restaurarBorrador()
    store.agregarAlCarrito({ ...TACO, producto_id: 2 })
    vi.stubGlobal('fetch', vi.fn(async () => respuesta(200, { data: [] })))

    await expect(store.enviarOrden()).rejects.toThrow('pudo haberse registrado')
  })

  it('conserva la marca de intento incierto aunque se limpie el carrito', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => respuesta(500, { detail: 'boom' })))
    const antes = await capturar()
    await antes.enviarOrden().catch(() => undefined)
    antes.limpiarCarrito()
    await escrituras()

    const store = recargar()
    await store.restaurarBorrador()
    store.canalVentaId = 3
    store.agregarAlCarrito(TACO)
    vi.stubGlobal('fetch', vi.fn(async () => respuesta(200, { data: [] })))

    await expect(store.enviarOrden()).rejects.toThrow('pudo haberse registrado')
  })

  it('nunca guarda el PIN de supervisor', async () => {
    const store = await capturar()
    store.pinAutorizacion = '987654'
    store.notas = 'otra'
    await escrituras()

    expect(JSON.stringify(guardado)).not.toContain('987654')
  })

  it('borra el borrador al vaciar el carrito', async () => {
    const store = await capturar()
    store.limpiarCarrito()
    await escrituras()

    expect(guardado).toBeUndefined()
  })

  it('descarta el borrador de otro usuario', async () => {
    await capturar()

    const store = recargar(2)
    await store.restaurarBorrador()

    expect(store.carrito).toHaveLength(0)
    expect(guardado).toBeUndefined()
  })

  it('sin sesión iniciada no toca el borrador: el mismo cajero lo recupera al volver a entrar', async () => {
    await capturar()

    const store = recargar()
    const auth = useAuthStore()
    const usuario = auth.usuario
    auth.usuario = null
    await store.restaurarBorrador()
    expect(guardado).toBeDefined()

    auth.usuario = usuario
    await store.restaurarBorrador()
    expect(store.carrito).toHaveLength(1)
  })

  it('lo descarta al confirmar que su turno ya no está abierto, no mientras se desconoce', async () => {
    const antes = recargar()
    useCajaStore().turnoActivo = { id: 10 } as never
    antes.canalVentaId = 3
    antes.agregarAlCarrito(TACO)
    await escrituras()

    const store = recargar()
    await store.restaurarBorrador()
    await escrituras()
    expect(store.carrito).toHaveLength(1)
    expect(guardado?.turnoId).toBe(10)

    useCajaStore().turnoVerificado = 11
    await escrituras()
    expect(store.carrito).toHaveLength(0)
    expect(guardado).toBeUndefined()
  })

  it('restaura el cupón y lo vuelve a validar', async () => {
    const cupon = { codigo: 'CLUB10', consumo_minimo_mxn: '0.00' }
    const antes = await capturar()
    antes.cuponAplicado = cupon as never
    antes.cuponCodigo = 'CLUB10'
    await escrituras()

    const fetchMock = vi.fn(async (_url: string) => respuesta(200, { data: cupon }))
    vi.stubGlobal('fetch', fetchMock)
    const store = recargar()
    await store.restaurarBorrador()

    expect(store.cuponAplicado?.codigo).toBe('CLUB10')
    expect(fetchMock.mock.calls.some(([url]) => url.includes('cupon'))).toBe(true)
  })
})
