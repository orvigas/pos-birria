// @vitest-environment jsdom
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { describe, expect, it, vi, beforeEach } from 'vitest'
import * as printer from '../services/printer'
import { useOrdenesStore, type OrdenDetalle } from '../stores/ordenes'
import OrdenesView from './OrdenesView.vue'

describe('OrdenesView', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    localStorage.clear()
  })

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

  it('TKT-057: muestra USB Autorizada (lista) en modo auto aunque BLE tenga prioridad', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    vi.spyOn(printer, 'isWebUsbSupported').mockReturnValue(true)
    vi.spyOn(printer, 'detectarImpresoraDisponible').mockResolvedValue({
      method: 'bluetooth',
      label: 'Auto: BLE conectada (BT-58)',
      ready: true,
    })
    vi.spyOn(printer, 'getWebUsbAuthorizedStatus').mockResolvedValue({
      supported: true,
      authorized: true,
      deviceCount: 1,
      deviceName: 'POS-58 USB',
    })
    vi.spyOn(printer, 'getWebSerialPrinterStatus').mockResolvedValue({
      supported: true,
      authorized: false,
      portCount: 0,
    })

    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useOrdenesStore(), 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    const wrapper = shallowMount(OrdenesView, { global: { plugins: [pinia] } })
    await flushPromises()

    // Abrir panel de impresora
    const printerBtn = wrapper.findAll('button').find((b) => b.text().includes('Auto: BLE conectada (BT-58)'))
    expect(printerBtn).toBeTruthy()
    await printerBtn!.trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Detección activa: Auto: BLE conectada (BT-58)')
    expect(wrapper.text()).toContain('Autorizada (lista) · POS-58 USB')
  })
})
