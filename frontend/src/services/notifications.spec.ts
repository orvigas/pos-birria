import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  fetchOrderAlerts,
  isWebPushSupported,
  playNewOrderChime,
  subscribeToWebPush,
  urlBase64ToUint8Array,
} from './notifications'

describe('notifications service', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  it('convierte una clave VAPID base64url a Uint8Array correctamente', () => {
    const bytes = urlBase64ToUint8Array('SGVsbG8tV29ybGQ')
    expect(bytes).toBeInstanceOf(Uint8Array)
    expect(new TextDecoder().decode(bytes)).toBe('Hello-World')
  })

  it('playNewOrderChime reproduce tono con AudioContext simulado y tolera ausencia', () => {
    expect(() => playNewOrderChime()).not.toThrow()

    const mockNode = {
      type: 'sine',
      frequency: { setValueAtTime: vi.fn() },
      gain: { setValueAtTime: vi.fn(), exponentialRampToValueAtTime: vi.fn() },
      connect: vi.fn(),
      start: vi.fn(),
      stop: vi.fn(),
    }
    const closeMock = vi.fn().mockResolvedValue(undefined)
    class MockAudioCtx {
      currentTime = 0
      destination = {}
      createOscillator() {
        return mockNode
      }
      createGain() {
        return mockNode
      }
      close = closeMock
    }
    ;(window as unknown as { AudioContext: unknown }).AudioContext = MockAudioCtx
    expect(playNewOrderChime()).toBe(true)
  })

  it('consulta alertas de órdenes con ETag condicional', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { turno_caja_id: 1, pendientes_whatsapp: 2, ultimas: [] } }), {
        status: 200,
        headers: { ETag: 'W/"a1"' },
      }),
    )
    const res = await fetchOrderAlerts('tok', 1, null)
    expect(res.notModified).toBe(false)
    expect(res.data?.data.pendientes_whatsapp).toBe(2)
  })

  it('gestiona suscripción Web Push soportada y no soportada', async () => {
    expect(isWebPushSupported()).toBe(false)
    const noSupport = await subscribeToWebPush('tok', 1)
    expect(noSupport.ok).toBe(false)

    // Simular soporte completo de Web Push
    const subscribeMock = vi.fn().mockResolvedValue({
      toJSON: () => ({ endpoint: 'https://push.test/1', keys: { p256dh: 'k1', auth: 'a1' } }),
    })
    Object.defineProperty(navigator, 'serviceWorker', {
      value: {
        ready: Promise.resolve({
          pushManager: {
            getSubscription: vi.fn().mockResolvedValue(null),
            subscribe: subscribeMock,
          },
        }),
      },
      configurable: true,
    })
    ;(window as unknown as { PushManager: unknown }).PushManager = function () {}
    ;(window as unknown as { Notification: unknown }).Notification = {
      requestPermission: vi.fn().mockResolvedValue('granted'),
    }

    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { public_key: 'SGVsbG8tV29ybGQ' } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { ok: true } }), { status: 201 }))

    const okRes = await subscribeToWebPush('tok', 1)
    expect(okRes.ok).toBe(true)
    expect(subscribeMock).toHaveBeenCalled()

    // Permiso denegado
    ;(window as unknown as { Notification: unknown }).Notification = {
      requestPermission: vi.fn().mockResolvedValue('denied'),
    }
    expect((await subscribeToWebPush('tok', 1)).ok).toBe(false)

    // VAPID vacío
    ;(window as unknown as { Notification: unknown }).Notification = {
      requestPermission: vi.fn().mockResolvedValue('granted'),
    }
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { public_key: '  ' } }), { status: 200 }),
    )
    expect((await subscribeToWebPush('tok', 1)).ok).toBe(false)
  })
})
