import { defineStore } from 'pinia'
import { ref } from 'vue'
import { posDb } from '../db/dexie'
import { apiFetch, ApiError } from '../services/api'
import { useAuthStore } from './auth'

export interface HorarioItem {
  id: number
  nombre: string
  hora_inicio: string
  hora_fin: string
}

export interface CajaMovimientoItem {
  id: number
  turno_caja_id: number
  tipo: 'entrada' | 'retiro'
  concepto: string
  monto_mxn: string
  usuario: { id: number; nombre: string } | null
  creado_en: string | null
}

export interface ResumenTurno {
  fondo_inicial_mxn: string
  total_entradas_mxn: string
  total_retiros_mxn: string
  efectivo_esperado_mxn: string
  efectivo_contado_cierre_mxn: string | null
  diferencia_mxn: string | null
}

export interface TurnoCajaItem {
  id: number
  terminal_id: number
  horario_id: number
  estado: 'abierto' | 'cerrado' | 'bloqueado'
  fondo_inicial_mxn: string
  efectivo_contado_cierre_mxn: string | null
  abierto_en: string | null
  cerrado_en: string | null
  notas: string | null
  resumen: ResumenTurno
  movimientos: CajaMovimientoItem[]
}

export function calcularDiferenciaMxn(esperadoMxn: string, contadoMxn: string): string {
  const esperadoCents = Math.round(Number(esperadoMxn || '0') * 100)
  const contadoCents = Math.round(Number(contadoMxn || '0') * 100)
  return ((contadoCents - esperadoCents) / 100).toFixed(2)
}

export const useCajaStore = defineStore('caja', () => {
  const turnoActivo = ref<TurnoCajaItem | null>(null)
  const ultimoCierre = ref<TurnoCajaItem | null>(null)
  const horarios = ref<HorarioItem[]>([])
  const loading = ref(false)
  const error = ref<string | null>(null)

  async function syncShiftToDexie(turno: TurnoCajaItem | null): Promise<void> {
    try {
      await posDb.active_shift.clear()
      if (turno && turno.estado === 'abierto') {
        await posDb.active_shift.put({
          id: turno.id,
          terminalId: String(turno.terminal_id),
          horarioId: turno.horario_id ?? null,
          openedAt: turno.abierto_en ?? new Date().toISOString(),
          openingAmountCents: Math.round(Number(turno.fondo_inicial_mxn) * 100),
        })
      }
    } catch {
      // IndexedDB no bloquea la operación en entornos sin soporte
    }
  }

  async function cargarHorarios(): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    try {
      const response = await apiFetch<{ data: HorarioItem[] }>('/catalogo/horarios', {
        token: auth.token,
        terminalId: auth.terminal?.id,
      })
      horarios.value = response.data
    } catch {
      // Mantiene horarios previos si está offline
    }
  }

  async function cargarTurnoActivo(): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token || !auth.terminal) return
    loading.value = true
    error.value = null
    try {
      const response = await apiFetch<{ data: TurnoCajaItem | null }>('/caja/turnos/activo', {
        token: auth.token,
        terminalId: auth.terminal.id,
      })
      turnoActivo.value = response.data
      await syncShiftToDexie(response.data)
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Sin conexión para consultar turno.'
    } finally {
      loading.value = false
    }
  }

  async function abrirTurno(horarioId: number, fondoInicialMxn: string, notas?: string): Promise<boolean> {
    const auth = useAuthStore()
    if (!auth.token || !auth.terminal || loading.value) return false
    loading.value = true
    error.value = null
    try {
      const response = await apiFetch<{ data: TurnoCajaItem }>('/caja/turnos', {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal.id,
        body: {
          terminal_id: auth.terminal.id,
          horario_id: horarioId,
          fondo_inicial_mxn: fondoInicialMxn,
          notas: notas || null,
        },
      })
      turnoActivo.value = response.data
      ultimoCierre.value = null
      await syncShiftToDexie(response.data)
      return true
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'No fue posible abrir el turno.'
      return false
    } finally {
      loading.value = false
    }
  }

  async function registrarMovimiento(
    tipo: 'entrada' | 'retiro',
    concepto: string,
    montoMxn: string,
    pinAutorizacion?: string,
  ): Promise<boolean> {
    const auth = useAuthStore()
    if (!auth.token || !auth.terminal || !turnoActivo.value || loading.value) return false
    loading.value = true
    error.value = null
    try {
      await apiFetch(`/caja/turnos/${turnoActivo.value.id}/movimientos`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal.id,
        body: {
          tipo,
          concepto,
          monto_mxn: montoMxn,
          pin_autorizacion: pinAutorizacion || undefined,
        },
      })
      loading.value = false
      await cargarTurnoActivo()
      return true
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'No fue posible registrar el movimiento.'
      loading.value = false
      return false
    }
  }

  async function cerrarTurno(efectivoContadoMxn: string, notas?: string): Promise<boolean> {
    const auth = useAuthStore()
    if (!auth.token || !auth.terminal || !turnoActivo.value || loading.value) return false
    loading.value = true
    error.value = null
    try {
      const response = await apiFetch<{ data: TurnoCajaItem }>(`/caja/turnos/${turnoActivo.value.id}/cierre`, {
        method: 'POST',
        token: auth.token,
        terminalId: auth.terminal.id,
        body: {
          efectivo_contado_cierre_mxn: efectivoContadoMxn,
          notas: notas || null,
        },
      })
      ultimoCierre.value = response.data
      turnoActivo.value = null
      await syncShiftToDexie(null)
      return true
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'No fue posible cerrar el turno.'
      return false
    } finally {
      loading.value = false
    }
  }

  async function obtenerHorarioIdOffline(): Promise<number | null> {
    if (turnoActivo.value?.horario_id) {
      return turnoActivo.value.horario_id
    }
    try {
      const shift = await posDb.active_shift.toCollection().first()
      return shift?.horarioId ?? null
    } catch {
      return null
    }
  }

  return {
    turnoActivo,
    ultimoCierre,
    horarios,
    loading,
    error,
    cargarHorarios,
    cargarTurnoActivo,
    obtenerHorarioIdOffline,
    abrirTurno,
    registrarMovimiento,
    cerrarTurno,
  }
})
