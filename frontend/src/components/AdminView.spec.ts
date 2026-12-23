// @vitest-environment jsdom
import { shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { describe, expect, it, vi } from 'vitest'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore } from '../stores/catalogo'
import AdminView from './AdminView.vue'

describe('AdminView', () => {
  it('solo muestra el formulario de usuarios en su pestaña', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useAuthStore(), 'hasPermission').mockReturnValue(true)
    vi.spyOn(useCatalogoStore(), 'hidratarDesdeDexie').mockResolvedValue(undefined as never)
    const wrapper = shallowMount(AdminView, { global: { plugins: [pinia] } })
    const pestana = (nombre: string) => wrapper.findAll('button').find((b) => b.text() === nombre)!

    for (const nombre of ['Inventario', 'Recetas', 'Finanzas', 'Reportes', 'Configuración']) {
      await pestana(nombre).trigger('click')
      expect(wrapper.text(), nombre).not.toContain('Nuevo Usuario')
    }
    await pestana('Usuarios y PIN').trigger('click')
    expect(wrapper.text()).toContain('Nuevo Usuario')
  })
})
