import { apiFetch } from './api'

export type TipoReporteCsv = 'resumen' | 'ventas' | 'gastos' | 'mermas'

export const TIPOS_REPORTE_CSV: readonly TipoReporteCsv[] = [
  'resumen',
  'ventas',
  'gastos',
  'mermas',
] as const

export interface EnviarReporteCorreoParams {
  desde: string
  hasta: string
  tipos: TipoReporteCsv[]
  token: string
  terminalId?: number | null
}

export interface EnviarReporteCorreoResponse {
  encolado: boolean
  destinatario: string
  desde: string
  hasta: string
  tipos: TipoReporteCsv[]
}

export async function enviarReportePorCorreo(
  params: EnviarReporteCorreoParams,
): Promise<EnviarReporteCorreoResponse> {
  const res = await apiFetch<{ data: EnviarReporteCorreoResponse }>(
    '/finanzas/reportes/enviar-correo',
    {
      method: 'POST',
      token: params.token,
      terminalId: params.terminalId ?? null,
      body: {
        desde: params.desde,
        hasta: params.hasta,
        tipos: params.tipos,
      },
    },
  )

  return res.data
}
