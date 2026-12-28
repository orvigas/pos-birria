export interface RastreoPublicoData {
  folio: string
  estado_operativo: string
  eta_min_minutos: number | null
  eta_max_minutos: number | null
  eta_estimada_en: string | null
  repartidor_nombre: string | null
  ubicacion_actual: {
    latitud: number
    longitud: number
    actualizado_en: string
  } | null
  destino: {
    latitud: number | null
    longitud: number | null
  }
  origen: {
    latitud: number
    longitud: number
    nombre: string
  }
}

export class RastreoFinalizadoError extends Error {
  constructor(message: string) {
    super(message)
    this.name = 'RastreoFinalizadoError'
  }
}

export function extraerTokenRastreo(pathname: string): string | null {
  const match = pathname.match(/^\/rastreo\/([0-9a-fA-F-]{36})\/?$/)
  return match ? match[1] : null
}

export function formatearHoraMexico(iso: string | null): string {
  if (!iso) return ''
  const date = new Date(iso)
  if (Number.isNaN(date.getTime())) return ''
  return new Intl.DateTimeFormat('es-MX', {
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
    timeZone: 'America/Mexico_City',
  }).format(date)
}

export async function cargarRastreoPublico(token: string): Promise<RastreoPublicoData> {
  const baseUrl = (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? '/api/v1'
  const res = await fetch(`${baseUrl.replace(/\/$/, '')}/publico/rastreo/${encodeURIComponent(token)}`, {
    headers: { Accept: 'application/json' },
  })

  if (res.status === 410 || res.status === 404) {
    throw new RastreoFinalizadoError('Este pedido ya fue entregado o el enlace de rastreo expiró.')
  }

  if (!res.ok) {
    throw new Error('No se pudo obtener el estado del rastreo en este momento.')
  }

  const json = (await res.json()) as { data: RastreoPublicoData }
  return json.data
}
