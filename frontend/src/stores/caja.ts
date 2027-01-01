import { defineStore } from 'pinia'
import { ref } from 'vue'
import { posDb, type ActiveShiftRecord } from '../db/dexie'
import { apiFetch, ApiError } from '../services/api'
import { useAuthStore } from './auth'

export interface HorarioItem {
  id: number
  nombre: string
  hora_inicio: string
  hora_fin: string
  dias?: number[]
  menu_ids?: number[]
  es_vigente_ahora?: boolean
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
  ventas_efectivo_mxn: string
  ventas_tarjeta_mxn: string
  ventas_transferencia_mxn: string
  propinas_efectivo_mxn: string
  total_entradas_mxn: string
  total_retiros_mxn: string
  efectivo_esperado_mxn: string
  efectivo_contado_cierre_mxn: string | null
  diferencia_mxn: string | null
}

export const MENSAJE_CIERRE_GENERICO =
  '🙏 Por el momento ya no tenemos servicio disponible por hoy. ¡Gracias por tu preferencia, te esperamos en nuestro próximo horario!'

export type MotivoCierreAnticipado = 'sin_producto' | 'cierre_temprano' | 'otro'

export interface CierreAnticipadoInfo {
  fecha_operativa: string
  motivo: MotivoCierreAnticipado
  mensaje_publico: string
  creado_en: string
}

export interface CatalogosGastoCaja {
  gasto_categorias: Array<{ id: number; nombre: string }>
  gasto_tipos: Array<{ id: number; nombre: string }>
  periodicidades: Array<{ id: number; nombre: string; dias_equivalentes: number | null }>
}

export interface RegistrarMovimientoGastoPayload {
  registrar_como_gasto: boolean
  gasto_categoria_id: number
  gasto_tipo_id: number
  periodicidad_id: number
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
  cierre_anticipado?: CierreAnticipadoInfo | null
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
  /** Id del turno según el servidor; `undefined` mientras no se haya podido consultar. */
  const turnoVerificado = ref<number | null | undefined>(undefined)
  /** Turno recordado en este equipo cuando no se pudo consultar al servidor. */
  const turnoSinVerificar = ref<ActiveShiftRecord | null>(null)
  const ultimoCierre = ref<TurnoCajaItem | null>(null)
  const movimientos = ref<CajaMovimientoItem[]>([])
  const movimientosLoading = ref(false)
  const horarios = ref<HorarioItem[]>([])
  const catalogosGasto = ref<CatalogosGastoCaja | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const requiereForzarDiaCerrado = ref(false)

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

  async function leerTurnoGuardado(terminalId: number): Promise<ActiveShiftRecord | null> {
    try {
      const guardado = await posDb.active_shift.toCollection().first()
      return guardado?.terminalId === String(terminalId) ? guardado : null
    } catch {
      return null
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
      turnoVerificado.value = response.data?.id ?? null
      turnoSinVerificar.value = null
      if (!response.data) {
        movimientos.value = []
      }
      await syncShiftToDexie(response.data)
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'Sin conexión para consultar turno.'
      const inalcanzable = !(err instanceof ApiError) || err.status >= 500
      if (inalcanzable && !turnoActivo.value) {
        turnoSinVerificar.value = await leerTurnoGuardado(auth.terminal.id)
      }
    } finally {
      loading.value = false
    }
  }

  async function cargarMovimientos(turnoId?: number): Promise<void> {
    const auth = useAuthStore()
    const targetId = turnoId ?? turnoActivo.value?.id
    if (!auth.token || !auth.terminal || !targetId) {
      movimientos.value = []
      return
    }
    movimientosLoading.value = true
    try {
      const response = await apiFetch<{ data: CajaMovimientoItem[] }>(
        `/caja/turnos/${targetId}/movimientos?per_page=50`,
        {
          token: auth.token,
          terminalId: auth.terminal.id,
        },
      )
      movimientos.value = response.data
    } catch {
      // Mantiene movimientos previos si falla la red
    } finally {
      movimientosLoading.value = false
    }
  }

  async function abrirTurno(
    horarioId: number,
    fondoInicialMxn: string,
    notas?: string,
    forzarDiaCerrado = false,
  ): Promise<boolean> {
    const auth = useAuthStore()
    if (!auth.token || !auth.terminal || loading.value) return false
    loading.value = true
    error.value = null
    requiereForzarDiaCerrado.value = false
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
          ...(forzarDiaCerrado ? { forzar_dia_cerrado: true } : {}),
        },
      })
      turnoActivo.value = response.data
      turnoVerificado.value = response.data?.id ?? null
      ultimoCierre.value = null
      await syncShiftToDexie(response.data)
      return true
    } catch (err) {
      if (err instanceof ApiError && err.errorCode === 'DIA_MARCADO_CERRADO') {
        requiereForzarDiaCerrado.value = true
      }
      error.value = err instanceof ApiError ? err.message : 'No fue posible abrir el turno.'
      return false
    } finally {
      loading.value = false
    }
  }

  async function cargarCatalogosGasto(): Promise<void> {
    const auth = useAuthStore()
    if (!auth.token) return
    try {
      const response = await apiFetch<{ data: CatalogosGastoCaja }>('/caja/catalogos-gasto', {
        token: auth.token,
        terminalId: auth.terminal?.id,
      })
      catalogosGasto.value = response.data
    } catch {
      // Mantiene catálogos previos si está offline
    }
  }

  async function registrarMovimiento(
    tipo: 'entrada' | 'retiro',
    concepto: string,
    montoMxn: string,
    pinAutorizacion?: string,
    gasto?: RegistrarMovimientoGastoPayload,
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
          ...(tipo === 'retiro' && gasto?.registrar_como_gasto
            ? {
                registrar_como_gasto: true,
                gasto_categoria_id: gasto.gasto_categoria_id,
                gasto_tipo_id: gasto.gasto_tipo_id,
                periodicidad_id: gasto.periodicidad_id,
              }
            : {}),
        },
      })
      loading.value = false
      await cargarTurnoActivo()
      await cargarMovimientos()
      return true
    } catch (err) {
      error.value = err instanceof ApiError ? err.message : 'No fue posible registrar el movimiento.'
      loading.value = false
      return false
    }
  }

  async function cerrarTurno(
    efectivoContadoMxn: string,
    notas?: string,
    cierreAnticipado?: {
      cierre_anticipado: boolean
      motivo_cierre_anticipado: MotivoCierreAnticipado
      mensaje_publico?: string
    },
  ): Promise<boolean> {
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
          ...(cierreAnticipado?.cierre_anticipado
            ? {
                cierre_anticipado: true,
                motivo_cierre_anticipado: cierreAnticipado.motivo_cierre_anticipado,
                mensaje_publico: cierreAnticipado.mensaje_publico || null,
              }
            : {}),
        },
      })
      ultimoCierre.value = response.data
      turnoActivo.value = null
      turnoVerificado.value = null
      movimientos.value = []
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
    turnoVerificado,
    turnoSinVerificar,
    ultimoCierre,
    movimientos,
    movimientosLoading,
    horarios,
    catalogosGasto,
    loading,
    error,
    requiereForzarDiaCerrado,
    cargarHorarios,
    cargarCatalogosGasto,
    cargarTurnoActivo,
    cargarMovimientos,
    obtenerHorarioIdOffline,
    abrirTurno,
    registrarMovimiento,
    cerrarTurno,
  }
})
