// @vitest-environment jsdom
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { posDb } from '../db/dexie'
import { useCajaStore, type TurnoCajaItem } from '../stores/caja'
import CajaView from './CajaView.vue'

const turno = {
  id: 1,
  estado: 'abierto',
  resumen: { fondo_inicial_mxn: '500.00', efectivo_esperado_mxn: '500.00' },
} as unknown as TurnoCajaItem

async function montar(pendientes: number, falla: 'catalogo' | 'pendientes' | null = null) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const catalogo = vi.spyOn(posDb.catalog, 'get').mockResolvedValue(undefined)
  if (falla === 'catalogo') catalogo.mockRejectedValue(new Error('IndexedDB'))
  const cola = vi.spyOn(posDb.pending_sales, 'toArray').mockResolvedValue(
    Array.from({ length: pendientes }, (_, i) => ({
      clientUuid: `v${i}`,
      payload: {},
      createdAt: '2026-12-30T18:30:00.000Z',
      attempts: 1,
    })) as never,
  )
  if (falla === 'pendientes') cola.mockRejectedValue(new Error('IndexedDB'))
  const caja = useCajaStore()
  vi.spyOn(caja, 'cargarHorarios').mockResolvedValue()
  vi.spyOn(caja, 'cargarTurnoActivo').mockResolvedValue()
  vi.spyOn(caja, 'cargarCatalogosGasto').mockResolvedValue()
  vi.spyOn(caja, 'cargarMovimientos').mockResolvedValue()
  const cerrar = vi.spyOn(caja, 'cerrarTurno').mockResolvedValue(false)
  caja.turnoActivo = turno
  const wrapper = shallowMount(CajaView, { global: { plugins: [pinia] } })
  await flushPromises()
  const botonCerrar = wrapper.findAll('button').find((b) => b.text() === 'Cerrar Turno')!
  return { wrapper, cerrar, botonCerrar }
}

describe('CajaView: cierre con ventas offline pendientes (TKT-060)', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    localStorage.clear()
  })

  it('carga los pendientes de Dexie al montar, deshabilita el cierre y explica cómo resolverlo', async () => {
    const { wrapper, cerrar, botonCerrar } = await montar(2)

    expect(botonCerrar.attributes('disabled')).toBeDefined()
    const aviso = wrapper.get('[data-testid="cierre-bloqueado"]').text()
    expect(aviso).toContain('2 venta(s) sin sincronizar')
    expect(aviso).toContain('Órdenes')
    expect(aviso).toContain('"Sync offline"')
    expect(aviso).toContain('PIN de supervisor')

    await botonCerrar.element.closest('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(cerrar).not.toHaveBeenCalled()
  })

  it('permite cerrar sin ventas pendientes', async () => {
    const { wrapper, botonCerrar } = await montar(0)

    expect(botonCerrar.attributes('disabled')).toBeUndefined()
    expect(wrapper.find('[data-testid="cierre-bloqueado"]').exists()).toBe(false)
  })

  it('carga los pendientes aunque falle la lectura del catálogo guardado', async () => {
    const { wrapper, botonCerrar } = await montar(1, 'catalogo')

    expect(botonCerrar.attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-testid="cierre-bloqueado"]').text()).toContain('1 venta(s) sin sincronizar')
  })

  it('si no puede leer los pendientes mantiene el cierre deshabilitado y lo explica', async () => {
    const { wrapper, cerrar, botonCerrar } = await montar(0, 'pendientes')

    expect(botonCerrar.attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-testid="cierre-bloqueado"]').text()).toContain('No se pudieron revisar las ventas sin sincronizar')
    await botonCerrar.element.closest('form')!.dispatchEvent(new Event('submit'))
    await flushPromises()
    expect(cerrar).not.toHaveBeenCalled()
  })
})

describe('CajaView: turno sin verificar (TKT-064)', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    localStorage.clear()
  })

  it('no ofrece abrir turno ni cerrar, y permite reintentar', async () => {
    const { wrapper } = await montar(0)
    const caja = useCajaStore()
    caja.turnoActivo = null
    caja.turnoSinVerificar = { id: 7, terminalId: '1', horarioId: 2, openedAt: '2026-12-31T14:30:00Z', openingAmountCents: 50000 }
    await flushPromises()

    expect(wrapper.get('[data-testid="turno-sin-verificar"]').text()).toContain('sin verificar')
    expect(wrapper.text()).not.toContain('Abrir Turno de Caja')
    expect(wrapper.text()).not.toContain('Arqueo y Cierre')

    const reintentar = vi.mocked(caja.cargarTurnoActivo)
    reintentar.mockClear()
    await wrapper.findAll('button').find((b) => b.text() === 'Reintentar')!.trigger('click')
    expect(reintentar).toHaveBeenCalledOnce()
  })
})
