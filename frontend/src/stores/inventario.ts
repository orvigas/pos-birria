import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiFetch, apiFetchConditional, ApiError } from '../services/api'
import { useAuthStore } from './auth'

export interface InventarioCategoria {
  id: number
  nombre: string
}

export interface UnidadMedidaItem {
  id: number
  codigo: string
  nombre: string
  tipo: string
}

export interface ConversionGlobalItem {
  unidad_origen_id: number
  unidad_destino_id: number
  factor: string
}

export interface ProveedorItem {
  id: number
  nombre: string
  telefono: string | null
}

export interface InventarioCatalogos {
  categorias: InventarioCategoria[]
  unidades: UnidadMedidaItem[]
  conversiones: ConversionGlobalItem[]
  proveedores: ProveedorItem[]
}

export interface InsumoItem {
  id: number
  categoria_id: number
  unidad_base_id: number
  nombre: string
  porcentaje_merma_estandar: string
  costo_unitario_promedio_mxn: string
  stock_minimo: string
  saldo_actual: string
  stock_bajo: boolean
  activo: boolean
  categoria: { id: number; nombre: string } | null
  unidad_base: { id: number; codigo: string; nombre: string; tipo: string } | null
  links?: Record<string, string>
}

export interface MovimientoInventarioItem {
  id: number
  insumo_id: number
  tipo: 'entrada_compra' | 'salida_venta_pos' | 'reverso_cancelacion_pos' | 'salida_merma' | 'ajuste'
  cantidad: string
  costo_unitario_mxn: string
  correlation_id: string
  notas: string | null
  usuario: { id: number; nombre: string } | null
  creado_en: string | null
}

export interface RecetaProductoPayload {
  producto: {
    id: number
    sku: string | null
    nombre: string
    tipo: 'simple' | 'combo' | 'especial'
    precio_base_mxn: string
  }
  receta: {
    id: number
    rendimiento_porciones: string
    activa: boolean
    notas: string | null
  } | null
  items: Array<{
    insumo_id: number
    insumo_nombre: string | null
    unidad_codigo: string | null
    cantidad_base: string
    costo_unitario_mxn: string
    costo_parcial_mxn: string
  }>
  costeo: {
    costo_total_receta_mxn: string
    costo_porcion_mxn: string
    margen_estimado_mxn: string
    margen_porcentaje: string
  }
}

export interface EmpaqueCanalRow {
  canal_venta_id: number
  canal_codigo: string | null
  canal_nombre: string | null
  insumo_id: number
  insumo_nombre: string | null
  unidad_codigo: string | null
  cantidad_base: string
}

export interface ModificadorInsumoRow {
  insumo_id: number
  insumo_nombre: string | null
  unidad_codigo: string | null
  cantidad_base: string
}

