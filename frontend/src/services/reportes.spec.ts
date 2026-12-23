import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError } from './api'
import { enviarReportePorCorreo, TIPOS_REPORTE_CSV } from './reportes'

describe('reportes service', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('envía la solicitud POST a /finanzas/reportes/enviar-correo con auth y tipos', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({
          data: {
            encolado: true,
            destinatario: 'gerente@birriaelmuneco.com',
            desde: '2026-12-01',
            hasta: '2026-12-22',
            tipos: ['resumen', 'ventas'],
          },
        }),
        { status: 202, headers: { 'Content-Type': 'application/json' } },
      ),
    )
    vi.stubGlobal('fetch', fetchMock)

    const result = await enviarReportePorCorreo({
      desde: '2026-12-01',
      hasta: '2026-12-22',
      tipos: ['resumen', 'ventas'],
      token: 'tok-gerente',
      terminalId: 7,
    })

    expect(TIPOS_REPORTE_CSV).toEqual(['resumen', 'ventas', 'gastos', 'mermas'])
    expect(result.encolado).toBe(true)
    expect(result.destinatario).toBe('gerente@birriaelmuneco.com')
    expect(result.tipos).toEqual(['resumen', 'ventas'])

    expect(fetchMock).toHaveBeenCalledTimes(1)
    const [url, init] = fetchMock.mock.calls[0] as [string, RequestInit]
    expect(url).toContain('/finanzas/reportes/enviar-correo')
    expect(init.method).toBe('POST')
    const headers = init.headers as Record<string, string>
    expect(headers.Authorization).toBe('Bearer tok-gerente')
    expect(headers['X-Terminal-ID']).toBe('7')
    expect(JSON.parse(String(init.body))).toEqual({
      desde: '2026-12-01',
      hasta: '2026-12-22',
      tipos: ['resumen', 'ventas'],
    })
  })

  it('propaga ApiError cuando el servidor rechaza con 422 o 429', async () => {
    const fetchMock = vi.fn().mockResolvedValue(
      new Response(
        JSON.stringify({
          status: 422,
          detail: 'El periodo máximo para enviar reportes por correo es de 366 días.',
          error_code: 'RANGO_MAXIMO_EXCEDIDO',
        }),
        { status: 422, headers: { 'Content-Type': 'application/problem+json' } },
      ),
    )
    vi.stubGlobal('fetch', fetchMock)

    await expect(
      enviarReportePorCorreo({
        desde: '2024-01-01',
        hasta: '2026-12-22',
        tipos: ['resumen'],
        token: 'tok-gerente',
      }),
    ).rejects.toBeInstanceOf(ApiError)
  })
})
