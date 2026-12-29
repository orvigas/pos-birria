import { describe, expect, it } from 'vitest'
import {
  cargarCatalogoPublico,
  formatearDias,
  imagenFallbackProducto,
  mensajeEstadoServicio,
  resolverMenuInicialId,
  servicioCerradoHoy,
  type PublicEstadoServicio,
  type PublicProducto,
} from './catalog'

describe('landing catalog helpers', () => {
  it('formatea días ISO ordenados en español', () => {
    expect(formatearDias([7, 6])).toBe('Sáb, Dom')
    expect(formatearDias([2, 3, 4, 5])).toBe('Mar, Mié, Jue, Vie')
  })

  it('usa imagen_principal cuando existe y fallback coherente cuando no', () => {
    const base: PublicProducto = {
      id: 1,
      sku: null,
      nombre: 'Orden de Quesabirrias',
      descripcion: null,
      tipo: 'simple',
      precio_mxn: '95.00',
      categorias: [],
      modificadores: [],
      combo_items: [],
      combo_grupos: [],
      imagen_principal: null,
      imagenes: [],
    }
    expect(imagenFallbackProducto(base)).toBe('/img/quesabirria.webp')
    expect(imagenFallbackProducto({ ...base, nombre: 'Orden de Taco Dorado' })).toBe('/img/tacos-dorados.webp')
    expect(imagenFallbackProducto({ ...base, nombre: 'Tacos Dorados de Birria' })).toBe('/img/tacos-dorados.webp')
    expect(imagenFallbackProducto({ ...base, nombre: 'Taco de Birria' })).toBe('/img/tacos.webp')
    expect(imagenFallbackProducto({ ...base, nombre: 'Tostada de Birria' })).toBe('/img/tostadas.webp')
    expect(imagenFallbackProducto({ ...base, nombre: 'Pozole Rojo Grande' })).toBe('/img/pozole.webp')
    expect(imagenFallbackProducto({ ...base, nombre: 'Molote de Papa con Queso' })).toBe('/img/molotes.webp')
    expect(imagenFallbackProducto({ ...base, nombre: 'Consomé de Birria' })).toBe('/img/consome-grande.jpg')
    expect(imagenFallbackProducto({ ...base, nombre: 'Agua de Horchata' })).toBe('/img/bebidas-aguas-frescas-refrescos.jpg')
    expect(imagenFallbackProducto({ ...base, nombre: 'Plato de Birria' })).toBe('/img/birria.webp')

    const withImg: PublicProducto = {
      ...base,
      imagen_principal: {
        id: 10,
        url: '/media/productos/2026/12/custom.webp',
        texto_alternativo: 'Foto real',
        es_principal: true,
        orden_display: 0,
      },
    }
    expect(imagenFallbackProducto(withImg)).toBe('/media/productos/2026/12/custom.webp')
  })

  it('interpreta estado_servicio para cierre anticipado, día cerrado, horario especial y normal', () => {
    const normal: PublicEstadoServicio = {
      fecha: '2026-06-15',
      tipo: 'normal',
      acepta_pedidos: true,
      motivo: null,
      mensaje_publico: null,
      hora_inicio: null,
      hora_fin: null,
    }
    expect(servicioCerradoHoy(normal)).toBe(false)
    expect(mensajeEstadoServicio(normal)).toBeNull()

    const anticipado: PublicEstadoServicio = {
      fecha: '2026-06-15',
      tipo: 'cierre_anticipado',
      acepta_pedidos: false,
      motivo: 'sin_producto',
      mensaje_publico: 'Se terminó la birria por hoy.',
      hora_inicio: null,
      hora_fin: null,
    }
    expect(servicioCerradoHoy(anticipado)).toBe(true)
    expect(mensajeEstadoServicio(anticipado)).toBe('Se terminó la birria por hoy.')

    const cerrado: PublicEstadoServicio = {
      fecha: '2026-06-15',
      tipo: 'cerrado',
      acepta_pedidos: false,
      motivo: 'festivo',
      mensaje_publico: null,
      hora_inicio: null,
      hora_fin: null,
    }
    expect(servicioCerradoHoy(cerrado)).toBe(true)
    expect(mensajeEstadoServicio(cerrado)).toContain('no tenemos servicio')

    const especial: PublicEstadoServicio = {
      fecha: '2026-06-15',
      tipo: 'horario_especial',
      acepta_pedidos: true,
      motivo: 'evento',
      mensaje_publico: null,
      hora_inicio: '10:00',
      hora_fin: '14:00',
    }
    expect(servicioCerradoHoy(especial)).toBe(false)
    expect(mensajeEstadoServicio(especial)).toContain('10:00 a 14:00')
    expect(typeof cargarCatalogoPublico).toBe('function')
  })

  it('selecciona el menú vigente según menu_vigente_ids con fallback al primer menú', () => {
    const menus = [
      { id: 1, nombre: 'Birria', descripcion: null, orden_display: 1, horarios: [], productos: [] },
      { id: 2, nombre: 'Molotes', descripcion: null, orden_display: 2, horarios: [], productos: [] },
    ]
    expect(resolverMenuInicialId({ menus, promociones: [], menu_vigente_ids: [2] })).toBe(2)
    expect(resolverMenuInicialId({ menus, promociones: [], menu_vigente_ids: [99] })).toBe(1)
    expect(resolverMenuInicialId({ menus, promociones: [], menu_vigente_ids: [] })).toBe(1)
    expect(resolverMenuInicialId({ menus: [], promociones: [], menu_vigente_ids: [2] })).toBeNull()
  })
})
