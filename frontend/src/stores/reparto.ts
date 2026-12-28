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
  repartidor_id: number | null
  repartidor_nombre: string | null
  sugerido_repartidor_id?: number | null
  sugerido_expira_en?: string | null
  tomado_en: string | null
  entregado_en: string | null
  eta_min_minutos?: number | null
  eta_max_minutos?: number | null
  eta_estimada_en?: string | null
  ruta_token?: string | null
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
  latitud?: number | null
  longitud?: number | null
  notas: string | null
  pagado: boolean
  creado_en: string
  cobrado_en: string | null
  total_mxn?: string
  productos: RepartoProducto[]
  reparto: RepartoInfo | null
}

export type EstadoRepartidor = 'DISPONIBLE' | 'EN_RUTA' | 'EN_PAUSA' | 'FUERA_TURNO'

export interface MiEstadoReparto {
  usuario_id: number
  estado: EstadoRepartidor
  disponible_desde: string | null
  ultima_entrega_en: string | null
  tracking_token: string | null
  actualizado_en: string
}

export interface RepartidorDisponible {
  id: number
  nombre: string
  estado: EstadoRepartidor
  activas: number
  entregas_turno: number
  disponible_desde: string | null
  elegible: boolean
  ubicacion: {
    latitud: number
    longitud: number
    actualizado_en: string
  } | null
}

export interface UbicacionReparto {
  latitud: number
  longitud: number
  actualizado_en: string
  orden_id: number | null
}

export interface TrackingTokenInfo {
  tracking_token: string | null
  osmand_url: string
}

export const useRepartoStore = defineStore('reparto', () => {
  const auth = useAuthStore()

  const ordenes = ref<RepartoOrden[]>([])
  const miEstado = ref<MiEstadoReparto | null>(null)
  const disponibles = ref<RepartidorDisponible[]>([])
  const ultimaUbicacion = ref<UbicacionReparto | null>(null)
  const trackingTokenInfo = ref<TrackingTokenInfo | null>(null)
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

  async function cargarMiEstado(): Promise<void> {
    if (!auth.token) return
    try {
      const res = await apiFetch<{ data: MiEstadoReparto }>('/pos/reparto/mi-estado', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      miEstado.value = res.data
    } catch {
      // Silencioso si no aplica permiso
    }
  }

  async function cambiarMiEstado(estado: 'DISPONIBLE' | 'EN_PAUSA' | 'FUERA_TURNO'): Promise<boolean> {
    if (!auth.token) return false
    error.value = null
    try {
      const res = await apiFetch<{ data: MiEstadoReparto }>('/pos/reparto/mi-estado', {
        method: 'PATCH',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: { estado },
      })
      miEstado.value = res.data
      return true
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo cambiar el estado.'
      return false
    }
  }

  async function cargarDisponibles(): Promise<void> {
    if (!auth.token) return
    try {
      const res = await apiFetch<{ data: RepartidorDisponible[] }>('/pos/reparto/disponibles', {
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      disponibles.value = res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudieron cargar los repartidores disponibles.'
    }
  }

  async function enviarUbicacion(
    latitud: number,
    longitud: number,
    precisionM?: number | null,
    velocidadMps?: number | null,
  ): Promise<boolean> {
    if (!auth.token) return false
    try {
      const res = await apiFetch<{ data: UbicacionReparto }>('/pos/reparto/ubicacion', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
        body: {
          latitud,
          longitud,
          precision_m: precisionM ?? null,
          velocidad_mps: velocidadMps ?? null,
        },
      })
      ultimaUbicacion.value = res.data
      return true
    } catch {
      return false
    }
  }

  async function regenerarTrackingToken(): Promise<TrackingTokenInfo | null> {
    if (!auth.token) return null
    error.value = null
    try {
      const res = await apiFetch<{ data: TrackingTokenInfo }>('/pos/reparto/tracking-token', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal?.id ?? null,
      })
      trackingTokenInfo.value = res.data
      if (miEstado.value && res.data.tracking_token) {
        miEstado.value = { ...miEstado.value, tracking_token: res.data.tracking_token }
      }
      return res.data
    } catch (err) {
      error.value = err instanceof Error ? err.message : 'No se pudo generar el token de rastreo.'
      return null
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
      await Promise.all([cargarOrdenes(), cargarMiEstado()])
      return true
    } catch (err) {
      if (err instanceof ApiError && err.status === 409) {
        const conflictMessage = err.message
        await Promise.all([cargarOrdenes(), cargarMiEstado()])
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
    miEstado,
    disponibles,
    ultimaUbicacion,
    trackingTokenInfo,
    loading,
    actualizandoId,
    error,
    cargarOrdenes,
    cargarMiEstado,
    cambiarMiEstado,
    cargarDisponibles,
    enviarUbicacion,
    regenerarTrackingToken,
    tomarEntrega,
    marcarEntregada,
  }
})
