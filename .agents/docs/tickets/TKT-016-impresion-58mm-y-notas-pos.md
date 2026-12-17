# TKT-016: Impresión Térmica 58mm/80mm Configurable + Notas y Mapa en POS

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Operación en Caja)
- **Rama:** `feat/TKT-016-impresion-58mm-bot-rapido-y-envios`

## Objetivo
Soportar tickets térmicos de **58mm** (perfil por defecto: 48mm útiles / 32 columnas, sin cuchilla, rasgado manual) manteniendo **80mm** como opción configurable en pantalla, respetar la preferencia de método de impresión (`@media print` vs WebSerial ESC/POS) tanto en `OrdenesView` como en `CatalogoView`, sanitizar HTML contra XSS al imprimir notas de WhatsApp, y mostrar `orden.notas` + botón clickeable a Google Maps en `OrdenesView.vue`.

## Criterios de Aceptación
- [x] Perfil `PrinterSettings` persistido en `localStorage` (`58mm` sin cuchilla por defecto, configurable a `80mm`, `html`/`webserial`, fuente A/B, `baudRate`, `autoCut`).
- [x] `imprimirTicketHtml` escapa HTML (`escapeHtml`) y soporta diseño 58mm (48mm útiles) y 80mm (74mm útiles) incluyendo `orden.notas`.
- [x] `generarEscPosTicket` aplica `formatRow` / `wrapText` (32/42/48/64 columnas), `ESC M 0/1`, `orden.notas` y corte condicional (`GS V 66 0` o `ESC d 4`).
- [x] `OrdenesView.vue` muestra `orden.notas` con botón **"Abrir en Maps"** y panel de ajustes de impresora; `CatalogoView.vue` usa `imprimirTicket(orden)`.
- [x] Pruebas unitarias actualizadas en `frontend/src/stores/ordenes.spec.ts` + `typecheck` y `build` en verde.
