import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  DISCLAIMER_META,
  armarMensajeProducto,
  esUrlHttpsValida,
  obtenerEstadoFacebook,
  obtenerPublicacionesFacebook,
  publicarEnFacebook,
  resolverImagenAbsolutaHttps,
  validarVentanaProgramacion,
} from './facebook'

describe('facebook service', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  it('valida estrictamente URLs https://', () => {
    expect(esUrlHttpsValida('https://birriaelmuneco.com/media/foto.webp')).toBe(true)
    expect(esUrlHttpsValida('http://birriaelmuneco.com/media/foto.webp')).toBe(false)
    expect(esUrlHttpsValida('javascript:alert(1)')).toBe(false)
    expect(esUrlHttpsValida('no-es-url')).toBe(false)
    expect(esUrlHttpsValida('')).toBe(false)
    expect(esUrlHttpsValida(null)).toBe(false)
  })

  it('resuelve rutas relativas /media a URL absoluta https:// y rechaza esquemas inseguros', () => {
    expect(resolverImagenAbsolutaHttps('/media/quesabirria.webp')).toBe(
      'https://birriaelmuneco.com/media/quesabirria.webp',
    )
    expect(resolverImagenAbsolutaHttps('https://cdn.example.com/foto.jpg')).toBe(
      'https://cdn.example.com/foto.jpg',
    )
    expect(resolverImagenAbsolutaHttps('/media/x.jpg', 'http://inseguro.local')).toBe('')
    expect(resolverImagenAbsolutaHttps('http://inseguro.local/x.jpg')).toBe('')
    expect(resolverImagenAbsolutaHttps('   ')).toBe('')
    expect(resolverImagenAbsolutaHttps(undefined)).toBe('')
  })

  it('arma el texto promocional para un producto con y sin descripción', () => {
    const conDesc = armarMensajeProducto({
      nombre: 'Dúo Birriero',
      precio_base_mxn: '150.00',
      descripcion: '2 quesabirrias doradas y consomé grande.',
    })
    expect(conDesc).toContain('Dúo Birriero')
    expect(conDesc).toContain('$150.00 MXN')
    expect(conDesc).toContain('2 quesabirrias doradas')

    const sinDesc = armarMensajeProducto({
      nombre: 'Consomé Grande',
      precio_base_mxn: '65.00',
      descripcion: null,
    })
    expect(sinDesc).toContain('Consomé Grande — $65.00 MXN')
    expect(sinDesc).toContain('Birriería El Muñeco')
  })

  it('consulta estado y publica en Facebook vía API', async () => {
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
              id: '123_456',
              permalink_url: 'https://www.facebook.com/123_456',
              con_imagen: true,
            },
          }),
          { status: 201, headers: { 'Content-Type': 'application/json' } },
        ),
      )

    const estado = await obtenerEstadoFacebook('tok-1')
    expect(estado.configurado).toBe(true)
    expect(estado.facebook_url).toBe('https://www.facebook.com/birriaelmuneco')

    const resultado = await publicarEnFacebook('tok-1', {
      mensaje: '  Promo de hoy  ',
      imagen_url: ' https://birriaelmuneco.com/media/promo.webp ',
    })
    expect(resultado).toEqual({
      id: '123_456',
      permalink_url: 'https://www.facebook.com/123_456',
      con_imagen: true,
    })

    const [, init] = fetchMock.mock.calls[1] ?? []
    expect(JSON.parse(String(init?.body))).toEqual({
      mensaje: 'Promo de hoy',
      imagen_url: 'https://birriaelmuneco.com/media/promo.webp',
    })
  })

  it('envía imagen_url como null cuando se omite o queda vacía', async () => {
    const fetchMock = vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            id: '123_789',
            permalink_url: 'https://www.facebook.com/123_789',
            con_imagen: false,
          },
        }),
        { status: 201, headers: { 'Content-Type': 'application/json' } },
      ),
    )

    await publicarEnFacebook('tok-1', { mensaje: 'Solo texto', imagen_url: '   ' })
    const [, init] = fetchMock.mock.calls[0] ?? []
    expect(JSON.parse(String(init?.body))).toEqual({
      mensaje: 'Solo texto',
      imagen_url: null,
    })
  })

  it('valida la ventana de programación (+10 min a +30 días) y envía campos opcionales', async () => {
    const base = new Date('2026-12-29T12:00:00Z')
    expect(validarVentanaProgramacion('invalida', base)).toContain('válida')
    expect(validarVentanaProgramacion('2026-12-29T12:05:00Z', base)).toContain('10 minutos y 30 días')
    expect(validarVentanaProgramacion('2027-02-01T12:00:00Z', base)).toContain('10 minutos y 30 días')
    expect(validarVentanaProgramacion('2026-12-29T14:00:00Z', base)).toBeNull()
    expect(DISCLAIMER_META).toContain('Facebook/Meta')

    const fetchMock = vi
      .spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            data: {
              id: '555_1',
              permalink_url: 'https://www.facebook.com/555_1',
              con_imagen: false,
              estado: 'programada',
              programado_para: '2026-12-29T14:00:00Z',
              publicacion_id: 10,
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
                id: 10,
                producto_id: 24,
                producto_nombre: 'Dúo Birriero',
                usuario_id: 1,
                usuario_nombre: 'Admin',
                mensaje: 'Promo',
                imagen_url: null,
                estado: 'programada',
                programado_para: '2026-12-29T14:00:00Z',
                fb_post_id: '555_1',
                permalink_url: 'https://www.facebook.com/555_1',
                con_imagen: false,
                error_mensaje: null,
                publicado_en: null,
                created_at: '2026-12-29T12:00:00Z',
              },
            ],
          }),
          { status: 200, headers: { 'Content-Type': 'application/json' } },
        ),
      )

    await publicarEnFacebook('tok-1', {
      mensaje: 'Promo programada',
      producto_id: 24,
      programar_para: '2026-12-29T14:00:00Z',
      encolar: true,
    })

    const [, init] = fetchMock.mock.calls[0] ?? []
    expect(JSON.parse(String(init?.body))).toEqual({
      mensaje: 'Promo programada',
      imagen_url: null,
      producto_id: 24,
      programar_para: '2026-12-29T14:00:00Z',
      encolar: true,
    })

    const historial = await obtenerPublicacionesFacebook('tok-1')
    expect(historial).toHaveLength(1)
    expect(historial[0]?.estado).toBe('programada')
  })
})
