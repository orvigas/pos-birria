import { describe, expect, it } from 'vitest'
import {
  filtrarProductosCatalogo,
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
      id: 10,
      nombre: 'Menú Birria',
      descripcion: null,
      productos: [
        { producto_id: 100, precio_menu_mxn: null, orden_display: 1, activo: true },
        { producto_id: 200, precio_menu_mxn: '35.00', orden_display: 2, activo: true },
      ],
    },
    {
      id: 20,
      nombre: 'Menú Molotes',
      descripcion: null,
      productos: [
        { producto_id: 200, precio_menu_mxn: '38.00', orden_display: 1, activo: true },
      ],
    },
  ],
  categorias: [
    { id: 1, nombre: 'Alimentos', orden_display: 1 },
    { id: 2, nombre: 'Bebidas', orden_display: 2 },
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
      categoria_ids: [2],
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

  it('aplica precio_menu_mxn override y filtra por categoría', () => {
    const enMolotes = filtrarProductosCatalogo(snapshotFixture, [20], 2, '')
    expect(enMolotes).toHaveLength(1)
    expect(enMolotes[0].nombre).toBe('Agua 1L')
    expect(enMolotes[0].precio_efectivo_mxn).toBe('38.00')
  })
})
