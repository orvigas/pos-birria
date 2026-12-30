import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import CajaResumenBarra from './CajaResumenBarra.vue'
import { useCajaStore } from '../stores/caja'
import { useOrdenesStore } from '../stores/ordenes'

describe('CajaResumenBarra', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('no se renderiza si no hay turno activo', () => {
    const wrapper = mount(CajaResumenBarra)
    expect(wrapper.find('[data-testid="caja-resumen-barra"]').exists()).toBe(false)
  })

  it('muestra ventas en efectivo, entradas, retiros, efectivo esperado y badge offline solo cuando hay pendientes', () => {
    const caja = useCajaStore()
    const ordenes = useOrdenesStore()

    caja.turnoActivo = {
      id: 1,
      terminal_id: 1,
      horario_id: 1,
      estado: 'abierto',
      fondo_inicial_mxn: '500.00',
      efectivo_contado_cierre_mxn: null,
      abierto_en: '2026-12-30T08:00:00Z',
      cerrado_en: null,
      notas: null,
      resumen: {
        fondo_inicial_mxn: '500.00',
        ventas_efectivo_mxn: '350.00',
        ventas_tarjeta_mxn: '100.00',
        ventas_transferencia_mxn: '200.00',
        propinas_efectivo_mxn: '30.00',
        total_entradas_mxn: '50.00',
        total_retiros_mxn: '80.00',
        efectivo_esperado_mxn: '820.00',
        efectivo_contado_cierre_mxn: null,
        diferencia_mxn: null,
      },
      movimientos: [],
    }

    const wrapperSinOffline = mount(CajaResumenBarra)
    expect(wrapperSinOffline.text()).toContain('+$350.00')
    expect(wrapperSinOffline.text()).toContain('+$50.00')
    expect(wrapperSinOffline.text()).toContain('-$80.00')
    expect(wrapperSinOffline.text()).toContain('$820.00')
    expect(wrapperSinOffline.find('[data-testid="badge-pendientes-offline"]').exists()).toBe(false)

    ordenes.pendientes = [
      {
        clientUuid: 'uuid-1',
        payload: {},
        createdAt: '2026-12-30T09:00:00Z',
        attempts: 0,
      },
    ]

    const wrapperConOffline = mount(CajaResumenBarra)
    expect(wrapperConOffline.find('[data-testid="badge-pendientes-offline"]').text()).toContain(
      'Pendientes offline (1)',
    )
  })
})
