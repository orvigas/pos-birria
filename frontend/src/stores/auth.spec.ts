import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from './auth'

const sessionFixture = {
  token: 'tok-123',
  usuario: {
    id: 1,
    nombre: 'Admin',
    email: 'admin@test.com',
    activo: true,
    roles: ['administrador'],
    permisos: ['catalogo.ver', 'inventario.ver'],
  },
  terminal: { id: 1, codigo: 'CAJA-01', nombre: 'Caja 1', activa: true },
}

describe('useAuthStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    localStorage.clear()
    vi.restoreAllMocks()
  })

  it('inicia sesión, persiste, verifica permisos e hidrata desde localStorage', async () => {
    const store = useAuthStore()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: sessionFixture }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    )

    expect(await store.login('admin@test.com', 'secret', 'CAJA-01')).toBe(true)
    expect(store.isAuthenticated).toBe(true)
    expect(store.hasPermission('catalogo.ver')).toBe(true)
    expect(store.hasPermission('inexistente')).toBe(false)

    // Hidratar en store nuevo
    setActivePinia(createPinia())
    const hydrated = useAuthStore()
    hydrated.hydrateFromStorage()
    expect(hydrated.isAuthenticated).toBe(true)
    expect(hydrated.token).toBe('tok-123')

    // Logout limpia la sesión cuando la API lo confirma (TKT-064: sin red se conserva)
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 204 }))
    await hydrated.logout()
    expect(hydrated.isAuthenticated).toBe(false)
    expect(localStorage.getItem('pos_birria_auth_v1')).toBeNull()
  })

  it('maneja error de login y localStorage corrupto', async () => {
    const store = useAuthStore()
    localStorage.setItem('pos_birria_auth_v1', '{invalid')
    store.hydrateFromStorage()
    expect(store.token).toBeNull()

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'Credenciales inválidas' }), {
        status: 401,
        headers: { 'Content-Type': 'application/problem+json' },
      }),
    )
    expect(await store.login('x@test.com', 'bad', 'CAJA-01')).toBe(false)
    expect(store.error).toBe('Credenciales inválidas')

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('down'))
    expect(await store.login('x@test.com', 'bad', 'CAJA-01')).toBe(false)
    expect(store.error).toBe('No fue posible iniciar sesión.')
  })
})
