# TKT-036: Impresión Térmica Bluetooth 58mm en Android PWA (Híbrido BLE + RawBT)

- **Estado:** Publicado (`v1.8.0`)
- **Fase:** Fase 1
- **Módulos afectados:** pos (frontend PWA)
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio

Permitir imprimir tickets térmicos de 58mm (y 80mm) directamente desde dispositivos Android en impresoras térmicas Bluetooth (como `"BlueTooth Printer"` genérica MPT-II / PT-210 / ZJ-5805, ya sean Bluetooth Classic SPP o BLE dual-mode) sin caer en el diálogo de impresión del navegador en cada ticket, manteniendo compatibilidad total con WebSerial en escritorio y HTML como respaldo.

## Criterios de Aceptación

- [ ] `PrintMethod` soporta 4 transportes: `'rawbt' | 'bluetooth' | 'webserial' | 'html'`, retrocompatible con configuraciones previas en `localStorage`.
- [ ] Transporte **Web Bluetooth (BLE GATT)** sin dependencias npm nuevas: `conectarBluetooth()`, `desconectarBluetooth()`, `getBluetoothPrinterStatus()` e `imprimirWebBluetooth()` con descubrimiento de servicios térmicos estándar, envío en chunks con mutex secuencial y manejo de desconexión (`gattserverdisconnected`).
- [ ] Transporte **Android RawBT (`intent:base64,...`)** (`imprimirRawBt()`) reutilizando `generarEscPosTicket()` con codificación Base64 segura por bucle y esquema `intent:base64,...#Intent;scheme=rawbt;package=ru.a402d.rawbtprinter;end;`.
- [ ] `imprimirTicket()` retorna `PrintResult` estructurado (`{ ok, methodUsed, fallbackUsed, message? }`) sin ocultar fallos silenciosamente.
- [ ] Botón **"Ticket de prueba"** (`generarTicketPrueba()`) en el panel de impresora de `OrdenesView.vue`, controles de conexión BLE, aviso claro en `CatalogoView.vue` con botón **"Reimprimir ticket"** si falla o hace fallback, y corrección de `confirmarCobro()` + botón principal `Ticket 58mm` en `OrdenesView.vue`.
- [ ] Guía actualizada en el asistente interactivo (`assistantGuides.ts`).
- [ ] `typecheck`, `test:coverage` (cobertura global y de `printer.ts` ≥ 95%) y `build` en verde.

## Impacto en Base de Datos (5FN) y POS

Sin cambios de esquema de base de datos ni backend. Cambios exclusivamente en el cliente POS PWA (`frontend/src/services/printer.ts`, `OrdenesView.vue`, `CatalogoView.vue` y `assistantGuides.ts`), sin nuevas dependencias npm.
