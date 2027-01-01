import { createPinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { apiFetch } from '../services/api'
import { useAuthStore } from './auth'

const respuesta = (status: number) => vi.fn(async () => new Response(JSON.stringify({ title: 'x' }), { status }))

function sesion() {
  const auth = useAuthStore()
  auth.token = 'vigente'
  auth.usuario = { id: 1, nombre: 'C', email: 'c@test.com', activo: true, roles: ['cajero'], permisos: [] }
  auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
  localStorage.setItem('pos_birria_auth_v1', '{}')
  return auth
}

describe('sesión rechazada y cierre de sesión (TKT-064)', () => {
  beforeEach(() => {
    localStorage.clear()
    setActivePinia(createPinia())
  })
  afterEach(() => vi.unstubAllGlobals())

  it('un 401 pide entrar de nuevo y conserva usuario y terminal en memoria', async () => {
    const auth = sesion()
    vi.stubGlobal('fetch', respuesta(401))
    await apiFetch('/x', { token: 'vigente' }).catch(() => undefined)
    expect(auth.isAuthenticated).toBe(false)
    expect(auth.usuario?.id).toBe(1)
    expect(auth.terminal?.codigo).toBe('CAJA-01')
    expect(auth.error).toContain('sesión')
    expect(localStorage.getItem('pos_birria_auth_v1')).toBeNull()
  })

  it('ignora el 401 rezagado de un token anterior', async () => {
    const auth = sesion()
    vi.stubGlobal('fetch', respuesta(401))
    await apiFetch('/x', { token: 'viejo' }).catch(() => undefined)
    expect(auth.isAuthenticated).toBe(true)
  })

  it.each([
    ['sin red', () => vi.fn(async () => Promise.reject(new TypeError('Failed to fetch')))],
    ['con el servidor caído', () => respuesta(503)],
  ])('no cierra la sesión %s', async (_caso, fetchMock) => {
    const auth = sesion()
    vi.stubGlobal('fetch', fetchMock())
    await expect(auth.logout()).resolves.toBe(false)
    expect(auth.isAuthenticated).toBe(true)
    expect(localStorage.getItem('pos_birria_auth_v1')).not.toBeNull()
  })

  it.each([204, 401])('cierra la sesión cuando el servidor responde %i', async (status) => {
    const auth = sesion()
    vi.stubGlobal('fetch', status === 204 ? vi.fn(async () => new Response(null, { status })) : respuesta(status))
    await expect(auth.logout()).resolves.toBe(true)
    expect(auth.token).toBeNull()
    expect(auth.usuario).toBeNull()
  })
})
