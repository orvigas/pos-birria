import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiFetch, apiFetchConditional, ApiError } from '../services/api'
import { useAuthStore } from './auth'

export interface FinanzasCatalogoItem {
  id: number
  nombre: string
}

export interface PeriodicidadItem extends FinanzasCatalogoItem {
  dias_equivalentes: string | null
}

export interface MetodoPagoFinanzasItem {
  id: number
  codigo: string
  nombre: string
  es_efectivo: boolean
}

export interface FinanzasCatalogos {
  merma_motivos: FinanzasCatalogoItem[]
  gasto_categorias: FinanzasCatalogoItem[]
  gasto_tipos: FinanzasCatalogoItem[]
  periodicidades: PeriodicidadItem[]
  metodos_pago: MetodoPagoFinanzasItem[]
}

export interface MermaItem {
  id: number
  tipo_origen: 'insumo' | 'producto'
  turno_caja_id: number | null
  motivo_id: number
  motivo: { id: number; nombre: string } | null
  costo_total_mxn: string
  notas: string | null
  usuario: { id: number; nombre: string } | null
  insumo: {
    insumo_id: number
    nombre: string | null
    cantidad: string
    unidad_id: number
    unidad_codigo: string | null
  } | null
  producto: {
    producto_id: number
    nombre: string | null
    cantidad: number
  } | null
  creado_en: string
}

export interface GastoItem {
  id: number
  fecha: string
  concepto: string
  categoria_id: number
  tipo_gasto_id: number
  periodicidad_id: number
  metodo_pago_id: number
  monto_mxn: string
  notas: string | null
  pagado_de_caja: boolean
  caja_movimiento_id: number | null
  categoria: { id: number; nombre: string } | null
  tipo_gasto: { id: number; nombre: string } | null
  periodicidad: { id: number; nombre: string; dias_equivalentes: string | null } | null
  metodo_pago: { id: number; codigo: string; nombre: string } | null
  usuario: { id: number; nombre: string } | null
  creado_en: string
}

export const useFinanzasStore = defineStore('finanzas', () => {
  const catalogos = ref<FinanzasCatalogos>({
    merma_motivos: [],
    gasto_categorias: [],
    gasto_tipos: [],
    periodicidades: [],
    metodos_pago: [],
  })
  const catalogosEtag = ref<string | null>(null)
  const mermas = ref<MermaItem[]>([])
  const totalMermasMxn = ref('0.00')
  const gastos = ref<GastoItem[]>([])
  const totalGastosMxn = ref('0.00')
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function cargarCatalogos(): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    try {
      const res = await apiFetchConditional<{ data: FinanzasCatalogos }>('/finanzas/catalogos', {
        token: auth.token,
        terminalId: auth.terminal?.id,
        ifNoneMatch: catalogosEtag.value,
      })
      if (!res.notModified && res.data?.data) {
        catalogos.value = res.data.data
        catalogosEtag.value = res.etag
      }
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al cargar catálogos de finanzas.'
    }
  }

  async function cargarMermas(filtros?: { desde?: string; hasta?: string; motivo_id?: number | null }): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const params = new URLSearchParams({ per_page: '50' })
      if (filtros?.desde) params.set('desde', filtros.desde)
      if (filtros?.hasta) params.set('hasta', filtros.hasta)
      if (filtros?.motivo_id) params.set('motivo_id', String(filtros.motivo_id))

      const res = await apiFetch<{ data: MermaItem[]; meta: { total_costo_mxn?: string } }>(
        `/finanzas/mermas?${params.toString()}`,
        { token: auth.token, terminalId: auth.terminal?.id },
      )
      mermas.value = res.data
      totalMermasMxn.value = res.meta?.total_costo_mxn ?? '0.00'
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al cargar mermas.'
    } finally {
      loading.value = false
    }
  }

  async function registrarMerma(payload: {
    tipo_origen: 'insumo' | 'producto'
    motivo_id: number
    insumo_id?: number | null
    unidad_id?: number | null
    producto_id?: number | null
    cantidad: string
    turno_caja_id?: number | null
    notas?: string
  }): Promise<MermaItem> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: MermaItem }>('/finanzas/mermas', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id,
        body: payload,
      })
      await cargarMermas()
      return res.data
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al registrar merma.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function cargarGastos(filtros?: {
    desde?: string
    hasta?: string
    categoria_id?: number | null
    tipo_gasto_id?: number | null
  }): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const params = new URLSearchParams({ per_page: '50' })
      if (filtros?.desde) params.set('desde', filtros.desde)
      if (filtros?.hasta) params.set('hasta', filtros.hasta)
      if (filtros?.categoria_id) params.set('categoria_id', String(filtros.categoria_id))
      if (filtros?.tipo_gasto_id) params.set('tipo_gasto_id', String(filtros.tipo_gasto_id))

      const res = await apiFetch<{ data: GastoItem[]; meta: { total_monto_mxn?: string } }>(
        `/finanzas/gastos?${params.toString()}`,
        { token: auth.token, terminalId: auth.terminal?.id },
      )
      gastos.value = res.data
      totalGastosMxn.value = res.meta?.total_monto_mxn ?? '0.00'
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al cargar gastos.'
    } finally {
      loading.value = false
    }
  }

  async function guardarGasto(payload: {
    id?: number
    fecha: string
    concepto: string
    categoria_id: number
    tipo_gasto_id: number
    periodicidad_id: number
    metodo_pago_id: number
    monto_mxn: string
    notas?: string
    pagado_de_caja?: boolean
    turno_caja_id?: number | null
  }): Promise<GastoItem> {
    const auth = useAuthStore()
    if (!auth.token) throw new Error('Sin sesión')
    loading.value = true
    error.value = null
    try {
      const url = payload.id ? `/finanzas/gastos/${payload.id}` : '/finanzas/gastos'
      const method = payload.id ? 'PUT' : 'POST'
      const res = await apiFetch<{ data: GastoItem }>(url, {
        method,
        token: auth.token,
        terminalId: auth.terminal?.id,
        body: payload,
      })
      await cargarGastos()
      return res.data
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al guardar gasto.'
      throw err
    } finally {
      loading.value = false
    }
  }

  async function eliminarGasto(id: number): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/finanzas/gastos/${id}`, {
        method: 'DELETE',
        token: auth.token,
        terminalId: auth.terminal?.id,
      })
      await cargarGastos()
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Error al eliminar gasto.'
      throw err
    } finally {
      loading.value = false
    }
  }

  return {
    catalogos,
    mermas,
    totalMermasMxn,
    gastos,
    totalGastosMxn,
    loading,
    error,
    cargarCatalogos,
    cargarMermas,
    registrarMerma,
    cargarGastos,
    guardarGasto,
    eliminarGasto,
  }
})
