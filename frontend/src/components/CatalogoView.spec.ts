// @vitest-environment jsdom
import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { describe, expect, it, vi } from 'vitest'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore, type SyncProducto } from '../stores/catalogo'
import { useOrdenesStore } from '../stores/ordenes'
import CatalogoView from './CatalogoView.vue'

describe('CatalogoView — modal de combos', () => {
  const comboMolotes: SyncProducto = {
    id: 25,
    sku: null,
    nombre: 'Antojo Entre Semana: 2 Molotes + Bebida',
    descripcion: '2 molotes + 1 agua fresca 1/2 litro',
    tipo: 'combo',
    precio_base_mxn: '80.00',
    tasa_iva: '0.0000',
    agotado_hoy: false,
    categoria_ids: [],
    modificador_ids: [],
    combo_items: [],
    combo_grupos: [
      {
        id: 1,
        nombre: 'Elige 2 Molotes',
        cantidad_requerida: 2,
        orden_display: 1,
        opciones: [
          { producto_id: 17, nombre: 'Molote de Birria', precio_extra_mxn: '0.00', activo: true, agotado_hoy: false },
          { producto_id: 18, nombre: 'Molote Combinado', precio_extra_mxn: '5.00', activo: true, agotado_hoy: false },
        ],
      },
      {
        id: 2,
        nombre: 'Elige 1 Bebida (Agua fresca 1/2 litro)',
        cantidad_requerida: 1,
        orden_display: 2,
        opciones: [
          { producto_id: 19, nombre: 'Agua Fresca 1/2 Litro', precio_extra_mxn: '0.00', activo: true, agotado_hoy: false },
        ],
      },
    ],
  }

  function setupWrapper() {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    vi.spyOn(auth, 'hasPermission').mockReturnValue(false)
    const catalogo = useCatalogoStore()
    vi.spyOn(catalogo, 'hidratarDesdeDexie').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'inicializarMenuPorTurno').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'iniciarReloj').mockImplementation(() => {})
    vi.spyOn(catalogo, 'detenerReloj').mockImplementation(() => {})
    catalogo.snapshot = {
      mode: 'full',
      sync_version: 1,
      synced_at: '2026-12-30T12:00:00Z',
      menus: [
        {
          id: 2,
          nombre: 'Menú Molotes',
          descripcion: null,
          productos: [
            { producto_id: 25, precio_menu_mxn: null, orden_display: 1, activo: true },
          ],
        },
      ],
      horarios: [],
      categorias: [],
      productos: [comboMolotes],
      modificadores: [],
    }
    const ordenes = useOrdenesStore()
    vi.spyOn(ordenes, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    vi.spyOn(ordenes, 'sincronizarCatalogosPos').mockResolvedValue(undefined as never)
    const agregarSpy = vi.spyOn(ordenes, 'agregarAlCarrito')

    const wrapper = shallowMount(CatalogoView, { global: { plugins: [pinia] } })
    return { wrapper, agregarSpy }
  }

  it('muestra error dentro del modal si falta seleccionar opciones, muestra precio extra y badge ×2 al repetir', async () => {
    const { wrapper, agregarSpy } = setupWrapper()

    // Abrir modal del combo
    const comboBtn = wrapper.findAll('button').find((b) => b.text().includes('Antojo Entre Semana'))!
    await comboBtn.trigger('click')

    // Debe mostrar precio extra y hint de repetir sabores
    const modal = wrapper.find('[role="dialog"]')
    expect(modal.exists()).toBe(true)
    expect(modal.text()).toContain('+$5.00')
    expect(modal.text()).toContain('Puedes repetir sabores')

    // Seleccionar solo 1 molote y presionar Agregar -> error DENTRO del modal
    const birriaBtn = modal.findAll('button').find((b) => b.text().includes('Molote de Birria'))!
    await birriaBtn.trigger('click')
    const agregarBtn = modal.findAll('button').find((b) => b.text().trim() === 'Agregar')!
    await agregarBtn.trigger('click')

    expect(agregarSpy).not.toHaveBeenCalled()
    expect(modal.find('[role="alert"]').exists()).toBe(true)
    expect(modal.find('[role="alert"]').text()).toContain('Elige 2 Molotes')

    // Repetir el mismo molote -> badge ×2
    await birriaBtn.trigger('click')
    expect(birriaBtn.text()).toContain('×2')

    // Falta bebida
    await agregarBtn.trigger('click')
    expect(agregarSpy).not.toHaveBeenCalled()
    expect(modal.find('[role="alert"]').text()).toContain('Bebida')

    // Elegir bebida y agregar
    const bebidaBtn = modal.findAll('button').find((b) => b.text().includes('Agua Fresca 1/2 Litro'))!
    await bebidaBtn.trigger('click')
    await agregarBtn.trigger('click')

    expect(agregarSpy).toHaveBeenCalledOnce()
    expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
  })
})
