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

  it('requiere modal de confirmación con PIN antes de eliminar producto', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useAuthStore(), 'hasPermission').mockReturnValue(true)
    vi.spyOn(useCatalogoStore(), 'hidratarDesdeDexie').mockResolvedValue(undefined as never)

    const admin = useAdminStore()
    vi.spyOn(admin, 'cargarProductos').mockResolvedValue(undefined)
    vi.spyOn(admin, 'cargarProductosEliminados').mockResolvedValue(undefined)
    vi.spyOn(admin, 'cargarUsuarios').mockResolvedValue(undefined)
    const eliminarSpy = vi.spyOn(admin, 'eliminarProducto').mockResolvedValue(undefined)

    admin.productos = [
      {
        id: 17,
        sku: null,
        nombre: 'Molote de Birria',
        descripcion: null,
        tipo: 'simple',
        precio_base_mxn: '35.00',
        activo: true,
        categorias: [],
        imagenes: [],
      },
    ]

    const wrapper = shallowMount(AdminView, { global: { plugins: [pinia] } })
    const btnEliminar = wrapper.findAll('button').find((b) => b.text() === 'Eliminar')!
    await btnEliminar.trigger('click')

    // No debe eliminar inmediatamente
    expect(eliminarSpy).not.toHaveBeenCalled()
    expect(wrapper.find('[data-testid="modal-confirmar-eliminacion"]').exists()).toBe(true)

    await wrapper.find('[data-testid="input-pin-eliminacion"]').setValue('1234')
    await wrapper.find('[data-testid="modal-confirmar-eliminacion"] form').trigger('submit')
    await flushPromises()

    expect(eliminarSpy).toHaveBeenCalledWith(17, '1234')
  })

  it('permite restaurar productos eliminados desde la pestaña Eliminados', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useAuthStore(), 'hasPermission').mockReturnValue(true)
    vi.spyOn(useCatalogoStore(), 'hidratarDesdeDexie').mockResolvedValue(undefined as never)

    const admin = useAdminStore()
    vi.spyOn(admin, 'cargarProductos').mockResolvedValue(undefined)
    vi.spyOn(admin, 'cargarProductosEliminados').mockResolvedValue(undefined)
    vi.spyOn(admin, 'cargarUsuarios').mockResolvedValue(undefined)
    const restaurarSpy = vi.spyOn(admin, 'restaurarProducto').mockResolvedValue(undefined)

    admin.productosEliminados = [
      {
        id: 42,
        sku: null,
        nombre: 'Molote Eliminado',
        descripcion: null,
        tipo: 'simple',
        precio_base_mxn: '30.00',
        activo: false,
        eliminado_en: '2026-12-30T15:00:00Z',
        categorias: [],
        imagenes: [],
      },
    ]

    const wrapper = shallowMount(AdminView, { global: { plugins: [pinia] } })
    const btnEliminados = wrapper.findAll('button').find((b) => b.text().includes('Eliminados'))!
    await btnEliminados.trigger('click')

    expect(wrapper.text()).toContain('Molote Eliminado')
    const btnRestaurar = wrapper.findAll('button').find((b) => b.text() === 'Restaurar')!
    await btnRestaurar.trigger('click')
    await flushPromises()

    expect(restaurarSpy).toHaveBeenCalledWith(42)
  })

  it('requiere modal de confirmación con PIN antes de eliminar usuario', async () => {
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => new Promise(() => {}))
    const pinia = createPinia()
    setActivePinia(pinia)
    vi.spyOn(useAuthStore(), 'hasPermission').mockReturnValue(true)
    vi.spyOn(useCatalogoStore(), 'hidratarDesdeDexie').mockResolvedValue(undefined as never)

    const admin = useAdminStore()
    vi.spyOn(admin, 'cargarProductos').mockResolvedValue(undefined)
    vi.spyOn(admin, 'cargarProductosEliminados').mockResolvedValue(undefined)
    vi.spyOn(admin, 'cargarUsuarios').mockResolvedValue(undefined)
    const eliminarUsuarioSpy = vi.spyOn(admin, 'eliminarUsuario').mockResolvedValue(undefined)

    admin.usuarios = [
      {
        id: 7,
        nombre: 'Cajero Prueba',
        email: 'cajero@test.local',
        activo: true,
        tiene_pin: false,
        roles: ['cajero'],
      },
    ]

    const wrapper = shallowMount(AdminView, { global: { plugins: [pinia] } })
    const tabUsuarios = wrapper.findAll('button').find((b) => b.text() === 'Usuarios y PIN')!
    await tabUsuarios.trigger('click')

    const btnEliminar = wrapper.findAll('button').find((b) => b.text() === 'Eliminar')!
    await btnEliminar.trigger('click')

    expect(eliminarUsuarioSpy).not.toHaveBeenCalled()
    expect(wrapper.find('[data-testid="modal-confirmar-eliminacion"]').exists()).toBe(true)

    await wrapper.find('[data-testid="input-pin-eliminacion"]').setValue('5678')
    await wrapper.find('[data-testid="modal-confirmar-eliminacion"] form').trigger('submit')
    await flushPromises()

    expect(eliminarUsuarioSpy).toHaveBeenCalledWith(7, '5678')
  })
})
