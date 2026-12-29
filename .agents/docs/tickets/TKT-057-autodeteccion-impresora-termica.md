# TKT-057: Detección Automática de Impresora Térmica (`auto`)

- **Estado:** En Desarrollo
- **Fase:** Fase 1 (Cross-Cutting POS)
- **Módulos afectados:** frontend (`services/printer.ts`, `OrdenesView.vue`, `assistantGuides.ts`, `manual-cajero.md`)
- **Solicitado / Validado:** 2026-12-29

## Objetivo de Negocio

Permitir que en modo **`auto`** el POS detecte y reutilice automáticamente la impresora térmica conectada y autorizada (**Bluetooth BLE**, **WebUSB** o **WebSerial**) sin que el cajero tenga que seleccionar manualmente el método en cada cobro o recarga de página.

> **Límite del navegador (sin app nativa):**
> - Chrome/Edge **sí** permite reutilizar automáticamente tras recarga/reinicio cualquier dispositivo **WebUSB** (`navigator.usb.getDevices()`) o **WebSerial** (`navigator.serial.getPorts()`) previamente autorizado una sola vez, además de impresoras **BLE** conectadas en la sesión actual, y reaccionar en caliente a eventos `connect`/`disconnect`.
> - **No** permite imprimir en una impresora nunca antes autorizada sin un primer clic de permiso del usuario.

## Diagnóstico Raíz
1. En modo `auto`, `imprimirTicket()` solo evaluaba BLE conectado en sesión o Android + WebBluetooth, ignorando impresoras WebUSB y WebSerial ya autorizadas en escritorio.
2. No existía memoria `lastPrinterHint` para recordar qué impresora térmica (por `vendorId:productId`) se usó con éxito por última vez.
3. `connectedUsbDevice` no se limpiaba al desconectar el cable USB por falta de listeners `connect`/`disconnect`.
4. `imprimirWebUsb()` e `imprimirWebSerial()` abrían `requestDevice()`/`requestPort()` cuando `getDevices()`/`getPorts()` quedaba vacío, lo cual podría interrumpir un cobro en modo `auto`.

## Criterios de Aceptación
- [ ] Memoria independiente `lastPrinterHint` en `localStorage` (`pos_birria_last_printer_hint_v1`) sin alterar `pos_birria_printer_settings_v1`, actualizada tras imprimir con éxito por `webusb`, `webserial` o `bluetooth`.
- [ ] Función pasiva `detectarImpresoraDisponible(): Promise<DetectedPrinter>` (nunca llama `requestDevice`/`requestPort`) con prioridad exacta:
  1. BLE conectado en sesión (`bluetooth`, `ready: true`).
  2. WebUSB autorizada (`webusb`, `ready: true`, priorizando `lastPrinterHint`, luego interfaz clase `7`, luego primer dispositivo).
  3. WebSerial autorizada (`webserial`, `ready: true`, priorizando `lastPrinterHint` vía `getInfo()`, luego `ports[0]`).
  4. Móvil con WebBluetooth soportado (`bluetooth`, `ready: false`).
  5. Escritorio sin impresora directa autorizada (`html`, `ready: true`).
- [ ] Parámetro opcional `{ allowPrompt?: boolean }` (default `true`) en `imprimirWebUsb()` e `imprimirWebSerial()`; desde `auto` se pasa `allowPrompt: false` para devolver `{ ok: false, fallbackUsed: false }` sin abrir selector ni caer silenciosamente a HTML.
- [ ] Helper `getWebSerialPrinterStatus()` y listener hotplug `onPrinterDevicesChange(listener)` que escucha `connect`/`disconnect` en `navigator.usb` y `navigator.serial`, limpia `connectedUsbDevice` en `disconnect` y devuelve función de limpieza.
- [ ] UI en `OrdenesView.vue`: detección automática al montar, etiqueta real del modo `auto`, autorización inicial de BLE/WebUSB/WebSerial visible en `auto`, etiqueta `"Autorizada (lista)"` para USB/Serial, y `lastFailedTicket` asignado también en `aprobarPago()` y `confirmarCobro()`.
- [ ] Pruebas TDD en `printer.spec.ts` cubriendo todos los escenarios y cobertura global >= 95%.
- [ ] Actualizar `frontend/src/data/assistantGuides.ts` y `.agents/docs/manuales/manual-cajero.md`.

## Impacto en Base de Datos (5FN) y POS
- **Sin cambios en backend ni base de datos.** Todo se resuelve en el frontend PWA con APIs nativas del navegador (sin nuevas dependencias npm).
