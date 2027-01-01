// @vitest-environment jsdom
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore, type SyncProducto } from '../stores/catalogo'
import { useOrdenesStore } from '../stores/ordenes'
import CatalogoView from './CatalogoView.vue'
import * as printer from '../services/printer'
import { posDb } from '../db/dexie'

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

describe('CatalogoView — pago mixto', () => {
  async function abrirCobroMixto() {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useAuthStore(), 'hasPermission').mockReturnValue(false)
    const catalogo = useCatalogoStore()
    vi.spyOn(catalogo, 'hidratarDesdeDexie').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'inicializarMenuPorTurno').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'iniciarReloj').mockImplementation(() => {})
    vi.spyOn(catalogo, 'detenerReloj').mockImplementation(() => {})
    const ordenes = useOrdenesStore()
    vi.spyOn(ordenes, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    vi.spyOn(ordenes, 'sincronizarCatalogosPos').mockResolvedValue(undefined as never)
    const enviarSpy = vi.spyOn(ordenes, 'enviarOrden').mockResolvedValue({ encoladaOffline: true, orden: null })
    ordenes.catalogos.metodos_pago = [
      { id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', es_efectivo: true, requiere_referencia: false },
      { id: 2, codigo: 'TARJETA', nombre: 'Tarjeta', es_efectivo: false, requiere_referencia: true },
    ]
    ordenes.canalVentaId = 1
    ordenes.agregarAlCarrito({
      producto_id: 17,
      nombre: 'Molote de Birria',
      menu_id: null,
      cantidad: 5,
      precio_unitario_mxn: '30.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })

    const wrapper = shallowMount(CatalogoView, {
      global: { plugins: [pinia], stubs: { CobroEfectivo: false, MetodosPago: false } },
    })
    const boton = (texto: string) => wrapper.findAll('button').find((b) => b.text().includes(texto))!
    const cambio = () => wrapper.get('[data-testid="cambio"]').text()
    await boton('Cobrar Ahora').trigger('click')
    await wrapper.find('input[type="checkbox"]').setValue(true)
    // El segundo método por defecto (Tarjeta) exige referencia
    await wrapper.find('input[placeholder="Referencia pago 2"]').setValue('AUTH-2')

    const monto1 = wrapper.find('input[placeholder="Monto aplicado"]')
    const monto2 = () => wrapper.find<HTMLInputElement>('input[placeholder="Monto 2"]')
    const confirmar = () => boton('Cobrar e Imprimir')
    return { wrapper, ordenes, enviarSpy, monto1, monto2, confirmar, cambio }
  }

  it('no deja confirmar sin la referencia obligatoria de cualquiera de los dos pagos', async () => {
    const { wrapper, monto1, confirmar } = await abrirCobroMixto()
    await monto1.setValue('100')
    const ref2 = wrapper.find('input[placeholder="Referencia pago 2"]')
    await ref2.setValue('')

    expect(confirmar().attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Captura la referencia')
    await ref2.setValue('AUTH-2')
    expect(confirmar().attributes('disabled')).toBeUndefined()

    const metodo1 = wrapper.get('[role="group"][aria-label="Método de pago"]')
    await metodo1.findAll('button').find((b) => b.text() === 'Tarjeta')!.trigger('click')
    const ref1 = wrapper.find('input[placeholder="Referencia (si aplica)"]')
    expect(confirmar().attributes('disabled')).toBeDefined()
    await ref1.setValue('  ')
    expect(confirmar().attributes('disabled')).toBeDefined()
    await ref1.setValue('AUTH-1')
    expect(confirmar().attributes('disabled')).toBeUndefined()
  })

  it('no deja confirmar en un canal que requiere mesa sin mesa elegida', async () => {
    const { wrapper, monto1, confirmar } = await abrirCobroMixto()
    await monto1.setValue('100')
    const ordenes = useOrdenesStore()
    ordenes.catalogos.canales_venta = [{ id: 1, codigo: 'SALON', nombre: 'Salón', requiere_mesa: true }]
    await wrapper.vm.$nextTick()

    expect(confirmar().attributes('disabled')).toBeDefined()
    expect(wrapper.text()).toContain('Elige una mesa')
    ordenes.mesaId = 4
    await wrapper.vm.$nextTick()
    expect(confirmar().attributes('disabled')).toBeUndefined()
  })

  it('calcula el segundo monto como total menos el primero, en solo lectura', async () => {
    const { enviarSpy, monto1, monto2, confirmar } = await abrirCobroMixto()

    await monto1.setValue('100')

    expect(monto2().element.value).toBe('50.00')
    expect(monto2().attributes('readonly')).toBeDefined()
    expect(confirmar().attributes('disabled')).toBeUndefined()

    await confirmar().trigger('click')
    expect(enviarSpy).toHaveBeenCalledOnce()
    const pagos = enviarSpy.mock.calls[0]![0]!
    expect(pagos.map((p) => Number(p.monto_mxn))).toEqual([100, 50])
    expect(pagos[1]!.metodo_pago_id).toBe(2)
  })

  it('deshabilita confirmar si el primer monto no deja saldo para el segundo', async () => {
    const { enviarSpy, monto1, confirmar } = await abrirCobroMixto()

    for (const valor of ['150', '200', '0', '-10', '']) {
      await monto1.setValue(valor)
      expect(confirmar().attributes('disabled'), `monto 1 = "${valor}"`).toBeDefined()
    }
    await confirmar().trigger('click')
    expect(enviarSpy).not.toHaveBeenCalled()

  })

  it('en mixto, "Recibido" sigue al monto 1 y no genera cambio falso', async () => {
    const { wrapper, enviarSpy, monto1, confirmar, cambio } = await abrirCobroMixto()
    const recibido = wrapper.find<HTMLInputElement>('input[placeholder="Recibido"]')

    await monto1.setValue('100')

    expect(Number(recibido.element.value)).toBe(100)
    expect(cambio()).toContain('$0.00')
    await confirmar().trigger('click')
    expect(Number(enviarSpy.mock.calls[0]![0]![0]!.monto_recibido_mxn)).toBe(100)
  })

  it('en mixto, respeta un recibido capturado después del monto 1', async () => {
    const { wrapper, enviarSpy, monto1, confirmar, cambio } = await abrirCobroMixto()

    await monto1.setValue('100')
    await wrapper.find('input[placeholder="Recibido"]').setValue('200')

    expect(cambio()).toContain('$100.00')
    await confirmar().trigger('click')
    expect(Number(enviarSpy.mock.calls[0]![0]![0]!.monto_recibido_mxn)).toBe(200)
  })

  it('al activar mixto con un monto ya capturado, "Recibido" toma ese monto', async () => {
    const { wrapper, monto1 } = await abrirCobroMixto()
    const mixto = wrapper.find('input[type="checkbox"]')
    await mixto.setValue(false)

    await monto1.setValue('100')
    await mixto.setValue(true)

    expect(Number(wrapper.find<HTMLInputElement>('input[placeholder="Recibido"]').element.value)).toBe(100)
  })

  it('en pago único el monto es siempre el total, aunque cambie con el cobro abierto', async () => {
    const { wrapper, ordenes, enviarSpy, confirmar } = await abrirCobroMixto()
    await wrapper.find('input[type="checkbox"]').setValue(false)
    ordenes.actualizarCantidad(ordenes.carrito[0]!.uid, 1)
    await wrapper.vm.$nextTick()
    await wrapper.find('input[placeholder="Recibido"]').setValue('200')
    await confirmar().trigger('click')
    expect(enviarSpy.mock.calls[0]![0]![0]).toMatchObject({ monto_mxn: '180.00', monto_recibido_mxn: '200.00' })
  })

  it('al quitar el pago mixto, restaura monto y recibido al total', async () => {
    const { wrapper, monto1, confirmar } = await abrirCobroMixto()

    await monto1.setValue('100')
    await wrapper.find('input[type="checkbox"]').setValue(false)

    expect(wrapper.find('input[placeholder="Monto aplicado"]').exists()).toBe(false)
    expect(Number(wrapper.find<HTMLInputElement>('input[placeholder="Recibido"]').element.value)).toBe(150)
    expect(confirmar().attributes('disabled')).toBeUndefined()
  })

  const AVISO = 'Los montos deben sumar el total'

  it('en pago único, confirmar exige que "Recibido" cubra el monto aplicado', async () => {
    const { wrapper, confirmar } = await abrirCobroMixto()
    await wrapper.find('input[type="checkbox"]').setValue(false)
    const recibido = wrapper.find('input[placeholder="Recibido"]')

    for (const valor of ['100', '0', '149.99']) {
      await recibido.setValue(valor)
      expect(confirmar().attributes('disabled'), `recibido = "${valor}"`).toBeDefined()
      expect(wrapper.text()).toContain(AVISO)
    }

    for (const valor of ['', '150']) {
      await recibido.setValue(valor)
      expect(confirmar().attributes('disabled'), `recibido = "${valor}"`).toBeUndefined()
      expect(wrapper.text()).not.toContain(AVISO)
    }
  })

  it('en mixto, confirmar exige que "Recibido" cubra el monto 1', async () => {
    const { wrapper, monto1, confirmar } = await abrirCobroMixto()
    await monto1.setValue('100')
    const recibido = wrapper.find('input[placeholder="Recibido"]')

    for (const valor of ['99.99', '0']) {
      await recibido.setValue(valor)
      expect(confirmar().attributes('disabled'), `recibido = "${valor}"`).toBeDefined()
      expect(wrapper.text()).toContain(AVISO)
    }

    await recibido.setValue('100')
    expect(confirmar().attributes('disabled')).toBeUndefined()
    expect(wrapper.text()).not.toContain(AVISO)
  })

  it('envía monto y recibido con exactamente dos decimales', async () => {
    const { wrapper, enviarSpy, monto1, confirmar } = await abrirCobroMixto()

    await monto1.setValue('100.004')
    await wrapper.find('input[placeholder="Recibido"]').setValue('200.006')
    await confirmar().trigger('click')

    const pagos = enviarSpy.mock.calls[0]![0]!
    expect(pagos[0]).toMatchObject({ monto_mxn: '100.00', monto_recibido_mxn: '200.01' })
    expect(pagos[1]!.monto_mxn).toBe('50.00')
  })

  it('muestra el error del cobro dentro del modal, que tapa el resto de la pantalla', async () => {
    const { wrapper } = await abrirCobroMixto()
    useOrdenesStore().error = 'Revisa Órdenes antes de cobrar de nuevo.'
    await wrapper.vm.$nextTick()

    expect(wrapper.find('[data-testid="error-cobro"]').text()).toContain('Revisa Órdenes')
  })

  it('con "Recibido" vacío envía el monto aplicado como recibido', async () => {
    const { wrapper, enviarSpy, confirmar } = await abrirCobroMixto()
    await wrapper.find('input[type="checkbox"]').setValue(false)

    await wrapper.find('input[placeholder="Recibido"]').setValue('')
    await confirmar().trigger('click')

    expect(enviarSpy.mock.calls[0]![0]![0]).toMatchObject({ monto_mxn: '150.00', monto_recibido_mxn: '150.00' })
  })
})

describe('CatalogoView — precio libre con PIN (TKT-060)', () => {
  const especial: SyncProducto = {
    id: 90,
    sku: 'SYS-CUSTOM',
    nombre: 'Pedido especial',
    descripcion: null,
    tipo: 'especial',
    precio_base_mxn: '0.00',
    tasa_iva: '0.0000',
    agotado_hoy: false,
    categoria_ids: [],
    modificador_ids: [],
    combo_items: [],
    combo_grupos: [],
  }

  async function abrirModalEspecial(puedeCancelar: boolean) {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useAuthStore(), 'hasPermission').mockImplementation((p) => p === 'pos.ordenes.cancelar' && puedeCancelar)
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
        { id: 2, nombre: 'Menú', descripcion: null, productos: [{ producto_id: 90, precio_menu_mxn: null, orden_display: 1, activo: true }] },
      ],
      horarios: [],
      categorias: [],
      productos: [especial],
      modificadores: [],
    }
    const ordenes = useOrdenesStore()
    vi.spyOn(ordenes, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    vi.spyOn(ordenes, 'sincronizarCatalogosPos').mockResolvedValue(undefined as never)

    const wrapper = shallowMount(CatalogoView, { global: { plugins: [pinia] } })
    await wrapper.findAll('button').find((b) => b.text().includes('Pedido especial'))!.trigger('click')
    const modal = () => wrapper.find('[role="dialog"]')
    const agregar = () => modal().findAll('button').find((b) => b.text().trim() === 'Agregar')!.trigger('click')
    await modal().find('input[placeholder="Descripción del pedido especial"]').setValue('Encargo')
    return { wrapper, ordenes, modal, agregar }
  }

  it('pide el PIN al cajero, avisa que requiere conexión y permite corregirlo en el carrito', async () => {
    const { wrapper, ordenes, modal, agregar } = await abrirModalEspecial(false)
    expect(modal().text()).toContain('requiere conexión')

    await modal().find('input[placeholder="Precio MXN"]').setValue('30')
    await agregar()
    expect(modal().find('[role="alert"]').text()).toContain('PIN')
    expect(ordenes.carrito).toHaveLength(0)

    await modal().find('input[placeholder="PIN de supervisor"]').setValue('1111')
    await agregar()
    expect(modal().exists()).toBe(false)
    expect(ordenes.carrito).toHaveLength(1)
    expect(ordenes.pinAutorizacion).toBe('1111')

    await wrapper.find('input[placeholder="PIN de supervisor"]').setValue('4321')
    expect(ordenes.pinAutorizacion).toBe('4321')
  })

  it('permite corregir el PIN desde el modal de cobro y no lo abre con un error anterior', async () => {
    const { wrapper, ordenes, modal, agregar } = await abrirModalEspecial(false)
    await modal().find('input[placeholder="Precio MXN"]').setValue('30')
    await modal().find('input[placeholder="PIN de supervisor"]').setValue('1111')
    await agregar()

    ordenes.error = 'Error viejo de otra operación'
    await wrapper.findAll('button').find((b) => b.text().includes('Cobrar Ahora'))!.trigger('click')
    expect(ordenes.error).toBeNull()
    expect(wrapper.find('[data-testid="error-cobro"]').exists()).toBe(false)

    await wrapper.find('[data-testid="pin-cobro"]').setValue('4321')
    expect(ordenes.pinAutorizacion).toBe('4321')
  })

  it('no pide PIN a quien puede cancelar, pero exige un precio mayor a cero', async () => {
    const { wrapper, ordenes, modal, agregar } = await abrirModalEspecial(true)
    expect(modal().find('input[placeholder="PIN de supervisor"]').exists()).toBe(false)

    await modal().find('input[placeholder="Precio MXN"]').setValue('0')
    await agregar()
    expect(modal().find('[role="alert"]').text()).toContain('precio válido')
    expect(ordenes.carrito).toHaveLength(0)

    await modal().find('input[placeholder="Precio MXN"]').setValue('30')
    await agregar()
    expect(ordenes.carrito).toHaveLength(1)
    await wrapper.findAll('button').find((b) => b.text().includes('Cobrar Ahora'))!.trigger('click')
    expect(wrapper.find('input[placeholder="PIN de supervisor"]').exists()).toBe(false)
  })
})

