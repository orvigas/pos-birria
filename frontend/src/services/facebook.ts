import { apiFetch } from './api'

export interface FacebookEstado {
  configurado: boolean
  facebook_url: string
}

export interface PublicarFacebookPayload {
  mensaje: string
  imagen_url?: string | null
}

export interface PublicarFacebookResultado {
  id: string
  permalink_url: string
  con_imagen: boolean
}

export interface ProductoParaFacebook {
  nombre: string
  precio_base_mxn: string
  descripcion?: string | null
}

const DEFAULT_PUBLIC_ORIGIN = 'https://birriaelmuneco.com'

export function esUrlHttpsValida(url: string | null | undefined): boolean {
  if (!url) return false
  const limpia = url.trim()
  if (!limpia) return false
  try {
    const parsed = new URL(limpia)
    return parsed.protocol === 'https:'
  } catch {
    return false
  }
}

export function resolverImagenAbsolutaHttps(
  url: string | null | undefined,
  origenPublico = DEFAULT_PUBLIC_ORIGIN,
): string {
  if (!url) return ''
  const limpia = url.trim()
  if (!limpia) return ''
  if (esUrlHttpsValida(limpia)) return limpia
  if (limpia.startsWith('/')) {
    const base = origenPublico.replace(/\/$/, '')
    const candidata = `${base}${limpia}`
    return esUrlHttpsValida(candidata) ? candidata : ''
  }
  return ''
}

export function armarMensajeProducto(producto: ProductoParaFacebook): string {
  const lineas = [`🔥 ${producto.nombre} — $${producto.precio_base_mxn} MXN`]
  const desc = producto.descripcion?.trim()
  if (desc) {
    lineas.push('', desc)
  }
  lineas.push('', '¡Haz tu pedido en Birriería El Muñeco o visítanos hoy mismo!')
  return lineas.join('\n')
}

export async function obtenerEstadoFacebook(token: string): Promise<FacebookEstado> {
  const res = await apiFetch<{ data: FacebookEstado }>('/admin/facebook/estado', {
    method: 'GET',
    token,
  })
  return res.data
}

export async function publicarEnFacebook(
  token: string,
  payload: PublicarFacebookPayload,
): Promise<PublicarFacebookResultado> {
  const res = await apiFetch<{ data: PublicarFacebookResultado }>('/admin/facebook/publicar', {
    method: 'POST',
    token,
    body: {
      mensaje: payload.mensaje.trim(),
      imagen_url: payload.imagen_url?.trim() || null,
    },
  })
  return res.data
}
