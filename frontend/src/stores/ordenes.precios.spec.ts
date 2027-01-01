import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { nextTick } from 'vue'
import * as api from '../services/api'
import { useAuthStore } from './auth'
import { useCatalogoStore, type CatalogoSnapshot } from './catalogo'
import { useOrdenesStore } from './ordenes'

function snapshot(extraBirria: string, precioCombo = '80.00'): CatalogoSnapshot {
  const opciones = [{ producto_id: 17, nombre: 'Molote de Birria', precio_extra_mxn: extraBirria, activo: true }]
  return {
    menus: [{ id: 2, nombre: 'Molotes', productos: [{ producto_id: 25, precio_menu_mxn: null }] }],
    modificadores: [],
    productos: [
      {
        id: 25,
        precio_base_mxn: precioCombo,
        combo_grupos: [{ id: 1, nombre: 'Elige 2 Molotes', cantidad_requerida: 2, opciones }],
      },
    ],
  } as unknown as CatalogoSnapshot
}

const COMBO_EN_CARRITO = {
  producto_id: 25,
  nombre: 'Antojo',
  menu_id: 2,
  cantidad: 1,
  precio_unitario_mxn: '80.00',
  modificador_ids: [],
  modificadores_nombres: [],
  opciones_combo: [
    { grupo_id: 1, producto_id: 17, nombre: 'Molote de Birria', precio_extra_mxn: '0.00' },
    { grupo_id: 1, producto_id: 17, nombre: 'Molote de Birria', precio_extra_mxn: '0.00' },
  ],
}

describe('precios de la comanda al cambiar el catálogo', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.usuario = { id: 1, nombre: 'C', email: 'c@t.com', activo: true, roles: ['cajero'], permisos: ['pos.ordenes.crear'] }
  })

  it('actualiza el precio de la comanda y avisa', async () => {
    const catalogo = useCatalogoStore()
    const ordenes = useOrdenesStore()
    catalogo.snapshot = snapshot('0.00')
    await nextTick()
    ordenes.agregarAlCarrito(structuredClone(COMBO_EN_CARRITO))
    await nextTick()
    expect(ordenes.avisoPrecios).toBeNull()

    catalogo.snapshot = snapshot('5.00')
    await nextTick()

    expect(ordenes.carrito[0]?.precio_unitario_mxn).toBe('90.00')
    expect(ordenes.carrito[0]?.opciones_combo[0]?.precio_extra_mxn).toBe('5.00')
    expect(ordenes.totalesCarrito.totalCentavos).toBe(9000)
    expect(ordenes.avisoPrecios).toContain('Antojo')
  })

  it('corrige también una comanda recuperada con el precio anterior', async () => {
    const catalogo = useCatalogoStore()
    const ordenes = useOrdenesStore()
    catalogo.snapshot = snapshot('5.00')
    await nextTick()
    ordenes.agregarAlCarrito(structuredClone(COMBO_EN_CARRITO))
    await nextTick()

    expect(ordenes.carrito[0]?.precio_unitario_mxn).toBe('90.00')
  })

  it('no toca productos de precio libre ni líneas que ya no están en el catálogo', async () => {
    const catalogo = useCatalogoStore()
    const ordenes = useOrdenesStore()
    ordenes.agregarAlCarrito({ ...structuredClone(COMBO_EN_CARRITO), precio_unitario_custom_mxn: '70.00', precio_unitario_mxn: '70.00' })
    ordenes.agregarAlCarrito({ ...structuredClone(COMBO_EN_CARRITO), producto_id: 999, precio_unitario_mxn: '12.00' })
    catalogo.snapshot = snapshot('5.00')
    await nextTick()

    expect(ordenes.carrito.map((i) => i.precio_unitario_mxn)).toEqual(['70.00', '12.00'])
    expect(ordenes.avisoPrecios).toBeNull()
  })

  it('el aviso se borra al vaciar la comanda', async () => {
    const catalogo = useCatalogoStore()
    const ordenes = useOrdenesStore()
    ordenes.agregarAlCarrito(structuredClone(COMBO_EN_CARRITO))
    catalogo.snapshot = snapshot('5.00')
    await nextTick()
    ordenes.limpiarCarrito()

    expect(ordenes.avisoPrecios).toBeNull()
  })

  it('si el servidor rechaza el monto, vuelve a sincronizar el catálogo', async () => {
    const catalogo = useCatalogoStore()
    const ordenes = useOrdenesStore()
    const sincronizar = vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(true)
    vi.spyOn(api, 'apiFetch').mockRejectedValue(
      new api.ApiError(422, 'Pago insuficiente', { error_code: 'PAGO_INSUFICIENTE', detail: 'No cubre el total.' }),
    )
    ordenes.canalVentaId = 1
    ordenes.agregarAlCarrito(structuredClone(COMBO_EN_CARRITO))

    await expect(ordenes.enviarOrden([{ metodo_pago_id: 1, monto_mxn: '80.00', monto_recibido_mxn: '80.00' }])).rejects.toThrow()

    expect(sincronizar).toHaveBeenCalled()
  })
})
