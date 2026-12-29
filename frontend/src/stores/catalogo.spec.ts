import { describe, expect, it } from 'vitest'
import {
  agruparProductosPorMenu,
  filtrarProductosCatalogo,
  resolverMenusPorHorario,
  resolverMenuVigente,
  type CatalogoSnapshot,
} from './catalogo'

const snapshotFixture: CatalogoSnapshot = {
  mode: 'full',
  sync_version: 1,
  synced_at: '2026-12-16T10:00:00Z',
  horarios: [
    {
      id: 1,
      nombre: 'Fin de semana',
      hora_inicio: '08:00:00',
      hora_fin: '15:00:00',
      dias: [6, 7],
      menu_ids: [10],
    },
    {
      id: 2,
      nombre: 'Martes a Viernes',
      hora_inicio: '13:00:00',
      hora_fin: '21:00:00',
      dias: [2, 3, 4, 5],
      menu_ids: [20],
    },
  ],
  menus: [
    {
      id: 20,
      nombre: 'Menú Molotes',
      descripcion: 'Entre semana',
      orden_display: 2,
      productos: [
        { producto_id: 200, precio_menu_mxn: '38.00', orden_display: 1, activo: true },
        { producto_id: 300, precio_menu_mxn: null, orden_display: 2, activo: true },
      ],
    },
    {
      id: 10,
      nombre: 'Menú Birria',
      descripcion: 'Fin de semana',
      orden_display: 1,
      productos: [
        { producto_id: 100, precio_menu_mxn: null, orden_display: 1, activo: true },
        { producto_id: 200, precio_menu_mxn: '35.00', orden_display: 2, activo: true },
      ],
    },
  ],
  categorias: [
    { id: 1, nombre: 'Alimentos', orden_display: 1 },
    { id: 2, nombre: 'Bebidas', orden_display: 2 },
    { id: 3, nombre: 'Extras', orden_display: 3 },
  ],
  productos: [
    {
      id: 100,
      sku: 'TAC-01',
      nombre: 'Taco de Birria',
      descripcion: null,
      tipo: 'simple',
      precio_base_mxn: '32.00',
      tasa_iva: '0.0000',
      agotado_hoy: false,
      categoria_ids: [1],
      modificador_ids: [],
      combo_items: [],
      combo_grupos: [],
    },
    {
      id: 200,
      sku: 'BEB-01',
      nombre: 'Agua 1L',
      descripcion: null,
      tipo: 'simple',
      precio_base_mxn: '35.00',
      tasa_iva: '0.0000',
      agotado_hoy: false,
      categoria_ids: [2],
      modificador_ids: [],
      combo_items: [],
      combo_grupos: [],
    },
    {
      id: 300,
      sku: 'MOL-01',
      nombre: 'Molote de Papa',
      descripcion: null,
      tipo: 'simple',
      precio_base_mxn: '25.00',
      tasa_iva: '0.0000',
      agotado_hoy: false,
      categoria_ids: [1],
      modificador_ids: [],
      combo_items: [],
      combo_grupos: [],
    },
    {
      id: 400,
      sku: 'SIN-01',
      nombre: 'Postre sin menú',
      descripcion: null,
      tipo: 'simple',
      precio_base_mxn: '40.00',
      tasa_iva: '0.0000',
      agotado_hoy: false,
      categoria_ids: [1],
      modificador_ids: [],
      combo_items: [],
      combo_grupos: [],
    },
    {
      id: 500,
      sku: 'SYS-CUSTOM',
      nombre: 'Pedido Especial',
      descripcion: null,
      tipo: 'especial',
      precio_base_mxn: '0.00',
      tasa_iva: '0.0000',
      agotado_hoy: false,
      categoria_ids: [3],
      modificador_ids: [],
      combo_items: [],
      combo_grupos: [],
    },
  ],
  modificadores: [],
}

