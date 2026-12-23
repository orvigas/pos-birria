import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import type { App } from 'vue'
import {
  CLIENT_ERROR_DEDUP_TTL_MS,
  extractErrorInfo,
  installGlobalErrorHandlers,
  reportCriticalFrontendError,
  resetErrorReporterState,
} from './errorReporter'

describe('errorReporter service', () => {
  beforeEach(() => {
    resetErrorReporterState()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('extrae mensaje y stack de distintos tipos de error', () => {
    const err = new Error('Fallo de render')
    expect(extractErrorInfo(err).mensaje).toBe('Fallo de render')
    expect(extractErrorInfo(err).stack).toBeTruthy()

    const emptyErr = new Error('')
    expect(extractErrorInfo(emptyErr).mensaje).toBe('Error')

    expect(extractErrorInfo('Error plano')).toEqual({ mensaje: 'Error plano', stack: null })
    expect(extractErrorInfo('')).toEqual({ mensaje: 'Error desconocido en PWA', stack: null })
    expect(extractErrorInfo({ code: 500 })).toEqual({ mensaje: '{"code":500}', stack: null })

    const circular: Record<string, unknown> = {}
    circular.self = circular
    expect(extractErrorInfo(circular).mensaje).toBe('[object Object]')
  })

  it('omite el envío cuando está offline, sin token o sin mensaje', async () => {
    const fetchMock = vi.fn()
    vi.stubGlobal('fetch', fetchMock)

    expect(
      await reportCriticalFrontendError({
        mensaje: 'Crash',
        token: 'tok',
        isOnline: false,
      }),
    ).toBe(false)

    expect(
      await reportCriticalFrontendError({
        mensaje: 'Crash',
        token: null,
        isOnline: true,
      }),
    ).toBe(false)

    expect(
      await reportCriticalFrontendError({
        mensaje: '   ',
        token: 'tok',
        isOnline: true,
      }),
    ).toBe(false)

    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('envía error crítico y deduplica localmente durante 5 minutos', async () => {
    const fetchMock = vi
      .fn()
      .mockResolvedValue(new Response(JSON.stringify({ data: { reportado: true } }), { status: 202 }))
    vi.stubGlobal('fetch', fetchMock)

    const t0 = 1_000_000
    const first = await reportCriticalFrontendError(
      {
        mensaje: 'TypeError: Cannot read properties of undefined',
        ruta: '/admin',
        componente: 'ReportesPanel',
        stack: 'at ReportesPanel.vue:12',
        token: 'tok-123',
        terminalId: 3,
        isOnline: true,
      },
      t0,
    )
    expect(first).toBe(true)
    expect(fetchMock).toHaveBeenCalledTimes(1)

    // Mismo error dentro de 5 min -> deduplicado
    const duplicate = await reportCriticalFrontendError(
      {
        mensaje: 'TypeError: Cannot read properties of undefined',
        ruta: '/admin',
        componente: 'ReportesPanel',
        token: 'tok-123',
        isOnline: true,
      },
      t0 + 60_000,
    )
    expect(duplicate).toBe(false)
    expect(fetchMock).toHaveBeenCalledTimes(1)

    // Después de 5 min -> se permite de nuevo
    const afterTtl = await reportCriticalFrontendError(
      {
        mensaje: 'TypeError: Cannot read properties of undefined',
        ruta: '/admin',
        componente: 'ReportesPanel',
        token: 'tok-123',
        isOnline: true,
      },
      t0 + CLIENT_ERROR_DEDUP_TTL_MS + 1,
    )
    expect(afterTtl).toBe(true)
    expect(fetchMock).toHaveBeenCalledTimes(2)

    // Purga entradas expiradas cuando el mapa supera 100 huellas
    for (let i = 0; i < 102; i++) {
      await reportCriticalFrontendError(
        {
          mensaje: `Error unico ${i}`,
          token: 'tok-123',
          isOnline: true,
        },
        t0 + CLIENT_ERROR_DEDUP_TTL_MS + 10,
      )
    }
    const afterPrune = await reportCriticalFrontendError(
      {
        mensaje: 'Error post-purga',
        token: 'tok-123',
        isOnline: true,
      },
      t0 + CLIENT_ERROR_DEDUP_TTL_MS * 3,
    )
    expect(afterPrune).toBe(true)
  })

  it('absorbe fallos de red silenciosamente sin lanzar excepciones', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new Error('Network down')))

    const result = await reportCriticalFrontendError({
      mensaje: 'Crash offline inesperado',
      token: 'tok-123',
      isOnline: true,
    })

    expect(result).toBe(false)
  })

  it('instala y limpia errorHandler de Vue y unhandledrejection en window', async () => {
    const fetchMock = vi
      .fn()
      .mockResolvedValue(new Response(JSON.stringify({ data: { reportado: true } }), { status: 202 }))
    vi.stubGlobal('fetch', fetchMock)

    const previousHandler = vi.fn()
    const fakeApp = {
      config: {
        errorHandler: previousHandler,
      },
    } as unknown as Pick<App, 'config'>

    const cleanup = installGlobalErrorHandlers(fakeApp, () => ({
      token: 'tok-global',
      terminalId: 1,
      isOnline: true,
      ruta: '/pos',
    }))

    // Disparar errorHandler de Vue
    fakeApp.config.errorHandler?.(
      new Error('Fallo en componente'),
      { $options: { name: 'CajaPanel' } } as never,
      'render',
    )
    expect(previousHandler).toHaveBeenCalledTimes(1)

    // Disparar unhandledrejection
    const evt = new Event('unhandledrejection') as PromiseRejectionEvent
    Object.defineProperty(evt, 'reason', { value: new Error('Promesa rechazada') })
    window.dispatchEvent(evt)

    await vi.waitFor(() => {
      expect(fetchMock).toHaveBeenCalledTimes(2)
    })

    cleanup()
    expect(fakeApp.config.errorHandler).toBe(previousHandler)
  })
})
