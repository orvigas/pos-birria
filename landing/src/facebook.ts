import { sanitizarUrlHttps } from './contacto'

export interface PublicFacebookPost {
  id: string
  mensaje: string
  creado_en: string | null
  permalink_url: string
  imagen_url: string | null
}

export interface PublicFacebookFeedData {
  configurado: boolean
  posts: PublicFacebookPost[]
  actualizado_en: string | null
  origen: string
}

const FEED_VACIO: PublicFacebookFeedData = {
  configurado: false,
  posts: [],
  actualizado_en: null,
  origen: 'error',
}

export async function cargarFacebookFeed(limite = 6): Promise<PublicFacebookFeedData> {
  try {
    const baseUrl = (import.meta.env.VITE_API_BASE_URL as string | undefined) ?? '/api/v1'
    const res = await fetch(`${baseUrl.replace(/\/$/, '')}/publico/facebook-feed?limit=${limite}`, {
      headers: { Accept: 'application/json' },
    })
    if (!res.ok) return FEED_VACIO

    const json = (await res.json()) as { data?: PublicFacebookFeedData }
    if (!json.data || !Array.isArray(json.data.posts)) return FEED_VACIO

    const postsSeguros = json.data.posts
      .map((post): PublicFacebookPost | null => {
        const permalink = sanitizarUrlHttps(post.permalink_url)
        if (!permalink) return null
        return {
          id: String(post.id),
          mensaje: String(post.mensaje ?? ''),
          creado_en: post.creado_en ?? null,
          permalink_url: permalink,
          imagen_url: sanitizarUrlHttps(post.imagen_url ?? undefined),
        }
      })
      .filter((p): p is PublicFacebookPost => p !== null)

    return {
      configurado: Boolean(json.data.configurado),
      posts: postsSeguros,
      actualizado_en: json.data.actualizado_en ?? null,
      origen: String(json.data.origen ?? 'meta'),
    }
  } catch {
    return FEED_VACIO
  }
}

export function formatearFechaRelativa(isoDate: string | null, ahoraMs = Date.now()): string {
  if (!isoDate) return ''
  const timestamp = Date.parse(isoDate)
  if (Number.isNaN(timestamp)) return ''

  const diffSeg = Math.max(0, Math.floor((ahoraMs - timestamp) / 1000))
  if (diffSeg < 60) return 'Hace un momento'

  const diffMin = Math.floor(diffSeg / 60)
  if (diffMin < 60) return diffMin === 1 ? 'Hace 1 minuto' : `Hace ${diffMin} minutos`

  const diffHoras = Math.floor(diffMin / 60)
  if (diffHoras < 24) return diffHoras === 1 ? 'Hace 1 hora' : `Hace ${diffHoras} horas`

  const diffDias = Math.floor(diffHoras / 24)
  if (diffDias < 30) return diffDias === 1 ? 'Hace 1 día' : `Hace ${diffDias} días`

  return new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  }).format(new Date(timestamp))
}
