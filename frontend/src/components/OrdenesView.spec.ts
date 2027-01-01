// @vitest-environment jsdom
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, getActivePinia, setActivePinia } from 'pinia'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import * as printer from '../services/printer'
import { useAuthStore } from '../stores/auth'
import { useCajaStore } from '../stores/caja'
import { useOrdenesStore, type OrdenDetalle } from '../stores/ordenes'
import OrdenesView from './OrdenesView.vue'
import { useCatalogoStore } from '../stores/catalogo'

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

  it('TKT-060: recarga las órdenes cuando el turno activo llega después de montar', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useOrdenesStore()
    vi.spyOn(store, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    const cargar = vi.spyOn(store, 'cargarOrdenes').mockResolvedValue(undefined)
    shallowMount(OrdenesView, { global: { plugins: [pinia] } })
    await flushPromises()

    useCajaStore().turnoActivo = { id: 7 } as never
    await flushPromises()

    expect(cargar).toHaveBeenCalledWith(7)
  })

  describe('TKT-059: cola de ventas offline', () => {
    const pendientes = [
      {
        clientUuid: 'ok',
        payload: { pagos: [{ monto_mxn: '50.00' }, { monto_mxn: '20.50' }] },
        createdAt: '2026-12-30T18:30:00.000Z',
        attempts: 1,
        lastError: 'Failed to fetch',
        rechazada: false,
      },
      {
        clientUuid: 'mala',
        payload: {},
        createdAt: '2026-12-30T19:45:00.000Z',
        attempts: 2,
        lastError: 'El precio cambió',
        rechazada: true,
        totalCentavos: 9000,
      },
    ]

    async function montar(permisos: string[] = []) {
      vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
      const pinia = createPinia()
      setActivePinia(pinia)
      useAuthStore().usuario = { id: 1, nombre: 'U', email: 'u@test.com', activo: true, roles: [], permisos }
      const store = useOrdenesStore()
      vi.spyOn(store, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
      const wrapper = shallowMount(OrdenesView, { global: { plugins: [pinia], stubs: { teleport: true } } })
      store.pendientes = structuredClone(pendientes)
      await flushPromises()
      return { wrapper, store }
    }

    const boton = (wrapper: Awaited<ReturnType<typeof montar>>['wrapper'], texto: string) =>
      wrapper.findAll('button').find((b) => b.text() === texto)

    it('lista hora, total y error, y ofrece Descartar solo en las rechazadas', async () => {
      const { wrapper } = await montar()
      const filas = wrapper.findAll('[data-testid="venta-pendiente"]')
      const hora = (iso: string) => new Date(iso).toLocaleString('es-MX', { dateStyle: 'short', timeStyle: 'short' })

      expect(filas).toHaveLength(2)
      expect(filas[0]!.text()).toContain(hora(pendientes[0]!.createdAt))
      expect(filas[0]!.text()).toContain('$70.50')
      expect(filas[0]!.text()).toContain('Failed to fetch')
      expect(filas[0]!.text()).not.toContain('Descartar')
      expect(filas[1]!.text()).toContain('$90.00')
      expect(filas[1]!.text()).toContain('El precio cambió')
      expect(filas[1]!.text()).toContain('Descartar')
    })

    it('muestra "Total no disponible" si la venta antigua no trae pagos', async () => {
      const { wrapper, store } = await montar()
      store.pendientes = [{ clientUuid: 'x', payload: {}, createdAt: '2026-12-30T19:45:00.000Z', attempts: 0 }]
      await flushPromises()

      expect(wrapper.find('[data-testid="venta-pendiente"]').text()).toContain('Total no disponible')
    })

    it.each([
      [0, 2, 'Quedan 2 venta(s) pendiente(s) sin sincronizar.'],
      [1, 1, 'Se sincronizaron 1 venta(s) offline. Quedan 1 venta(s) pendiente(s) sin sincronizar.'],
      [2, 0, 'Se sincronizaron 2 venta(s) offline.'],
      [0, 0, 'No hay ventas pendientes por sincronizar.'],
    ])('con %i sincronizadas y %i restantes avisa correctamente', async (sincronizadas, restantes, aviso) => {
      const { wrapper, store } = await montar()
      vi.spyOn(store, 'cargarOrdenes').mockResolvedValue(undefined)
      vi.spyOn(store, 'sincronizarPendientes').mockImplementation(async () => {
        store.pendientes = structuredClone(pendientes).slice(0, restantes)
        return sincronizadas
      })

      await wrapper.findAll('button').find((b) => b.text().startsWith('Sync offline'))!.trigger('click')
      await flushPromises()

      expect(wrapper.text()).toContain(aviso)
    })

    it('lista lo vendido y los pagos en la fila y en el modal de descarte', async () => {
      const { wrapper, store } = await montar()
      useCatalogoStore().snapshot = { productos: [{ id: 17, nombre: 'Molote de Birria' }] } as never
      store.catalogos.metodos_pago = [
        { id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', es_efectivo: true, requiere_referencia: false },
      ]
      store.pendientes = [
        {
          ...pendientes[1]!,
          payload: {
            items: [
              { producto_id: 17, cantidad: 3 },
              { producto_id: 99, cantidad: 1 },
              { producto_id: 5, cantidad: 2, nombre_custom: 'Pedido especial' },
            ],
            pagos: [
              { metodo_pago_id: 1, monto_mxn: '60.00' },
              { metodo_pago_id: 8, monto_mxn: '30.00' },
            ],
          },
        },
      ]
      await flushPromises()

      const esperados = ['3 × Molote de Birria', '1 × Producto #99', '2 × Pedido especial', 'Efectivo $60.00', 'Método #8 $30.00']
      const fila = wrapper.find('[data-testid="venta-pendiente"]').text()
      for (const texto of esperados) expect(fila).toContain(texto)

      await boton(wrapper, 'Descartar')!.trigger('click')
      const modal = wrapper.get('[data-testid="descarte-modal"]').text()
      for (const texto of esperados) expect(modal).toContain(texto)
      expect(modal).toContain('Si ya cobraste, primero descarta ésta y después vuelve a capturar la venta en Catálogo.')
      expect(modal).not.toContain('primero vuelve a capturar')
      expect(modal).not.toContain('anótalo en el motivo')
    })

    it('tras descartar deja "Por volver a capturar" hasta que se cierre, aun al cambiar de pestaña', async () => {
      const { wrapper, store } = await montar(['pos.ordenes.cancelar'])
      useCatalogoStore().snapshot = { productos: [{ id: 17, nombre: 'Molote de Birria' }] } as never
      store.catalogos.metodos_pago = [
        { id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', es_efectivo: true, requiere_referencia: false },
      ]
      expect(wrapper.find('[data-testid="por-recapturar"]').exists()).toBe(false)
      store.porRecapturar = [
        {
          ...pendientes[1]!,
          payload: { items: [{ producto_id: 17, cantidad: 3 }], pagos: [{ metodo_pago_id: 1, monto_mxn: '90.00' }] },
        },
      ]
      store.pendientes = []
      await flushPromises()

      const otra = shallowMount(OrdenesView, { global: { plugins: [getActivePinia()!] } })
      await flushPromises()
      for (const vista of [wrapper, otra]) {
        const aviso = vista.get('[data-testid="por-recapturar"]').text()
        expect(aviso).toContain('Por volver a capturar')
        expect(aviso).toContain('3 × Molote de Birria')
        expect(aviso).toContain('Efectivo $90.00')
        expect(aviso).toContain('solo si ya recibiste el dinero')
      }

      await boton(wrapper, 'Entendido')!.trigger('click')
      expect(store.porRecapturar).toEqual([])
      expect(wrapper.find('[data-testid="por-recapturar"]').exists()).toBe(false)
    })

    it('indica que un supervisor puede sincronizar la venta que requiere PIN', async () => {
      const { wrapper, store } = await montar()
      expect(wrapper.text()).not.toContain('Un supervisor puede iniciar sesión')
      store.pendientes = [{ ...pendientes[1]!, errorCode: 'PIN_AUTORIZACION_REQUERIDO' }]
      await flushPromises()
      const texto =
        'No la vuelvas a capturar ni la descartes: pide a un supervisor que inicie sesión en este dispositivo y presione "Sync offline".'

      expect(wrapper.find('[data-testid="venta-pendiente"]').text()).toContain(texto)
      await boton(wrapper, 'Descartar')!.trigger('click')
      const modal = wrapper.get('[data-testid="descarte-modal"]').text()
      expect(modal).toContain(texto)
      expect(modal).not.toContain('Si ya cobraste')
    })

    it('avisa y recarga las órdenes si la venta ya estaba registrada', async () => {
      const { wrapper, store } = await montar(['pos.ordenes.cancelar'])
      vi.spyOn(store, 'descartarPendiente').mockResolvedValue('ya-registrada')
      const cargar = vi.spyOn(store, 'cargarOrdenes').mockResolvedValue(undefined)
      await boton(wrapper, 'Descartar')!.trigger('click')
      await wrapper.find('[data-testid="descarte-motivo"]').setValue('Duplicada')
      await boton(wrapper, 'Confirmar descarte')!.trigger('click')
      await flushPromises()

      expect(cargar).toHaveBeenCalled()
      expect(wrapper.find('[data-testid="descarte-motivo"]').exists()).toBe(false)
      expect(wrapper.text()).toContain('La venta ya estaba registrada en el servidor')
      expect(wrapper.text()).not.toContain('Venta offline descartada.')
    })

    it('no deja confirmar el cobro de una orden sin la referencia obligatoria', async () => {
      const { wrapper, store } = await montar()
      store.catalogos.metodos_pago = [
        { id: 2, codigo: 'TARJETA', nombre: 'Tarjeta', es_efectivo: false, requiere_referencia: true },
      ]
      store.ordenes = [
        { id: 3, folio: 'F-3', total_mxn: '90.00', estado: { codigo: 'ABIERTA', nombre: 'Abierta' }, items: [], pagos: [] },
      ] as never
      store.loading = false
      await flushPromises()
      await wrapper.findAll('button').find((b) => b.text().startsWith('Cobrar'))!.trigger('click')

      const confirmar = () => boton(wrapper, 'Confirmar Cobro')!
      expect(confirmar().attributes('disabled')).toBeDefined()
      expect(wrapper.text()).toContain('Captura la referencia')
      await wrapper.find('input[placeholder="Ej. AUTH-1234"]').setValue('   ')
      expect(confirmar().attributes('disabled')).toBeDefined()
      await wrapper.find('input[placeholder="Ej. AUTH-1234"]').setValue('AUTH-1')
      expect(confirmar().attributes('disabled')).toBeUndefined()
    })

    it('pide motivo y PIN al cajero, y cierra al descartar', async () => {
      const { wrapper, store } = await montar()
      const descartar = vi.spyOn(store, 'descartarPendiente').mockResolvedValueOnce(false).mockResolvedValueOnce(true)

      await boton(wrapper, 'Descartar')!.trigger('click')
      expect(boton(wrapper, 'Confirmar descarte')!.attributes('disabled')).toBeDefined()
      await wrapper.find('[data-testid="descarte-motivo"]').setValue('  Se cobró aparte ')
      expect(boton(wrapper, 'Confirmar descarte')!.attributes('disabled')).toBeDefined()
      await wrapper.find('[data-testid="descarte-pin"]').setValue('8899')

      store.error = 'PIN de autorización inválido.'
      await boton(wrapper, 'Confirmar descarte')!.trigger('click')
      await flushPromises()
      expect(descartar).toHaveBeenLastCalledWith('mala', 'Se cobró aparte', '8899')
      expect(wrapper.find('[data-testid="descarte-error"]').text()).toBe('PIN de autorización inválido.')

      await boton(wrapper, 'Confirmar descarte')!.trigger('click')
      await flushPromises()
      expect(wrapper.find('[data-testid="descarte-motivo"]').exists()).toBe(false)
      expect(wrapper.text()).toContain('Venta offline descartada.')
    })

    it('bloquea "Volver" mientras descarta', async () => {
      const { wrapper, store } = await montar(['pos.ordenes.cancelar'])
      let terminar!: (ok: boolean) => void
      vi.spyOn(store, 'descartarPendiente').mockImplementation(() => new Promise<boolean>((r) => (terminar = r)))

      await boton(wrapper, 'Descartar')!.trigger('click')
      await wrapper.find('[data-testid="descarte-motivo"]').setValue('Duplicada')
      await boton(wrapper, 'Confirmar descarte')!.trigger('click')

      expect(boton(wrapper, 'Volver')!.attributes('disabled')).toBeDefined()
      terminar(false)
      await flushPromises()
      expect(boton(wrapper, 'Volver')!.attributes('disabled')).toBeUndefined()
    })

    it('no pide PIN a quien puede cancelar órdenes y permite volver sin descartar', async () => {
      const { wrapper, store } = await montar(['pos.ordenes.cancelar'])
      const descartar = vi.spyOn(store, 'descartarPendiente').mockResolvedValue(true)

      await boton(wrapper, 'Descartar')!.trigger('click')
      expect(wrapper.find('[data-testid="descarte-pin"]').exists()).toBe(false)
      await boton(wrapper, 'Volver')!.trigger('click')
      expect(wrapper.find('[data-testid="descarte-motivo"]').exists()).toBe(false)
      expect(descartar).not.toHaveBeenCalled()

      await boton(wrapper, 'Descartar')!.trigger('click')
      await wrapper.find('[data-testid="descarte-motivo"]').setValue('Duplicada')
      await boton(wrapper, 'Confirmar descarte')!.trigger('click')
      await flushPromises()

      expect(descartar).toHaveBeenCalledWith('mala', 'Duplicada', undefined)
    })
  })
})

describe('OrdenesView — fallos al cobrar', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    localStorage.clear()
  })

  async function abrirCobro() {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useOrdenesStore()
    vi.spyOn(store, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    store.catalogos.metodos_pago = [
      { id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', requiere_referencia: false, es_efectivo: true },
    ]
    const wrapper = shallowMount(OrdenesView, { global: { plugins: [pinia] } })
    store.ordenes = [
      {
        id: 1,
        folio: 'ORD-1',
        total_mxn: '45.00',
        estado: { codigo: 'ABIERTA', nombre: 'Abierta' },
        pagos: [],
        items: [],
      } as unknown as OrdenDetalle,
    ]
    await flushPromises()
    store.loading = false
    store.error = 'error viejo'
    await wrapper.findAll('button').find((b) => b.text().trim().startsWith('Cobrar'))!.trigger('click')
    const confirmar = () => wrapper.findAll('button').find((b) => b.text().includes('Confirmar Cobro'))!
    return { wrapper, store, confirmar }
  }

  it('muestra el error dentro del modal, que sigue abierto', async () => {
    const { wrapper, store, confirmar } = await abrirCobro()
    expect(wrapper.find('[data-testid="error-cobro-orden"]').exists()).toBe(false)
    vi.spyOn(store, 'registrarPagos').mockImplementation(async () => {
      store.error = 'Saldo descuadrado'
      throw new Error('Saldo descuadrado')
    })

    await confirmar().trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="error-cobro-orden"]').text()).toContain('Saldo descuadrado')
    expect(confirmar().exists()).toBe(true)
  })

  it('un fallo sin mensaje tampoco queda en silencio', async () => {
    const { wrapper, store, confirmar } = await abrirCobro()
    vi.spyOn(store, 'registrarPagos').mockRejectedValue(new Error('inesperado'))

    await confirmar().trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="error-cobro-orden"]').text()).toContain('No se pudo cobrar la orden')
  })

  it('si se cobra pero la impresión revienta, se avisa', async () => {
    localStorage.clear()
    vi.spyOn(printer, 'loadPrinterSettings').mockReturnValue({
      ...printer.loadPrinterSettings(),
      autoPrintOnCharge: true,
    })
    const { wrapper, store, confirmar } = await abrirCobro()
    vi.spyOn(store, 'registrarPagos').mockResolvedValue({ id: 1, folio: 'ORD-1', total_mxn: '45.00' } as never)
    vi.spyOn(printer, 'imprimirTicket').mockRejectedValue(new Error('BLE desconectado'))

    await confirmar().trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Orden ORD-1 cobrada')
    expect(wrapper.text()).toContain('No se pudo imprimir el ticket')
  })
})

