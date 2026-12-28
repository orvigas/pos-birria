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
})
