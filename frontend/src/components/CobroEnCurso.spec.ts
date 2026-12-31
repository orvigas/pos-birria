// @vitest-environment jsdom
import { flushPromises, shallowMount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useCatalogoStore } from '../stores/catalogo'
import { useOrdenesStore, type OrdenDetalle } from '../stores/ordenes'
import { useSystemStore } from '../stores/system'
import CatalogoView from './CatalogoView.vue'
import OrdenesView from './OrdenesView.vue'

function preparar() {
  vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
  const pinia = createPinia()
  setActivePinia(pinia)
  const ordenes = useOrdenesStore()
  vi.spyOn(ordenes, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
  vi.spyOn(ordenes, 'sincronizarCatalogosPos').mockResolvedValue(undefined as never)
  return { pinia, ordenes }
}

function boton(wrapper: VueWrapper, texto: string) {
  const encontrado = wrapper.findAll('button').find((b) => b.text().trim() === texto)
  if (!encontrado) throw new Error(`No hay botón «${texto}»`)
  return encontrado
}

describe('modal de cobro durante el envío', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('Catálogo: muestra «Cobrando…», bloquea Cancelar y marca el cobro como abierto', async () => {
    const { pinia, ordenes } = preparar()
    const catalogo = useCatalogoStore()
    vi.spyOn(catalogo, 'hidratarDesdeDexie').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'inicializarMenuPorTurno').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'iniciarReloj').mockImplementation(() => {})
    const wrapper = shallowMount(CatalogoView, { global: { plugins: [pinia] } })
    ordenes.agregarAlCarrito({
      producto_id: 1,
      nombre: 'Taco',
      menu_id: 1,
      menu_nombre: 'Birria',
      cantidad: 1,
      precio_unitario_mxn: '30.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    await flushPromises()

    await boton(wrapper, 'Cobrar Ahora').trigger('click')
    expect(useSystemStore().cobroAbierto).toBe(true)

    ordenes.loading = true
    await flushPromises()

    expect(boton(wrapper, 'Cobrando…').attributes('disabled')).toBeDefined()
    expect(boton(wrapper, 'Cancelar').attributes('disabled')).toBeDefined()

    wrapper.unmount()
    expect(useSystemStore().cobroAbierto).toBe(false)
  })

  it('Órdenes: muestra «Cobrando…», bloquea Cancelar y marca el cobro como abierto', async () => {
    const { pinia, ordenes } = preparar()
    const wrapper = shallowMount(OrdenesView, { global: { plugins: [pinia] } })
    ordenes.ordenes = [
      { id: 1, folio: 'ORD-1', total_mxn: '45.00', estado: { codigo: 'ABIERTA', nombre: 'Abierta' }, pagos: [], items: [] } as unknown as OrdenDetalle,
    ]
    await flushPromises()

    await boton(wrapper, 'Cobrar').trigger('click')
    expect(useSystemStore().cobroAbierto).toBe(true)

    ordenes.loading = true
    await flushPromises()

    expect(boton(wrapper, 'Cobrando…').attributes('disabled')).toBeDefined()
    expect(boton(wrapper, 'Cancelar').attributes('disabled')).toBeDefined()
  })
})
