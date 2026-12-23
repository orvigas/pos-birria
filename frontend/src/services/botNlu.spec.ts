import { describe, expect, it, vi } from 'vitest'
import { probarModeloIa } from './botNlu'

describe('probarModeloIa', () => {
  it('envía el modelo sin guardarlo y devuelve el resultado', async () => {
    const data = { ok: true, error: null, latency_ms: 800, intent: 'pedido', texto: 'un chesco', items: [{ nombre: 'Refresco', cantidad: 1, notas: null }] }
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValue(new Response(JSON.stringify({ data }), { status: 200 }))

    await expect(probarModeloIa('a/b', 'tok', 1)).resolves.toEqual(data)

    const [url, init] = fetchMock.mock.calls[0]
    expect(String(url)).toContain('/configuracion/bot-nlu/probar')
    expect(JSON.parse(String(init?.body))).toEqual({ modelo: 'a/b' })
  })
})
