import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
  BLE_PRINTER_CHAR_UUIDS,
  BLE_PRINTER_SERVICE_UUIDS,
  DEFAULT_BLE_CHUNK_SIZE,
  DEFAULT_BLE_WRITE_CHUNK_SIZE,
  DEFAULT_PRINTER_SETTINGS,
  DEFAULT_WEB_SERIAL_CHUNK_SIZE,
  buildRawBtIntentUrl,
  clearLogoRasterCache,
  conectarBluetooth,
  conectarImpresoraUsb,
  desconectarBluetooth,
  desconectarImpresoraUsb,
  detectarImpresoraDisponible,
  encodeEscPosCP850,
  escapeHtml,
  extractMapsUrl,
  formatRow,
  generarEscPosTicket,
  generarEscPosTicketConLogo,
  generarTicketPrueba,
  getBluetoothPrinterStatus,
  getWebSerialPrinterStatus,
  getWebUsbAuthorizedStatus,
  getWebUsbPrinterStatus,
  imprimirRawBt,
  imprimirTicket,
  imprimirTicketHtml,
  imprimirTicketPrueba,
  imprimirWebBluetooth,
  imprimirWebSerial,
  imprimirWebUsb,
  isAndroidDevice,
  isMobileDevice,
  isWebBluetoothSupported,
  isWebSerialSupported,
  isWebUsbSupported,
  loadPrinterSettings,
  onBluetoothStatusChange,
  onPrinterDevicesChange,
  rasterizarLogoEscPos,
  savePrinterSettings,
  uint8ArrayToBase64,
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
  descuento_mxn: '10.00',
  total_mxn: '90.00',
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
  pagos: [
    {
      metodo_pago: 'Efectivo',
      monto_mxn: '90.00',
      monto_recibido_mxn: '100.00',
      cambio_mxn: '10.00',
      referencia: null,
    },
  ],
}

function setNavigatorProp(prop: string, value: unknown): void {
  Object.defineProperty(navigator, prop, {
    value,
    configurable: true,
    writable: true,
  })
}

function createMockBleDevice(options?: {
  name?: string | null
  hasGatt?: boolean
  usePrimaryServices?: boolean
  primaryServicesThrows?: boolean
  characteristics?: Array<Record<string, unknown>>
}) {
  const listeners = new Map<string, Array<() => void>>()
  const disconnect = vi.fn(() => {
    gatt.connected = false
  })

  const chars = options?.characteristics ?? [
    {
      uuid: '00002af1-0000-1000-8000-00805f9b34fb',
      properties: { writeWithoutResponse: true, write: true },
      writeValueWithoutResponse: vi.fn().mockResolvedValue(undefined),
      writeValueWithResponse: vi.fn().mockResolvedValue(undefined),
      writeValue: vi.fn().mockResolvedValue(undefined),
    },
  ]

  const service = {
    uuid: BLE_PRINTER_SERVICE_UUIDS[0],
    getCharacteristics: vi.fn().mockResolvedValue(chars),
  }

  const gatt = {
    connected: false,
    connect: vi.fn(async () => {
      gatt.connected = true
      return gatt
    }),
    disconnect,
    getPrimaryServices:
      options?.usePrimaryServices === false
        ? undefined
        : vi.fn(async () => {
            if (options?.primaryServicesThrows) {
              throw new Error('GATT primary services blocked')
            }
            return [service]
          }),
    getPrimaryService: vi.fn(async (uuid: string) => {
      if (uuid === BLE_PRINTER_SERVICE_UUIDS[0]) return service
      throw new Error('Service not found')
    }),
  }

  const device = {
    id: 'ble-dev-1',
    name: options?.name === undefined ? 'BlueTooth Printer' : options.name,
    gatt: options?.hasGatt === false ? undefined : gatt,
    addEventListener: vi.fn((type: string, cb: () => void) => {
      const list = listeners.get(type) ?? []
      list.push(cb)
      listeners.set(type, list)
    }),
    removeEventListener: vi.fn((type: string, cb: () => void) => {
      const list = listeners.get(type) ?? []
      listeners.set(
        type,
        list.filter((fn) => fn !== cb),
      )
    }),
    emit(type: string) {
      for (const cb of listeners.get(type) ?? []) {
        cb()
      }
    },
  }

  return { device, gatt, service, chars, disconnect }
}