describe('OrdenesView: efectivo en un toque (TKT-065)', () => {
  afterEach(() => vi.restoreAllMocks())

  it('cobra con el billete elegido y deja el cambio a la vista', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    const store = useOrdenesStore()
    vi.spyOn(store, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    vi.spyOn(store, 'sincronizarCatalogosPos').mockResolvedValue(undefined as never)
    vi.spyOn(store, 'cargarOrdenes').mockResolvedValue(undefined as never)
    const orden = { id: 1, folio: 'ORD-1', total_mxn: '45.00', estado: { codigo: 'ABIERTA', nombre: 'Abierta' }, pagos: [], items: [] }
    const cobrar = vi.spyOn(store, 'registrarPagos').mockResolvedValue(orden as never)
    store.catalogos = {
      canales_venta: [], mesas: [], motivos_cancelacion: [], estados_orden: [],
      metodos_pago: [{ id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', requiere_referencia: false, es_efectivo: true }],
    } as never
    const wrapper = shallowMount(OrdenesView, {
      global: { plugins: [pinia], stubs: { CobroEfectivo: false, MetodosPago: false, AvisoCambio: false } },
    })
    store.ordenes = [orden as never]
    await flushPromises()
    const boton = (t: string) => wrapper.findAll('button').find((b) => b.text().trim() === t)!

    await boton('Cobrar').trigger('click')
    await boton('$200').trigger('click')
    await boton('Confirmar Cobro').trigger('click')
    await flushPromises()

    expect(cobrar).toHaveBeenCalledWith(1, [expect.objectContaining({ monto_recibido_mxn: '200.00' })])
    expect(wrapper.get('[data-testid="aviso-cambio"]').text()).toContain('$155.00')
  })
})
