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
    expect(imagenFallbackProducto(base)).toBe('/img/quesabirria.jpg')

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
