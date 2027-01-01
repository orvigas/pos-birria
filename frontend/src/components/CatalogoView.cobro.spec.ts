// @vitest-environment jsdom
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { useCatalogoStore } from '../stores/catalogo'
import { useOrdenesStore, type OrdenDetalle } from '../stores/ordenes'
import AvisoCambio from './AvisoCambio.vue'
import CatalogoView from './CatalogoView.vue'
import CobroEfectivo from './CobroEfectivo.vue'
import MetodosPago from './MetodosPago.vue'

const TACO = {
  producto_id: 1,
  nombre: 'Taco',
  menu_id: 1,
  menu_nombre: 'Birria',
  cantidad: 1,
  precio_unitario_mxn: '30.00',
  modificador_ids: [],
  modificadores_nombres: [],
  opciones_combo: [],
}

async function montar(requiereMesa = false) {
  vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
  const pinia = createPinia()
  setActivePinia(pinia)
  const catalogo = useCatalogoStore()
  vi.spyOn(catalogo, 'hidratarDesdeDexie').mockResolvedValue(undefined as never)
  vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(undefined as never)
  vi.spyOn(catalogo, 'inicializarMenuPorTurno').mockResolvedValue(undefined as never)
  vi.spyOn(catalogo, 'iniciarReloj').mockImplementation(() => {})
  const ordenes = useOrdenesStore()
  vi.spyOn(ordenes, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
  vi.spyOn(ordenes, 'sincronizarCatalogosPos').mockResolvedValue(undefined as never)
  const enviar = vi
    .spyOn(ordenes, 'enviarOrden')
    .mockResolvedValue({ encoladaOffline: false, orden: { folio: 'ORD-1', total_mxn: '30.00' } as OrdenDetalle })
  ordenes.catalogos = {
    canales_venta: [{ id: 1, codigo: 'X', nombre: 'Canal', requiere_mesa: requiereMesa }],
    mesas: [{ id: 1, nombre: 'Mesa 1' }],
    metodos_pago: [
      { id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', requiere_referencia: false, es_efectivo: true },
      { id: 2, codigo: 'TARJETA', nombre: 'Tarjeta', requiere_referencia: false, es_efectivo: false },
    ],
    motivos_cancelacion: [],
    estados_orden: [],
  } as never
  ordenes.canalVentaId = 1
  const wrapper = shallowMount(CatalogoView, {
    global: { plugins: [pinia], stubs: { CobroEfectivo: false, MetodosPago: false, AvisoCambio: false } },
  })
  await flushPromises()
  const barra = () => wrapper.get('[data-testid="barra-cobro"]')
  const boton = (texto: string) => wrapper.findAll('button').find((b) => b.text().trim() === texto)!
  const comanda = () => wrapper.get('[data-testid="comanda"]')
  return { wrapper, ordenes, enviar, barra, boton, comanda }
}

async function cobrar(ctx: Awaited<ReturnType<typeof montar>>, billete?: string, metodo?: string) {
  ctx.ordenes.agregarAlCarrito(TACO)
  await flushPromises()
  await ctx.boton('Cobrar Ahora').trigger('click')
  if (billete) await ctx.wrapper.findComponent(CobroEfectivo).findAll('button').find((b) => b.text() === billete)!.trigger('click')
  if (metodo) await ctx.wrapper.findComponent(MetodosPago).findAll('button').find((b) => b.text() === metodo)!.trigger('click')
  await ctx.boton('Cobrar e Imprimir').trigger('click')
  await flushPromises()
}

describe('CatalogoView: cobro rápido (TKT-065)', () => {
  afterEach(() => vi.restoreAllMocks())

  it('la barra muestra artículos y total, y el total abre la comanda', async () => {
    const { ordenes, barra, comanda } = await montar()
    const cobrarBarra = () => barra().get('[data-testid="barra-cobrar"]')
    expect(cobrarBarra().attributes('disabled')).toBeDefined()
    ordenes.agregarAlCarrito({ ...TACO, cantidad: 3 })
    await flushPromises()
    expect(barra().text()).toContain('3 art.')
    expect(barra().text()).toContain('$90.00')
    expect(comanda().classes()).toContain('max-lg:hidden')
    await barra().get('[data-testid="barra-comanda"]').trigger('click')
    expect(comanda().classes()).not.toContain('max-lg:hidden')
  })

  it('en un canal con mesa sin elegir, «Cobrar» abre la comanda', async () => {
    const { wrapper, ordenes, barra, comanda } = await montar(true)
    ordenes.agregarAlCarrito(TACO)
    await flushPromises()
    await barra().get('[data-testid="barra-cobrar"]').trigger('click')
    expect(comanda().classes()).not.toContain('max-lg:hidden')
    expect(wrapper.text()).not.toContain('Cobro de Orden')
  })

  it('un billete llena lo recibido y el cambio queda a la vista hasta la siguiente venta', async () => {
    const ctx = await montar()
    await cobrar(ctx, '$500')
    expect(ctx.enviar).toHaveBeenCalledWith([
      expect.objectContaining({ metodo_pago_id: 1, monto_mxn: '30.00', monto_recibido_mxn: '500.00' }),
    ])
    expect(ctx.wrapper.findComponent(AvisoCambio).text()).toContain('$470.00')
    ctx.ordenes.limpiarCarrito()
    await flushPromises()
    ctx.ordenes.agregarAlCarrito(TACO)
    await flushPromises()
    expect(ctx.wrapper.findComponent(AvisoCambio).exists()).toBe(false)
  })

  it('al cambiar a tarjeta no arrastra el billete ni muestra cambio', async () => {
    const ctx = await montar()
    await cobrar(ctx, '$500', 'Tarjeta')
    expect(ctx.enviar).toHaveBeenCalledWith([
      expect.objectContaining({ metodo_pago_id: 2, monto_mxn: '30.00', monto_recibido_mxn: '30.00' }),
    ])
    expect(ctx.wrapper.findComponent(AvisoCambio).exists()).toBe(false)
  })

  it('sin pago mixto no pide «Monto aplicado»', async () => {
    const { wrapper, ordenes, boton } = await montar()
    ordenes.agregarAlCarrito(TACO)
    await flushPromises()
    await boton('Cobrar Ahora').trigger('click')
    expect(wrapper.find('input[placeholder="Monto aplicado"]').exists()).toBe(false)
  })
})
