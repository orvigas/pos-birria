import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as api from '../services/api'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore } from '../stores/catalogo'
import AdminView from './AdminView.vue'

const COMBOS = [
  {
    id: 25,
    nombre: 'Antojo',
    precio_base_mxn: '80.00',
    grupos: [
      { id: 1, nombre: 'Elige 2 Molotes', cantidad_requerida: 2, precio_incluido_mxn: '30.00', producto_ids: [] },
      { id: 2, nombre: 'Elige 1 Bebida', cantidad_requerida: 1, precio_incluido_mxn: null, producto_ids: [] },
    ],
  },
]

describe('AdminView: opción en combos', () => {
  let fetch: ReturnType<typeof vi.fn>

  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    const auth = useAuthStore()
    auth.token = 'tok'
    auth.usuario = { id: 1, nombre: 'A', email: 'a@t.com', activo: true, roles: ['administrador'], permisos: ['catalogo.gestionar'] }
    const catalogo = useCatalogoStore()
    vi.spyOn(catalogo, 'hidratarDesdeDexie').mockResolvedValue(undefined as never)
    vi.spyOn(catalogo, 'sincronizarCatalogo').mockResolvedValue(true)
    fetch = vi.fn(async (url: string) => ({ data: url === '/catalogo/combos' ? COMBOS : [] }))
    vi.spyOn(api, 'apiFetch').mockImplementation(fetch as never)
  })

  it('anticipa el extra y envía los grupos marcados al crear el producto', async () => {
    const w = mount(AdminView)
    await flushPromises()
    await w.get('input[name="prod_nombre"]').setValue('Molote de Camarón')
    await w.get('input[name="prod_precio"]').setValue('36')

    const opciones = w.get('[data-testid="opciones-combo"]')
    expect(opciones.text()).toContain('+$6.00')
    expect(opciones.text()).toContain('extra manual ($0 si es nuevo)')

    await opciones.get('input[value="1"]').setValue(true)
    await w.get('form').trigger('submit')
    await flushPromises()

    expect(fetch).toHaveBeenCalledWith(
      '/catalogo/productos',
      expect.objectContaining({ method: 'POST', body: expect.objectContaining({ combo_grupo_ids: [1] }) }),
    )
  })

  it('un error al guardar el precio incluido se muestra una sola vez', async () => {
    const w = mount(AdminView)
    await flushPromises()
    await w.findAll('button').find((b) => b.text() === 'Combos')!.trigger('click')
    await flushPromises()
    fetch.mockRejectedValueOnce(new Error('Fallo al guardar'))
    await w.get('[data-testid="guardar-grupo-1"]').trigger('submit')
    await flushPromises()

    expect(w.text().match(/Fallo al guardar/g)).toHaveLength(1)
  })
})
