// @vitest-environment jsdom
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { describe, expect, it, vi } from 'vitest'
import { useOrdenesStore, type OrdenDetalle } from '../stores/ordenes'
import OrdenesView from './OrdenesView.vue'

describe('OrdenesView', () => {
  it('muestra los extras de cada platillo además de sus notas', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useOrdenesStore(), 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    const wrapper = shallowMount(OrdenesView, { global: { plugins: [pinia] } })

    useOrdenesStore().ordenes = [
      {
        id: 1,
        folio: 'ORD-1',
        total_mxn: '45.00',
        estado: { codigo: 'ABIERTA', nombre: 'Abierta' },
        pagos: [],
        items: [
          {
            id: 1,
            cantidad: 1,
            nombre_snapshot: 'Taco de Birria',
            subtotal_mxn: '45.00',
            estado: 'activo',
            notas: 'sin cebolla',
            componentes: [],
            modificadores: [{ modificador_id: 7, nombre_snapshot: 'Extra Queso', precio_extra_mxn: '10.00' }],
          },
        ],
      } as unknown as OrdenDetalle,
    ]
    await flushPromises()

    expect(wrapper.text()).toContain('sin cebolla')
    expect(wrapper.text()).toContain('+ Extra Queso')
  })
})
