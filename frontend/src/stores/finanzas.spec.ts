import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from './auth'
import { useFinanzasStore } from './finanzas'

function setupAuth() {
  const auth = useAuthStore()
  auth.token = 'tok-fin'
  auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
  auth.usuario = {
    id: 1,
    nombre: 'Gerente',
    email: 'g@test.com',
    activo: true,
    roles: ['gerente'],
    permisos: ['finanzas.ver', 'finanzas.gestionar'],
  }
}

describe('useFinanzasStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    setupAuth()
  })

  it('carga catálogos con ETag y 304', async () => {
    const store = useFinanzasStore()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            merma_motivos: [{ id: 1, nombre: 'Caducidad' }],
            gasto_categorias: [],
            gasto_tipos: [],
            periodicidades: [],
            metodos_pago: [],
          },
        }),
        { status: 200, headers: { ETag: 'W/"f1"' } },
      ),
    )
    await store.cargarCatalogos()
    expect(store.catalogos.merma_motivos).toHaveLength(1)

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 304 }))
    await store.cargarCatalogos()
    expect(store.catalogos.merma_motivos).toHaveLength(1)
  })

  it('gestiona mermas y gastos (CRUD completo y errores)', async () => {
    const store = useFinanzasStore()
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: { id: 10, costo_total_mxn: '25.00' } }), { status: 201 }),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: [{ id: 10 }], meta: { total_costo_mxn: '25.00' } }), { status: 200 }),
      )
    await store.registrarMerma({ tipo_origen: 'insumo', motivo_id: 1, insumo_id: 1, cantidad: '1' })
    expect(store.totalMermasMxn).toBe('25.00')

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: { id: 20, monto_mxn: '100.00' } }), { status: 201 }),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: [{ id: 20 }], meta: { total_monto_mxn: '100.00' } }), { status: 200 }),
      )
    await store.guardarGasto({
      fecha: '2026-12-21',
      concepto: 'Gas',
      categoria_id: 1,
      tipo_gasto_id: 1,
      periodicidad_id: 1,
      metodo_pago_id: 1,
      monto_mxn: '100.00',
    })
    expect(store.totalGastosMxn).toBe('100.00')

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: { id: 20 } }), { status: 200 }),
      )
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: [], meta: { total_monto_mxn: '0.00' } }), { status: 200 }),
      )
    await store.guardarGasto({
      id: 20,
      fecha: '2026-12-21',
      concepto: 'Gas edit',
      categoria_id: 1,
      tipo_gasto_id: 1,
      periodicidad_id: 1,
      metodo_pago_id: 1,
      monto_mxn: '100.00',
    })

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(null, { status: 204 }))
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: [], meta: { total_monto_mxn: '0.00' } }), { status: 200 }),
      )
    await store.eliminarGasto(20)
    expect(store.gastos).toHaveLength(0)

    // Errores propagan mensaje
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'Error finanzas' }), {
        status: 422,
        headers: { 'Content-Type': 'application/problem+json' },
      }),
    )
    await store.cargarGastos({ desde: '2026-12-01', hasta: '2026-12-31', categoria_id: 1, tipo_gasto_id: 2 })
    expect(store.error).toBe('Error finanzas')

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await store.cargarMermas({ desde: '2026-12-01', hasta: '2026-12-31', motivo_id: 1 })
    expect(store.error).toBeTruthy()
  })
})
