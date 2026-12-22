import { beforeEach, describe, expect, it, vi } from 'vitest'
import {
  DEFAULT_PRINTER_SETTINGS,
  escapeHtml,
  extractMapsUrl,
  formatRow,
  generarEscPosTicket,
  loadPrinterSettings,
  savePrinterSettings,
  wrapText,
} from './printer'

const ordenFixture = {
  folio: 'ORD-0001',
  creado_en: '2026-12-21T12:00:00Z',
  estado: { codigo: 'COBRADA', nombre: 'Cobrada' },
  canal_venta: { codigo: 'MESA', nombre: 'Mesa' },
  mesa: { codigo: 'M1', nombre: 'Mesa 1' },
  referencia_cliente: 'Juan <script>',
  notas: 'Dir: Centro https://maps.google.com/?q=18.8,-98.9',
  subtotal_mxn: '100.00',
  impuestos_mxn: '0.00',
  descuento_mxn: '0.00',
  total_mxn: '100.00',
  cobrado_en: '2026-12-21T12:00:00Z',
  items: [
    {
      cantidad: 2,
      nombre_snapshot: 'Taco de Birria con mucho queso y salsa especial',
      precio_unitario_mxn: '50.00',
      subtotal_mxn: '100.00',
      estado: 'activo',
      modificadores: [{ nombre_snapshot: 'Queso extra', precio_extra_mxn: '10.00' }],
      componentes: [{ cantidad: 1, nombre_snapshot: 'Consomé' }],
    },
  ],
  pagos: [{ metodo_pago: 'Efectivo', monto_mxn: '100.00', monto_recibido_mxn: '100.00', cambio_mxn: '0.00', referencia: null }],
}

describe('printer service', () => {
  beforeEach(() => {
    localStorage.clear()
    vi.restoreAllMocks()
  })

  it('guarda y carga configuración de impresora 58mm/80mm', () => {
    expect(loadPrinterSettings().paperWidth).toBe(DEFAULT_PRINTER_SETTINGS.paperWidth)
    savePrinterSettings({
      ...DEFAULT_PRINTER_SETTINGS,
      paperWidth: '80mm',
      autoCut: true,
      escPosFont: 'B',
      baudRate: 115200,
    })
    const loaded = loadPrinterSettings()
    expect(loaded.paperWidth).toBe('80mm')
    expect(loaded.autoCut).toBe(true)
    expect(loaded.baudRate).toBe(115200)
  })

  it('sanitiza HTML, envuelve texto, formatea filas y extrae URLs de Maps', () => {
    expect(escapeHtml('<script>"test"&\'x\'</script>')).toBe('&lt;script&gt;&quot;test&quot;&amp;&#39;x&#39;&lt;/script&gt;')
    expect(wrapText('Birriería El Muñeco Cuautla Morelos', 16).length).toBeGreaterThan(1)
    expect(formatRow('Taco', '$30.00', 20).length).toBe(20)
    expect(extractMapsUrl(ordenFixture.notas)).toBe('https://maps.google.com/?q=18.8,-98.9')
    expect(extractMapsUrl('Sin mapa')).toBeNull()
  })

  it('genera bytes ESC/POS para 58mm (rasgado manual) y 80mm (corte automático)', () => {
    const bytes58 = generarEscPosTicket(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, paperWidth: '58mm', autoCut: false })
    expect(bytes58).toBeInstanceOf(Uint8Array)
    expect(bytes58.length).toBeGreaterThan(50)

    const bytes80 = generarEscPosTicket(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, paperWidth: '80mm', autoCut: true, escPosFont: 'B' })
    expect(bytes80.length).toBeGreaterThan(50)
  })

  it('imprime ticket HTML y WebSerial en entorno simulado', async () => {
    const { imprimirTicketHtml, imprimirWebSerial, imprimirTicket } = await import('./printer')

    const writeDoc = vi.fn()
    const printWin = {
      document: { open: vi.fn(), write: writeDoc, close: vi.fn() },
      focus: vi.fn(),
      print: vi.fn(),
      close: vi.fn(),
    }
    vi.spyOn(window, 'open').mockReturnValue(printWin as unknown as Window)
    imprimirTicketHtml(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, paperWidth: '58mm' })
    expect(writeDoc).toHaveBeenCalled()

    // WebSerial no disponible devuelve false
    expect(await imprimirWebSerial(ordenFixture, DEFAULT_PRINTER_SETTINGS)).toBe(false)

    // WebSerial disponible y funcionando
    const write = vi.fn().mockResolvedValue(undefined)
    const releaseLock = vi.fn()
    const close = vi.fn().mockResolvedValue(undefined)
    const open = vi.fn().mockResolvedValue(undefined)
    Object.defineProperty(navigator, 'serial', {
      value: {
        requestPort: vi.fn().mockResolvedValue({
          open,
          writable: { getWriter: () => ({ write, releaseLock }) },
          close,
        }),
      },
      configurable: true,
    })
    expect(await imprimirWebSerial(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'webserial' })).toBe(true)
    expect(open).toHaveBeenCalled()
    expect(write).toHaveBeenCalled()
    expect(close).toHaveBeenCalled()

    await imprimirTicket(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'html' })
    expect(window.open).toHaveBeenCalled()
    await imprimirTicket(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'webserial' })
  })
})
