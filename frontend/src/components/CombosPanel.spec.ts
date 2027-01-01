import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import * as api from '../services/api'
import { useAdminStore } from '../stores/admin'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore } from '../stores/catalogo'
import CombosPanel from './CombosPanel.vue'

const COMBOS = [
  {
    id: 25,
    nombre: 'Antojo',
    precio_base_mxn: '80.00',
    grupos: [{ id: 1, nombre: 'Elige 2 Molotes', cantidad_requerida: 2, precio_incluido_mxn: '30.00', producto_ids: [12, 17] }],
  },
]

describe('CombosPanel', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()
    useAuthStore().token = 'tok'
    vi.spyOn(useCatalogoStore(), 'sincronizarCatalogo').mockResolvedValue(true)
  })

  it('muestra el precio incluido y guarda el cambio', async () => {
    const fetch = vi.spyOn(api, 'apiFetch').mockResolvedValue({ data: COMBOS } as never)
    const w = mount(CombosPanel)
    await flushPromises()
    const input = w.get('input[name="precio_incluido_1"]')
    expect((input.element as HTMLInputElement).value).toBe('30.00')

    await input.setValue('32')
    await w.get('[data-testid="guardar-grupo-1"]').trigger('submit')
    await flushPromises()

    expect(fetch).toHaveBeenCalledWith(
      '/catalogo/combo-grupos/1',
      expect.objectContaining({ method: 'PATCH', body: { precio_incluido_mxn: '32' } }),
    )
  })

  it('un campo vacío deja el extra manual', async () => {
    const fetch = vi.spyOn(api, 'apiFetch').mockResolvedValue({ data: COMBOS } as never)
    const w = mount(CombosPanel)
    await flushPromises()
    await w.get('input[name="precio_incluido_1"]').setValue('')
    await w.get('[data-testid="guardar-grupo-1"]').trigger('submit')
    await flushPromises()

    expect(fetch).toHaveBeenCalledWith(
      '/catalogo/combo-grupos/1',
      expect.objectContaining({ body: { precio_incluido_mxn: null } }),
    )
  })

  it('nunca muestra vacío un precio que ya se conoce, aunque la recarga tarde', async () => {
    useAdminStore().combos = COMBOS
    vi.spyOn(api, 'apiFetch').mockReturnValue(new Promise(() => undefined) as never)
    const w = mount(CombosPanel)
    await flushPromises()

    expect((w.get('input[name="precio_incluido_1"]').element as HTMLInputElement).value).toBe('30.00')
  })

  it('no anuncia éxito si no se puede guardar, y deja el error para Admin', async () => {
    vi.spyOn(api, 'apiFetch').mockResolvedValueOnce({ data: COMBOS } as never).mockRejectedValue(new Error('Sin conexión'))
    const w = mount(CombosPanel)
    await flushPromises()
    await w.get('[data-testid="guardar-grupo-1"]').trigger('submit')
    await flushPromises()

    expect(useAdminStore().error).toContain('Sin conexión')
    expect(w.text()).not.toContain('Precio incluido guardado')
  })
})
