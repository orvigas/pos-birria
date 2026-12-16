import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiError, apiFetchConditional } from './api'

describe('apiFetchConditional (RFC 9457 + 304 Not Modified)', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('retorna notModified=true en 304 sin lanzar error', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response(null, {
          status: 304,
          headers: { ETag: 'W/"v1-abc123"' },
        }),
      ),
    )

    const result = await apiFetchConditional('/catalogo/horarios', {
      ifNoneMatch: 'W/"v1-abc123"',
    })

    expect(result.notModified).toBe(true)
    expect(result.etag).toBe('W/"v1-abc123"')
    expect(result.data).toBeNull()
  })

  it('parsea detail, error_code y correlation_id desde RFC 9457 problem+json', async () => {
    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response(
          JSON.stringify({
            type: 'https://pos-birria.local/errors/turno_ya_abierto',
            title: 'Conflict',
            status: 409,
            detail: 'La terminal ya cuenta con un turno abierto.',
            error_code: 'TURNO_YA_ABIERTO',
            correlation_id: 'corr-999',
          }),
          {
            status: 409,
            headers: { 'Content-Type': 'application/problem+json' },
          },
        ),
      ),
    )

    await expect(apiFetchConditional('/caja/turnos', { method: 'POST' })).rejects.toMatchObject({
      status: 409,
      message: 'La terminal ya cuenta con un turno abierto.',
      errorCode: 'TURNO_YA_ABIERTO',
      correlationId: 'corr-999',
    } satisfies Partial<ApiError>)
  })
})
