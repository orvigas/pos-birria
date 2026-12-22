# TKT-037: Paridad Exacta de Impresión Bluetooth 58mm con `finanzas-birria` (Auto + CP850 + Logo Raster)

- **Estado:** Publicado (`v1.8.1`)
- **Fase:** Fase 1
- **Módulos afectados:** pos (frontend PWA)
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio

Lograr paridad exacta con el flujo probado en `finanzas-birria/js/ticket.js` para imprimir tickets térmicos de 58mm directamente en impresoras `"BlueTooth Printer"` desde Chrome en Android sin apps externas ni pasos manuales previos: modo **`Auto`** por defecto, auto-conexión y auto-reconexión BLE al imprimir, prioridad de escritura `write` (64 bytes), codificación española **CP850 (`ESC t 2`)** y logo monocromático raster (`GS v 0`) + logo SVG en impresión HTML.

## Criterios de Aceptación

- [x] `PrintMethod` incluye `'auto'` (`'auto' | 'bluetooth' | 'rawbt' | 'webserial' | 'html'`) y `DEFAULT_PRINTER_SETTINGS.printMethod = 'auto'` (en Android/móvil con `navigator.bluetooth` usa Web Bluetooth BLE; en escritorio o sin BLE usa HTML).
- [x] `imprimirWebBluetooth()` realiza auto-reconexión (`connectedDevice.gatt.connect()`) si la impresora se durmió y auto-conexión (`conectarBluetooth()`) si no había dispositivo vinculado; si el usuario cancela el selector (`NotFoundError`), devuelve `{ ok: false, methodUsed: 'bluetooth', fallbackUsed: false }` sin abrir el diálogo del navegador.
- [x] Prioridad de escritura BLE idéntica a `finanzas-birria`: si `characteristic.properties.write` es verdadero usa `writeValueWithResponse`/`writeValue` con chunks de **64 bytes** por defecto (respetando `bleChunkSize` explícito); de lo contrario usa `writeValueWithoutResponse` con chunks de **20 bytes** y pausa de 20 ms.
- [x] Codificación española **CP850 (`ESC t 2`)** mediante `encodeEscPosCP850()` preservando acentos, `ñ`, `¿`, `¡` y `°` en `generarEscPosTicket()`.
- [x] Logo monocromático térmico `GS v 0` (`rasterizarLogoEscPos()` y `generarEscPosTicketConLogo()`) usando `/logo-ticket-lineart.svg` precacheado offline por Workbox, con fallback silencioso si falla el canvas, e inclusión del logo SVG centrado en `imprimirTicketHtml()`.
- [x] `OrdenesView.vue` ofrece **`Auto (Bluetooth en Android / Navegador)`** como primera opción y muestra el estado y controles BLE también en modo `auto` cuando el navegador soporta Web Bluetooth.
- [x] Guía actualizada en `assistantGuides.ts` recomendando el modo **`Auto`**.
- [x] `typecheck`, `test:coverage` (cobertura global y de `printer.ts` ≥ 95%) y `build` en verde, sin nuevas dependencias npm.

## Impacto en Base de Datos (5FN) y POS

Sin cambios de esquema de base de datos ni backend. Cambios exclusivamente en el cliente POS PWA (`frontend/public/logo-ticket-lineart.svg`, `frontend/src/services/printer.ts`, `frontend/src/components/OrdenesView.vue`, `frontend/src/data/assistantGuides.ts` y sus pruebas unitarias).
