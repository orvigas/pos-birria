import { afterEach, describe, expect, it, vi } from 'vitest'
import { apiFetch, onSesionRechazada } from './api'

const responder = (status: number) =>
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({ title: 'x' }), { status })))

describe('aviso de sesión rechazada', () => {
  afterEach(() => vi.unstubAllGlobals())

  it('avisa con el token de un 401 autenticado', async () => {
    const aviso = vi.fn()
    onSesionRechazada(aviso)
    responder(401)
    await expect(apiFetch('/x', { token: 'abc' })).rejects.toThrow()
    expect(aviso).toHaveBeenCalledWith('abc')
  })

  it('no avisa por un 401 sin token ni por un 403', async () => {
    const aviso = vi.fn()
    onSesionRechazada(aviso)
    responder(401)
    await expect(apiFetch('/auth/login', { method: 'POST' })).rejects.toThrow()
    responder(403)
    await expect(apiFetch('/x', { token: 'abc' })).rejects.toThrow()
    expect(aviso).not.toHaveBeenCalled()
  })
})
