import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useSystemStore } from './system'

describe('useSystemStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
  })

  it('sincroniza estado online y consulta /health exitosamente', async () => {
    const store = useSystemStore()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          status: 'ok',
          app: 'pos-birria',
          timestamp: '2026-12-21T00:00:00Z',
          checks: { database: true, redis: true },
        }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      ),
    )

    store.syncOnlineState()
    await store.checkHealth()

    expect(store.health?.status).toBe('ok')
    expect(store.errorMessage).toBeNull()
    expect(store.loading).toBe(false)
  })

  it('reporta error HTTP o fallo de red al consultar /health', async () => {
    const store = useSystemStore()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response('', { status: 503 }))
    await store.checkHealth()
    expect(store.errorMessage).toBe('HTTP 503')

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('Network down'))
    await store.checkHealth()
    expect(store.errorMessage).toBe('Network down')

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce('unknown')
    await store.checkHealth()
    expect(store.errorMessage).toBe('Sin conexión con la API')
  })
})
