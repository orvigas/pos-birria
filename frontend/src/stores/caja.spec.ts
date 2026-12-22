import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from './auth'
import { calcularDiferenciaMxn, useCajaStore } from './caja'

function setupAuth() {
  const auth = useAuthStore()
  auth.token = 'tok-caja'
  auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
  auth.usuario = {
    id: 1,
    nombre: 'Cajero',
    email: 'c@test.com',
    activo: true,
    roles: ['cajero'],
    permisos: ['pos.turno.abrir', 'pos.turno.cerrar'],
  }
}

const turnoFixture = {
  id: 10,
  terminal_id: 1,
  horario_id: 2,
  estado: 'abierto' as const,
  fondo_inicial_mxn: '500.00',
  efectivo_contado_cierre_mxn: null,
  abierto_en: '2026-12-21T08:00:00Z',
  cerrado_en: null,
  notas: null,
  resumen: {
    fondo_inicial_mxn: '500.00',
    total_entradas_mxn: '0.00',
    total_retiros_mxn: '0.00',
    efectivo_esperado_mxn: '500.00',
    efectivo_contado_cierre_mxn: null,
    diferencia_mxn: null,
  },
  movimientos: [],
}

describe('useCajaStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    setupAuth()
  })

  it('calcula diferencia exacta en centavos', () => {
    expect(calcularDiferenciaMxn('500.00', '510.50')).toBe('10.50')
    expect(calcularDiferenciaMxn('500.00', '490.25')).toBe('-9.75')
  })

  it('abre turno, registra movimiento, consulta horario offline y cierra turno', async () => {
    const store = useCajaStore()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: [{ id: 2, nombre: 'Mañana', hora_inicio: '08:00:00', hora_fin: '15:00:00' }] }), {
        status: 200,
      }),
    )
    await store.cargarHorarios()
    expect(store.horarios).toHaveLength(1)

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: turnoFixture }), { status: 201 }),
    )
    expect(await store.abrirTurno(2, '500.00')).toBe(true)
    expect(await store.obtenerHorarioIdOffline()).toBe(2)

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { id: 1 } }), { status: 201 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: turnoFixture }), { status: 200 }))
    expect(await store.registrarMovimiento('retiro', 'Hielo', '50.00')).toBe(true)

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { ...turnoFixture, estado: 'cerrado' } }), { status: 200 }),
    )
    expect(await store.cerrarTurno('450.00')).toBe(true)
    expect(store.turnoActivo).toBeNull()
    expect(store.ultimoCierre?.estado).toBe('cerrado')
  })

  it('maneja errores de red en cargar, abrir, movimiento y cerrar turno', async () => {
    const store = useCajaStore()
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('offline'))
    await store.cargarTurnoActivo()
    expect(store.error).toBe('Sin conexión para consultar turno.')

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('offline'))
    expect(await store.abrirTurno(2, '500.00')).toBe(false)
    expect(store.error).toBe('No fue posible abrir el turno.')

    store.turnoActivo = turnoFixture
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('offline'))
    expect(await store.registrarMovimiento('entrada', 'Fondo', '50.00')).toBe(false)
    expect(store.error).toBe('No fue posible registrar el movimiento.')

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('offline'))
    expect(await store.cerrarTurno('500.00')).toBe(false)
    expect(store.error).toBe('No fue posible cerrar el turno.')
  })
})
