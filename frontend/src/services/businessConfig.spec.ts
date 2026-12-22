import { beforeEach, describe, expect, it, vi } from 'vitest'
import { DEFAULT_BUSINESS_CONFIG, loadBusinessConfig, syncBusinessConfig } from './businessConfig'

describe('businessConfig service', () => {
  beforeEach(() => {
    localStorage.clear()
    vi.restoreAllMocks()
    Object.defineProperty(navigator, 'onLine', { value: true, configurable: true })
  })

  it('devuelve default cuando no existe caché o JSON está corrupto', () => {
    expect(loadBusinessConfig()).toEqual(DEFAULT_BUSINESS_CONFIG)
    localStorage.setItem('pos_birria_business_cfg_v1', '{bad-json')
    expect(loadBusinessConfig()).toEqual(DEFAULT_BUSINESS_CONFIG)
  })

  it('sincroniza desde API, guarda ETag y maneja 304/offline/error', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            'negocio.nombre': '  Birriería Test  ',
            'negocio.direccion': 'Centro Cuautla',
            'negocio.telefono_display': '735-000-0000',
          },
        }),
        { status: 200, headers: { ETag: 'W/"abc"' } },
      ),
    )

    const updated = await syncBusinessConfig()
    expect(updated).toEqual({
      nombre: 'Birriería Test',
      direccion: 'Centro Cuautla',
      telefono_display: '735-000-0000',
    })
    expect(localStorage.getItem('pos_birria_business_cfg_etag_v1')).toBe('W/"abc"')

    // 304 Not Modified conserva valor previo
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(new Response(null, { status: 304 }))
    expect(await syncBusinessConfig()).toEqual(updated)

    // Error de red conserva valor previo
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('offline'))
    expect(await syncBusinessConfig()).toEqual(updated)

    // Modo offline no llama fetch
    Object.defineProperty(navigator, 'onLine', { value: false, configurable: true })
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
    expect(await syncBusinessConfig()).toEqual(updated)
    expect(fetchSpy).not.toHaveBeenCalled()
  })
})
