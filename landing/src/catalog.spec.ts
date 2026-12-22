import { describe, expect, it } from 'vitest'
import { formatearDias, imagenFallbackProducto, type PublicProducto } from './catalog'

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
})
