import type { App } from 'vue'
import { API_BASE_URL, buildHeaders } from './api'

export const CLIENT_ERROR_DEDUP_TTL_MS = 5 * 60 * 1000

export interface ClientErrorContext {
  token: string | null
  terminalId?: number | null
  isOnline: boolean
  ruta?: string
}

export interface ClientErrorReportInput {
  mensaje: string
  ruta?: string | null
  componente?: string | null
  stack?: string | null
  token: string | null
  terminalId?: number | null
  isOnline: boolean
}

const recentFingerprints = new Map<string, number>()

export function resetErrorReporterState(): void {
  recentFingerprints.clear()
}

export function extractErrorInfo(err: unknown): { mensaje: string; stack: string | null } {
  if (err instanceof Error) {
    return {
      mensaje: err.message || err.name || 'Error desconocido en PWA',
      stack: err.stack ?? null,
    }
  }
  if (typeof err === 'string') {
    return { mensaje: err || 'Error desconocido en PWA', stack: null }
  }
  try {
    const serialized = JSON.stringify(err)
    return { mensaje: serialized || 'Error desconocido en PWA', stack: null }
  } catch {
    return { mensaje: String(err), stack: null }
  }
}

export async function reportCriticalFrontendError(
  input: ClientErrorReportInput,
  nowMs: number = Date.now(),
): Promise<boolean> {
  try {
    if (!input.isOnline || !input.token) {
      return false
    }

    const mensaje = input.mensaje.trim().slice(0, 500)
    if (!mensaje) {
      return false
    }

    const ruta = input.ruta ? input.ruta.trim().slice(0, 255) : null
    const componente = input.componente ? input.componente.trim().slice(0, 120) : null
    const stack = input.stack ? input.stack.trim().slice(0, 4000) : null

    const fingerprint = `${mensaje}|${componente ?? ''}|${ruta ?? ''}`
    if (recentFingerprints.size > 100) {
      for (const [key, ts] of recentFingerprints.entries()) {
        if (nowMs - ts >= CLIENT_ERROR_DEDUP_TTL_MS) {
          recentFingerprints.delete(key)
        }
      }
    }

    const lastSentAt = recentFingerprints.get(fingerprint)
    if (lastSentAt !== undefined && nowMs - lastSentAt < CLIENT_ERROR_DEDUP_TTL_MS) {
      return false
    }

    recentFingerprints.set(fingerprint, nowMs)

    const response = await fetch(`${API_BASE_URL}/sistema/errores-criticos`, {
      method: 'POST',
      headers: buildHeaders({
        token: input.token,
        terminalId: input.terminalId ?? null,
        body: { mensaje, ruta, componente, stack },
      }),
      body: JSON.stringify({ mensaje, ruta, componente, stack }),
    })

    return response.ok
  } catch {
    return false
  }
}

export function installGlobalErrorHandlers(
  app: Pick<App, 'config'>,
  getContext: () => ClientErrorContext,
): () => void {
  const previousHandler = app.config.errorHandler

  app.config.errorHandler = (err, instance, info) => {
    const ctx = getContext()
    const { mensaje, stack } = extractErrorInfo(err)
    const compName =
      (instance?.$options as { name?: string; __name?: string } | undefined)?.name ??
      (instance?.$options as { name?: string; __name?: string } | undefined)?.__name ??
      info

    void reportCriticalFrontendError({
      mensaje,
      ruta: ctx.ruta ?? (typeof window !== 'undefined' ? window.location.pathname : null),
      componente: compName || null,
      stack,
      token: ctx.token,
      terminalId: ctx.terminalId ?? null,
      isOnline: ctx.isOnline,
    })

    if (typeof previousHandler === 'function') {
      previousHandler(err, instance, info)
    }
  }

  const onUnhandledRejection = (event: PromiseRejectionEvent): void => {
    const ctx = getContext()
    const { mensaje, stack } = extractErrorInfo(event.reason)

    void reportCriticalFrontendError({
      mensaje,
      ruta: ctx.ruta ?? (typeof window !== 'undefined' ? window.location.pathname : null),
      componente: 'unhandledrejection',
      stack,
      token: ctx.token,
      terminalId: ctx.terminalId ?? null,
      isOnline: ctx.isOnline,
    })
  }

  if (typeof window !== 'undefined') {
    window.addEventListener('unhandledrejection', onUnhandledRejection)
  }

  return () => {
    app.config.errorHandler = previousHandler
    if (typeof window !== 'undefined') {
      window.removeEventListener('unhandledrejection', onUnhandledRejection)
    }
  }
}
