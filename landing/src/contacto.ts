export interface ContactoNegocio {
  /** Número al que llegan los pedidos (bot de WhatsApp). */
  bot: string | null
  whatsappNegocio: string | null
  telefonoVisible: string | null
  telefonoHref: string | null
  correo: string | null
  facebookUrl: string | null
  instagramUrl: string | null
  facebookReviewsUrl: string | null
}

export interface CompartirPaginaParams {
  title: string
  text: string
  url: string
}

const texto = (valor: string | undefined): string | null => valor?.trim() || null
const digitos = (valor: string | undefined): string | null => valor?.replace(/\D/g, '') || null

export function sanitizarUrlHttps(valor: string | undefined): string | null {
  const limpia = valor?.trim()
  if (!limpia) return null
  try {
    const parsed = new URL(limpia)
    if (parsed.protocol !== 'https:') return null
    return limpia
  } catch {
    return null
  }
}

export function construirFacebookReviewsUrl(facebookUrl: string | null): string | null {
  if (!facebookUrl) return null
  try {
    const parsed = new URL(facebookUrl)
    if (parsed.pathname.includes('profile.php')) {
      parsed.searchParams.set('sk', 'reviews')
      return parsed.toString()
    }
  } catch {
    return null
  }
  return `${facebookUrl.replace(/\/$/, '')}/reviews`
}

export function leerContacto(config: Record<string, string>): ContactoNegocio {
  const telefonoVisible = texto(config['negocio.telefono_display'])
  const marcado = digitos(telefonoVisible ?? undefined)
  const facebookUrl = sanitizarUrlHttps(config['negocio.facebook_url'])
  const instagramUrl = sanitizarUrlHttps(config['negocio.instagram_url'])

  return {
    bot: digitos(config['negocio.telefono_bot']),
    whatsappNegocio: digitos(config['negocio.telefono_whatsapp']),
    telefonoVisible,
    telefonoHref: marcado ? `tel:${telefonoVisible?.startsWith('+') ? '+' : ''}${marcado}` : null,
    correo: texto(config['negocio.correo']),
    facebookUrl,
    instagramUrl,
    facebookReviewsUrl: construirFacebookReviewsUrl(facebookUrl),
  }
}

export function enlaceWhatsapp(numero: string | null, mensaje?: string): string | undefined {
  if (!numero) return undefined
  const query = mensaje ? `?text=${encodeURIComponent(mensaje)}` : ''
  return `https://wa.me/${numero}${query}`
}

export function construirUrlCompartirFacebook(url: string): string {
  return `https://www.facebook.com/sharer/sharer.php?u=${encodeURIComponent(url)}`
}

export async function compartirPagina(
  params: CompartirPaginaParams,
): Promise<'native' | 'facebook' | 'cancelado'> {
  if (typeof navigator !== 'undefined' && typeof navigator.share === 'function') {
    try {
      await navigator.share({
        title: params.title,
        text: params.text,
        url: params.url,
      })
      return 'native'
    } catch (err) {
      if (err instanceof Error && err.name === 'AbortError') {
        return 'cancelado'
      }
    }
  }

  if (typeof window !== 'undefined' && typeof window.open === 'function') {
    window.open(construirUrlCompartirFacebook(params.url), '_blank', 'noopener,noreferrer')
  }
  return 'facebook'
}
