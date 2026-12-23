import { apiFetch } from './api'

export interface PruebaModeloIa {
  ok: boolean
  error: string | null
  latency_ms: number
  intent: string
  texto: string
  items: Array<{ nombre: string; cantidad: number; notas: string | null }>
}

/** Prueba un modelo con una frase de ejemplo; no guarda la configuración. */
export async function probarModeloIa(modelo: string, token: string, terminalId?: number | null): Promise<PruebaModeloIa> {
  const res = await apiFetch<{ data: PruebaModeloIa }>('/configuracion/bot-nlu/probar', {
    method: 'POST',
    token,
    terminalId: terminalId ?? null,
    body: { modelo },
  })

  return res.data
}
