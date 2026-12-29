import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { useAdminStore } from '../stores/admin'
import { useAuthStore } from '../stores/auth'
import { useCatalogoStore } from '../stores/catalogo'
import HorariosExcepcionesPanel from './HorariosExcepcionesPanel.vue'

describe('HorariosExcepcionesPanel', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.restoreAllMocks()

    const auth = useAuthStore()
    auth.token = 'tok-admin'
    auth.terminal = { id: 1, codigo: 'CAJA-01', nombre: 'Caja', activa: true }
    auth.usuario = {
      id: 1,
      nombre: 'Admin',
      email: 'admin@test.com',
      activo: true,
      roles: ['administrador'],
      permisos: ['catalogo.gestionar'],
    }

    const catalogo = useCatalogoStore()
    catalogo.snapshot = {
      mode: 'full',
      sync_version: 1,
      synced_at: '2026-12-29T10:00:00-06:00',
      horarios: [],
      menus: [
        { id: 1, nombre: 'Menú Birria', descripcion: null, productos: [] },
        { id: 2, nombre: 'Menú Molotes', descripcion: null, productos: [] },
      ],
      categorias: [],
      productos: [],
      modificadores: [],
    }
  })

  it('muestra control de menú vigente, asigna menu_ids y permite invalidar caché', async () => {
    const admin = useAdminStore()
    vi.spyOn(admin, 'cargarHorarioExcepciones').mockResolvedValue()
    vi.spyOn(admin, 'cargarHorariosAdmin').mockImplementation(async () => {
      admin.horarios = [
        {
          id: 2,
          nombre: 'Martes a Viernes',
          hora_inicio: '08:30:00',
          hora_fin: '15:00:00',
          activo: true,
          es_vigente_ahora: true,
          dias: [2, 3, 4, 5],
          menu_ids: [2],
        },
      ]
    })
    vi.spyOn(admin, 'cargarMenuOverride').mockImplementation(async () => {
      admin.menuOverride = {
        modo: 'auto',
        menu_vigente_ids: [2],
        horario_vigente_id: 2,
        override: null,
        catalogo_version: 3,
      }
    })
    const invalidarSpy = vi.spyOn(admin, 'invalidarCacheCatalogo').mockResolvedValue({
      catalogo_version: 4,
      menu_vigente_ids: [2],
      override: null,
    })

    const wrapper = mount(HorariosExcepcionesPanel)
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(wrapper.text()).toContain('Control de Menú Vigente y Caché')
    expect(wrapper.text()).toContain('Automático')
    expect(wrapper.text()).toContain('Menú Molotes')
    expect(wrapper.text()).toContain('Vigente hoy')

    const btnInvalidar = wrapper.findAll('button').find((b) => b.text().includes('Invalidar caché'))
    expect(btnInvalidar).toBeTruthy()
    await btnInvalidar!.trigger('click')
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(invalidarSpy).toHaveBeenCalledTimes(1)
    expect(wrapper.text()).toContain('Caché invalidada (versión v4)')
  })

  it('muestra alerta visible cuando backend responde error como HORARIO_OVERLAP', async () => {
    const admin = useAdminStore()
    vi.spyOn(admin, 'cargarHorarioExcepciones').mockResolvedValue()
    vi.spyOn(admin, 'cargarHorariosAdmin').mockResolvedValue()
    vi.spyOn(admin, 'cargarMenuOverride').mockResolvedValue()
    admin.error = 'El horario se traslapa con "Martes a Viernes" (08:30–15:00).'

    const wrapper = mount(HorariosExcepcionesPanel)
    await new Promise((resolve) => setTimeout(resolve, 0))

    expect(wrapper.find('[role="alert"]').text()).toContain('traslapa')
  })
})
