export interface ContactoNegocio {
  /** Número al que llegan los pedidos (bot de WhatsApp). */
  bot: string | null
  whatsappNegocio: string | null
  telefonoVisible: string | null
  telefonoHref: string | null
  correo: string | null
}

const texto = (valor: string | undefined): string | null => valor?.trim() || null
const digitos = (valor: string | undefined): string | null => valor?.replace(/\D/g, '') || null

export function leerContacto(config: Record<string, string>): ContactoNegocio {
  const telefonoVisible = texto(config['negocio.telefono_display'])
  const marcado = digitos(telefonoVisible ?? undefined)

  return {
    bot: digitos(config['negocio.telefono_bot']),
    whatsappNegocio: digitos(config['negocio.telefono_whatsapp']),
    telefonoVisible,
    telefonoHref: marcado ? `tel:${telefonoVisible?.startsWith('+') ? '+' : ''}${marcado}` : null,
    correo: texto(config['negocio.correo']),
  }
}

export function enlaceWhatsapp(numero: string | null, mensaje?: string): string | undefined {
  if (!numero) return undefined
  const query = mensaje ? `?text=${encodeURIComponent(mensaje)}` : ''
  return `https://wa.me/${numero}${query}`
}
