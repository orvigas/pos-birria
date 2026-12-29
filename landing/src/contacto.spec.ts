import { afterEach, describe, expect, it, vi } from 'vitest'
import {
  compartirPagina,
  construirUrlCompartirFacebook,
  enlaceWhatsapp,
  leerContacto,
  sanitizarUrlHttps,
} from './contacto'

describe('contacto de la landing desde Configuración', () => {
  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('separa el bot de órdenes del WhatsApp, teléfono y redes sociales del negocio', () => {
    expect(
      leerContacto({
        'negocio.telefono_bot': '527352782306',
        'negocio.telefono_whatsapp': '527351599988',
        'negocio.telefono_display': '+52 735 159 9988',
        'negocio.correo': ' ordenes@birriaelmuneco.com ',
        'negocio.facebook_url': ' https://www.facebook.com/birriaelmuneco/ ',
        'negocio.instagram_url': 'https://www.instagram.com/birriaelmuneco',
      }),
    ).toEqual({
      bot: '527352782306',
      whatsappNegocio: '527351599988',
      telefonoVisible: '+52 735 159 9988',
      telefonoHref: 'tel:+527351599988',
      correo: 'ordenes@birriaelmuneco.com',
      facebookUrl: 'https://www.facebook.com/birriaelmuneco/',
      instagramUrl: 'https://www.instagram.com/birriaelmuneco',
      facebookReviewsUrl: 'https://www.facebook.com/birriaelmuneco/reviews',
    })
  })

  it('no inventa datos cuando la configuración no carga', () => {
    expect(leerContacto({})).toEqual({
      bot: null,
      whatsappNegocio: null,
      telefonoVisible: null,
      telefonoHref: null,
      correo: null,
      facebookUrl: null,
      instagramUrl: null,
      facebookReviewsUrl: null,
    })
  })

  it('sanitiza estrictamente URLs https:// y rechaza http:// o javascript:', () => {
    expect(sanitizarUrlHttps('https://www.facebook.com/birriaelmuneco')).toBe(
      'https://www.facebook.com/birriaelmuneco',
    )
    expect(sanitizarUrlHttps('http://www.facebook.com/birriaelmuneco')).toBeNull()
    expect(sanitizarUrlHttps('javascript:alert(1)')).toBeNull()
    expect(sanitizarUrlHttps('no-url')).toBeNull()
    expect(sanitizarUrlHttps('')).toBeNull()

    const contacto = leerContacto({
      'negocio.facebook_url': 'javascript:alert(1)',
      'negocio.instagram_url': 'http://instagram.com/birria',
    })
    expect(contacto.facebookUrl).toBeNull()
    expect(contacto.facebookReviewsUrl).toBeNull()
    expect(contacto.instagramUrl).toBeNull()
  })

  it('construye facebookReviewsUrl con sk=reviews para URLs profile.php', () => {
    const conId = leerContacto({
      'negocio.facebook_url': 'https://www.facebook.com/profile.php?id=61597090954763',
    })
    expect(conId.facebookReviewsUrl).toBe(
      'https://www.facebook.com/profile.php?id=61597090954763&sk=reviews',
    )

    const sinQuery = leerContacto({
      'negocio.facebook_url': 'https://www.facebook.com/profile.php',
    })
    expect(sinQuery.facebookReviewsUrl).toBe(
      'https://www.facebook.com/profile.php?sk=reviews',
    )

    const corta = leerContacto({
      'negocio.facebook_url': 'https://www.facebook.com/birriaelmuneco',
    })
    expect(corta.facebookReviewsUrl).toBe('https://www.facebook.com/birriaelmuneco/reviews')
  })

  it('deja solo dígitos en los enlaces aunque se capturen con formato', () => {
    const contacto = leerContacto({
      'negocio.telefono_bot': '+52 735-278-2306',
      'negocio.telefono_display': '735 159 9988',
    })

    expect(contacto.bot).toBe('527352782306')
    expect(contacto.telefonoHref).toBe('tel:7351599988')
  })

  it('arma el enlace de WhatsApp y lo omite sin número', () => {
    expect(enlaceWhatsapp('527352782306', 'Pedido: 1x Taco')).toBe(
      'https://wa.me/527352782306?text=Pedido%3A%201x%20Taco',
    )
    expect(enlaceWhatsapp('527351599988')).toBe('https://wa.me/527351599988')
    expect(enlaceWhatsapp(null, 'Hola')).toBeUndefined()
  })

  it('construye URL de sharer.php y usa navigator.share o fallback en escritorio', async () => {
    expect(construirUrlCompartirFacebook('https://birriaelmuneco.com')).toBe(
      'https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fbirriaelmuneco.com',
    )

    const shareMock = vi.fn().mockResolvedValue(undefined)
    Object.defineProperty(globalThis, 'navigator', {
      value: { share: shareMock },
      configurable: true,
    })

    const resNativo = await compartirPagina({
      title: 'Birriería El Muñeco',
      text: 'Prueba la mejor birria',
      url: 'https://birriaelmuneco.com',
    })
    expect(resNativo).toBe('native')
    expect(shareMock).toHaveBeenCalledOnce()

    // Sin navigator.share cae a window.open con sharer.php
    Object.defineProperty(globalThis, 'navigator', {
      value: {},
      configurable: true,
    })
    const openMock = vi.fn()
    Object.defineProperty(globalThis, 'window', {
      value: { open: openMock },
      configurable: true,
    })

    const resFallback = await compartirPagina({
      title: 'Birriería El Muñeco',
      text: 'Prueba la mejor birria',
      url: 'https://birriaelmuneco.com',
    })
    expect(resFallback).toBe('facebook')
    expect(openMock).toHaveBeenCalledWith(
      'https://www.facebook.com/sharer/sharer.php?u=https%3A%2F%2Fbirriaelmuneco.com',
      '_blank',
      'noopener,noreferrer',
    )
  })
})
