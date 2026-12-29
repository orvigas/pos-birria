// @vitest-environment jsdom
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import type { AdminProducto } from '../stores/admin'
import { useAuthStore } from '../stores/auth'
import PublicarFacebookModal from './PublicarFacebookModal.vue'

const PRODUCTO_EJEMPLO: AdminProducto = {
  id: 24,
  sku: 'CMB-DUO',
  nombre: 'Dúo Birriero',
  descripcion: '2 quesabirrias doradas y consomé.',
  tipo: 'combo',
  precio_base_mxn: '150.00',
  activo: true,
  categorias: [{ id: 1, nombre: 'Promociones' }],
  imagen_principal: {
    id: 1,
    url: '/media/duo-birriero.webp',
    texto_alternativo: 'Dúo Birriero',
  },
}

describe('PublicarFacebookModal', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
    const pinia = createPinia()
    setActivePinia(pinia)
    const auth = useAuthStore()
    auth.token = 'tok-admin'
  })

  it('muestra aviso y deshabilita envío cuando Meta no está configurado', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(JSON.stringify({ data: { configurado: false, facebook_url: '' } }), {
        status: 200,
        headers: { 'Content-Type': 'application/json' },
      }),
    )

    const wrapper = mount(PublicarFacebookModal, {
      props: {
        abierto: true,
        productos: [PRODUCTO_EJEMPLO],
      },
      global: {
        stubs: { Teleport: true },
      },
    })

    await flushPromises()

    expect(wrapper.text()).toContain('META_FACEBOOK_PAGE_ID')
    const submitBtn = wrapper.find('button[type="submit"]')
    expect((submitBtn.element as HTMLButtonElement).disabled).toBe(true)
  })

  it('precarga producto inicial y publica con foto mostrando enlace al post', async () => {
    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: { configurado: true, facebook_url: 'https://www.facebook.com/birriaelmuneco' },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              id: '555_999',
              permalink_url: 'https://www.facebook.com/555_999',
              con_imagen: true,
            },
          }),
          { status: 201, headers: { 'Content-Type': 'application/json' } },
        ),
      )

    const wrapper = mount(PublicarFacebookModal, {
      props: {
        abierto: true,
        productos: [PRODUCTO_EJEMPLO],
        productoInicial: PRODUCTO_EJEMPLO,
      },
      global: {
        stubs: { Teleport: true },
      },
    })

    await flushPromises()

    const textarea = wrapper.find('#fb-mensaje')
    expect((textarea.element as HTMLTextAreaElement).value).toContain('Dúo Birriero')

    const imgInput = wrapper.find('#fb-imagen-url')
    expect((imgInput.element as HTMLInputElement).value).toBe(
      'https://birriaelmuneco.com/media/duo-birriero.webp',
    )

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(fetchMock).toHaveBeenCalledTimes(2)
    expect(wrapper.text()).toContain('Publicación enviada correctamente a Facebook')
    const link = wrapper.find('a[href="https://www.facebook.com/555_999"]')
    expect(link.exists()).toBe(true)
    expect(wrapper.emitted('publicado')).toHaveLength(1)
  })

  it('inserta disclaimer Meta, programa publicación y muestra historial colapsable', async () => {
    const futuro = new Date(Date.now() + 3 * 60 * 60 * 1000)
    const pad = (n: number) => String(n).padStart(2, '0')
    const fechaLocal = `${futuro.getFullYear()}-${pad(futuro.getMonth() + 1)}-${pad(futuro.getDate())}T${pad(futuro.getHours())}:${pad(futuro.getMinutes())}`

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: { configurado: true, facebook_url: 'https://www.facebook.com/birriaelmuneco' },
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              id: '555_prog',
              permalink_url: 'https://www.facebook.com/555_prog',
              con_imagen: false,
              estado: 'programada',
              programado_para: futuro.toISOString(),
              publicacion_id: 7,
            },
          }),
          { status: 201, headers: { 'Content-Type': 'application/json' } },
        ),
      )
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: [
              {
                id: 7,
                producto_id: 24,
                producto_nombre: 'Dúo Birriero',
                usuario_id: 1,
                usuario_nombre: 'Admin',
                mensaje: 'Dinámica del fin de semana',
                imagen_url: null,
                estado: 'programada',
                programado_para: futuro.toISOString(),
                fb_post_id: '555_prog',
                permalink_url: 'https://www.facebook.com/555_prog',
                con_imagen: false,
                error_mensaje: null,
                publicado_en: null,
                created_at: new Date().toISOString(),
              },
            ],
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
      )

    const wrapper = mount(PublicarFacebookModal, {
      props: {
        abierto: true,
        productos: [PRODUCTO_EJEMPLO],
      },
      global: {
        stubs: { Teleport: true },
      },
    })

    await flushPromises()

    await wrapper.find('[data-testid="btn-insertar-disclaimer-meta"]').trigger('click')
    // Segunda vez no debe duplicarlo
    await wrapper.find('[data-testid="btn-insertar-disclaimer-meta"]').trigger('click')
    const txt = (wrapper.find('#fb-mensaje').element as HTMLTextAreaElement).value
    expect(txt.match(/Facebook\/Meta/g)).toHaveLength(1)

    await wrapper.find('#fb-programar-toggle').setValue(true)
    expect(wrapper.text()).toContain('Selecciona la fecha y hora')
    expect((wrapper.find('button[type="submit"]').element as HTMLButtonElement).disabled).toBe(true)

    await wrapper.find('#fb-programar-fecha').setValue(fechaLocal)
    expect(wrapper.find('button[type="submit"]').text()).toContain('Programar en Facebook')

    await wrapper.find('form').trigger('submit')
    await flushPromises()

    expect(wrapper.text()).toContain('Publicación programada correctamente en Facebook')

    const [, init] = fetchMock.mock.calls[1] ?? []
    const payloadEnviado = JSON.parse(String(init?.body)) as Record<string, unknown>
    expect(typeof payloadEnviado.programar_para).toBe('string')

    await wrapper.find('[data-testid="btn-toggle-historial-fb"]').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Dinámica del fin de semana')
    expect(wrapper.text()).toContain('programada')
  })
})
