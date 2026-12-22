import { describe, expect, it } from 'vitest'
import { enlaceWhatsapp, leerContacto } from './contacto'

describe('contacto de la landing desde Configuración', () => {
  it('separa el bot de órdenes del WhatsApp y teléfono del negocio', () => {
    expect(
      leerContacto({
        'negocio.telefono_bot': '527352782306',
        'negocio.telefono_whatsapp': '527351599988',
        'negocio.telefono_display': '+52 735 159 9988',
        'negocio.correo': ' ordenes@birriaelmuneco.com ',
      }),
    ).toEqual({
      bot: '527352782306',
      whatsappNegocio: '527351599988',
      telefonoVisible: '+52 735 159 9988',
      telefonoHref: 'tel:+527351599988',
      correo: 'ordenes@birriaelmuneco.com',
    })
  })

  it('no inventa datos cuando la configuración no carga', () => {
    expect(leerContacto({})).toEqual({
      bot: null,
      whatsappNegocio: null,
      telefonoVisible: null,
      telefonoHref: null,
      correo: null,
    })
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
})