describe('printer service', () => {
  const originalUserAgent = navigator.userAgent

  beforeEach(() => {
    localStorage.clear()
    desconectarBluetooth()
    desconectarImpresoraUsb()
    clearLogoRasterCache()
    setNavigatorProp('bluetooth', undefined)
    setNavigatorProp('serial', undefined)
    setNavigatorProp('usb', undefined)
    setNavigatorProp('userAgent', originalUserAgent)
    vi.restoreAllMocks()
  })

  afterEach(() => {
    desconectarBluetooth()
    desconectarImpresoraUsb()
    clearLogoRasterCache()
  })

  it('guarda y carga configuración de impresora validando los 6 métodos, includeLogo, bleWriteMode y bleChunkSize', () => {
    expect(loadPrinterSettings()).toEqual(DEFAULT_PRINTER_SETTINGS)
    expect(DEFAULT_PRINTER_SETTINGS.printMethod).toBe('auto')
    expect(DEFAULT_PRINTER_SETTINGS.includeLogo).toBe(true)
    expect(DEFAULT_PRINTER_SETTINGS.bleWriteMode).toBe('auto')
    expect(DEFAULT_PRINTER_SETTINGS.bleChunkSize).toBe(64)
    expect(DEFAULT_BLE_CHUNK_SIZE).toBe(20)
    expect(DEFAULT_BLE_WRITE_CHUNK_SIZE).toBe(64)
    expect(DEFAULT_WEB_SERIAL_CHUNK_SIZE).toBe(64)

    for (const method of ['auto', 'bluetooth', 'webusb', 'webserial', 'rawbt', 'html'] as const) {
      savePrinterSettings({
        ...DEFAULT_PRINTER_SETTINGS,
        paperWidth: '80mm',
        printMethod: method,
        autoCut: true,
        escPosFont: 'B',
        baudRate: 115200,
        includeLogo: false,
        bleWriteMode: 'without-response',
        bleChunkSize: 20,
      })
      const loaded = loadPrinterSettings()
      expect(loaded.paperWidth).toBe('80mm')
      expect(loaded.printMethod).toBe(method)
      expect(loaded.autoCut).toBe(true)
      expect(loaded.baudRate).toBe(115200)
      expect(loaded.includeLogo).toBe(false)
      expect(loaded.bleWriteMode).toBe('without-response')
      expect(loaded.bleChunkSize).toBe(20)
    }

    // Valores corruptos en localStorage caen a defaults seguros
    localStorage.setItem(
      'pos_birria_printer_settings_v1',
      JSON.stringify({
        printMethod: 'invalido',
        bleWriteMode: 'invalido',
        bleChunkSize: 0,
        baudRate: 1234,
        includeLogo: 'si',
      }),
    )
    const fallback = loadPrinterSettings()
    expect(fallback.printMethod).toBe('auto')
    expect(fallback.bleWriteMode).toBe('auto')
    expect(fallback.bleChunkSize).toBe(64)
    expect(fallback.baudRate).toBe(9600)
    expect(fallback.includeLogo).toBe(true)

    localStorage.setItem('pos_birria_printer_settings_v1', '{json-roto')
    expect(loadPrinterSettings()).toEqual(DEFAULT_PRINTER_SETTINGS)

    // Migración v1.8.0: bleChunkSize: 20 sin _v vuelve al default 64 B
    localStorage.setItem(
      'pos_birria_printer_settings_v1',
      JSON.stringify({ paperWidth: '58mm', printMethod: 'bluetooth', bleChunkSize: 20 }),
    )
    expect(loadPrinterSettings().bleChunkSize).toBe(64)

    // Override explícito guardado en v2 sí conserva bleChunkSize: 20
    savePrinterSettings({ ...DEFAULT_PRINTER_SETTINGS, bleChunkSize: 20 })
    expect(loadPrinterSettings().bleChunkSize).toBe(20)
  })

  it('detecta capacidades del dispositivo (WebBluetooth, WebSerial, Android y móvil)', () => {
    expect(isWebBluetoothSupported()).toBe(false)
    expect(isWebSerialSupported()).toBe(false)
    expect(isAndroidDevice()).toBe(false)
    expect(isMobileDevice()).toBe(false)

    setNavigatorProp('bluetooth', { requestDevice: vi.fn() })
    setNavigatorProp('serial', { requestPort: vi.fn() })
    setNavigatorProp(
      'userAgent',
      'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 Chrome/126.0.0.0 Mobile Safari/537.36',
    )

    expect(isWebBluetoothSupported()).toBe(true)
    expect(isWebSerialSupported()).toBe(true)
    expect(isAndroidDevice()).toBe(true)
    expect(isMobileDevice()).toBe(true)

    setNavigatorProp('userAgent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)')
    expect(isAndroidDevice()).toBe(false)
    expect(isMobileDevice()).toBe(true)
  })

  it('sanitiza HTML, envuelve texto largo, formatea filas y extrae URLs de Maps', () => {
    expect(escapeHtml('<script>"test"&\'x\'</script>')).toBe(
      '&lt;script&gt;&quot;test&quot;&amp;&#39;x&#39;&lt;/script&gt;',
    )
    expect(wrapText('   ', 16)).toEqual([])
    expect(wrapText('Birriería El Muñeco Cuautla Morelos', 16).length).toBeGreaterThan(1)
    expect(wrapText('PalabraSuperLarguisimaSinEspacios', 10)).toEqual([
      'PalabraSup',
      'erLarguisi',
      'maSinEspac',
      'ios',
    ])
    expect(formatRow('Taco', '$30.00', 20).length).toBe(20)
    expect(formatRow('Taco de birria muy largo para una sola linea', '$150.00', 20)).toContain('\n')
    expect(formatRow('   ', '$10.00', 10)).toBe('    $10.00')
    expect(extractMapsUrl(ordenFixture.notas)).toBe('https://maps.google.com/?q=18.8,-98.9')
    expect(extractMapsUrl('Sin mapa')).toBeNull()
    expect(extractMapsUrl(null)).toBeNull()
  })

  it('codifica texto en CP850 (ESC t 2) preservando acentos, ñ, ¡, ¿ y °', () => {
    const brand = encodeEscPosCP850('BIRRIERÍA EL MUÑECO')
    expect(Array.from(brand)).toContain(0xd6) // Í
    expect(Array.from(brand)).toContain(0xa5) // Ñ

    const thanks = encodeEscPosCP850('¡Gracias!')
    expect(thanks[0]).toBe(0xad) // ¡

    const spanish = encodeEscPosCP850('áéíóúüñÁÉÍÓÚÜÑ¿¡°\u00a0\u202f')
    expect(Array.from(spanish)).toEqual([
      0xa0, 0x82, 0xa1, 0xa2, 0xa3, 0x81, 0xa4,
      0xb5, 0x90, 0xd6, 0xe0, 0xe9, 0x9a, 0xa5,
      0xa8, 0xad, 0xf8, 0x20, 0x20,
    ])

    // Fallback NFD a ASCII y carácter fuera de rango
    const fallback = encodeEscPosCP850('ç')
    expect(fallback[0]).toBe('c'.charCodeAt(0))
    // Emoji / Unicode no-CP850 en wrapText se sanitiza limpiamente
    expect(wrapText('Birria 🌮', 20)).toEqual(['Birria'])
  })

  it('genera ticket de prueba y bytes ESC/POS CP850 para 58mm y 80mm', () => {
    const prueba = generarTicketPrueba()
    expect(prueba.folio).toBe('PRUEBA-001')
    expect(prueba.items.length).toBeGreaterThan(0)

    const bytes58 = generarEscPosTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      paperWidth: '58mm',
      autoCut: false,
    })
    expect(bytes58).toBeInstanceOf(Uint8Array)
    expect(bytes58.length).toBeGreaterThan(50)
    // ESC @ + ESC t 2 (CP850)
    expect(Array.from(bytes58.slice(0, 5))).toEqual([0x1b, 0x40, 0x1b, 0x74, 0x02])
    // Contiene ¡ (0xad) de "¡Gracias por su preferencia!" y é (0x82) de "Consomé"
    expect(Array.from(bytes58)).toContain(0xad)
    expect(Array.from(bytes58)).toContain(0x82)

    const bytes80 = generarEscPosTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      paperWidth: '80mm',
      autoCut: true,
      escPosFont: 'B',
    })
    expect(bytes80.length).toBeGreaterThan(50)
  })

  it('rasteriza logo SVG a GS v 0 con caché y cae limpiamente en error o sin canvas', async () => {
    // Dimensiones inválidas (0, negativas o NaN) devuelven vacío sin emitir GS v 0 corrupto
    expect((await rasterizarLogoEscPos('/logo-ticket-lineart.svg', 0)).length).toBe(0)
    expect((await rasterizarLogoEscPos('/logo-ticket-lineart.svg', -16)).length).toBe(0)
    expect((await rasterizarLogoEscPos('/logo-ticket-lineart.svg', Number.NaN)).length).toBe(0)

    // En jsdom por defecto (sin canvas 2D) retorna vacío sin lanzar error
    const emptyNoCanvas = await rasterizarLogoEscPos('/logo-ticket-lineart.svg', 16)
    expect(emptyNoCanvas.length).toBe(0)

    // Mock de canvas 2D + Image exitosa
    const pixelData = new Uint8ClampedArray(16 * 16 * 4)
    // Primer pixel negro opaco -> bit 0x80 en primer byte raster
    pixelData[0] = 0
    pixelData[1] = 0
    pixelData[2] = 0
    pixelData[3] = 255
    // Segundo pixel blanco opaco -> bit 0
    pixelData[4] = 255
    pixelData[5] = 255
    pixelData[6] = 255
    pixelData[7] = 255

    const mockCtx = {
      fillStyle: '',
      fillRect: vi.fn(),
      drawImage: vi.fn(),
      getImageData: vi.fn(() => ({ data: pixelData })),
    }
    const origCreateElement = document.createElement.bind(document)
    const createElSpy = vi.spyOn(document, 'createElement').mockImplementation(((tag: string) => {
      if (tag === 'canvas') {
        return {
          width: 0,
          height: 0,
          getContext: vi.fn(() => mockCtx),
        } as unknown as HTMLCanvasElement
      }
      return origCreateElement(tag)
    }) as typeof document.createElement)

    const OriginalImage = globalThis.Image
    class MockImageSuccess {
      crossOrigin = ''
      onload: (() => void) | null = null
      onerror: ((err: unknown) => void) | null = null
      set src(_value: string) {
        queueMicrotask(() => this.onload?.())
      }
    }
    globalThis.Image = MockImageSuccess as unknown as typeof Image

    try {
      const raster = await rasterizarLogoEscPos('/logo-ticket-lineart.svg', 16)
      // GS v 0 m xL xH yL yH = 0x1d 0x76 0x30 0x00 0x02 0x00 0x10 0x00
      expect(Array.from(raster.slice(0, 8))).toEqual([0x1d, 0x76, 0x30, 0x00, 2, 0, 16, 0])
      expect(raster[8]).toBe(0x80)
      expect(raster.length).toBe(8 + 2 * 16)

      // Segunda llamada usa caché (no vuelve a invocar getImageData)
      const cached = await rasterizarLogoEscPos('/logo-ticket-lineart.svg', 16)
      expect(cached).toBe(raster)
      expect(mockCtx.getImageData).toHaveBeenCalledTimes(1)

      // generarEscPosTicketConLogo antepone initCenter + raster + LF SIN doble ESC @
      const fullWithLogo = await generarEscPosTicketConLogo(ordenFixture, DEFAULT_PRINTER_SETTINGS, '/logo-ticket-lineart.svg')
      expect(Array.from(fullWithLogo.slice(0, 8))).toEqual([0x1b, 0x40, 0x1b, 0x74, 0x02, 0x1b, 0x61, 0x01])
      expect(Array.from(fullWithLogo.slice(8, 12))).toEqual([0x1d, 0x76, 0x30, 0x00])
      // Verificar que después del raster + LF NO vuelve a aparecer ESC @ (0x1b, 0x40)
      const afterLogo = Array.from(fullWithLogo.slice(8 + raster.length + 1, 8 + raster.length + 4))
      expect(afterLogo.slice(0, 2)).not.toEqual([0x1b, 0x40])

      // includeLogo: false omite completamente el raster GS v 0
      const withoutLogo = await generarEscPosTicketConLogo(
        ordenFixture,
        { ...DEFAULT_PRINTER_SETTINGS, includeLogo: false },
        '/logo-ticket-lineart.svg',
      )
      expect(withoutLogo).toEqual(generarEscPosTicket(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, includeLogo: false }))

      // Error al cargar imagen retorna Uint8Array(0) sin lanzar
      clearLogoRasterCache()
      class MockImageError {
        crossOrigin = ''
        onload: (() => void) | null = null
        onerror: ((err: unknown) => void) | null = null
        set src(_value: string) {
          queueMicrotask(() => this.onerror?.(new Error('404')))
        }
      }
      globalThis.Image = MockImageError as unknown as typeof Image
      const failed = await rasterizarLogoEscPos('/missing.svg', 16)
      expect(failed.length).toBe(0)
      const fallbackTicket = await generarEscPosTicketConLogo(ordenFixture, DEFAULT_PRINTER_SETTINGS, '/missing.svg')
      expect(fallbackTicket).toEqual(generarEscPosTicket(ordenFixture, DEFAULT_PRINTER_SETTINGS))
    } finally {
      globalThis.Image = OriginalImage
      createElSpy.mockRestore()
    }
  })

  it('convierte Uint8Array a Base64 de forma segura y construye Intent URI oficial de RawBT', () => {
    const largeBytes = new Uint8Array(6000)
    for (let i = 0; i < largeBytes.length; i++) {
      largeBytes[i] = i % 256
    }
    const base64 = uint8ArrayToBase64(largeBytes)
    expect(base64.length).toBeGreaterThan(1000)

    const intentUrl = buildRawBtIntentUrl(new Uint8Array([0x1b, 0x40]))
    expect(intentUrl).toBe(
      `intent:base64,${btoa('\x1b@')}#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`,
    )
  })

  it('imprime con RawBT usando Intent URI y reporta errores si falla el opener', () => {
    const opener = vi.fn()
    const okRes = imprimirRawBt(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'rawbt' }, opener)
    expect(okRes.ok).toBe(true)
    expect(okRes.methodUsed).toBe('rawbt')
    expect(okRes.fallbackUsed).toBe(false)
    expect(opener).toHaveBeenCalledTimes(1)
    expect(opener.mock.calls[0][0]).toMatch(
      /^intent:base64,[A-Za-z0-9+/=]+#Intent;scheme=rawbt;package=ru\.a402d\.rawbtprinter;end;$/,
    )

    const failRes = imprimirRawBt(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'rawbt' },
      () => {
        throw new Error('Intent bloqueado')
      },
    )
    expect(failRes.ok).toBe(false)
    expect(failRes.message).toContain('Intent bloqueado')
  })

  it('auto-conecta, auto-reconecta, prioriza write (64 B) sobre writeWithoutResponse (20 B) y maneja cancelación BLE', async () => {
    // Sin soporte en navegador
    await expect(conectarBluetooth()).rejects.toThrow(/no soporta Web Bluetooth/i)
    const noSupportPrint = await imprimirWebBluetooth(ordenFixture)
    expect(noSupportPrint.ok).toBe(false)
    expect(noSupportPrint.methodUsed).toBe('bluetooth')

    // Usuario cancela el selector Bluetooth (NotFoundError) -> error claro sin fallback
    const cancelErr = Object.assign(new Error('User cancelled'), { name: 'NotFoundError' })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockRejectedValue(cancelErr) })
    const cancelRes = await imprimirWebBluetooth(ordenFixture)
    expect(cancelRes).toEqual({
      ok: false,
      methodUsed: 'bluetooth',
      fallbackUsed: false,
      message: 'Selección de impresora Bluetooth cancelada.',
    })

    // Error genérico de conexión BLE durante auto-conexión
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockRejectedValue(new Error('Bluetooth apagado')) })
    const errConnRes = await imprimirWebBluetooth(ordenFixture)
    expect(errConnRes.ok).toBe(false)
    expect(errConnRes.message).toContain('Bluetooth apagado')

    // Auto-conexión directa al imprimir (sin llamar conectarBluetooth() antes) + prioridad write (64 B)
    const mock1 = createMockBleDevice({ name: 'BlueTooth Printer' })
    const requestDevice = vi.fn().mockResolvedValue(mock1.device)
    setNavigatorProp('bluetooth', { requestDevice })

    const writeWithResp = mock1.chars[0].writeValueWithResponse as ReturnType<typeof vi.fn>
    const writeNoResp = mock1.chars[0].writeValueWithoutResponse as ReturnType<typeof vi.fn>
    const autoConnRes = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'bluetooth' },
      { chunkDelayMs: 0 },
    )
    expect(autoConnRes.ok).toBe(true)
    expect(autoConnRes.methodUsed).toBe('bluetooth')
    expect(autoConnRes.fallbackUsed).toBe(false)
    expect(requestDevice).toHaveBeenCalledTimes(1)
    expect(writeWithResp).toHaveBeenCalled()
    expect(writeNoResp).not.toHaveBeenCalled()
    for (const [chunk] of writeWithResp.mock.calls) {
      expect((chunk as Uint8Array).length).toBeLessThanOrEqual(64)
    }
    expect((writeWithResp.mock.calls[0][0] as Uint8Array).length).toBe(64)

    // Evento gattserverdisconnected limpia characteristic pero mantiene dispositivo en caché para auto-reconexión
    mock1.gatt.connected = false
    mock1.device.emit('gattserverdisconnected')
    expect(getBluetoothPrinterStatus().connected).toBe(false)
    expect(getBluetoothPrinterStatus().deviceName).toBeNull()

    // Siguiente impresión auto-reconecta con gatt.connect() SIN reabrir requestDevice
    mock1.gatt.connect.mockClear()
    const autoReconnRes = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'bluetooth' },
      { chunkDelayMs: 0 },
    )
    expect(autoReconnRes.ok).toBe(true)
    expect(requestDevice).toHaveBeenCalledTimes(1)
    expect(mock1.gatt.connect).toHaveBeenCalledTimes(1)
    expect(getBluetoothPrinterStatus().connected).toBe(true)

    // Si al auto-reconectar ya no existe característica escribible -> limpia conexión y reporta error
    mock1.gatt.connected = false
    mock1.device.emit('gattserverdisconnected')
    mock1.service.getCharacteristics.mockResolvedValueOnce([])
    const lostCharRes = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'bluetooth' },
      { chunkDelayMs: 0 },
    )
    expect(lostCharRes.ok).toBe(false)
    expect(lostCharRes.message).toContain('al reconectar')
    expect(getBluetoothPrinterStatus().connected).toBe(false)

    // Si gatt.connect() falla al auto-reconectar (impresora apagada/cambiada), limpia caché y reabre selector
    const mockStale = createMockBleDevice({ name: 'Impresora Vieja' })
    const mockFresh = createMockBleDevice({ name: 'Impresora Nueva' })
    const reqFallback = vi
      .fn()
      .mockResolvedValueOnce(mockStale.device)
      .mockResolvedValueOnce(mockFresh.device)
    setNavigatorProp('bluetooth', { requestDevice: reqFallback })
    await conectarBluetooth()
    mockStale.gatt.connected = false
    mockStale.device.emit('gattserverdisconnected')
    mockStale.gatt.connect.mockRejectedValueOnce(new Error('GATT Server is disconnected'))

    const recoveredPickRes = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'bluetooth' },
      { chunkDelayMs: 0 },
    )
    expect(recoveredPickRes.ok).toBe(true)
    expect(reqFallback).toHaveBeenCalledTimes(2)
    expect(getBluetoothPrinterStatus().deviceName).toBe('Impresora Nueva')

    // Si solo soporta writeWithoutResponse -> usa writeValueWithoutResponse con chunks de 20 bytes por defecto
    desconectarBluetooth()
    const writeOnlyNoResp = vi.fn().mockResolvedValue(undefined)
    const mockNoResp = createMockBleDevice({
      name: 'MPT-II BLE',
      characteristics: [
        {
          properties: { writeWithoutResponse: true, write: false },
          writeValueWithoutResponse: writeOnlyNoResp,
        },
      ],
    })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockNoResp.device) })
    const noRespRes = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'bluetooth' },
      { chunkDelayMs: 0 },
    )
    expect(noRespRes.ok).toBe(true)
    expect(writeOnlyNoResp.mock.calls.length).toBeGreaterThan(3)
    for (const [chunk] of writeOnlyNoResp.mock.calls) {
      expect((chunk as Uint8Array).length).toBeLessThanOrEqual(20)
    }
  })

  it('soporta fallback de descubrimiento BLE por UUID, writeValueWithResponse, writeValue y errores BLE', async () => {
    // 1) Fallback a getPrimaryService + writeValueWithResponse
    const writeWithResp = vi.fn().mockResolvedValue(undefined)
    const mockFallback = createMockBleDevice({
      name: null,
      primaryServicesThrows: true,
      characteristics: [
        {
          properties: { writeWithoutResponse: false, write: true },
          writeValueWithResponse: writeWithResp,
        },
      ],
    })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockFallback.device) })
    const status1 = await conectarBluetooth()
    expect(status1.deviceName).toBe('Impresora BLE')

    const res1 = await imprimirWebBluetooth(ordenFixture, { bleChunkSize: 64 }, { chunkDelayMs: 0 })
    expect(res1.ok).toBe(true)
    expect(writeWithResp).toHaveBeenCalled()

    // 2) Fallback a writeValue (API legada)
    const writeLegacy = vi.fn().mockResolvedValue(undefined)
    const mockLegacy = createMockBleDevice({
      name: 'ZJ-5805',
      usePrimaryServices: false,
      characteristics: [
        {
          properties: { write: true },
          writeValue: writeLegacy,
        },
      ],
    })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockLegacy.device) })
    await conectarBluetooth()
    // Desconectó dispositivo previo al reconectar
    expect(mockFallback.disconnect).toHaveBeenCalled()

    const res2 = await imprimirWebBluetooth(ordenFixture, { bleChunkSize: 128 }, { chunkDelayMs: 1 })
    expect(res2.ok).toBe(true)
    expect(writeLegacy).toHaveBeenCalled()

    // 3) Error durante escritura BLE no bloquea el mutex
    writeLegacy.mockRejectedValueOnce(new Error('GATT disconnected'))
    const errRes = await imprimirWebBluetooth(ordenFixture, { bleChunkSize: 128 }, { chunkDelayMs: 0 })
    expect(errRes.ok).toBe(false)
    expect(errRes.message).toContain('GATT disconnected')

    writeLegacy.mockResolvedValueOnce(undefined)
    const recoveredRes = await imprimirWebBluetooth(ordenFixture, { bleChunkSize: 512 }, { chunkDelayMs: 0 })
    expect(recoveredRes.ok).toBe(true)

    // 4) Característica sin método de escritura
    const mockNoMethod = createMockBleDevice({
      characteristics: [{ properties: { write: true } }],
    })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockNoMethod.device) })
    await conectarBluetooth()
    const noMethodRes = await imprimirWebBluetooth(ordenFixture, { bleChunkSize: 64 }, { chunkDelayMs: 0 })
    expect(noMethodRes.ok).toBe(false)
    expect(noMethodRes.message).toContain('método de escritura')

    // 5) Dispositivo sin características escribibles (Classic SPP-only)
    const mockSppOnly = createMockBleDevice({
      characteristics: [{ properties: { write: false, writeWithoutResponse: false } }],
    })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockSppOnly.device) })
    await expect(conectarBluetooth()).rejects.toThrow(/RawBT/i)
    expect(mockSppOnly.disconnect).toHaveBeenCalled()

    // 6) Dispositivo sin GATT
    const mockNoGatt = createMockBleDevice({ hasGatt: false })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockNoGatt.device) })
    await expect(conectarBluetooth()).rejects.toThrow(/BLE GATT/i)
  })

  it('imprime ticket HTML, WebSerial y orquesta imprimirTicket para los 4 métodos', async () => {
    const writeDoc = vi.fn()
    const printWin = {
      document: { open: vi.fn(), write: writeDoc, close: vi.fn() },
      focus: vi.fn(),
      print: vi.fn(),
      close: vi.fn(),
    }
    const openSpy = vi.spyOn(window, 'open').mockReturnValue(printWin as unknown as Window)

    expect(imprimirTicketHtml(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, paperWidth: '58mm' })).toBe(true)
    expect(imprimirTicketHtml(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, paperWidth: '80mm' })).toBe(true)
    expect(writeDoc).toHaveBeenCalledTimes(2)
    expect(writeDoc.mock.calls[0][0]).toContain('/logo-ticket-lineart.svg')
    expect(writeDoc.mock.calls[0][0]).not.toContain('58mm auto')
    expect(writeDoc.mock.calls[1][0]).not.toContain('80mm auto')
    expect(writeDoc.mock.calls[0][0]).toContain('@page { margin:')
    expect(writeDoc.mock.calls[0][0]).toContain('document.images')

    // Modo 'auto' en escritorio (sin móvil) -> usa HTML
    const autoDesktopRes = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'auto',
    })
    expect(autoDesktopRes.ok).toBe(true)
    expect(autoDesktopRes.methodUsed).toBe('html')
    expect(autoDesktopRes.fallbackUsed).toBe(false)

    // Modo 'auto' en escritorio con popup bloqueado -> ok: false
    openSpy.mockReturnValueOnce(null)
    const autoBlockedRes = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'auto',
    })
    expect(autoBlockedRes.ok).toBe(false)
    expect(autoBlockedRes.methodUsed).toBe('html')

    // Modo 'auto' en Android + Web Bluetooth -> usa Bluetooth BLE directamente sin abrir diálogo HTML
    openSpy.mockClear()
    setNavigatorProp(
      'userAgent',
      'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 Chrome/126.0.0.0 Mobile Safari/537.36',
    )
    const mockAutoBle = createMockBleDevice({ name: 'BlueTooth Printer' })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockAutoBle.device) })
    const autoAndroidRes = await imprimirTicket(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'auto' },
      { bleChunkDelayMs: 0 },
    )
    expect(autoAndroidRes.ok).toBe(true)
    expect(autoAndroidRes.methodUsed).toBe('bluetooth')
    expect(autoAndroidRes.fallbackUsed).toBe(false)
    expect(openSpy).not.toHaveBeenCalled()
    desconectarBluetooth()
    setNavigatorProp('bluetooth', undefined)
    setNavigatorProp('userAgent', originalUserAgent)

    // Popup bloqueado en HTML
    openSpy.mockReturnValueOnce(null)
    const blockedRes = await imprimirTicket(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'html' })
    expect(blockedRes.ok).toBe(false)
    expect(blockedRes.methodUsed).toBe('html')

    // HTML normal
    const htmlRes = await imprimirTicket(ordenFixture, { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'html' })
    expect(htmlRes.ok).toBe(true)
    expect(htmlRes.methodUsed).toBe('html')
    expect(htmlRes.fallbackUsed).toBe(false)

    // WebSerial no disponible -> SIN fallback silencioso a HTML
    const serialNoSupport = await imprimirWebSerial(ordenFixture, DEFAULT_PRINTER_SETTINGS)
    expect(serialNoSupport.ok).toBe(false)
    expect(serialNoSupport.methodUsed).toBe('webserial')
    expect(serialNoSupport.fallbackUsed).toBe(false)

    openSpy.mockClear()
    const serialTicketNoSupport = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webserial',
    })
    expect(serialTicketNoSupport.ok).toBe(false)
    expect(serialTicketNoSupport.methodUsed).toBe('webserial')
    expect(serialTicketNoSupport.fallbackUsed).toBe(false)
    expect(openSpy).not.toHaveBeenCalled()

    // WebSerial disponible: reutiliza getPorts(), envía en chunks de 64 B y cierra limpiamente
    const write = vi.fn().mockResolvedValue(undefined)
    const releaseLock = vi.fn()
    const writerClose = vi.fn().mockResolvedValue(undefined)
    const close = vi.fn().mockResolvedValue(undefined)
    const open = vi.fn().mockResolvedValue(undefined)
    const portObj = {
      open,
      writable: { getWriter: () => ({ write, releaseLock, close: writerClose }) },
      close,
    }
    const getPorts = vi.fn().mockResolvedValue([portObj])
    const requestPort = vi.fn().mockResolvedValue(portObj)
    setNavigatorProp('serial', { getPorts, requestPort })
    const serialOk = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webserial',
    })
    expect(serialOk.ok).toBe(true)
    expect(serialOk.methodUsed).toBe('webserial')
    expect(serialOk.fallbackUsed).toBe(false)
    expect(getPorts).toHaveBeenCalledTimes(1)
    expect(requestPort).not.toHaveBeenCalled()
    expect(open).toHaveBeenCalled()
    expect(write.mock.calls.length).toBeGreaterThan(1)
    for (const [chunk] of write.mock.calls) {
      expect((chunk as Uint8Array).length).toBeLessThanOrEqual(64)
    }
    expect(writerClose).toHaveBeenCalled()
    expect(releaseLock).toHaveBeenCalled()
    expect(close).toHaveBeenCalled()

    // WebSerial con error en writer.write() libera lock en finally y NO hace fallback a HTML
    const failingWrite = vi.fn().mockRejectedValue(new Error('Cable desconectado'))
    const failingReleaseLock = vi.fn()
    const failingClose = vi.fn().mockResolvedValue(undefined)
    setNavigatorProp('serial', {
      getPorts: vi.fn().mockResolvedValue([
        {
          open: vi.fn().mockResolvedValue(undefined),
          writable: { getWriter: () => ({ write: failingWrite, releaseLock: failingReleaseLock }) },
          close: failingClose,
        },
      ]),
      requestPort: vi.fn(),
    })
    openSpy.mockClear()
    const serialWriteErr = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webserial',
    })
    expect(serialWriteErr.ok).toBe(false)
    expect(serialWriteErr.methodUsed).toBe('webserial')
    expect(serialWriteErr.fallbackUsed).toBe(false)
    expect(serialWriteErr.message).toContain('Cable desconectado')
    expect(failingReleaseLock).toHaveBeenCalledTimes(1)
    expect(failingClose).toHaveBeenCalledTimes(1)
    expect(openSpy).not.toHaveBeenCalled()

    // WebSerial con NotFoundError (cancelación) -> SIN fallback silencioso a HTML
    setNavigatorProp('serial', {
      getPorts: vi.fn().mockResolvedValue([]),
      requestPort: vi.fn().mockRejectedValue(Object.assign(new Error('Cancelled'), { name: 'NotFoundError' })),
    })
    openSpy.mockClear()
    const serialErrNoFallback = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webserial',
    })
    expect(serialErrNoFallback.ok).toBe(false)
    expect(serialErrNoFallback.fallbackUsed).toBe(false)
    expect(serialErrNoFallback.methodUsed).toBe('webserial')
    expect(openSpy).not.toHaveBeenCalled()

    // Bluetooth vía imprimirTicket (sin abrir diálogo HTML cuando no está conectado)
    openSpy.mockClear()
    const bleRes = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'bluetooth',
    })
    expect(bleRes.ok).toBe(false)
    expect(bleRes.methodUsed).toBe('bluetooth')
    expect(bleRes.fallbackUsed).toBe(false)
    expect(openSpy).not.toHaveBeenCalled()

    // RawBT vía imprimirTicket (verifica Intent URI exacto y que no abre diálogo HTML)
    const openedUris: string[] = []
    const rawbtRes = await imprimirTicket(
      ordenFixture,
      {
        ...DEFAULT_PRINTER_SETTINGS,
        printMethod: 'rawbt',
      },
      { rawbtOpenUri: (uri) => openedUris.push(uri) },
    )
    expect(rawbtRes.ok).toBe(true)
    expect(rawbtRes.methodUsed).toBe('rawbt')
    expect(rawbtRes.fallbackUsed).toBe(false)
    expect(openedUris).toHaveLength(1)
    expect(openedUris[0]).toMatch(
      /^intent:base64,[A-Za-z0-9+/=]+#Intent;scheme=rawbt;package=ru\.a402d\.rawbtprinter;end;$/,
    )
    expect(openSpy).not.toHaveBeenCalled()
  })

  it('reconectar al mismo dispositivo BLE no lo desconecta y notifica estado en vivo', async () => {
    const events: Array<{ connected: boolean; deviceName: string | null }> = []
    const unsubscribe = onBluetoothStatusChange((st) => {
      events.push({ connected: st.connected, deviceName: st.deviceName })
    })

    const mockSame = createMockBleDevice({ name: 'BlueTooth Printer' })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockSame.device) })

    const first = await conectarBluetooth()
    expect(first.connected).toBe(true)
    expect(mockSame.disconnect).not.toHaveBeenCalled()

    // Reconectar exactamente al mismo objeto device (comportamiento real de Chrome Web Bluetooth)
    const second = await conectarBluetooth()
    expect(second.connected).toBe(true)
    expect(second.deviceName).toBe('BlueTooth Printer')
    expect(mockSame.disconnect).not.toHaveBeenCalled()

    // Desconexión física por evento notifica en vivo
    mockSame.gatt.connected = false
    mockSame.device.emit('gattserverdisconnected')
    expect(getBluetoothPrinterStatus().connected).toBe(false)
    expect(events[events.length - 1]).toEqual({ connected: false, deviceName: null })

    // Reconectar y desconectar manualmente
    await conectarBluetooth()
    desconectarBluetooth()
    expect(events[events.length - 1]).toEqual({ connected: false, deviceName: null })

    const countBeforeUnsub = events.length
    unsubscribe()
    await conectarBluetooth()
    expect(events.length).toBe(countBeforeUnsub)
  })

  it('serializa impresiones BLE concurrentes mediante mutex y aborta si se desconecta en cola', async () => {
    const orderLog: string[] = []
    let callIndex = 0
    const writeNoResp = vi.fn(async (chunk: Uint8Array) => {
      const idx = ++callIndex
      orderLog.push(`start-${idx}-${chunk.length}`)
      await new Promise((r) => setTimeout(r, 2))
      orderLog.push(`end-${idx}-${chunk.length}`)
    })

    const mockBle = createMockBleDevice({
      name: 'MPT-II',
      characteristics: [
        {
          properties: { writeWithoutResponse: true },
          writeValueWithoutResponse: writeNoResp,
        },
      ],
    })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockBle.device) })
    await conectarBluetooth()

    // Dos trabajos concurrentes no deben intercalar chunks (sin "GATT operation already in progress")
    const [r1, r2] = await Promise.all([
      imprimirWebBluetooth(ordenFixture, { bleChunkSize: 200 }, { chunkDelayMs: 0 }),
      imprimirWebBluetooth(ordenFixture, { bleChunkSize: 200 }, { chunkDelayMs: 0 }),
    ])
    expect(r1.ok).toBe(true)
    expect(r2.ok).toBe(true)
    for (let i = 0; i < orderLog.length; i += 2) {
      expect(orderLog[i]).toMatch(/^start-/)
      expect(orderLog[i + 1]).toMatch(/^end-/)
    }

    // Si se desconecta mientras el segundo trabajo espera en cola, aborta limpiamente
    writeNoResp.mockImplementationOnce(async () => {
      await new Promise((r) => setTimeout(r, 5))
      desconectarBluetooth()
    })
    const shortTicket = generarTicketPrueba()
    const p1 = imprimirWebBluetooth(shortTicket, { bleChunkSize: 512 }, { chunkDelayMs: 0 })
    const p2 = imprimirWebBluetooth(shortTicket, { bleChunkSize: 512 }, { chunkDelayMs: 0 })
    const [resA, resB] = await Promise.all([p1, p2])
    expect(resA.ok).toBe(true)
    expect(resB.ok).toBe(false)
    expect(resB.message).toContain('desconectó')
  })

  it('imprime item.notas y bloque de entrega WhatsApp (DOMICILIO, COMER_AQUI y RECOGER) en ESC/POS y HTML', () => {
    const ordenDomicilio = {
      ...ordenFixture,
      contacto_whatsapp: {
        tipo_entrega: 'DOMICILIO' as const,
        direccion_entrega: 'Av. Reforma 123, Centro',
        referencias_domicilio: 'Casa azul portón negro',
      },
      items: [
        {
          ...ordenFixture.items[0],
          notas: 'Sin cebolla y salsa aparte',
        },
      ],
    }

    const escBytes = generarEscPosTicket(ordenDomicilio, { paperWidth: '58mm' })
    const escText = new TextDecoder().decode(escBytes)
    expect(escText).toContain('Nota: Sin cebolla y salsa')
    expect(escText).toContain('aparte')
    expect(escText).toContain('Entrega: A domicilio')
    expect(escText).toContain('Dir: Av. Reforma 123, Centro')
    expect(escText).toContain('Ref: Casa azul')

    const htmlChunks: string[] = []
    const fakeWin = {
      document: {
        write: vi.fn((s: string) => htmlChunks.push(s)),
        close: vi.fn(),
      },
      focus: vi.fn(),
      print: vi.fn(),
    }
    vi.spyOn(window, 'open').mockReturnValue(fakeWin as unknown as Window)

    expect(imprimirTicketHtml(ordenDomicilio, { paperWidth: '80mm' })).toBe(true)
    const htmlDom = htmlChunks.join('')
    expect(htmlDom).toContain('Sin cebolla y salsa aparte')
    expect(htmlDom).toContain('A domicilio')
    expect(htmlDom).toContain('Av. Reforma 123, Centro')
    expect(htmlDom).toContain('Casa azul portón negro')

    // Variantes COMER_AQUI y RECOGER
    const escComerAqui = new TextDecoder().decode(
      generarEscPosTicket({
        ...ordenFixture,
        contacto_whatsapp: { tipo_entrega: 'COMER_AQUI' },
      }),
    )
    expect(escComerAqui).toContain('Comer aqu')

    htmlChunks.length = 0
    expect(
      imprimirTicketHtml({
        ...ordenFixture,
        contacto_whatsapp: { tipo_entrega: 'COMER_AQUI' },
      }),
    ).toBe(true)
    expect(htmlChunks.join('')).toContain('Comer aquí')

    const escRecoger = new TextDecoder().decode(
      generarEscPosTicket({
        ...ordenFixture,
        contacto_whatsapp: { tipo_entrega: 'RECOGER' },
      }),
    )
    expect(escRecoger).toContain('Recoger en local')

    htmlChunks.length = 0
    expect(
      imprimirTicketHtml({
        ...ordenFixture,
        contacto_whatsapp: { tipo_entrega: 'RECOGER' },
      }),
    ).toBe(true)
    expect(htmlChunks.join('')).toContain('Recoger en local')
  })

  it('TKT-056: modo auto en escritorio usa BLE cuando la impresora ya está conectada', async () => {
    const openSpy = vi.spyOn(window, 'open').mockReturnValue(null)
    // Escritorio macOS (no móvil)
    setNavigatorProp(
      'userAgent',
      'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/126.0.0.0 Safari/537.36',
    )
    expect(isMobileDevice()).toBe(false)

    const mockBle = createMockBleDevice({ name: 'Mac BLE Printer' })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockBle.device) })
    await conectarBluetooth()

    const res = await imprimirTicket(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'auto' },
      { bleChunkDelayMs: 0 },
    )
    expect(res.ok).toBe(true)
    expect(res.methodUsed).toBe('bluetooth')
    expect(res.fallbackUsed).toBe(false)
    expect(openSpy).not.toHaveBeenCalled()
  })

  it('TKT-056: prioriza servicios y características BLE conocidas, expone diagnóstico y respeta bleWriteMode', async () => {
    const genericChar = {
      uuid: '0000aaaa-0000-1000-8000-00805f9b34fb',
      properties: { write: true },
      writeValueWithResponse: vi.fn().mockResolvedValue(undefined),
    }
    const knownChar = {
      uuid: BLE_PRINTER_CHAR_UUIDS[0], // 2af1
      properties: { write: true, writeWithoutResponse: true },
      writeValueWithResponse: vi.fn().mockResolvedValue(undefined),
      writeValueWithoutResponse: vi.fn().mockResolvedValue(undefined),
    }
    const unknownService = {
      uuid: '00009999-0000-1000-8000-00805f9b34fb',
      getCharacteristics: vi.fn().mockResolvedValue([genericChar]),
    }
    const knownService = {
      uuid: BLE_PRINTER_SERVICE_UUIDS[0],
      getCharacteristics: vi.fn().mockResolvedValue([genericChar, knownChar]),
    }

    const gatt = {
      connected: false,
      connect: vi.fn(async () => {
        gatt.connected = true
        return gatt
      }),
      disconnect: vi.fn(() => {
        gatt.connected = false
      }),
      getPrimaryServices: vi.fn().mockResolvedValue([unknownService, knownService]),
    }
    const device = {
      id: 'ranked-1',
      name: 'Ranked Printer',
      gatt,
      addEventListener: vi.fn(),
      removeEventListener: vi.fn(),
    }
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(device) })

    const status = await conectarBluetooth()
    expect(status.connected).toBe(true)
    expect(status.serviceUuid).toBe(BLE_PRINTER_SERVICE_UUIDS[0])
    expect(status.characteristicUuid).toBe(BLE_PRINTER_CHAR_UUIDS[0])
    expect(status.writeMode).toBe('with-response')

    // Forzar bleWriteMode: 'without-response' + chunk 20B
    const resNoResp = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, bleWriteMode: 'without-response', bleChunkSize: 20 },
      { chunkDelayMs: 0 },
    )
    expect(resNoResp.ok).toBe(true)
    expect(knownChar.writeValueWithoutResponse).toHaveBeenCalled()
    expect(knownChar.writeValueWithResponse).not.toHaveBeenCalled()
    for (const [chunk] of knownChar.writeValueWithoutResponse.mock.calls) {
      expect((chunk as Uint8Array).length).toBeLessThanOrEqual(20)
    }

    // Forzar bleWriteMode: 'with-response' + chunk 64B
    knownChar.writeValueWithoutResponse.mockClear()
    const resWithResp = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, bleWriteMode: 'with-response', bleChunkSize: 64 },
      { chunkDelayMs: 0 },
    )
    expect(resWithResp.ok).toBe(true)
    expect(knownChar.writeValueWithResponse).toHaveBeenCalled()
    expect(knownChar.writeValueWithoutResponse).not.toHaveBeenCalled()
  })

  it('TKT-056: WebUSB descubre classCode 7, reutiliza getDevices, envía chunks y maneja CUPS/SecurityError sin fallback HTML', async () => {
    expect(isWebUsbSupported()).toBe(false)
    expect(getWebUsbPrinterStatus().supported).toBe(false)
    await expect(conectarImpresoraUsb()).rejects.toThrow(/no soporta WebUSB/i)

    const noSupportRes = await imprimirWebUsb(ordenFixture)
    expect(noSupportRes.ok).toBe(false)
    expect(noSupportRes.methodUsed).toBe('webusb')
    expect(noSupportRes.fallbackUsed).toBe(false)

    const transferOut = vi.fn().mockResolvedValue({ status: 'ok', bytesWritten: 64 })
    const claimInterface = vi.fn().mockResolvedValue(undefined)
    const releaseInterface = vi.fn().mockResolvedValue(undefined)
    const selectConfiguration = vi.fn().mockResolvedValue(undefined)
    const usbOpen = vi.fn().mockResolvedValue(undefined)
    const usbClose = vi.fn().mockResolvedValue(undefined)

    const usbDevice = {
      vendorId: 0x0483,
      productId: 0x5743,
      productName: 'POS-58 Thermal',
      configuration: {
        configurationValue: 1,
        interfaces: [
          {
            interfaceNumber: 0,
            alternate: {
              interfaceClass: 7,
              endpoints: [{ endpointNumber: 1, direction: 'out', packetSize: 64 }],
            },
          },
        ],
      },
      open: usbOpen,
      close: usbClose,
      selectConfiguration,
      claimInterface,
      releaseInterface,
      transferOut,
    }

    const requestDevice = vi.fn().mockResolvedValue(usbDevice)
    const getDevices = vi.fn().mockResolvedValue([usbDevice])
    setNavigatorProp('usb', { requestDevice, getDevices })

    expect(isWebUsbSupported()).toBe(true)
    const connected = await conectarImpresoraUsb()
    expect(connected.connected).toBe(true)
    expect(connected.deviceName).toBe('POS-58 Thermal')
    expect(requestDevice).toHaveBeenCalledWith({ filters: [{ classCode: 7 }] })

    const openSpy = vi.spyOn(window, 'open').mockReturnValue(null)
    const resOk = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webusb',
    })
    expect(resOk.ok).toBe(true)
    expect(resOk.methodUsed).toBe('webusb')
    expect(resOk.fallbackUsed).toBe(false)
    expect(usbOpen).toHaveBeenCalled()
    expect(claimInterface).toHaveBeenCalledWith(0)
    expect(transferOut).toHaveBeenCalled()
    for (const [ep, chunk] of transferOut.mock.calls) {
      expect(ep).toBe(1)
      expect((chunk as Uint8Array).length).toBeLessThanOrEqual(64)
    }
    expect(releaseInterface).toHaveBeenCalledWith(0)
    expect(usbClose).toHaveBeenCalled()
    expect(openSpy).not.toHaveBeenCalled()

    // Error SecurityError / NetworkError (bloqueo CUPS/macOS) -> mensaje diagnóstico y cero fallback HTML
    claimInterface.mockRejectedValueOnce(Object.assign(new Error('Access denied'), { name: 'SecurityError' }))
    const resCups = await imprimirWebUsb(ordenFixture)
    expect(resCups.ok).toBe(false)
    expect(resCups.methodUsed).toBe('webusb')
    expect(resCups.fallbackUsed).toBe(false)
    expect(resCups.message).toMatch(/CUPS|sistema|driver/i)
    expect(usbClose).toHaveBeenCalled()

    desconectarImpresoraUsb()
    expect(getWebUsbPrinterStatus().connected).toBe(false)
  })

  it('TKT-056: imprimirTicketPrueba omite el logo raster (includeLogo: false)', async () => {
    const mockBle = createMockBleDevice({ name: 'Test BLE' })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockBle.device) })
    await conectarBluetooth()

    const writeWithResp = mockBle.chars[0].writeValueWithResponse as ReturnType<typeof vi.fn>
    const res = await imprimirTicketPrueba(
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'bluetooth', includeLogo: true },
      { bleChunkDelayMs: 0 },
    )
    expect(res.ok).toBe(true)
    expect(res.methodUsed).toBe('bluetooth')
    // Concatenar bytes enviados y verificar que NO contiene GS v 0 (0x1d 0x76 0x30)
    const sent = writeWithResp.mock.calls.flatMap(([c]) => Array.from(c as Uint8Array))
    let hasGsV0 = false
    for (let i = 0; i < sent.length - 2; i++) {
      if (sent[i] === 0x1d && sent[i + 1] === 0x76 && sent[i + 2] === 0x30) {
        hasGsV0 = true
      }
    }
    expect(hasGsV0).toBe(false)
  })

  it('TKT-056: respeta bleChunkSize/bleWriteMode persistidos en localStorage e includeLogo: false en HTML', async () => {
    savePrinterSettings({
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'bluetooth',
      bleWriteMode: 'without-response',
      bleChunkSize: 20,
    })

    const dualChar = {
      uuid: BLE_PRINTER_CHAR_UUIDS[0],
      properties: { write: true, writeWithoutResponse: true },
      writeValueWithResponse: vi.fn().mockResolvedValue(undefined),
      writeValueWithoutResponse: vi.fn().mockResolvedValue(undefined),
    }
    const mockBle = createMockBleDevice({
      name: 'Dual BLE',
      characteristics: [dualChar],
    })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockBle.device) })
    const status = await conectarBluetooth()
    expect(status.writeMode).toBe('without-response')

    // Saved bleWriteMode: 'auto' + bleChunkSize: 20 without overrideSettings must send <= 20B chunks
    savePrinterSettings({
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'bluetooth',
      bleWriteMode: 'auto',
      bleChunkSize: 20,
    })
    dualChar.writeValueWithResponse.mockClear()
    const res = await imprimirWebBluetooth(ordenFixture, undefined, { chunkDelayMs: 0 })
    expect(res.ok).toBe(true)
    expect(dualChar.writeValueWithResponse).toHaveBeenCalled()
    for (const [chunk] of dualChar.writeValueWithResponse.mock.calls) {
      expect((chunk as Uint8Array).length).toBeLessThanOrEqual(20)
    }

    // HTML con includeLogo: false no debe renderizar <img> del logo
    const writtenHtml: string[] = []
    vi.spyOn(window, 'open').mockReturnValue({
      document: {
        write: (html: string) => {
          writtenHtml.push(html)
        },
        close: vi.fn(),
      },
      focus: vi.fn(),
      print: vi.fn(),
    } as unknown as Window)

    expect(imprimirTicketHtml(ordenFixture, { includeLogo: false })).toBe(true)
    expect(writtenHtml[0]).not.toContain('/logo-ticket-lineart.svg')

    expect(imprimirTicketHtml(ordenFixture, { includeLogo: true })).toBe(true)
    expect(writtenHtml[1]).toContain('/logo-ticket-lineart.svg')
  })

  it('TKT-057: auto en escritorio con WebUSB autorizado imprime directo sin requestDevice ni HTML y guarda lastPrinterHint', async () => {
    const openSpy = vi.spyOn(window, 'open').mockReturnValue(null)
    const transferOut = vi.fn().mockResolvedValue({ status: 'ok', bytesWritten: 64 })
    const usbDevice = {
      vendorId: 0x0483,
      productId: 0x5743,
      productName: 'POS-58',
      configuration: {
        configurationValue: 1,
        interfaces: [
          {
            interfaceNumber: 0,
            alternate: {
              interfaceClass: 7,
              endpoints: [{ endpointNumber: 1, direction: 'out', packetSize: 64 }],
            },
          },
        ],
      },
      open: vi.fn().mockResolvedValue(undefined),
      close: vi.fn().mockResolvedValue(undefined),
      selectConfiguration: vi.fn().mockResolvedValue(undefined),
      claimInterface: vi.fn().mockResolvedValue(undefined),
      releaseInterface: vi.fn().mockResolvedValue(undefined),
      transferOut,
    }
    const requestDevice = vi.fn()
    const getDevices = vi.fn().mockResolvedValue([usbDevice])
    setNavigatorProp('usb', { requestDevice, getDevices })

    const detected = await detectarImpresoraDisponible()
    expect(detected).toMatchObject({ method: 'webusb', ready: true, usbName: 'POS-58' })
    expect(requestDevice).not.toHaveBeenCalled()

    const res = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'auto',
    })
    expect(res.ok).toBe(true)
    expect(res.methodUsed).toBe('webusb')
    expect(res.fallbackUsed).toBe(false)
    expect(requestDevice).not.toHaveBeenCalled()
    expect(openSpy).not.toHaveBeenCalled()

    const hint = JSON.parse(localStorage.getItem('pos_birria_last_printer_hint_v1') ?? '{}')
    expect(hint).toMatchObject({
      lastMethod: 'webusb',
      usbVendorId: 0x0483,
      usbProductId: 0x5743,
      usbProductName: 'POS-58',
    })
    // No altera el esquema de pos_birria_printer_settings_v1
    expect(localStorage.getItem('pos_birria_printer_settings_v1')).toBeNull()
  })

  it('TKT-057: auto en escritorio con WebSerial autorizado (sin WebUSB) imprime directo sin requestPort y guarda hint', async () => {
    const openSpy = vi.spyOn(window, 'open').mockReturnValue(null)
    const write = vi.fn().mockResolvedValue(undefined)
    const portA = {
      getInfo: () => ({ usbVendorId: 0x1111, usbProductId: 0x2222 }),
      open: vi.fn().mockResolvedValue(undefined),
      writable: { getWriter: () => ({ write, releaseLock: vi.fn(), close: vi.fn().mockResolvedValue(undefined) }) },
      close: vi.fn().mockResolvedValue(undefined),
    }
    const portB = {
      getInfo: () => ({ usbVendorId: 0x0403, usbProductId: 0x6001 }),
      open: vi.fn().mockResolvedValue(undefined),
      writable: { getWriter: () => ({ write, releaseLock: vi.fn(), close: vi.fn().mockResolvedValue(undefined) }) },
      close: vi.fn().mockResolvedValue(undefined),
    }
    const requestPort = vi.fn()
    const getPorts = vi.fn().mockResolvedValue([portA, portB])
    setNavigatorProp('serial', { requestPort, getPorts })

    localStorage.setItem(
      'pos_birria_last_printer_hint_v1',
      JSON.stringify({ lastMethod: 'webserial', serialVendorId: 0x0403, serialProductId: 0x6001 }),
    )

    const status = await getWebSerialPrinterStatus()
    expect(status).toEqual({ supported: true, authorized: true, portCount: 2 })

    const detected = await detectarImpresoraDisponible()
    expect(detected.method).toBe('webserial')
    expect(detected.ready).toBe(true)
    expect(requestPort).not.toHaveBeenCalled()

    const res = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'auto',
    })
    expect(res.ok).toBe(true)
    expect(res.methodUsed).toBe('webserial')
    expect(res.fallbackUsed).toBe(false)
    expect(portB.open).toHaveBeenCalled()
    expect(portA.open).not.toHaveBeenCalled()
    expect(requestPort).not.toHaveBeenCalled()
    expect(openSpy).not.toHaveBeenCalled()

    const hint = JSON.parse(localStorage.getItem('pos_birria_last_printer_hint_v1') ?? '{}')
    expect(hint).toMatchObject({
      lastMethod: 'webserial',
      serialVendorId: 0x0403,
      serialProductId: 0x6001,
    })
  })

  it('TKT-057: auto con 2 dispositivos WebUSB autorizados (configuration === null) prioriza vendorId:productId de lastPrinterHint', async () => {
    const makeUsb = (vendorId: number, productId: number, productName: string) => ({
      vendorId,
      productId,
      productName,
      configuration: null,
      open: vi.fn().mockResolvedValue(undefined),
      close: vi.fn().mockResolvedValue(undefined),
      selectConfiguration: vi.fn().mockImplementation(async function (this: { configuration: unknown }) {
        this.configuration = {
          configurationValue: 1,
          interfaces: [
            {
              interfaceNumber: 0,
              alternate: {
                interfaceClass: 7,
                endpoints: [{ endpointNumber: 1, direction: 'out', packetSize: 64 }],
              },
            },
          ],
        }
      }),
      claimInterface: vi.fn().mockResolvedValue(undefined),
      releaseInterface: vi.fn().mockResolvedValue(undefined),
      transferOut: vi.fn().mockResolvedValue({ status: 'ok', bytesWritten: 64 }),
    })
    const devOther = makeUsb(0xaaaa, 0xbbbb, 'Otro USB')
    const devHint = makeUsb(0x04b8, 0x0202, 'Epson TM-T20')

    localStorage.setItem(
      'pos_birria_last_printer_hint_v1',
      JSON.stringify({ lastMethod: 'webusb', usbVendorId: 0x04b8, usbProductId: 0x0202 }),
    )
    setNavigatorProp('usb', {
      requestDevice: vi.fn(),
      getDevices: vi.fn().mockResolvedValue([devOther, devHint]),
    })

    const detected = await detectarImpresoraDisponible()
    expect(detected).toMatchObject({ method: 'webusb', ready: true, usbName: 'Epson TM-T20' })

    const res = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'auto',
    })
    expect(res.ok).toBe(true)
    expect(res.methodUsed).toBe('webusb')
    expect(devHint.open).toHaveBeenCalled()
    expect(devOther.open).not.toHaveBeenCalled()
  })

  it('TKT-057: auto con BLE conectado en sesión + WebUSB autorizado prioriza BLE y guarda hint bluetooth', async () => {
    const openSpy = vi.spyOn(window, 'open').mockReturnValue(null)
    const mockBle = createMockBleDevice({ name: 'Mac BLE Priority' })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockBle.device) })
    setNavigatorProp('usb', {
      requestDevice: vi.fn(),
      getDevices: vi.fn().mockResolvedValue([
        { vendorId: 0x0483, productId: 0x5743, productName: 'POS-58', configuration: null },
      ]),
    })
    await conectarBluetooth()

    const detected = await detectarImpresoraDisponible()
    expect(detected).toMatchObject({ method: 'bluetooth', ready: true })

    const res = await imprimirTicket(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'auto' },
      { bleChunkDelayMs: 0 },
    )
    expect(res.ok).toBe(true)
    expect(res.methodUsed).toBe('bluetooth')
    expect(openSpy).not.toHaveBeenCalled()

    const hint = JSON.parse(localStorage.getItem('pos_birria_last_printer_hint_v1') ?? '{}')
    expect(hint.lastMethod).toBe('bluetooth')
  })

  it('TKT-057: allowPrompt: false en WebUSB y WebSerial evita abrir selectores y no cae a HTML', async () => {
    const requestDevice = vi.fn()
    setNavigatorProp('usb', {
      requestDevice,
      getDevices: vi.fn().mockResolvedValue([]),
    })
    const usbRes = await imprimirWebUsb(ordenFixture, DEFAULT_PRINTER_SETTINGS, { allowPrompt: false })
    expect(usbRes.ok).toBe(false)
    expect(usbRes.methodUsed).toBe('webusb')
    expect(usbRes.fallbackUsed).toBe(false)
    expect(requestDevice).not.toHaveBeenCalled()

    const requestPort = vi.fn()
    setNavigatorProp('serial', {
      requestPort,
      getPorts: vi.fn().mockResolvedValue([]),
    })
    const serialRes = await imprimirWebSerial(ordenFixture, DEFAULT_PRINTER_SETTINGS, { allowPrompt: false })
    expect(serialRes.ok).toBe(false)
    expect(serialRes.methodUsed).toBe('webserial')
    expect(serialRes.fallbackUsed).toBe(false)
    expect(requestPort).not.toHaveBeenCalled()
  })

  it('TKT-057: auto con error SecurityError/NetworkError en WebUSB autorizado no hace fallback HTML silencioso', async () => {
    const openSpy = vi.spyOn(window, 'open').mockReturnValue(null)
    const usbDevice = {
      vendorId: 0x0483,
      productId: 0x5743,
      productName: 'POS-58',
      configuration: {
        configurationValue: 1,
        interfaces: [
          {
            interfaceNumber: 0,
            alternate: {
              interfaceClass: 7,
              endpoints: [{ endpointNumber: 1, direction: 'out', packetSize: 64 }],
            },
          },
        ],
      },
      open: vi.fn().mockResolvedValue(undefined),
      close: vi.fn().mockResolvedValue(undefined),
      selectConfiguration: vi.fn().mockResolvedValue(undefined),
      claimInterface: vi.fn().mockRejectedValue(Object.assign(new Error('Busy'), { name: 'NetworkError' })),
      releaseInterface: vi.fn().mockResolvedValue(undefined),
      transferOut: vi.fn(),
    }
    setNavigatorProp('usb', {
      requestDevice: vi.fn(),
      getDevices: vi.fn().mockResolvedValue([usbDevice]),
    })

    const res = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'auto',
    })
    expect(res.ok).toBe(false)
    expect(res.methodUsed).toBe('webusb')
    expect(res.fallbackUsed).toBe(false)
    expect(res.message).toMatch(/CUPS|sistema|driver/i)
    expect(openSpy).not.toHaveBeenCalled()
  })

  it('TKT-057: detectarImpresoraDisponible en móvil BLE (ready: false) y escritorio sin impresora (html)', async () => {
    // Escritorio sin impresora directa
    const desktopRes = await detectarImpresoraDisponible()
    expect(desktopRes).toMatchObject({ method: 'html', ready: true })

    // Móvil con WebBluetooth soportado (aún no conectada en sesión)
    setNavigatorProp(
      'userAgent',
      'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 Chrome/126.0.0.0 Mobile Safari/537.36',
    )
    setNavigatorProp('bluetooth', { requestDevice: vi.fn() })
    const mobileRes = await detectarImpresoraDisponible()
    expect(mobileRes).toMatchObject({ method: 'bluetooth', ready: false })

    // Errores en getDevices / getPorts no lanzan y caen al siguiente nivel
    setNavigatorProp('userAgent', originalUserAgent)
    setNavigatorProp('bluetooth', undefined)
    setNavigatorProp('usb', {
      requestDevice: vi.fn(),
      getDevices: vi.fn().mockRejectedValue(new Error('USB error')),
    })
    setNavigatorProp('serial', {
      requestPort: vi.fn(),
      getPorts: vi.fn().mockRejectedValue(new Error('Serial error')),
    })
    const errFallback = await detectarImpresoraDisponible()
    expect(errFallback).toMatchObject({ method: 'html', ready: true })
  })

  it('TKT-057: eventos connect/disconnect en navigator.usb y navigator.serial limpian connectedUsbDevice y notifican listener', async () => {
    const usbListeners = new Map<string, Set<(ev?: Event & { device?: unknown }) => void>>()
    const serialListeners = new Map<string, Set<(ev?: Event) => void>>()

    const usbDevice = {
      vendorId: 0x0483,
      productId: 0x5743,
      productName: 'POS-58 Hotplug',
    }
    const usbApi = {
      requestDevice: vi.fn().mockResolvedValue(usbDevice),
      getDevices: vi.fn().mockResolvedValue([usbDevice]),
      addEventListener: vi.fn((type: string, fn: (ev?: Event & { device?: unknown }) => void) => {
        const set = usbListeners.get(type) ?? new Set()
        set.add(fn)
        usbListeners.set(type, set)
      }),
      removeEventListener: vi.fn((type: string, fn: (ev?: Event & { device?: unknown }) => void) => {
        usbListeners.get(type)?.delete(fn)
      }),
    }
    const serialApi = {
      requestPort: vi.fn(),
      getPorts: vi.fn().mockResolvedValue([]),
      addEventListener: vi.fn((type: string, fn: (ev?: Event) => void) => {
        const set = serialListeners.get(type) ?? new Set()
        set.add(fn)
        serialListeners.set(type, set)
      }),
      removeEventListener: vi.fn((type: string, fn: (ev?: Event) => void) => {
        serialListeners.get(type)?.delete(fn)
      }),
    }

    setNavigatorProp('usb', usbApi)
    setNavigatorProp('serial', serialApi)

    await conectarImpresoraUsb()
    expect(getWebUsbPrinterStatus().connected).toBe(true)

    const onChange = vi.fn()
    const cleanup = onPrinterDevicesChange(onChange)

    // Evento disconnect de otro dispositivo NO limpia connectedUsbDevice
    for (const fn of usbListeners.get('disconnect') ?? []) {
      fn({ device: { vendorId: 0x9999, productId: 0x8888 } } as unknown as Event & { device?: unknown })
    }
    expect(getWebUsbPrinterStatus().connected).toBe(true)
    expect(onChange).toHaveBeenCalledTimes(1)

    // Evento disconnect del mismo dispositivo SÍ limpia connectedUsbDevice
    for (const fn of usbListeners.get('disconnect') ?? []) {
      fn({ device: usbDevice } as unknown as Event & { device?: unknown })
    }
    expect(getWebUsbPrinterStatus().connected).toBe(false)
    expect(onChange).toHaveBeenCalledTimes(2)

    // Evento connect en serial también notifica
    for (const fn of serialListeners.get('connect') ?? []) {
      fn({} as Event)
    }
    expect(onChange).toHaveBeenCalledTimes(3)

    // Cleanup remueve listeners
    cleanup()
    expect(usbApi.removeEventListener).toHaveBeenCalledWith('connect', expect.any(Function))
    expect(usbApi.removeEventListener).toHaveBeenCalledWith('disconnect', expect.any(Function))
    expect(serialApi.removeEventListener).toHaveBeenCalledWith('connect', expect.any(Function))
    expect(serialApi.removeEventListener).toHaveBeenCalledWith('disconnect', expect.any(Function))
  })

  it('TKT-057: getWebUsbAuthorizedStatus reporta USB autorizada incluso con BLE conectado en sesión', async () => {
    const mockBle = createMockBleDevice({ name: 'BLE Active' })
    setNavigatorProp('bluetooth', { requestDevice: vi.fn().mockResolvedValue(mockBle.device) })
    setNavigatorProp('usb', {
      requestDevice: vi.fn(),
      getDevices: vi.fn().mockResolvedValue([
        { vendorId: 0x0483, productId: 0x5743, productName: 'POS-58 USB', configuration: null },
      ]),
    })
    await conectarBluetooth()

    const detected = await detectarImpresoraDisponible()
    expect(detected.method).toBe('bluetooth')

    const usbAuth = await getWebUsbAuthorizedStatus()
    expect(usbAuth).toEqual({
      supported: true,
      authorized: true,
      deviceCount: 1,
      deviceName: 'POS-58 USB',
    })
  })

  it('TKT-057: allowPrompt: false re-enumera getDevices() y no usa connectedUsbDevice obsoleto', async () => {
    const makeDevice = (vendorId: number, productId: number, productName: string, opened = false) => ({
      vendorId,
      productId,
      productName,
      opened,
      configuration: {
        configurationValue: 1,
        interfaces: [
          {
            interfaceNumber: 0,
            alternate: {
              interfaceClass: 7,
              endpoints: [{ endpointNumber: 1, direction: 'out', packetSize: 64 }],
            },
          },
        ],
      },
      open: vi.fn().mockResolvedValue(undefined),
      close: vi.fn().mockResolvedValue(undefined),
      selectConfiguration: vi.fn().mockResolvedValue(undefined),
      claimInterface: vi.fn().mockResolvedValue(undefined),
      releaseInterface: vi.fn().mockResolvedValue(undefined),
      transferOut: vi.fn().mockResolvedValue({ status: 'ok', bytesWritten: 64 }),
    })

    const staleDevice = makeDevice(0x0483, 0x1111, 'Old USB')
    const freshDevice = makeDevice(0x0483, 0x2222, 'New USB', true)
    const getDevices = vi.fn().mockResolvedValue([freshDevice])
    setNavigatorProp('usb', {
      requestDevice: vi.fn().mockResolvedValue(staleDevice),
      getDevices,
    })

    // Cache staleDevice en connectedUsbDevice
    await conectarImpresoraUsb()
    expect(getWebUsbPrinterStatus().deviceName).toBe('Old USB')

    // En modo auto (allowPrompt: false), usa freshDevice y omite open() porque opened === true
    const res = await imprimirWebUsb(ordenFixture, DEFAULT_PRINTER_SETTINGS, { allowPrompt: false })
    expect(res.ok).toBe(true)
    expect(staleDevice.open).not.toHaveBeenCalled()
    expect(freshDevice.open).not.toHaveBeenCalled()
    expect(freshDevice.transferOut).toHaveBeenCalled()
    expect(getWebUsbPrinterStatus().deviceName).toBe('New USB')

    // Si getDevices() ahora devuelve [], limpia connectedUsbDevice y falla sin prompt
    getDevices.mockResolvedValueOnce([])
    const emptyRes = await imprimirWebUsb(ordenFixture, DEFAULT_PRINTER_SETTINGS, { allowPrompt: false })
    expect(emptyRes.ok).toBe(false)
    expect(emptyRes.methodUsed).toBe('webusb')
    expect(emptyRes.fallbackUsed).toBe(false)
    expect(getWebUsbPrinterStatus().connected).toBe(false)
  })
})
