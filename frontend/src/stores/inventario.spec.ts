import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from './auth'
import { useInventarioStore } from './inventario'

function setupAuth() {
  const auth = useAuthStore()
  auth.token = 'tok-inv'
  auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
  auth.usuario = {
    id: 1,
    nombre: 'Gerente',
    email: 'g@test.com',
    activo: true,
    roles: ['gerente'],
    permisos: ['inventario.ver', 'inventario.gestionar', 'recetas.gestionar'],
  }
}

describe('useInventarioStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    setupAuth()
  })

  it('carga catálogos, insumos, unidades compatibles y CRUD', async () => {
    const store = useInventarioStore()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            categorias: [{ id: 1, nombre: 'Ingrediente' }],
            unidades: [
              { id: 1, codigo: 'g', nombre: 'Gramo', tipo: 'masa' },
              { id: 2, codigo: 'kg', nombre: 'Kilogramo', tipo: 'masa' },
            ],
            conversiones: [{ unidad_origen_id: 2, unidad_destino_id: 1, factor: '1000.000000' }],
            proveedores: [],
          },
        }),
        { status: 200, headers: { ETag: 'W/"i1"' } },
      ),
    )
    await store.cargarCatalogos()
    expect(store.unidadesCompatiblesPara(1).map((u) => u.codigo)).toEqual(['g', 'kg'])

    const insumoMock = {
      id: 5,
      categoria_id: 1,
      unidad_base_id: 1,
      nombre: 'Carne',
      porcentaje_merma_estandar: '0.00',
      costo_unitario_promedio_mxn: '0.2000',
      stock_minimo: '100.0000',
      saldo_actual: '500.0000',
      stock_bajo: false,
      activo: true,
      categoria: { id: 1, nombre: 'Ingrediente' },
      unidad_base: { id: 1, codigo: 'g', nombre: 'Gramo', tipo: 'masa' },
    }

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: insumoMock }), { status: 201 }))
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ data: [insumoMock], meta: { current_page: 1, last_page: 1, total: 1 } }), {
          status: 200,
        }),
      )
    await store.guardarInsumo({
      categoria_id: 1,
      unidad_base_id: 1,
      nombre: 'Carne',
      porcentaje_merma_estandar: '0',
      costo_unitario_promedio_mxn: '0.20',
      stock_minimo: '100',
    })
    expect(store.insumos).toHaveLength(1)

    // Movimiento actualiza saldo inline
    const updated = { ...insumoMock, saldo_actual: '1500.0000' }
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { id: 1 }, meta: { insumo: updated } }), { status: 201 }),
    )
    await store.registrarMovimiento(5, { tipo: 'entrada_compra', cantidad: '1', unidad_id: 2, costo_unitario_mxn: '200' })
    expect(store.insumos[0].saldo_actual).toBe('1500.0000')

    // Kardex
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: [{ id: 1, tipo: 'entrada_compra', cantidad: '1000.0000' }] }), {
        status: 200,
      }),
    )
    await store.cargarKardex(5)
    expect(store.kardex).toHaveLength(1)

    // Eliminar insumo
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 204 }))
    await store.eliminarInsumo(5)
    expect(store.insumos).toHaveLength(0)
  })

  it('gestiona recetas, empaques por canal e insumos de modificadores', async () => {
    const store = useInventarioStore()
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { producto: { id: 1 } } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { producto: { id: 1 } } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { empaques: [] } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { empaques: [] } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { insumos: [] } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { insumos: [] } }), { status: 200 }))

    await store.obtenerRecetaProducto(1)
    await store.guardarRecetaProducto(1, { rendimiento_porciones: '1', notas: null, items: [] })
    await store.obtenerEmpaquesProducto(1)
    await store.guardarEmpaquesProducto(1, [])
    await store.obtenerModificadorInsumos(1)
    await store.guardarModificadorInsumos(1, [])

    // Filtros de búsqueda
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: [], meta: { current_page: 1, last_page: 1, total: 0 } }), { status: 200 }),
    )
    await store.cargarInsumos({ q: 'carne', categoria_id: 1, solo_stock_bajo: true, page: 1 })
    expect(store.error).toBeNull()
  })
})
