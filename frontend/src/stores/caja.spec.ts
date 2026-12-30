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
    ventas_efectivo_mxn: '120.00',
    ventas_tarjeta_mxn: '80.00',
    ventas_transferencia_mxn: '50.00',
    propinas_efectivo_mxn: '20.00',
    total_entradas_mxn: '0.00',
    total_retiros_mxn: '0.00',
    efectivo_esperado_mxn: '620.00',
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
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: [] }), { status: 200 }))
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

  it('soporta cierre anticipado y apertura forzada en día marcado como cerrado', async () => {
    const store = useCajaStore()

    // 409 DIA_MARCADO_CERRADO activa requiereForzarDiaCerrado
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ error_code: 'DIA_MARCADO_CERRADO', detail: 'Día cerrado' }), { status: 409 }),
    )
    expect(await store.abrirTurno(2, '500.00')).toBe(false)
    expect(store.requiereForzarDiaCerrado).toBe(true)

    // Reintento con forzarDiaCerrado = true
    const fetchForzar = vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: turnoFixture }), { status: 201 }),
    )
    expect(await store.abrirTurno(2, '500.00', 'Apertura especial', true)).toBe(true)
    expect(store.requiereForzarDiaCerrado).toBe(false)
    expect(String(fetchForzar.mock.calls[0]?.[1]?.body)).toContain('"forzar_dia_cerrado":true')

    // Cierre anticipado envía motivo y mensaje_publico
    const fetchCierre = vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            ...turnoFixture,
            estado: 'cerrado',
            cierre_anticipado: {
              fecha_operativa: '2026-12-21',
              motivo: 'sin_producto',
              mensaje_publico: 'Se acabó la birria',
              creado_en: '2026-12-21T13:00:00Z',
            },
          },
        }),
        { status: 200 },
      ),
    )
    expect(
      await store.cerrarTurno('500.00', 'Cierre temprano', {
        cierre_anticipado: true,
        motivo_cierre_anticipado: 'sin_producto',
        mensaje_publico: 'Se acabó la birria',
      }),
    ).toBe(true)
    expect(String(fetchCierre.mock.calls[0]?.[1]?.body)).toContain('"cierre_anticipado":true')
    expect(store.ultimoCierre?.cierre_anticipado?.motivo).toBe('sin_producto')
  })

  it('carga catálogos de gasto y registra retiro enlazado a Finanzas cuando registrar_como_gasto es true', async () => {
    const store = useCajaStore()
    store.turnoActivo = turnoFixture

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            gasto_categorias: [{ id: 4, nombre: 'Materia prima e insumos' }],
            gasto_tipos: [{ id: 2, nombre: 'Variable' }],
            periodicidades: [{ id: 1, nombre: 'Único', dias_equivalentes: null }],
          },
        }),
        { status: 200 },
      ),
    )

    await store.cargarCatalogosGasto()
    expect(store.catalogosGasto?.gasto_categorias).toHaveLength(1)

    const fetchMov = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { id: 99 } }), { status: 201 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: turnoFixture }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: [] }), { status: 200 }))

    const ok = await store.registrarMovimiento('retiro', 'Hielo', '35.00', '4321', {
      registrar_como_gasto: true,
      gasto_categoria_id: 4,
      gasto_tipo_id: 2,
      periodicidad_id: 1,
    })

    expect(ok).toBe(true)
    const body = String(fetchMov.mock.calls[0]?.[1]?.body)
    expect(body).toContain('"registrar_como_gasto":true')
    expect(body).toContain('"gasto_categoria_id":4')
    expect(body).toContain('"gasto_tipo_id":2')
    expect(body).toContain('"periodicidad_id":1')

    // Error silencioso si falla la carga de catálogos (modo offline)
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('offline'))
    await store.cargarCatalogosGasto()
    expect(store.catalogosGasto?.gasto_categorias).toHaveLength(1)
  })

  it('carga movimientos en vivo desde GET /caja/turnos/{turno}/movimientos y los limpia al cerrar turno', async () => {
    const store = useCajaStore()
    store.turnoActivo = turnoFixture

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: [
            {
              id: 5,
              turno_caja_id: 10,
              tipo: 'retiro',
              concepto: 'Gasto: Hielo',
              monto_mxn: '40.00',
              usuario: { id: 1, nombre: 'Cajero' },
              creado_en: '2026-12-21T09:15:00Z',
            },
          ],
        }),
        { status: 200 },
      ),
    )

    await store.cargarMovimientos()
    expect(store.movimientos).toHaveLength(1)
    expect(store.movimientos[0]?.concepto).toBe('Gasto: Hielo')

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { ...turnoFixture, estado: 'cerrado' } }), { status: 200 }),
    )
    expect(await store.cerrarTurno('580.00')).toBe(true)
    expect(store.movimientos).toEqual([])
  })
})
