import { afterEach, describe, expect, it, vi } from 'vitest'
import { ApiTimeoutError, apiFetch } from './api'

/** fetch que nunca responde y solo termina si se aborta su señal. */
export function fetchColgado() {
  return vi.fn(
    (_url: string, init?: RequestInit) =>
      new Promise<Response>((_resolve, reject) => {
        init?.signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')))
      }),
  )
}

describe('apiFetch con límite de tiempo', () => {
  afterEach(() => {
    vi.useRealTimers()
    vi.unstubAllGlobals()
  })

  it('interrumpe la petición al vencer timeoutMs', async () => {
    vi.useFakeTimers()
    vi.stubGlobal('fetch', fetchColgado())

    const resultado = apiFetch('/pos/ordenes', { method: 'POST', timeoutMs: 10_000 }).catch((e: unknown) => e)
    await vi.advanceTimersByTimeAsync(10_000)

    const error = await resultado
    expect(error).toBeInstanceOf(ApiTimeoutError)
    expect((error as Error).message).toBe('El servidor tardó demasiado en responder.')
  })

  it('también vence si el cuerpo de la respuesta se queda a medias', async () => {
    vi.useFakeTimers()
    vi.stubGlobal(
      'fetch',
      vi.fn(async (_url: string, init?: RequestInit) => ({
        ok: true,
        status: 201,
        headers: new Headers(),
        json: () =>
          new Promise((_resolve, reject) => {
            init?.signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')))
          }),
      })),
    )

    const resultado = apiFetch('/pos/ordenes', { method: 'POST', timeoutMs: 10_000 }).catch((e: unknown) => e)
    await vi.advanceTimersByTimeAsync(10_000)

    expect(await resultado).toBeInstanceOf(ApiTimeoutError)
  })
})
