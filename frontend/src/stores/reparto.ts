import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiFetch, ApiError } from '../services/api'
import { useAuthStore } from './auth'

export interface RepartoProducto {
  id: number
  nombre_snapshot: string
  cantidad: number
  notas: string | null
  componentes: Array<{ nombre_snapshot: string; cantidad: number }>
  modificadores: Array<{ nombre_snapshot: string }>
}

export interface RepartoInfo {
  repartidor_id: number
  repartidor_nombre: string | null
  tomado_en: string
  entregado_en: string | null
}

export interface RepartoOrden {
  id: number
  folio: string
  estado_operativo: 'en_cocina' | 'lista' | 'en_reparto' | 'entregada'
  cliente: string
  telefono: string | null
  direccion_entrega: string | null
  referencias_domicilio: string | null
  maps_url: string | null
  distancia_km: string | null
  notas: string | null
  pagado: boolean
  creado_en: string
  cobrado_en: string | null
  total_mxn?: string
  productos: RepartoProducto[]
  reparto: RepartoInfo | null
}

export const useRepartoStore = defineStore('reparto', () => {
  const auth = useAuthStore()

  const ordenes = ref<RepartoOrden[]>([])
  const loading = ref(false)
  const actualizandoId = ref<number | null>(null)
  const error = ref<string | null>(null)

  async function cargarOrdenes(): Promise<void> {
    if (!auth.token) return
    loading.value = true
    error.value = null
    try {
      const res = await apiFetch<{ data: RepartoOrden[] }>('/pos/reparto/ordenes', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      ordenes.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudieron cargar los pedidos de reparto.'
    } finally {
      loading.value = false
    }
  }

  async function actualizarEstado(ordenId: number, nuevoEstado: 'en_reparto' | 'entregada'): Promise<boolean> {
    if (!auth.token || actualizandoId.value !== null) return false
    actualizandoId.value = ordenId
    error.value = null
    try {
      await apiFetch(`/pos/ordenes/${ordenId}/estado-operativo`, {
        method: 'PATCH',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { estado_operativo: nuevoEstado },
      })
      await cargarOrdenes()
      return true
    } catch (err) {
      if (err instanceof ApiError && err.status === 409) {
        const conflictMessage = err.message
        await cargarOrdenes()
        error.value = conflictMessage
      } else {
        error.value = err instanceof Error ? err.message : 'No se pudo actualizar el estado de entrega.'
      }
      return false
    } finally {
      actualizandoId.value = null
    }
  }

  async function tomarEntrega(ordenId: number): Promise<boolean> {
    return actualizarEstado(ordenId, 'en_reparto')
  }

  async function marcarEntregada(ordenId: number): Promise<boolean> {
    return actualizarEstado(ordenId, 'entregada')
  }

  return {
    ordenes,
    loading,
    actualizandoId,
    error,
    cargarOrdenes,
    tomarEntrega,
    marcarEntregada,
  }
})
