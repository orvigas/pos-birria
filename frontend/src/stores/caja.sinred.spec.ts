import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { posDb } from '../db/dexie'
import { useAuthStore } from './auth'
import { useCajaStore } from './caja'

const guardado = { id: 7, terminalId: '1', horarioId: 2, openedAt: '2026-12-31T14:30:00Z', openingAmountCents: 50000 }
const sinRed = () => vi.fn(async () => Promise.reject(new TypeError('Failed to fetch')))
const respuesta = (status: number, body: unknown) => vi.fn(async () => new Response(JSON.stringify(body), { status }))

describe('turno al recargar sin red (TKT-064)', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
    vi.spyOn(posDb.active_shift, 'toCollection').mockReturnValue({ first: async () => guardado } as never)
    vi.spyOn(posDb.active_shift, 'clear').mockResolvedValue(undefined as never)
  })
  afterEach(() => {
    vi.unstubAllGlobals()
    vi.restoreAllMocks()
  })

  it.each([
    ['sin red', sinRed],
    ['con el servidor caído', () => respuesta(502, { title: 'x' })],
  ])('recupera el turno guardado %s, sin darlo por verificado', async (_caso, fetchMock) => {
    vi.stubGlobal('fetch', fetchMock())
    const caja = useCajaStore()
    await caja.cargarTurnoActivo()
    expect(caja.turnoSinVerificar?.id).toBe(7)
    expect(caja.turnoVerificado).toBeUndefined()
    expect(caja.turnoActivo).toBeNull()
  })

  it('ignora el turno de otra terminal', async () => {
    useAuthStore().terminal = { id: 2, codigo: 'CAJA-02', nombre: 'Otra', activa: true }
    vi.stubGlobal('fetch', sinRed())
    const caja = useCajaStore()
    await caja.cargarTurnoActivo()
    expect(caja.turnoSinVerificar).toBeNull()
  })

  it('no lo usa si el servidor rechaza la consulta, y lo olvida al responder', async () => {
    const caja = useCajaStore()
    vi.stubGlobal('fetch', respuesta(403, { title: 'x' }))
    await caja.cargarTurnoActivo()
    expect(caja.turnoSinVerificar).toBeNull()
    vi.stubGlobal('fetch', sinRed())
    await caja.cargarTurnoActivo()
    vi.stubGlobal('fetch', respuesta(200, { data: null }))
    await caja.cargarTurnoActivo()
    expect(caja.turnoSinVerificar).toBeNull()
  })
})