describe('catalogo offline helpers', () => {
  it('resuelve el menú vigente según día ISO y hora local', () => {
    const domingo10am = new Date(2026, 11, 20, 10, 0, 0) // 20 Dic 2026 = Domingo
    const miercoles3pm = new Date(2026, 11, 16, 15, 0, 0) // 16 Dic 2026 = Miércoles

    expect(resolverMenuVigente(snapshotFixture, domingo10am)).toEqual([10])
    expect(resolverMenuVigente(snapshotFixture, miercoles3pm)).toEqual([20])
  })

  it('resuelve menús por horario de turno abierto', () => {
    expect(resolverMenusPorHorario(snapshotFixture, 2)).toEqual([20])
    expect(resolverMenusPorHorario(snapshotFixture, 999)).toEqual([])
    expect(resolverMenusPorHorario(snapshotFixture, null)).toEqual([])
  })

  it('aplica precio_menu_mxn override y filtra por categoría', () => {
    const enMolotes = filtrarProductosCatalogo(snapshotFixture, [20], 2, '')
    expect(enMolotes).toHaveLength(1)
    expect(enMolotes[0].nombre).toBe('Agua 1L')
    expect(enMolotes[0].precio_efectivo_mxn).toBe('38.00')
  })

  it('agrupa por menú conservando productos compartidos en cada menú con su precio y menu_id', () => {
    // Vigente: Menú Molotes (id 20), vista Todos los menús (menuSeleccionadoId = null)
    const grupos = agruparProductosPorMenu(snapshotFixture, [20], null, null, '')

    // Orden: Menú vigente primero (Molotes), luego Birria (orden_display 1), luego Sin menú, luego Especiales
    expect(grupos.map((g) => g.nombre)).toEqual([
      'Menú Molotes',
      'Menú Birria',
      'Sin menú asignado',
      'Especiales / Sistema',
    ])
    expect(grupos[0].es_vigente).toBe(true)
    expect(grupos[1].es_vigente).toBe(false)

    // Agua 1L aparece en AMBOS menús con su precio_menu_mxn y menu_id propios
    const aguaMolotes = grupos[0].productos.find((p) => p.id === 200)
    const aguaBirria = grupos[1].productos.find((p) => p.id === 200)
    expect(aguaMolotes?.menu_id).toBe(20)
    expect(aguaMolotes?.precio_efectivo_mxn).toBe('38.00')
    expect(aguaBirria?.menu_id).toBe(10)
    expect(aguaBirria?.precio_efectivo_mxn).toBe('35.00')

    // Especiales llevan menu_id null
    expect(grupos[3].productos[0].sku).toBe('SYS-CUSTOM')
    expect(grupos[3].productos[0].menu_id).toBeNull()
  })

  it('combina filtro de menú específico con categoría y búsqueda', () => {
    const soloBirriaBebidas = agruparProductosPorMenu(snapshotFixture, [10], 10, 2, 'agua')
    expect(soloBirriaBebidas).toHaveLength(1)
    expect(soloBirriaBebidas[0].menu_id).toBe(10)
    expect(soloBirriaBebidas[0].productos).toHaveLength(1)
    expect(soloBirriaBebidas[0].productos[0].nombre).toBe('Agua 1L')
    expect(soloBirriaBebidas[0].productos[0].precio_efectivo_mxn).toBe('35.00')
  })

  it('sincroniza catálogo en useCatalogoStore, preselecciona menú del turno y gestiona ETag 304', async () => {
    const { createPinia, setActivePinia } = await import('pinia')
    const { vi } = await import('vitest')
    const { useAuthStore } = await import('./auth')
    const { useCatalogoStore } = await import('./catalogo')

    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'tok-cat'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }

    const store = useCatalogoStore()
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: snapshotFixture }), {
        status: 200,
        headers: { ETag: 'W/"cat-1"' },
      }),
    )

    expect(await store.sincronizarCatalogo()).toBe(true)
    expect(store.categorias).toHaveLength(3)
    await store.inicializarMenuPorTurno(2)
    expect(store.menuSeleccionadoId).toBe(20)
    expect(store.menusDisponibles[0].id).toBe(20)
    expect(store.gruposPorMenu.length).toBeGreaterThan(0)
    expect(store.productosVisibles.length).toBeGreaterThan(0)

    store.seleccionarMenu(10)
    expect(store.menuSeleccionadoId).toBe(10)

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 304 }))
    expect(await store.sincronizarCatalogo()).toBe(true)

    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('offline'))
    expect(await store.sincronizarCatalogo()).toBe(false)
    expect(store.error).toContain('Sin conexión')
  })

  it('alterna agotado_hoy en toggleAgotadoHoy actualizando memoria reactiva, Dexie y manejando errores', async () => {
    const { createPinia, setActivePinia } = await import('pinia')
    const { vi } = await import('vitest')
    const { posDb } = await import('../db/dexie')
    const { useAuthStore } = await import('./auth')
    const { useCatalogoStore } = await import('./catalogo')

    setActivePinia(createPinia())
    const auth = useAuthStore()
    const store = useCatalogoStore()

    // Sin token no realiza petición
    expect(await store.toggleAgotadoHoy(100, true)).toBe(false)

    auth.token = 'tok-86'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
    const snapConCombo = structuredClone(snapshotFixture)
    snapConCombo.productos.push({
      id: 600,
      sku: 'CMB-01',
      nombre: 'Combo Birria',
      descripcion: null,
      tipo: 'combo',
      precio_base_mxn: '120.00',
      tasa_iva: '0.0000',
      agotado_hoy: false,
      categoria_ids: [1],
      modificador_ids: [],
      combo_items: [],
      combo_grupos: [
        {
          id: 1,
          nombre: 'Elige bebida',
          cantidad_requerida: 1,
          orden_display: 1,
          opciones: [
            {
              producto_id: 200,
              nombre: 'Agua 1L',
              precio_extra_mxn: '0.00',
              activo: true,
              agotado_hoy: false,
            },
            {
              producto_id: 300,
              nombre: 'Molote de Papa',
              precio_extra_mxn: '0.00',
              activo: true,
              agotado_hoy: false,
            },
          ],
        },
      ],
    })
    store.snapshot = snapConCombo
    store.etag = 'W/"cat-old"'

    const putSpy = vi.spyOn(posDb.catalog, 'put').mockResolvedValue('catalogo_snapshot_v1')
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { id: 200, agotado_hoy: true } }), { status: 200 }),
    )

    expect(await store.toggleAgotadoHoy(200, true)).toBe(true)
    expect(store.snapshot?.productos.find((p) => p.id === 200)?.agotado_hoy).toBe(true)
    // También propaga agotado_hoy a opciones de combo en memoria
    const comboOpt = store.snapshot?.productos
      .find((p) => p.id === 600)
      ?.combo_grupos[0].opciones.find((o) => o.producto_id === 200)
    expect(comboOpt?.agotado_hoy).toBe(true)
    expect(store.etag).toBeNull()

    // Verificar persistencia en Dexie
    expect(putSpy).toHaveBeenCalledWith(
      expect.objectContaining({
        key: 'catalogo_snapshot_v1',
        payload: expect.objectContaining({
          productos: expect.arrayContaining([
            expect.objectContaining({ id: 200, agotado_hoy: true }),
          ]),
        }),
      }),
    )

    // Volver a marcar disponible (incluso si Dexie falla no rompe)
    putSpy.mockRejectedValueOnce(new Error('idb error'))
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { id: 200, agotado_hoy: false } }), { status: 200 }),
    )
    expect(await store.toggleAgotadoHoy(200, false)).toBe(true)
    expect(store.snapshot?.productos.find((p) => p.id === 200)?.agotado_hoy).toBe(false)
    expect(
      store.snapshot?.productos
        .find((p) => p.id === 600)
        ?.combo_grupos[0].opciones.find((o) => o.producto_id === 200)?.agotado_hoy,
    ).toBe(false)
    putSpy.mockRestore()

    // Error HTTP API (403)
    fetchSpy.mockResolvedValueOnce(
      new Response(JSON.stringify({ detail: 'Permiso denegado' }), { status: 403 }),
    )
    expect(await store.toggleAgotadoHoy(100, true)).toBe(false)
    expect(store.error).toBe('Permiso denegado')

    // Error de red
    fetchSpy.mockRejectedValueOnce(new Error('network down'))
    expect(await store.toggleAgotadoHoy(100, true)).toBe(false)
    expect(store.error).toContain('No fue posible actualizar')
  })

  it('fuerza cambio automático de pestaña cuando cambia catalogo_version o menu_vigente_ids (TKT-055 A3)', async () => {
    const { createPinia, setActivePinia } = await import('pinia')
    const { vi } = await import('vitest')
    const { useAuthStore } = await import('./auth')
    const { useCatalogoStore } = await import('./catalogo')

    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'tok-a3'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }

    const store = useCatalogoStore()
    store.iniciarReloj()

    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            ...snapshotFixture,
            catalogo_version: 1,
            menu_vigente_ids: [10],
            override_activo: false,
          },
        }),
        { status: 200, headers: { ETag: 'W/"v1"' } },
      ),
    )

    expect(await store.sincronizarCatalogo()).toBe(true)
    await store.inicializarMenuPorTurno()
    expect(store.menuSeleccionadoId).toBe(10)
    expect(store.catalogoVersion).toBe(1)
    expect(store.menuVigenteIds).toEqual([10])

    // Usuario cambia manualmente a menú 20 (simula menuInicializado = true)
    store.seleccionarMenu(20)
    expect(store.menuSeleccionadoId).toBe(20)

    // Backend sube versión y cambia menu_vigente_ids (ej. override manual o cambio de horario)
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            ...snapshotFixture,
            catalogo_version: 2,
            menu_vigente_ids: [20],
            override_activo: true,
          },
        }),
        { status: 200, headers: { ETag: 'W/"v2"' } },
      ),
    )
    expect(await store.sincronizarCatalogo()).toBe(true)
    expect(store.catalogoVersion).toBe(2)
    expect(store.overrideActivo).toBe(true)
    expect(store.menuIdsVigentes).toEqual([20])
    expect(store.menuSeleccionadoId).toBe(20)

    // Ahora cambia de vuelta a 10 → fuerza cambio automático sin quedar congelado
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            ...snapshotFixture,
            catalogo_version: 3,
            menu_vigente_ids: [10],
            override_activo: false,
          },
        }),
        { status: 200, headers: { ETag: 'W/"v3"' } },
      ),
    )
    expect(await store.sincronizarCatalogo()).toBe(true)
    expect(store.catalogoVersion).toBe(3)
    expect(store.overrideActivo).toBe(false)
    expect(store.menuSeleccionadoId).toBe(10)

    store.detenerReloj()
  })
})
