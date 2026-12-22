import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import {
  BLE_PRINTER_SERVICE_UUIDS,
  DEFAULT_BLE_CHUNK_SIZE,
  DEFAULT_PRINTER_SETTINGS,
  buildRawBtIntentUrl,
  conectarBluetooth,
  desconectarBluetooth,
  escapeHtml,
  extractMapsUrl,
  formatRow,
  generarEscPosTicket,
  generarTicketPrueba,
  getBluetoothPrinterStatus,
  imprimirRawBt,
  imprimirTicket,
  imprimirTicketHtml,
  imprimirWebBluetooth,
  imprimirWebSerial,
  isAndroidDevice,
  isWebBluetoothSupported,
  isWebSerialSupported,
  loadPrinterSettings,
  onBluetoothStatusChange,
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
    setNavigatorProp('bluetooth', undefined)
    setNavigatorProp('serial', undefined)
    setNavigatorProp('userAgent', originalUserAgent)
    vi.restoreAllMocks()
  })

  afterEach(() => {
    desconectarBluetooth()
  })

  it('guarda y carga configuración de impresora validando los 4 métodos y bleChunkSize', () => {
    expect(loadPrinterSettings()).toEqual(DEFAULT_PRINTER_SETTINGS)

    for (const method of ['html', 'bluetooth', 'rawbt', 'webserial'] as const) {
      savePrinterSettings({
        ...DEFAULT_PRINTER_SETTINGS,
        paperWidth: '80mm',
        printMethod: method,
        autoCut: true,
        escPosFont: 'B',
        baudRate: 115200,
        bleChunkSize: 64,
      })
      const loaded = loadPrinterSettings()
      expect(loaded.paperWidth).toBe('80mm')
      expect(loaded.printMethod).toBe(method)
      expect(loaded.autoCut).toBe(true)
      expect(loaded.baudRate).toBe(115200)
      expect(loaded.bleChunkSize).toBe(64)
    }

    // Valores corruptos en localStorage caen a defaults seguros
    localStorage.setItem(
      'pos_birria_printer_settings_v1',
      JSON.stringify({ printMethod: 'invalido', bleChunkSize: 0, baudRate: 1234 }),
    )
    const fallback = loadPrinterSettings()
    expect(fallback.printMethod).toBe('html')
    expect(fallback.bleChunkSize).toBe(DEFAULT_BLE_CHUNK_SIZE)
    expect(fallback.baudRate).toBe(9600)

    localStorage.setItem('pos_birria_printer_settings_v1', '{json-roto')
    expect(loadPrinterSettings()).toEqual(DEFAULT_PRINTER_SETTINGS)
  })

  it('detecta capacidades del dispositivo (WebBluetooth, WebSerial y Android)', () => {
    expect(isWebBluetoothSupported()).toBe(false)
    expect(isWebSerialSupported()).toBe(false)
    expect(isAndroidDevice()).toBe(false)

    setNavigatorProp('bluetooth', { requestDevice: vi.fn() })
    setNavigatorProp('serial', { requestPort: vi.fn() })
    setNavigatorProp(
      'userAgent',
      'Mozilla/5.0 (Linux; Android 14; Pixel 7) AppleWebKit/537.36 Chrome/126.0.0.0 Mobile Safari/537.36',
    )

    expect(isWebBluetoothSupported()).toBe(true)
    expect(isWebSerialSupported()).toBe(true)
    expect(isAndroidDevice()).toBe(true)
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

  it('genera ticket de prueba y bytes ESC/POS para 58mm y 80mm', () => {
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

    const bytes80 = generarEscPosTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      paperWidth: '80mm',
      autoCut: true,
      escPosFont: 'B',
    })
    expect(bytes80.length).toBeGreaterThan(50)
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

  it('conecta, descubre características, imprime en chunks y desconecta vía Web Bluetooth BLE', async () => {
    // Sin soporte en navegador
    await expect(conectarBluetooth()).rejects.toThrow(/no soporta Web Bluetooth/i)
    const noSupportPrint = await imprimirWebBluetooth(ordenFixture)
    expect(noSupportPrint.ok).toBe(false)
    expect(noSupportPrint.methodUsed).toBe('bluetooth')

    // Con soporte pero sin conectar
    const mock1 = createMockBleDevice({ name: 'MPT-II BLE' })
    const requestDevice = vi.fn().mockResolvedValue(mock1.device)
    setNavigatorProp('bluetooth', { requestDevice })

    const notConnected = await imprimirWebBluetooth(ordenFixture)
    expect(notConnected.ok).toBe(false)
    expect(notConnected.message).toContain('no conectada')

    // Conectar exitosamente
    const status = await conectarBluetooth()
    expect(requestDevice).toHaveBeenCalledWith({
      acceptAllDevices: true,
      optionalServices: [...BLE_PRINTER_SERVICE_UUIDS],
    })
    expect(status).toEqual({
      supported: true,
      connected: true,
      deviceName: 'MPT-II BLE',
    })
    expect(getBluetoothPrinterStatus()).toEqual(status)

    // Imprimir en chunks con writeValueWithoutResponse
    const writeNoResp = mock1.chars[0].writeValueWithoutResponse as ReturnType<typeof vi.fn>
    const res = await imprimirWebBluetooth(
      ordenFixture,
      { ...DEFAULT_PRINTER_SETTINGS, printMethod: 'bluetooth', bleChunkSize: 20 },
      { chunkDelayMs: 0 },
    )
    expect(res.ok).toBe(true)
    expect(res.methodUsed).toBe('bluetooth')
    expect(res.fallbackUsed).toBe(false)
    expect(writeNoResp.mock.calls.length).toBeGreaterThan(3)
    for (const [chunk] of writeNoResp.mock.calls) {
      expect((chunk as Uint8Array).length).toBeLessThanOrEqual(20)
    }

    // Evento gattserverdisconnected limpia estado
    mock1.gatt.connected = false
    mock1.device.emit('gattserverdisconnected')
    expect(getBluetoothPrinterStatus().connected).toBe(false)
    expect(getBluetoothPrinterStatus().deviceName).toBeNull()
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

    // WebSerial no disponible -> fallback explícito a HTML
    expect(await imprimirWebSerial(ordenFixture, DEFAULT_PRINTER_SETTINGS)).toBe(false)
    const serialFallback = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webserial',
    })
    expect(serialFallback.ok).toBe(true)
    expect(serialFallback.methodUsed).toBe('html')
    expect(serialFallback.fallbackUsed).toBe(true)

    // WebSerial disponible y funcionando
    const write = vi.fn().mockResolvedValue(undefined)
    const releaseLock = vi.fn()
    const close = vi.fn().mockResolvedValue(undefined)
    const open = vi.fn().mockResolvedValue(undefined)
    setNavigatorProp('serial', {
      requestPort: vi.fn().mockResolvedValue({
        open,
        writable: { getWriter: () => ({ write, releaseLock }) },
        close,
      }),
    })
    const serialOk = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webserial',
    })
    expect(serialOk.ok).toBe(true)
    expect(serialOk.methodUsed).toBe('webserial')
    expect(serialOk.fallbackUsed).toBe(false)
    expect(open).toHaveBeenCalled()
    expect(write).toHaveBeenCalled()
    expect(close).toHaveBeenCalled()

    // WebSerial con error -> fallback explícito a HTML
    setNavigatorProp('serial', {
      requestPort: vi.fn().mockRejectedValue(new Error('Usuario canceló')),
    })
    const serialErrFallback = await imprimirTicket(ordenFixture, {
      ...DEFAULT_PRINTER_SETTINGS,
      printMethod: 'webserial',
    })
    expect(serialErrFallback.fallbackUsed).toBe(true)
    expect(serialErrFallback.methodUsed).toBe('html')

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
})
