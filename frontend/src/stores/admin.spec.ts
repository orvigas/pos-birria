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
    await store.eliminarProducto(1, '1234')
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
    await store.guardarUsuario({ nombre: 'U1', email: 'u1@test.com', roles: ['cajero', 'repartidor'] })
    await store.guardarUsuario({ id: 2, nombre: 'U2', email: 'u2@test.com', rol: 'gerente' })
    await store.guardarUsuario({ id: 3, nombre: 'U3', email: 'u3@test.com' })
    await store.eliminarUsuario(2, '1234')
    expect(store.error).toBeNull()

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.eliminarUsuario(99, '1234')).rejects.toThrow()
    expect(store.error).toBeTruthy()

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.guardarProducto({ nombre: 'X', precio_base_mxn: '1' })).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.eliminarProducto(1, '1234')).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.subirImagenProducto(1, new File(['a'], 'a.png', { type: 'image/png' }))).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.marcarImagenPrincipal(1, 2)).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.eliminarImagenProducto(1, 2)).rejects.toThrow()
  })
})

describe('useAdminStore — venta sugerida', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    setupAuth()
  })

  it('carga, crea, edita y elimina reglas con su conversión', async () => {
    const conversion = { ofrecidas: 4, aceptadas: 1, en_orden: 1, tasa_pct: 25 }
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (_url, init) =>
      init?.method === 'DELETE'
        ? new Response(null, { status: 204 })
        : new Response(JSON.stringify({ data: [], meta: { conversion_30d: conversion } }), { status: 200 }),
    )
    const store = useAdminStore()
    const regla = { producto_origen_id: 1, categoria_origen_id: null, producto_sugerido_id: 2, mensaje_corto: 'x', prioridad: 1, activo: true, exclusion_ids: [] }

    await store.cargarReglasUpsell()
    expect(store.conversionUpsell).toEqual(conversion)
    await store.guardarReglaUpsell(regla)
    await store.guardarReglaUpsell({ id: 7, activo: false })
    await store.eliminarReglaUpsell(7)

    const llamadas = fetchMock.mock.calls.map(([url, init]) => `${init?.method ?? 'GET'} ${String(url)}`)
    expect(llamadas.some((l) => l.startsWith('POST') && l.endsWith('/catalogo/reglas-upsell'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('PUT') && l.endsWith('/catalogo/reglas-upsell/7'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('DELETE') && l.endsWith('/catalogo/reglas-upsell/7'))).toBe(true)
    expect(store.error).toBeNull()
  })

  it('reporta errores de carga, guardado y borrado, y no llama sin sesión', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockRejectedValue(new Error('sin red'))
    const store = useAdminStore()

    await store.cargarReglasUpsell()
    expect(store.error).toBeTruthy()
    await expect(store.guardarReglaUpsell({ id: 1, activo: true })).rejects.toThrow()
    await expect(store.eliminarReglaUpsell(1)).rejects.toThrow()

    fetchMock.mockClear()
    useAuthStore().token = null
    await store.cargarReglasUpsell()
    await store.guardarReglaUpsell({ id: 1 })
    await store.eliminarReglaUpsell(1)
    expect(fetchMock).not.toHaveBeenCalled()
  })
})

