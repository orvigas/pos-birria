import { afterEach, describe, expect, it, vi } from 'vitest'
import { cargarFacebookFeed, formatearFechaRelativa } from './facebook'

describe('facebook feed de la landing', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('carga el feed público y filtra URLs inseguras', async () => {
    vi.spyOn(globalThis, 'fetch').mockResolvedValueOnce(
      new Response(
        JSON.stringify({
          data: {
            configurado: true,
            origen: 'meta',
            actualizado_en: '2026-12-28T16:00:00Z',
            posts: [
              {
                id: '1_1',
                mensaje: 'Quesabirrias recién hechas',
                creado_en: '2026-12-28T15:00:00Z',
                permalink_url: 'https://www.facebook.com/birriaelmuneco/posts/1',
                imagen_url: 'https://scontent.fbcdn.net/foto.jpg',
              },
              {
                id: '1_2',
                mensaje: 'Post malicioso',
                creado_en: null,
                permalink_url: 'javascript:alert(1)',
                imagen_url: null,
              },
            ],
          },
        }),
        { status: 200, headers: { 'Content-Type': 'application/json' } },
      ),
    )

    const feed = await cargarFacebookFeed(6)
    expect(feed.configurado).toBe(true)
    expect(feed.posts).toHaveLength(1)
    expect(feed.posts[0]?.id).toBe('1_1')
  })

  it('devuelve estructura vacía segura si falla la red o el servidor', async () => {
    vi.spyOn(globalThis, 'fetch').mockRejectedValueOnce(new Error('network down'))

    const feed = await cargarFacebookFeed(6)
    expect(feed.configurado).toBe(false)
    expect(feed.posts).toEqual([])
  })

  it('formatea fechas relativas en español correctamente', () => {
    const ahora = Date.parse('2026-12-28T18:00:00Z')
    expect(formatearFechaRelativa('2026-12-28T17:59:30Z', ahora)).toBe('Hace un momento')
    expect(formatearFechaRelativa('2026-12-28T17:45:00Z', ahora)).toBe('Hace 15 minutos')
    expect(formatearFechaRelativa('2026-12-28T16:00:00Z', ahora)).toBe('Hace 2 horas')
    expect(formatearFechaRelativa('2026-12-25T18:00:00Z', ahora)).toBe('Hace 3 días')
    expect(formatearFechaRelativa('2026-10-01T18:00:00Z', ahora)).toContain('2026')
    expect(formatearFechaRelativa(null, ahora)).toBe('')
    expect(formatearFechaRelativa('fecha-invalida', ahora)).toBe('')
  })
})
