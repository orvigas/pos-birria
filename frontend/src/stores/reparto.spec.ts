import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from './auth'
import { useRepartoStore } from './reparto'

function setupAuth() {
  const auth = useAuthStore()
  auth.token = 'tok-rep'
  auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
  auth.usuario = {
    id: 5,
    nombre: 'Repartidor Uno',
    email: 'rep@test.com',
    activo: true,
    roles: ['repartidor'],
    permisos: ['pos.reparto.ver', 'pos.reparto.actualizar'],
  }
}

describe('useRepartoStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    setupAuth()
  })

  it('carga pedidos de reparto y ejecuta tomarEntrega / marcarEntregada', async () => {
    const mockOrden = {
      id: 10,
      folio: 'WA-010',
      estado_operativo: 'lista',
      cliente: 'Juan Pérez',
      telefono: '5217351234567',
      direccion_entrega: 'Calle Hidalgo 10',
      referencias_domicilio: 'Portón blanco',
      maps_url: 'https://maps.google.com/?q=18.81,-98.95',
      distancia_km: '2.40',
      notas: null,
      pagado: true,
      creado_en: '2026-12-27T12:00:00Z',
      cobrado_en: '2026-12-27T12:05:00Z',
      productos: [],
      reparto: null,
    }

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (_url, init) => {
      if (init?.method === 'PATCH') {
        return new Response(JSON.stringify({ data: { id: 10 } }), { status: 200 })
      }
      return new Response(JSON.stringify({ data: [mockOrden] }), { status: 200 })
    })

    const store = useRepartoStore()
    await store.cargarOrdenes()
    expect(store.ordenes).toHaveLength(1)
    expect(store.ordenes[0].folio).toBe('WA-010')

    expect(await store.tomarEntrega(10)).toBe(true)
    expect(await store.marcarEntregada(10)).toBe(true)
    expect(fetchMock).toHaveBeenCalled()
    expect(store.error).toBeNull()
  })

  it('maneja conflicto 409 REPARTO_YA_ASIGNADO y errores de red', async () => {
    let call = 0
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (_url, init) => {
      call++
      if (init?.method === 'PATCH' && call === 1) {
        return new Response(
          JSON.stringify({ detail: 'Este pedido ya fue tomado por otro repartidor.', error_code: 'REPARTO_YA_ASIGNADO' }),
          { status: 409, headers: { 'Content-Type': 'application/problem+json' } },
        )
      }
      if (init?.method === 'PATCH') {
        return new Response(null, { status: 500 })
      }
      return new Response(JSON.stringify({ data: [] }), { status: 200 })
    })

    const store = useRepartoStore()
    expect(await store.tomarEntrega(99)).toBe(false)
    expect(store.error).toContain('otro repartidor')

    expect(await store.marcarEntregada(99)).toBe(false)
    expect(store.error).toBeTruthy()

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('Sin conexión'))
    await store.cargarOrdenes()
    expect(store.error).toBe('Sin conexión')

    useAuthStore().token = null
    await store.cargarOrdenes()
    expect(await store.tomarEntrega(1)).toBe(false)
  })
})
