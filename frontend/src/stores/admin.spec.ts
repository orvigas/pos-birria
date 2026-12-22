import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAdminStore } from './admin'
import { useAuthStore } from './auth'
import { useCatalogoStore } from './catalogo'

function setupAuth() {
  const auth = useAuthStore()
  auth.token = 'tok-adm'
  auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
  auth.usuario = {
    id: 1,
    nombre: 'Admin',
    email: 'a@test.com',
    activo: true,
    roles: ['administrador'],
    permisos: ['catalogo.gestionar', 'seguridad.usuarios.gestionar'],
  }
}

describe('useAdminStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    setupAuth()
  })

  it('ejecuta CRUD de productos y galería de imágenes', async () => {
    const catalogo = useCatalogoStore()
    vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(true)
    const store = useAdminStore()

    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async () => {
      return new Response(JSON.stringify({ data: [] }), { status: 200 })
    })

    await store.cargarProductos()
    await store.guardarProducto({ nombre: 'Taco', precio_base_mxn: '30.00' })
    await store.guardarProducto({ id: 1, nombre: 'Taco 2', precio_base_mxn: '32.00' })
    await store.eliminarProducto(1)
    await store.subirImagenProducto(1, new File(['img'], 'foto.png', { type: 'image/png' }), true)
    await store.marcarImagenPrincipal(1, 2)
    await store.eliminarImagenProducto(1, 2)

    expect(fetchMock).toHaveBeenCalled()
    expect(store.error).toBeNull()
  })

  it('ejecuta CRUD de usuarios y maneja errores', async () => {
    const store = useAdminStore()
    vi.spyOn(globalThis, 'fetch').mockImplementation(async () => {
      return new Response(JSON.stringify({ data: [] }), { status: 200 })
    })

    await store.cargarUsuarios()
    await store.guardarUsuario({ nombre: 'U1', email: 'u1@test.com', rol: 'cajero' })
    await store.guardarUsuario({ id: 2, nombre: 'U2', email: 'u2@test.com', rol: 'gerente' })
    await store.eliminarUsuario(2)
    expect(store.error).toBeNull()

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.eliminarUsuario(99)).rejects.toThrow()
    expect(store.error).toBeTruthy()

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.guardarProducto({ nombre: 'X', precio_base_mxn: '1' })).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.eliminarProducto(1)).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.subirImagenProducto(1, new File(['a'], 'a.png', { type: 'image/png' }))).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.marcarImagenPrincipal(1, 2)).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.eliminarImagenProducto(1, 2)).rejects.toThrow()
  })
})
