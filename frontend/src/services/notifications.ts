import { apiFetch, apiFetchConditional, type ConditionalApiResponse } from './api'

export interface AlertaOrdenResumen {
  id: number
  folio: string
  referencia_cliente: string | null
  total_mxn: string
  notas: string | null
  creado_en: string | null
}

export interface AlertasOrdenesPayload {
  data: {
    turno_caja_id: number | null
    pendientes_whatsapp: number
    pendientes_pago_whatsapp?: number
    ultimo_comprobante_id?: number
    ultimas: AlertaOrdenResumen[]
  }
}

export function urlBase64ToUint8Array(base64String: string): Uint8Array<ArrayBuffer> {
  const padding = '='.repeat((4 - (base64String.length % 4)) % 4)
  const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/')
  const rawData = atob(base64)
  const buffer = new ArrayBuffer(rawData.length)
  const outputArray = new Uint8Array(buffer)
  for (let i = 0; i < rawData.length; i += 1) {
    outputArray[i] = rawData.charCodeAt(i)
  }
  return outputArray
}

export function isWebPushSupported(): boolean {
  return (
    typeof window !== 'undefined' &&
    'serviceWorker' in navigator &&
    'PushManager' in window &&
    'Notification' in window
  )
}

export function playNewOrderChime(): boolean {
  if (typeof window === 'undefined') return false
  const AudioCtx =
    window.AudioContext ||
    (window as unknown as { webkitAudioContext?: typeof AudioContext }).webkitAudioContext
  if (!AudioCtx) return false

  try {
    const ctx = new AudioCtx()
    const now = ctx.currentTime

    const playNote = (freq: number, start: number, duration: number): void => {
      const osc = ctx.createOscillator()
      const gain = ctx.createGain()
      osc.type = 'sine'
      osc.frequency.setValueAtTime(freq, start)
      gain.gain.setValueAtTime(0.001, start)
      gain.gain.exponentialRampToValueAtTime(0.22, start + 0.02)
      gain.gain.exponentialRampToValueAtTime(0.001, start + duration)
      osc.connect(gain)
      gain.connect(ctx.destination)
      osc.start(start)
      osc.stop(start + duration)
    }

    playNote(880, now, 0.18) // A5
    playNote(1174.66, now + 0.16, 0.28) // D6

    setTimeout(() => {
      void ctx.close().catch(() => {})
    }, 600)

    return true
  } catch {
    return false
  }
}

export async function fetchOrderAlerts(
  token: string,
  terminalId: number | null,
  ifNoneMatch: string | null,
): Promise<ConditionalApiResponse<AlertasOrdenesPayload>> {
  return apiFetchConditional<AlertasOrdenesPayload>('/pos/ordenes/alertas', {
    token,
    terminalId,
    ifNoneMatch,
  })
}

export async function subscribeToWebPush(
  token: string,
  terminalId: number | null,
): Promise<{ ok: boolean; message: string }> {
  if (!isWebPushSupported()) {
    return { ok: false, message: 'Tu navegador no soporta notificaciones Web Push.' }
  }

  const permission = await Notification.requestPermission()
  if (permission !== 'granted') {
    return { ok: false, message: 'Permiso de notificaciones denegado en el navegador.' }
  }

  const keyResp = await apiFetch<{ data: { public_key: string } }>('/seguridad/push/vapid-key', {
    token,
    terminalId,
  })
  const publicKey = keyResp.data.public_key.trim()
  if (!publicKey) {
    return { ok: false, message: 'El servidor aún no tiene llaves VAPID configuradas.' }
  }

  const registration = await navigator.serviceWorker.ready
  let subscription = await registration.pushManager.getSubscription()
  if (!subscription) {
    subscription = await registration.pushManager.subscribe({
      userVisibleOnly: true,
      applicationServerKey: urlBase64ToUint8Array(publicKey),
    })
  }

  const json = subscription.toJSON()
  if (!json.endpoint || !json.keys?.p256dh || !json.keys?.auth) {
    return { ok: false, message: 'No se pudo leer la suscripción Push del navegador.' }
  }

  await apiFetch('/seguridad/push/suscripciones', {
    method: 'POST',
    token,
    terminalId,
    body: {
      endpoint: json.endpoint,
      keys: {
        p256dh: json.keys.p256dh,
        auth: json.keys.auth,
      },
    },
  })

  return { ok: true, message: 'Alertas Web Push activadas en este dispositivo.' }
}