describe('CatalogoView — fallos al guardar o cobrar', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
  })

  function montar() {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    const catalogo = useCatalogoStore()
    vi.spyOn(catalogo, 'hidratarDesdeDexie').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'inicializarMenuPorTurno').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'iniciarReloj').mockImplementation(() => {})
    vi.spyOn(catalogo, 'detenerReloj').mockImplementation(() => {})
    const ordenes = useOrdenesStore()
    vi.spyOn(ordenes, 'hidratarCatalogosPos').mockResolvedValue(undefined as never)
    vi.spyOn(ordenes, 'sincronizarCatalogosPos').mockResolvedValue(undefined as never)
    ordenes.catalogos.canales_venta = [{ id: 1, codigo: 'LLEVAR', nombre: 'Para llevar', requiere_mesa: false }]
    ordenes.catalogos.metodos_pago = [
      { id: 1, codigo: 'EFECTIVO', nombre: 'Efectivo', requiere_referencia: false, es_efectivo: true },
    ]
    ordenes.canalVentaId = 1
    ordenes.agregarAlCarrito({
      producto_id: 1,
      nombre: 'Taco',
      menu_id: 1,
      cantidad: 1,
      precio_unitario_mxn: '30.00',
      modificador_ids: [],
      modificadores_nombres: [],
      opciones_combo: [],
    })
    const wrapper = shallowMount(CatalogoView, {
      global: { plugins: [pinia], stubs: { CobroEfectivo: false, MetodosPago: false } },
    })
    const boton = (texto: string) => wrapper.findAll('button').find((b) => b.text().includes(texto))!
    return { wrapper, ordenes, boton }
  }

  it('cobro: el modal y el carrito siguen y el error se ve', async () => {
    vi.spyOn(posDb.pending_sales, 'put').mockRejectedValue(new Error('idb'))
    const { wrapper, ordenes, boton } = montar()

    await boton('Cobrar Ahora').trigger('click')
    await boton('Cobrar e Imprimir').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="error-cobro"]').text()).toContain('No se pudo guardar la venta')
    expect(ordenes.carrito).toHaveLength(1)
  })

  it('comanda abierta: el error se ve junto a los botones', async () => {
    vi.spyOn(posDb.pending_sales, 'put').mockRejectedValue(new Error('idb'))
    const { wrapper, ordenes, boton } = montar()

    await boton('Comanda Abierta').trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="error-carrito"]').text()).toContain('No se pudo guardar la venta')
    expect(ordenes.carrito).toHaveLength(1)
  })

  it.each(['Comanda Abierta', 'Cobrar e Imprimir'])('%s: ningún fallo queda en silencio', async (accion) => {
    const { wrapper, ordenes, boton } = montar()
    vi.spyOn(ordenes, 'enviarOrden').mockRejectedValue(new Error('inesperado'))

    if (accion === 'Cobrar e Imprimir') await boton('Cobrar Ahora').trigger('click')
    await boton(accion).trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('No se pudo registrar la venta')
  })

  it('si la venta se cobra pero la impresión revienta, se avisa', async () => {
    const { wrapper, ordenes, boton } = montar()
    vi.spyOn(ordenes, 'enviarOrden').mockResolvedValue({
      encoladaOffline: false,
      orden: { id: 1, folio: 'ORD-1', total_mxn: '30.00' } as never,
    })
    vi.spyOn(printer, 'loadPrinterSettings').mockReturnValue({ autoPrintOnCharge: true } as never)
    vi.spyOn(printer, 'imprimirTicket').mockRejectedValue(new Error('BLE desconectado'))

    await boton('Cobrar Ahora').trigger('click')
    await boton('Cobrar e Imprimir').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Venta ORD-1 cobrada')
    expect(wrapper.text()).toContain('No se pudo imprimir el ticket')
  })
})
