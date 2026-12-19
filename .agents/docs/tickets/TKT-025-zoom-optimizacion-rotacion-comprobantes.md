# TKT-025: Visor Interactivo con Zoom, Optimización WebP y Rotación Configurable de Comprobantes

- **Estado:** Documentado (en `develop`, listo para release `v0.6.1`)
- **Fase:** Fase 1.5
- **Módulos afectados:** `whatsapp`, `configuracion`, `pos`, `frontend`, `infra`
- **Solicitado / Validado:** 2026-12-18

## Objetivo de Negocio

Facilitar la lectura de comprobantes bancarios con letras pequeñas en el POS mediante un visor interactivo (zoom, arrastre/pan, rotación y pantalla completa), optimizar el tamaño de las imágenes almacenadas en `pos-private` sin perder legibilidad (WebP calidad 82, máximo `1600 px`, auto-orientación EXIF), y permitir configurar la rotación física mensual o bimestral desde **Admin → ⚙️ Configuración**.

## Criterios de Aceptación

- [x] `backend/Dockerfile` incluye extensiones PHP `gd` y `exif`.
- [x] `OptimizarComprobanteImagenService` optimiza imágenes JPEG/PNG/WebP a WebP calidad 82 (máx. `1600 px`, auto-orientación EXIF), preserva PDFs intactos, nunca infla archivos ya pequeños y mantiene `hash_sha256` sobre los bytes originales.
- [x] `ConfiguracionBaseSeeder` incluye `pagos.retencion_comprobantes_dias` (default `60` = bimestral, editable a `30` mensual, `90` trimestral, etc. vía `firstOrCreate`).
- [x] `PurgarComprobantesPagoCommand` lee `pagos.retencion_comprobantes_dias` cuando no se pasa `--dias`, protege `PENDIENTE_PAGO` y limpia carpetas mensuales vacías `comprobantes/YYYY/MM`.
- [x] `ComprobanteViewer.vue` en `OrdenesView.vue` ofrece zoom (`50%`–`400%`), rueda del mouse, doble clic/toque, arrastre (pan), rotación `90°`, pantalla completa y apertura en nueva pestaña.
- [x] QA completo en verde (Vitest 14/14, `vue-tsc` 0 errores, build PWA, Pint 226, Larastan nivel 6 143/143, PHPUnit PG16 × 2: 83 pruebas, 582 aserciones).

## Impacto en Base de Datos (5FN) y POS

- Sin migraciones nuevas; agrega un registro parametrizable vía `ConfiguracionBaseSeeder` (`firstOrCreate`).
