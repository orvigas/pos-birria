// @vitest-environment jsdom
import { flushPromises, shallowMount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { describe, expect, it, vi } from 'vitest'
import { useAdminStore, type AdminProducto } from '../stores/admin'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore } from '../stores/catalogo'
import AdminView from './AdminView.vue'
import PublicarFacebookModal from './PublicarFacebookModal.vue'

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
    expect(wrapper.text()).toContain('Usuarios Registrados')
    expect(wrapper.text()).not.toContain('Catálogo Activo')
    expect(wrapper.text()).not.toContain('Publicar en Facebook')

    await pestana('Productos y Precios').trigger('click')
    expect(wrapper.text()).toContain('Catálogo Activo')
    expect(wrapper.find('[data-testid="btn-guardar-y-publicar-facebook"]').exists()).toBe(true)
  })

  it('Guardar y Publicar en Facebook guarda el producto y abre el modal precargado', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useAuthStore(), 'hasPermission').mockReturnValue(true)
    vi.spyOn(useCatalogoStore(), 'hidratarDesdeDexie').mockResolvedValue(undefined as never)

    const productoGuardado: AdminProducto = {
      id: 99,
      sku: 'COMBO-99',
      nombre: 'Combo Birriero Especial',
      descripcion: '2 quesabirrias y consomé',
      tipo: 'combo',
      precio_base_mxn: '165.00',
      activo: true,
      categorias: [],
      imagenes: [],
    }
    const admin = useAdminStore()
    const guardarSpy = vi.spyOn(admin, 'guardarProducto').mockResolvedValue(productoGuardado)

    const wrapper = shallowMount(AdminView, { global: { plugins: [pinia] } })
    await wrapper.find('input[name="prod_nombre"]').setValue('Combo Birriero Especial')
    await wrapper.find('input[name="prod_precio"]').setValue('165.00')
    await wrapper.find('[data-testid="btn-guardar-y-publicar-facebook"]').trigger('click')
    await flushPromises()

    expect(guardarSpy).toHaveBeenCalledOnce()
    const modal = wrapper.findComponent(PublicarFacebookModal)
    expect(modal.props('abierto')).toBe(true)
    expect(modal.props('productoInicial')).toEqual(productoGuardado)
  })
})
