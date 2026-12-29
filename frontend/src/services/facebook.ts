import { apiFetch } from './api'

export const DISCLAIMER_META =
  'Esta promoción no está patrocinada, avalada, administrada ni asociada de ningún modo con Facebook/Meta.'

export interface FacebookEstado {
  configurado: boolean
  facebook_url: string
}

export type EstadoPublicacionFacebook = 'pendiente' | 'programada' | 'publicada' | 'error'

export interface PublicarFacebookPayload {
  mensaje: string
  imagen_url?: string | null
  producto_id?: number | null
  programar_para?: string | null
  encolar?: boolean
}

export interface PublicarFacebookResultado {
  id: string
  permalink_url: string | null
  con_imagen: boolean
  estado?: EstadoPublicacionFacebook
  programado_para?: string | null
  publicacion_id?: number
  encolado?: boolean
}

export interface PublicacionFacebookHistorial {
  id: number
  producto_id: number | null
  producto_nombre: string | null
  usuario_id: number | null
  usuario_nombre: string | null
  mensaje: string
  imagen_url: string | null
  estado: EstadoPublicacionFacebook
  programado_para: string | null
  fb_post_id: string | null
  permalink_url: string | null
  con_imagen: boolean
  error_mensaje: string | null
  publicado_en: string | null
  created_at: string | null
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

export function validarVentanaProgramacion(isoDate: string, ahora = new Date()): string | null {
  const fecha = new Date(isoDate)
  if (Number.isNaN(fecha.getTime())) {
    return 'Selecciona una fecha y hora válida para programar.'
  }
  const minMs = ahora.getTime() + 10 * 60 * 1000
  const maxMs = ahora.getTime() + 30 * 24 * 60 * 60 * 1000
  if (fecha.getTime() < minMs || fecha.getTime() > maxMs) {
    return 'La fecha programada debe estar entre 10 minutos y 30 días a partir de ahora.'
  }
  return null
}

export async function obtenerEstadoFacebook(token: string): Promise<FacebookEstado> {
  const res = await apiFetch<{ data: FacebookEstado }>('/admin/facebook/estado', {
    method: 'GET',
    token,
  })
  return res.data
}

export async function obtenerPublicacionesFacebook(
  token: string,
): Promise<PublicacionFacebookHistorial[]> {
  const res = await apiFetch<{ data: PublicacionFacebookHistorial[] }>(
    '/admin/facebook/publicaciones',
    {
      method: 'GET',
      token,
    },
  )
  return res.data
}

export async function publicarEnFacebook(
  token: string,
  payload: PublicarFacebookPayload,
): Promise<PublicarFacebookResultado> {
  const body: Record<string, unknown> = {
    mensaje: payload.mensaje.trim(),
    imagen_url: payload.imagen_url?.trim() || null,
  }
  if (payload.producto_id !== undefined && payload.producto_id !== null) {
    body.producto_id = payload.producto_id
  }
  if (payload.programar_para) {
    body.programar_para = payload.programar_para
  }
  if (payload.encolar !== undefined) {
    body.encolar = payload.encolar
  }

  const res = await apiFetch<{ data: PublicarFacebookResultado }>('/admin/facebook/publicar', {
    method: 'POST',
    token,
    body,
  })
  return res.data
}
