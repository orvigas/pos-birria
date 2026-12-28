import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  cargarRastreoPublico,
  extraerTokenRastreo,
  formatearHoraMexico,
  RastreoFinalizadoError,
} from './rastreo'

describe('rastreo público', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('extrae token UUID de /rastreo/:token', () => {
    const uuid = '11111111-2222-3333-4444-555555555555'
    expect(extraerTokenRastreo(`/rastreo/${uuid}`)).toBe(uuid)
    expect(extraerTokenRastreo(`/rastreo/${uuid}/`)).toBe(uuid)
    expect(extraerTokenRastreo('/menu')).toBeNull()
    expect(extraerTokenRastreo('/rastreo/invalido')).toBeNull()
  })

  it('formatea hora estimada en America/Mexico_City', () => {
    // 2026-12-29T02:30:00Z = 20:30 CST (2026-12-28)
    expect(formatearHoraMexico('2026-12-29T02:30:00Z')).toBe('20:30')
    expect(formatearHoraMexico(null)).toBe('')
  })

  it('carga datos de rastreo y maneja 410 RASTREO_FINALIZADO', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            folio: 'BM-001',
            estado_operativo: 'en_reparto',
            eta_min_minutos: 12,
            eta_max_minutos: 18,
            eta_estimada_en: '2026-12-29T02:30:00Z',
            repartidor_nombre: 'Carlos',
            ubicacion_actual: { latitud: 18.82, longitud: -98.96, actualizado_en: '2026-12-29T02:15:00Z' },
            destino: { latitud: 18.83, longitud: -98.95 },
            origen: { latitud: 18.818, longitud: -98.969, nombre: 'Birriería El Muñeco' },
          },
        }),
        { status: 200 },
      ),
    )

    const data = await cargarRastreoPublico('11111111-2222-3333-4444-555555555555')
    expect(data.folio).toBe('BM-001')
    expect(data.eta_min_minutos).toBe(12)

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 410 }))
    await expect(cargarRastreoPublico('11111111-2222-3333-4444-555555555555')).rejects.toBeInstanceOf(
      RastreoFinalizadoError,
    )
  })
})
