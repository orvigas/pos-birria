# TKT-056: Impresión Térmica Multiplataforma (macOS / Windows / Linux / Android)

- **Estado:** En Desarrollo
- **Fase:** Fase 1 (Cross-Cutting POS)
- **Módulos afectados:** frontend (`services/printer.ts`, `OrdenesView.vue`, `assistantGuides.ts`)
- **Solicitado / Validado:** 2026-12-29

## Objetivo de Negocio

Corregir los fallos reales de impresión térmica detectados en macOS (Bluetooth aparece conectado pero no imprime; USB saca metros de caracteres basura o bloquea el puerto) y habilitar una arquitectura limpia de impresión multiplataforma (macOS / Windows / Linux / Android) sin dependencias npm nuevas.

### Diagnóstico Raíz
1. **Bluetooth en macOS:**
   - En modo `auto`, `imprimirTicket()` solo usaba BLE cuando `isMobileDevice() === true`, ignorando la impresora BLE conectada en escritorio.
   - `findWritableCharacteristic()` tomaba la primera característica escribible sin priorizar UUIDs estándar de impresoras térmicas (`2af1`, `49535343-8841-43f4-a8d4-ecbe34729bb3`, `bef8d6c9-496c-4c86-8b58-96942a596c00`, `ffe1`, `ff02`).
   - No existía configuración de modo de escritura BLE (`with-response` / `without-response`), chunk (`20B` / `64B`) ni opción para omitir el logo raster (`GS v 0`).
2. **USB en macOS:**
   - Fallback silencioso de `webserial` a `imprimirTicketHtml()`, combinado con `@page { size: 58mm auto }` (sintaxis inválida en CSS Paged Media Level 3), lo que provoca que Chromium use el largo de página del driver CUPS (metros de papel).
   - `imprimirWebSerial()` enviaba todo el buffer sin chunking ni `try/finally` garantizando `writer.releaseLock()`.
   - `generarEscPosTicketConLogo()` emitía un doble `ESC @` antes y después del logo.
   - Faltaba soporte **WebUSB** para impresoras USB Printer Class (`0x07`) que no exponen puerto serial `/dev/cu.*`.

## Criterios de Aceptación

### Fase 1 — Fixes Raíz Inmediatos
- [ ] En modo `auto`, usar BLE en **cualquier plataforma** si `connectedDevice?.gatt?.connected && connectedCharacteristic`.
- [ ] Ranking de servicios y características BLE según `BLE_PRINTER_SERVICE_UUIDS` y UUIDs de escritura conocidos; exponer servicio, característica y modo de escritura en `BluetoothPrinterStatus`.
- [ ] Añadir `includeLogo` (default `true`), `bleWriteMode` (`auto` | `without-response` | `with-response`, default `auto`) y `bleChunkSize` (default `64`, soportando `20` y `64`) en `PrinterSettings`.
- [ ] Eliminar el doble `ESC @` en `generarEscPosTicketConLogo()` y respetar `includeLogo === false`.
- [ ] Endurecer `imprimirWebSerial()`: reutilizar puertos con `getPorts()`, envío en chunks de `64B`, `try/finally` garantizando `writer.releaseLock()`, y **cero fallback silencioso a HTML**.
- [ ] Corregir `imprimirTicketHtml()`: eliminar `<length> auto` de `@page { size }` y esperar carga de imágenes con timeout corto antes de `win.print()`.

### Fase 2 — Transporte WebUSB
- [ ] Ampliar `PrintMethod` a `'auto' | 'bluetooth' | 'webusb' | 'webserial' | 'rawbt' | 'html'`.
- [ ] Implementar `isWebUsbSupported()`, `conectarImpresoraUsb()`, `desconectarImpresoraUsb()`, `getWebUsbPrinterStatus()` e `imprimirWebUsb()` con filtro `{ classCode: 7 }` (y opción de `filters: []`), reutilización vía `getDevices()`, `transferOut()` en chunks seguros según `packetSize`, liberación limpia en `finally`, diagnóstico claro para `SecurityError` / `NetworkError` (CUPS/SO) y **cero fallback silencioso a HTML**.
- [ ] Agregar helper `imprimirTicketPrueba()` (ESC/POS solo texto, `includeLogo: false`).

### Fase 3 — UI, Tests y Guía del Asistente
- [ ] Actualizar `OrdenesView.vue`: etiquetas claras de WebUSB y WebSerial, botón `ESC/POS USB` sin fallback silencioso, controles avanzados (`includeLogo`, modo/chunk BLE, diagnóstico BLE, estado WebUSB), botón `"Ticket de prueba (solo texto)"` y botón explícito `"Imprimir por navegador (HTML)"` cuando falle un transporte directo.
- [ ] Actualizar `frontend/src/services/printer.spec.ts` (TDD `Red → Green → Refactor`) manteniendo cobertura global >= 95%.
- [ ] Actualizar `frontend/src/data/assistantGuides.ts` con guía multiplataforma y diagnóstico.

## Impacto en Base de Datos (5FN) y POS
- **Sin cambios en backend ni base de datos.** Todo se resuelve en el frontend PWA con APIs nativas del navegador (sin nuevas dependencias npm).
