import { describe, expect, it } from 'vitest'
import {
  contextualGuides,
  guidesForRole,
  searchAssistantGuides,
} from './assistantGuides'

describe('assistantGuides', () => {
  it('filtra guías por multi-rol incluyendo el rol repartidor', () => {
    const repIds = guidesForRole(['repartidor']).map((g) => g.id)
    expect(repIds).toContain('entregas-reparto')
    expect(repIds).toContain('modo-offline')
    expect(repIds).not.toContain('abrir-turno')
    expect(repIds).not.toContain('config-envios-banco')

    const cajeroIds = guidesForRole(['cajero']).map((g) => g.id)
    expect(cajeroIds).toContain('abrir-turno')
    expect(cajeroIds).toContain('entregas-reparto')
    expect(cajeroIds).not.toContain('inventario-y-compras')
    expect(cajeroIds).not.toContain('config-envios-banco')

    const mixtoIds = guidesForRole(['cajero', 'repartidor']).map((g) => g.id)
    expect(mixtoIds).toContain('abrir-turno')
    expect(mixtoIds).toContain('entregas-reparto')

    const defaultIds = guidesForRole([]).map((g) => g.id)
    expect(defaultIds).toContain('abrir-turno')

    const gerenteIds = guidesForRole(['gerente']).map((g) => g.id)
    expect(gerenteIds).toContain('inventario-y-compras')
    expect(gerenteIds).toContain('venta-sugerida')
    expect(gerenteIds).toContain('reportes-pl-csv')
    expect(gerenteIds).not.toContain('config-envios-banco')

    const adminIds = guidesForRole(['administrador']).map((g) => g.id)
    expect(adminIds).toContain('config-envios-banco')
    expect(adminIds).toContain('usuarios-roles-pin')
    expect(adminIds).toContain('ia-bot-modelo')
  })

  it('devuelve sugerencias contextuales por pestaña cuando no hay consulta', () => {
    const cajaGuides = contextualGuides('caja', ['cajero'])
    expect(cajaGuides.some((g) => g.id === 'abrir-turno')).toBe(true)
    expect(cajaGuides.some((g) => g.id === 'modo-offline')).toBe(true)
    expect(searchAssistantGuides('', 'ordenes', ['cajero']).some((g) => g.id === 'validar-comprobante-wa')).toBe(true)
    expect(contextualGuides('reparto', ['repartidor']).some((g) => g.id === 'entregas-reparto')).toBe(true)
  })

  it('encuentra guías con búsqueda en texto libre y fuzzy matching', () => {
    const byReceipt = searchAssistantGuides('comprovante zoom', 'caja', ['cajero'])
    expect(byReceipt.some((g) => g.id === 'validar-comprobante-wa')).toBe(true)

    const byClabeCajero = searchAssistantGuides('CLABE', 'admin', ['cajero'])
    expect(byClabeCajero).toHaveLength(0)

    const byClabeAdmin = searchAssistantGuides('CLABE', 'admin', ['administrador'])
    expect(byClabeAdmin.some((g) => g.id === 'config-envios-banco')).toBe(true)

    const byBot = searchAssistantGuides('teléfono del bot', 'admin', ['administrador'])
    expect(byBot.some((g) => g.id === 'datos-contacto')).toBe(true)

    const byBotCajero = searchAssistantGuides('teléfono del bot', 'admin', ['cajero'])
    expect(byBotCajero.some((g) => g.id === 'datos-contacto')).toBe(false)

    const byExtra = searchAssistantGuides('consomé de cortesía', 'catalogo', ['cajero'])
    const pasos = byExtra.find((g) => g.id === 'tomar-pedido-menu')?.steps.join(' ')
    expect(pasos).toContain('consomé de cortesía (8 oz)')
    expect(pasos).toContain('solo existe para molotes')

    const byMail = searchAssistantGuides('webmail correo', 'caja', ['cajero'])
    expect(byMail.some((g) => g.id === 'correo-corporativo')).toBe(true)

    const byBluetooth = searchAssistantGuides('bluetooth auto rawbt 58mm webusb', 'ordenes', ['cajero'])
    expect(byBluetooth.some((g) => g.id === 'impresion-bluetooth-android')).toBe(true)
    const btSteps = byBluetooth.find((g) => g.id === 'impresion-bluetooth-android')?.steps.join(' ')
    expect(btSteps).toContain('Auto')
    expect(btSteps).toContain('WebUSB')
    expect(btSteps).toContain('WebSerial')
    expect(btSteps).toContain('RawBT')
    expect(btSteps).toContain('20B sin respuesta')
    expect(btSteps).toContain('Ticket de prueba (solo texto)')

    const byEmailReport = searchAssistantGuides('enviar reporte correo csv', 'admin', ['gerente'])
    expect(byEmailReport.some((g) => g.id === 'reportes-pl-csv')).toBe(true)
    expect(byEmailReport.find((g) => g.id === 'reportes-pl-csv')?.steps.join(' ')).toContain(
      'Enviar a mi correo',
    )

    const byCriticalAlerts = searchAssistantGuides('alertas fallos criticos', 'admin', ['administrador'])
    expect(byCriticalAlerts.some((g) => g.id === 'config-envios-banco')).toBe(true)
    expect(byCriticalAlerts.find((g) => g.id === 'config-envios-banco')?.steps.join(' ')).toContain(
      'Notificaciones y Alertas',
    )
  })

  it('cubre los controles de cobro, caja y ventas offline de la Fase A (v1.23.0)', () => {
    const texto = (id: string) =>
      guidesForRole(['cajero']).find((g) => g.id === id)?.steps.join(' ') ?? ''

    expect(texto('precio-libre-pin')).toContain('PIN de supervisor')
    expect(texto('precio-libre-pin')).toContain('conexión')
    expect(texto('tomar-pedido-menu')).toContain('referencia')
    expect(texto('tomar-pedido-menu')).toContain('revisa Órdenes')
    expect(texto('ventas-offline-rechazadas')).toContain('Descartar')
    expect(texto('ventas-offline-rechazadas')).toContain('solo si ya recibiste el dinero')
    expect(texto('ventas-offline-rechazadas')).toContain('no la descartes')
    expect(texto('modo-offline')).toContain('Sync offline')
    expect(texto('cerrar-turno')).toContain('Sync offline')
    expect(texto('cerrar-turno')).toContain('EN_COCINA')
    expect(texto('retiro-efectivo')).toContain('efectivo esperado')

    const hallada = searchAssistantGuides('venta rechazada descartar', 'ordenes', ['cajero'])
    expect(hallada.some((g) => g.id === 'ventas-offline-rechazadas')).toBe(true)
  })
})
