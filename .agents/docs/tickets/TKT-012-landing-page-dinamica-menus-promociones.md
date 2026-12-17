# TKT-012: Endpoint Público de Catálogo y Landing Page Dinámica de Birriería El Muñeco

- **Estado:** Documentado
- **Fase:** Fase 1 (Landing Pública Dinámica)
- **Módulos afectados:** `catalogo` (`CatalogoPublicoController`), `landing/` (Vue 3 + Tailwind v4), `AppServiceProvider` (`throttle:publico`)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Publicar en `https://birriaelmuneco.com` la landing page de **Birriería El Muñeco** reutilizando la identidad visual, textos, mapa, WhatsApp y fotografías de `restaurante`, conectada dinámicamente a `GET /api/v1/publico/catalogo` (sin autenticación, cacheado en Redis + Weak `ETag`/`304`) para desplegar menús expandibles con sus horarios y productos, sección de promociones y modal de detalle con descripción y galería interactiva multi-imagen.

## Criterios de Aceptación

- [x] `GET /api/v1/publico/catalogo` responde sin auth (`throttle:publico`), con caché Redis + Weak `ETag`/`304`, excluye `SYS-CUSTOM`, resuelve `precio_menu_mxn ?? precio_base_mxn` e incluye `menus` (ordenados con horarios y productos + galería) y `promociones`.
- [x] `landing/` carga dinámicamente los menús en acordeones expandibles con sus productos y precios reales, muestra sección de promociones y abre un modal de detalle con descripción y galería de imágenes al hacer click en cualquier producto.
- [x] Reutiliza paleta, tipografía, mapa de ubicación y CTA WhatsApp (`+52 735 278 2306`) de `restaurante`.
- [x] QA completo en verde: backend (`pint --test`, Larastan nivel 6, PHPUnit PG16 x2), `frontend/` y `landing/` (`vue-tsc`, `vite build`, `vitest`).