export const useInventarioStore = defineStore('inventario', () => {
  const catalogos = ref<InventarioCatalogos>({
    categorias: [],
    unidades: [],
    conversiones: [],
    proveedores: [],
  })
  const catalogosEtag = ref<string | null>(null)
  const insumos = ref<InsumoItem[]>([])
  const metaInsumos = ref({ current_page: 1, last_page: 1, total: 0 })
  const kardex = ref<MovimientoInventarioItem[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function cargarCatalogos(): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    try {
      const res = await apiFetchConditional<{ data: InventarioCatalogos }>('/inventario/catalogos', {
        token: auth.token,
        terminalId: auth.terminal?.id,
        ifNoneMatch: catalogosEtag.value,
      })
      if (!res.notModified && res.data?.data) {
        catalogos.value = res.data.data
        catalogosEtag.value = res.etag
      }
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al cargar catálogos de inventario.'
    }
  }

  async function cargarInsumos(filtros?: {
    q?: string
    categoria_id?: number | null
    solo_stock_bajo?: boolean
    page?: number
    per_page?: number
  }): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const params = new URLSearchParams()
      params.set('per_page', String(filtros?.per_page ?? 50))
      if (filtros?.page) params.set('page', String(filtros.page))
      if (filtros?.q?.trim()) params.set('q', filtros.q.trim())
      if (filtros?.categoria_id) params.set('categoria_id', String(filtros.categoria_id))
      if (filtros?.solo_stock_bajo) params.set('solo_stock_bajo', '1')

      const res = await apiFetch<{
        data: InsumoItem[]
        meta: { current_page: number; last_page: number; total: number }
      }>(`/inventario/insumos?${params.toString()}`, {
        token: auth.token,
        terminalId: auth.terminal?.id,
      })
      insumos.value = res.data
      metaInsumos.value = res.meta
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al cargar insumos.'
    } finally {
      loading.value = false
    }
  }

  async function guardarInsumo(payload: {
    id?: number
    categoria_id: number
    unidad_base_id: number
    nombre: string
    porcentaje_merma_estandar: string
    costo_unitario_promedio_mxn: string
    stock_minimo: string
  }): Promise<InsumoItem> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    loading.value = true
    error.value = null
    try {
      const url = payload.id ? `/inventario/insumos/${payload.id}` : '/inventario/insumos'
      const method = payload.id ? 'PUT' : 'POST'
      const res = await apiFetch<{ data: InsumoItem }>(url, {
        method,
        token: auth.token,
        terminalId: auth.terminal?.id,
        body: payload,
      })
      await cargarInsumos()
      return res.data
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al guardar insumo.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function eliminarInsumo(insumoId: number): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/inventario/insumos/${insumoId}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id,
      })
      insumos.value = insumos.value.filter((i) => i.id !== insumoId)
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al eliminar insumo.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function cargarKardex(insumoId: number): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: MovimientoInventarioItem[] }>(
        `/inventario/insumos/${insumoId}/movimientos?per_page=30`,
        {
          token: auth.token,
          terminalId: auth.terminal?.id,
        },
      )
      kardex.value = res.data
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al cargar kardex.'
    } finally {
      loading.value = false
    }
  }

  async function registrarMovimiento(
    insumoId: number,
    payload: {
      tipo: 'entrada_compra' | 'ajuste'
      cantidad: string
      unidad_id?: number | null
      costo_unitario_mxn?: string
      proveedor_id?: number | null
      notas?: string
    },
  ): Promise<InsumoItem> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: MovimientoInventarioItem; meta: { insumo: InsumoItem } }>(
        `/inventario/insumos/${insumoId}/movimientos`,
        {
          method: 'POST',
          token: auth.token,
          terminalId: auth.terminal?.id,
          body: payload,
        },
      )
      const actualizado = res.meta.insumo
      insumos.value = insumos.value.map((i) => (i.id === actualizado.id ? actualizado : i))
      return actualizado
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al registrar movimiento.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function obtenerRecetaProducto(productoId: number): Promise<RecetaProductoPayload> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    const res = await apiFetch<{ data: RecetaProductoPayload }>(`/recetas/productos/${productoId}`, {
      token: auth.token,
      terminalId: auth.terminal?.id,
    })
    return res.data
  }

  async function guardarRecetaProducto(
    productoId: number,
    payload: {
      rendimiento_porciones: string
      notas: string | null
      items: Array<{ insumo_id: number; cantidad_base: string }>
    },
  ): Promise<RecetaProductoPayload> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    const res = await apiFetch<{ data: RecetaProductoPayload }>(`/recetas/productos/${productoId}`, {
      method: 'PUT',
      token: auth.token,
      terminalId: auth.terminal?.id,
      body: payload,
    })
    return res.data
  }

  async function obtenerEmpaquesProducto(productoId: number): Promise<EmpaqueCanalRow[]> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    const res = await apiFetch<{ data: { empaques: EmpaqueCanalRow[] } }>(`/recetas/empaques/${productoId}`, {
      token: auth.token,
      terminalId: auth.terminal?.id,
    })
    return res.data.empaques
  }

  async function guardarEmpaquesProducto(
    productoId: number,
    empaques: Array<{ canal_venta_id: number; insumo_id: number; cantidad_base: string }>,
  ): Promise<EmpaqueCanalRow[]> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    const res = await apiFetch<{ data: { empaques: EmpaqueCanalRow[] } }>(`/recetas/empaques/${productoId}`, {
      method: 'PUT',
      token: auth.token,
      terminalId: auth.terminal?.id,
      body: { empaques },
    })
    return res.data.empaques
  }

  async function obtenerModificadorInsumos(modificadorId: number): Promise<ModificadorInsumoRow[]> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    const res = await apiFetch<{ data: { insumos: ModificadorInsumoRow[] } }>(
      `/recetas/modificadores/${modificadorId}`,
      {
        token: auth.token,
        terminalId: auth.terminal?.id,
      },
    )
    return res.data.insumos
  }

  async function guardarModificadorInsumos(
    modificadorId: number,
    insumosPayload: Array<{ insumo_id: number; cantidad_base: string }>,
  ): Promise<ModificadorInsumoRow[]> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    const res = await apiFetch<{ data: { insumos: ModificadorInsumoRow[] } }>(
      `/recetas/modificadores/${modificadorId}`,
      {
        method: 'PUT',
        token: auth.token,
        terminalId: auth.terminal?.id,
        body: { insumos: insumosPayload },
      },
    )
    return res.data.insumos
  }

  function unidadesCompatiblesPara(unidadBaseId: number): UnidadMedidaItem[] {
    const idsCompatibles = new Set<number>([unidadBaseId])
    for (const c of catalogos.value.conversiones) {
      if (c.unidad_destino_id === unidadBaseId) {
        idsCompatibles.add(c.unidad_origen_id)
      }
    }
    return catalogos.value.unidades.filter((u) => idsCompatibles.has(u.id))
  }

  return {
    catalogos,
    insumos,
    metaInsumos,
    kardex,
    loading,
    error,
    cargarCatalogos,
    cargarInsumos,
    guardarInsumo,
    eliminarInsumo,
    cargarKardex,
    registrarMovimiento,
    obtenerRecetaProducto,
    guardarRecetaProducto,
    obtenerEmpaquesProducto,
    guardarEmpaquesProducto,
    obtenerModificadorInsumos,
    guardarModificadorInsumos,
    unidadesCompatiblesPara,
  }
})
