import { apiFetch } from './api'

export type TipoCampana =
  | 'BIENVENIDA_CLUB'
  | 'REFERIDO_AMIGO'
  | 'REFERIDO_PREMIO'
  | 'DINAMICA_FACEBOOK'

export type EstadoCupon = 'emitido' | 'reservado' | 'canjeado' | 'expirado' | 'anulado'

export interface CuponValidado {
  codigo: string
  estado: EstadoCupon
  campana_id: number
  campana_nombre: string
  campana_tipo: TipoCampana
  producto_regalo_id: number
  producto_regalo_nombre: string
  descuento_mxn: string
  consumo_minimo_mxn: string
  expira_en: string | null
}

export interface CampanaAdmin {
  id: number
  codigo: string
  nombre: string
  tipo: TipoCampana
  descripcion: string | null
  producto_regalo_id: number
  producto_regalo_nombre: string
  producto_regalo_precio_mxn: string
  consumo_minimo_entre_semana_mxn: string
  consumo_minimo_fin_semana_mxn: string
  vigencia_dias_cupon: number
  tope_canjes: number | null
  canjes_realizados: number
  tope_mensual_por_cliente: number | null
  activo: boolean
  inicia_en: string | null
  termina_en: string | null
  metricas: {
    emitidos: number
    reservados: number
    canjeados: number
  }
}

export interface CuponAdmin {
  id: number
  codigo: string
  estado: EstadoCupon
  campana_id: number
  campana_nombre: string
  campana_tipo: TipoCampana
  producto_regalo_id: number
  producto_regalo_nombre: string
  cliente_wa_id?: string | null
  cliente_nombre?: string | null
  orden_id?: number | null
  consumo_minimo_mxn: string | null
  descuento_aplicado_mxn?: string | null
  expira_en: string | null
  reservado_en?: string | null
  canjeado_en?: string | null
  created_at: string | null
}

export interface ActualizarCampanaPayload {
  nombre?: string
  descripcion?: string | null
  consumo_minimo_entre_semana_mxn?: number
  consumo_minimo_fin_semana_mxn?: number
  vigencia_dias_cupon?: number
  tope_canjes?: number | null
  tope_mensual_por_cliente?: number | null
  activo?: boolean
}

export async function validarCuponPos(
  token: string,
  codigo: string,
  subtotalMxn: string,
  terminalId?: number | null,
): Promise<CuponValidado> {
  const code = encodeURIComponent(codigo.trim().toUpperCase())
  const sub = encodeURIComponent(subtotalMxn)
  const res = await apiFetch<{ data: CuponValidado }>(
    `/pos/cupones/${code}?subtotal_mxn=${sub}`,
    {
      method: 'GET',
      token,
      terminalId: terminalId ?? null,
    },
  )
  return res.data
}

export async function listarCampanasAdmin(token: string): Promise<CampanaAdmin[]> {
  const res = await apiFetch<{ data: CampanaAdmin[] }>('/admin/marketing/campanas', {
    method: 'GET',
    token,
  })
  return res.data
}

export async function actualizarCampanaAdmin(
  token: string,
  campanaId: number,
  payload: ActualizarCampanaPayload,
): Promise<CampanaAdmin> {
  const res = await apiFetch<{ data: CampanaAdmin }>(`/admin/marketing/campanas/${campanaId}`, {
    method: 'PATCH',
    token,
    body: payload as Record<string, unknown>,
  })
  return res.data
}

export async function listarCuponesAdmin(token: string): Promise<CuponAdmin[]> {
  const res = await apiFetch<{ data: CuponAdmin[] }>('/admin/marketing/cupones', {
    method: 'GET',
    token,
  })
  return res.data
}

export async function emitirCuponManualAdmin(
  token: string,
  campanaId: number,
  diasVigencia?: number,
): Promise<CuponAdmin> {
  const body: Record<string, unknown> = { campana_id: campanaId }
  if (diasVigencia !== undefined && diasVigencia > 0) {
    body.dias_vigencia = diasVigencia
  }
  const res = await apiFetch<{ data: CuponAdmin }>('/admin/marketing/cupones', {
    method: 'POST',
    token,
    body,
  })
  return res.data
}