describe('useAdminStore — horarios y excepciones', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    setupAuth()
  })

  it('carga, crea, edita y elimina excepciones de horario y horarios base', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockImplementation(async (_url, init) =>
      init?.method === 'DELETE'
        ? new Response(null, { status: 204 })
        : new Response(JSON.stringify({ data: [] }), { status: 200 }),
    )
    const store = useAdminStore()

    await store.cargarHorariosAdmin()
    await store.guardarHorario({ nombre: 'Matutino', hora_inicio: '08:00', hora_fin: '15:00', dias: [1, 2, 3] })
    await store.guardarHorario({ id: 1, nombre: 'Matutino 2', hora_inicio: '08:30', hora_fin: '15:30', dias: [1, 2] })

    await store.cargarHorarioExcepciones()
    await store.guardarHorarioExcepcion({ fecha: '2026-12-25', tipo: 'cerrado', motivo_interno: 'Navidad' })
    await store.guardarHorarioExcepcion({ id: 5, fecha: '2026-12-31', tipo: 'horario_especial', hora_inicio: '09:00', hora_fin: '13:00' })
    await store.eliminarHorarioExcepcion(5)

    const llamadas = fetchMock.mock.calls.map(([url, init]) => `${init?.method ?? 'GET'} ${String(url)}`)
    expect(llamadas.some((l) => l.includes('/catalogo/horarios?incluir_inactivos=1'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('POST') && l.endsWith('/catalogo/horarios'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('PUT') && l.endsWith('/catalogo/horarios/1'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('POST') && l.endsWith('/catalogo/horarios/excepciones'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('PATCH') && l.endsWith('/catalogo/horarios/excepciones/5'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('DELETE') && l.endsWith('/catalogo/horarios/excepciones/5'))).toBe(true)
    expect(store.error).toBeNull()
  })

  it('maneja errores y omite peticiones sin sesión en horarios y excepciones', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockRejectedValue(new Error('fallo red'))
    const store = useAdminStore()

    await store.cargarHorariosAdmin()
    expect(store.error).toBeTruthy()
    await expect(store.guardarHorario({ nombre: 'X', hora_inicio: '08:00', hora_fin: '14:00', dias: [1] })).rejects.toThrow()
    await store.cargarHorarioExcepciones()
    expect(store.error).toBeTruthy()
    await expect(store.guardarHorarioExcepcion({ fecha: '2026-12-25', tipo: 'cerrado' })).rejects.toThrow()
    await expect(store.eliminarHorarioExcepcion(1)).rejects.toThrow()

    fetchMock.mockClear()
    useAuthStore().token = null
    await store.cargarHorariosAdmin()
    await store.guardarHorario({ nombre: 'X', hora_inicio: '08:00', hora_fin: '14:00', dias: [1] })
    await store.cargarHorarioExcepciones()
    await store.guardarHorarioExcepcion({ fecha: '2026-12-25', tipo: 'cerrado' }).catch(() => undefined)
    await store.eliminarHorarioExcepcion(1).catch(() => undefined)
    expect(fetchMock).not.toHaveBeenCalled()
  })

  it('consulta/actualiza override manual de menú e invalida caché de catálogo', async () => {
    const catalogo = useCatalogoStore()
    vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(true)
    const store = useAdminStore()

    const overridePayload = {
      modo: 'manual' as const,
      menu_vigente_ids: [2],
      horario_vigente_id: 2,
      override: {
        modo: 'manual' as const,
        menu_id: 2,
        expira_en: null,
        usuario_id: 1,
        actualizado_en: '2026-12-29T10:00:00-06:00',
      },
      catalogo_version: 4,
    }

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: overridePayload }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { ...overridePayload, modo: 'auto', override: null, catalogo_version: 5 } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { catalogo_version: 6, menu_vigente_ids: [2], override: null } }), { status: 200 }))
      .mockResolvedValueOnce(new Response(JSON.stringify({ data: { ...overridePayload, modo: 'auto', override: null, catalogo_version: 6 } }), { status: 200 }))

    await store.cargarMenuOverride()
    expect(store.menuOverride?.modo).toBe('manual')
    expect(store.menuOverride?.catalogo_version).toBe(4)

    await store.guardarMenuOverride({ modo: 'auto' })
    expect(store.menuOverride?.modo).toBe('auto')
    expect(store.menuOverride?.catalogo_version).toBe(5)

    const inv = await store.invalidarCacheCatalogo()
    expect(inv?.catalogo_version).toBe(6)

    const llamadas = fetchMock.mock.calls.map(([url, init]) => `${init?.method ?? 'GET'} ${String(url)}`)
    expect(llamadas.some((l) => l.startsWith('GET') && l.endsWith('/admin/catalogo/menu-override'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('POST') && l.endsWith('/admin/catalogo/menu-override'))).toBe(true)
    expect(llamadas.some((l) => l.startsWith('POST') && l.endsWith('/admin/catalogo/cache/invalidar'))).toBe(true)

    // Errores propagados
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await store.cargarMenuOverride()
    expect(store.error).toBeTruthy()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.guardarMenuOverride({ modo: 'manual', menu_id: 1 })).rejects.toThrow()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 500 }))
    await expect(store.invalidarCacheCatalogo()).rejects.toThrow()
  })
})
