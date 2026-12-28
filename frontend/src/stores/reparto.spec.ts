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
      latitud: 18.81,
      longitud: -98.95,
      notas: null,
      pagado: true,
      creado_en: '2026-12-27T12:00:00Z',
      cobrado_en: '2026-12-27T12:05:00Z',
      productos: [],
      reparto: null,
    }

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (url, init) => {
      const urlStr = String(url)
      if (urlStr.includes('/mi-estado')) {
        return new Response(
          JSON.stringify({
            data: {
              usuario_id: 5,
              estado: 'DISPONIBLE',
              disponible_desde: '2026-12-28T10:00:00Z',
              ultima_entrega_en: null,
              tracking_token: 'uuid-tok',
              actualizado_en: '2026-12-28T10:00:00Z',
            },
          }),
          { status: 200 },
        )
      }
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

  it('maneja conflicto 409 REPARTO_YA_ASIGNADO / REPARTO_LIMITE_EN_RUTA y errores de red', async () => {
    let call = 0
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (url, init) => {
      const urlStr = String(url)
      if (urlStr.includes('/mi-estado')) {
        return new Response(JSON.stringify({ data: { usuario_id: 5, estado: 'EN_RUTA', tracking_token: null, actualizado_en: '2026-12-28T10:00:00Z' } }), { status: 200 })
      }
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

  it('gestiona miEstado, disponibles, ubicacion GPS y regenerarTrackingToken', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(async (url, init) => {
      const u = String(url)
      if (u.includes('/pos/reparto/mi-estado') && init?.method === 'PATCH') {
        return new Response(
          JSON.stringify({
            data: {
              usuario_id: 5,
              estado: 'EN_PAUSA',
              disponible_desde: null,
              ultima_entrega_en: null,
              tracking_token: 'tok-123',
              actualizado_en: '2026-12-28T10:05:00Z',
            },
          }),
          { status: 200 },
        )
      }
      if (u.includes('/pos/reparto/mi-estado')) {
        return new Response(
          JSON.stringify({
            data: {
              usuario_id: 5,
              estado: 'DISPONIBLE',
              disponible_desde: '2026-12-28T10:00:00Z',
              ultima_entrega_en: null,
              tracking_token: 'tok-123',
              actualizado_en: '2026-12-28T10:00:00Z',
            },
          }),
          { status: 200 },
        )
      }
      if (u.includes('/pos/reparto/disponibles')) {
        return new Response(
          JSON.stringify({
            data: [
              {
                id: 5,
                nombre: 'Repartidor Uno',
                estado: 'DISPONIBLE',
                activas: 0,
                entregas_turno: 1,
                disponible_desde: '2026-12-28T10:00:00Z',
                elegible: true,
                ubicacion: { latitud: 18.82, longitud: -98.96, actualizado_en: '2026-12-28T10:01:00Z' },
              },
            ],
          }),
          { status: 200 },
        )
      }
      if (u.includes('/pos/reparto/ubicacion')) {
        return new Response(
          JSON.stringify({
            data: { latitud: 18.821, longitud: -98.961, actualizado_en: '2026-12-28T10:02:00Z', orden_id: 10 },
          }),
          { status: 200 },
        )
      }
      if (u.includes('/pos/reparto/tracking-token')) {
        return new Response(
          JSON.stringify({
            data: { tracking_token: 'nuevo-uuid-token', osmand_url: 'https://api.birriaelmuneco.com/api/v1/reparto/osmand' },
          }),
          { status: 200 },
        )
      }
      return new Response(JSON.stringify({ data: [] }), { status: 200 })
    })

    const store = useRepartoStore()
    await store.cargarMiEstado()
    expect(store.miEstado?.estado).toBe('DISPONIBLE')

    expect(await store.cambiarMiEstado('EN_PAUSA')).toBe(true)
    expect(store.miEstado?.estado).toBe('EN_PAUSA')

    await store.cargarDisponibles()
    expect(store.disponibles).toHaveLength(1)
    expect(store.disponibles[0].elegible).toBe(true)

    expect(await store.enviarUbicacion(18.821, -98.961, 8, 5)).toBe(true)
    expect(store.ultimaUbicacion?.latitud).toBe(18.821)

    const tokenRes = await store.regenerarTrackingToken()
    expect(tokenRes?.tracking_token).toBe('nuevo-uuid-token')
    expect(store.miEstado?.tracking_token).toBe('nuevo-uuid-token')

    // Maneja error en cambiarMiEstado y enviarUbicacion
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('No permitido'))
    expect(await store.cambiarMiEstado('DISPONIBLE')).toBe(false)
    expect(store.error).toBe('No permitido')

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('Sin red'))
    expect(await store.enviarUbicacion(18.8, -98.9)).toBe(false)

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('Error token'))
    expect(await store.regenerarTrackingToken()).toBeNull()
    expect(store.error).toBe('Error token')

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('Error disponibles'))
    await store.cargarDisponibles()
    expect(store.error).toBe('Error disponibles')

    useAuthStore().token = null
    await store.cargarMiEstado()
    await store.cargarDisponibles()
    expect(await store.cambiarMiEstado('DISPONIBLE')).toBe(false)
    expect(await store.enviarUbicacion(18.8, -98.9)).toBe(false)
    expect(await store.regenerarTrackingToken()).toBeNull()
  })
})
