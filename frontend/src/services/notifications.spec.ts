import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  evaluateOrderAlerts,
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

  it('evaluateOrderAlerts dispara chime al subir handoffs_pendientes o ultimo_handoff_mensaje_id', () => {
    const initial = {
      lastWaOrderId: null,
      lastComprobanteId: null,
      lastHandoffsPendientes: null,
      lastHandoffMensajeId: null,
    }

    const first = evaluateOrderAlerts(initial, {
      turno_caja_id: null,
      pendientes_whatsapp: 0,
      handoffs_pendientes: 1,
      handoffs_urgentes: 0,
      ultimo_handoff_mensaje_id: 10,
      ultimas: [],
    })
    expect(first.shouldChime).toBe(false)
    expect(first.nextState.lastHandoffsPendientes).toBe(1)
    expect(first.nextState.lastHandoffMensajeId).toBe(10)

    // Sube ultimo_handoff_mensaje_id -> dispara chime
    const second = evaluateOrderAlerts(first.nextState, {
      turno_caja_id: null,
      pendientes_whatsapp: 0,
      handoffs_pendientes: 1,
      handoffs_urgentes: 1,
      ultimo_handoff_mensaje_id: 11,
      ultimas: [],
    })
    expect(second.shouldChime).toBe(true)
    expect(second.isNewHandoffEvent).toBe(true)

    // Sube handoffs_pendientes -> dispara chime
    const third = evaluateOrderAlerts(second.nextState, {
      turno_caja_id: 1,
      pendientes_whatsapp: 0,
      handoffs_pendientes: 2,
      handoffs_urgentes: 1,
      ultimo_handoff_mensaje_id: 11,
      ultimas: [],
    })
    expect(third.shouldChime).toBe(true)
    expect(third.isNewHandoffEvent).toBe(true)

    // Sin cambios -> no dispara chime
    const fourth = evaluateOrderAlerts(third.nextState, {
      turno_caja_id: 1,
      pendientes_whatsapp: 0,
      esperando_comprobante_whatsapp: 3,
      handoffs_pendientes: 2,
      handoffs_urgentes: 1,
      ultimo_handoff_mensaje_id: 11,
      ultimas: [],
    })
    expect(fourth.shouldChime).toBe(false)
    expect(fourth.isNewOrderOrReceipt).toBe(false)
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
