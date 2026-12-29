import { createPinia, setActivePinia } from 'pinia'
import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from '../stores/auth'
import CampanasAdminPanel from './CampanasAdminPanel.vue'

describe('CampanasAdminPanel', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    const auth = useAuthStore()
    auth.token = 'test-token'
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('carga campañas y cupones, permite pausar y emitir cupón manual', async () => {
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: [
              {
                id: 1,
                codigo: 'club-bienvenida-agua',
                nombre: 'Club Birriero — Agua Fresca 1/2 L',
                tipo: 'BIENVENIDA_CLUB',
                descripcion: 'Regalo de bienvenida.',
                producto_regalo_id: 19,
                producto_regalo_nombre: 'Agua Fresca 1/2 L',
                producto_regalo_precio_mxn: '25.00',
                consumo_minimo_entre_semana_mxn: '100.00',
                consumo_minimo_fin_semana_mxn: '135.00',
                vigencia_dias_cupon: 10,
                tope_canjes: null,
                canjes_realizados: 2,
                tope_mensual_por_cliente: 1,
                activo: true,
                inicia_en: null,
                termina_en: null,
                metricas: { emitidos: 3, reservados: 0, canjeados: 2 },
              },
            ],
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: [
              {
                id: 10,
                codigo: 'CLUB-AA11',
                estado: 'emitido',
                campana_id: 1,
                campana_nombre: 'Club Birriero — Agua Fresca 1/2 L',
                campana_tipo: 'BIENVENIDA_CLUB',
                producto_regalo_id: 19,
                producto_regalo_nombre: 'Agua Fresca 1/2 L',
                consumo_minimo_mxn: '100.00',
                expira_en: null,
                created_at: '2026-12-29T00:00:00Z',
              },
            ],
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              id: 11,
              codigo: 'CLUB-BB22',
              estado: 'emitido',
              campana_id: 1,
              campana_nombre: 'Club Birriero — Agua Fresca 1/2 L',
              campana_tipo: 'BIENVENIDA_CLUB',
              producto_regalo_id: 19,
              producto_regalo_nombre: 'Agua Fresca 1/2 L',
              consumo_minimo_mxn: '100.00',
              expira_en: null,
              created_at: '2026-12-29T00:05:00Z',
            },
          }),
          { status: 201, headers: { 'Content-Type': 'application/json' } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              id: 1,
              codigo: 'club-bienvenida-agua',
              nombre: 'Club Birriero — Agua Fresca 1/2 L',
              tipo: 'BIENVENIDA_CLUB',
              descripcion: 'Regalo de bienvenida.',
              producto_regalo_id: 19,
              producto_regalo_nombre: 'Agua Fresca 1/2 L',
              producto_regalo_precio_mxn: '25.00',
              consumo_minimo_entre_semana_mxn: '100.00',
              consumo_minimo_fin_semana_mxn: '135.00',
              vigencia_dias_cupon: 10,
              tope_canjes: null,
              canjes_realizados: 2,
              tope_mensual_por_cliente: 1,
              activo: false,
              inicia_en: null,
              termina_en: null,
              metricas: { emitidos: 4, reservados: 0, canjeados: 2 },
            },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
      )

    const wrapper = mount(CampanasAdminPanel)
    await flushPromises()

    expect(wrapper.text()).toContain('Club Birriero — Agua Fresca 1/2 L')
    expect(wrapper.text()).toContain('CLUB-AA11')

    const emitirBtn = wrapper.findAll('button').find((b) => b.text().includes('Emitir cupón manual'))
    expect(emitirBtn).toBeDefined()
    await emitirBtn!.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('CLUB-BB22')

    const pausarBtn = wrapper.findAll('button').find((b) => b.text().includes('Pausar'))
    expect(pausarBtn).toBeDefined()
    await pausarBtn!.trigger('click')
    await flushPromises()
    expect(wrapper.text()).toContain('Pausada')
  })
})
