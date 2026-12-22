# TKT-031: Identidad Visual Oficial, Activos Optimizados e Iconos Offline-First

- **Estado:** En Desarrollo
- **Fase:** Fase 1 / Cross-Cutting (Landing + POS PWA + Admin)
- **Módulos afectados:** frontend (POS PWA / Admin), landing (sitio público)
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio

Renovar la imagen de la **Landing Pública** (`landing/`), la **POS PWA** (`frontend/`) y el **Panel Admin / Dashboard** incorporando los activos gráficos oficiales de *Birriería El Muñeco* (descartando todos los diseños azules de *Fonda Eva / molotes*), corrigiendo recortes y tokens CSS faltantes, auto-hospedando tipografías de la landing y reemplazando emojis/texto por iconos vectoriales **100% open source y offline-first** (`lucide-vue-next`).

## Decisiones Aprobadas

1. **Logos:** Usar el sticker simplificado `birria.png` únicamente para favicons pequeños (`16–32 px`) y el escudo ornamentado `logo-birria.png` para todo lo demás (header, hero, login, `192px`, `512px`, `maskable`, `apple-touch-icon`, OG image).
2. **Iconos:** Instalar `lucide-vue-next` (ISC, tree-shaken inline SVG, 100% offline-first) en `frontend/` y `landing/`.
3. **Molotes:** Incluir el recorte inferior de `Publicidad/molotes.png` (`1024×540` WebP q80) ya que utiliza la identidad roja oficial de *El Muñeco* (no los diseños azules descartados).
4. **Fuentes de Landing:** Auto-hospedar `@fontsource/epilogue` y `@fontsource/plus-jakarta-sans` (solo pesos usados) y eliminar enlaces CDN de Google Fonts en `landing/index.html`.
5. **Fondo Hero / Login:** Repetir `fondo-birria.jpg` (`476×512`) sutilmente con CSS `bg-repeat` sobre gradiente guinda profundo (sin usar `Publicidad/antojitos.png` como fondo full-bleed).
6. **Favicon legacy POS:** Reemplazar completamente `frontend/public/favicon.svg` por los PNG oficiales (eliminando `favicon.svg`).

## Criterios de Aceptación

- [ ] Activos optimizados generados sin modificar los originales de Google Drive:
  - `frontend/public/`: `logo-birria.webp` (`256×314`), `icon-192.png`, `icon-512.png`, `icon-maskable-512.png` (zona segura 72% sobre `#650e0e`), `apple-touch-icon.png` (`180×180`), `favicon-32.png`, `favicon-16.png`. Eliminado `favicon.svg`.
  - `landing/public/img/`: `logo-birria.webp` (`512×627`), `logo-birria-og.jpg` (`1200×630`), `favicon-32.png`, `favicon-16.png`, `apple-touch-icon.png` (`180×180`), y recortes WebP (`~1024×540` q80) de `birria`, `quesabirria`, `tacos`, `tacos-dorados`, `tostadas`, `pozole`, `molotes`. Conservados `fondo-birria.jpg`, `consome-grande.jpg` y `bebidas-aguas-frescas-refrescos.jpg`.
- [ ] Tokens CSS actualizados en `frontend/src/style.css` (`--color-birria-adobo`, `--color-birria-crema`, `--color-birria-petroleo`, `--color-birria-guinda-light`) y `landing/src/style.css` (`--color-birria-petroleo`, `--color-birria-guinda-light`).
- [ ] Metadatos PWA/HTML actualizados en `frontend/index.html`, `frontend/vite.config.ts` (`webp` en `globPatterns`, manifest `icons`, `includeAssets`), `frontend/src/sw.ts` (`/icon-192.png`) y `landing/index.html` (sin Google Fonts CDN, con favicons, `apple-touch-icon`, `theme-color`, `og:image`). `landing/public/sw.js` intacto.
- [ ] `lucide-vue-next` instalado en `frontend/` y `landing/`; `@fontsource/epilogue` y `@fontsource/plus-jakarta-sans` instalados en `landing/`.
- [ ] Emojis de UI reemplazados por iconos Lucide en `frontend/src/App.vue`, `LoginView.vue`, `AdminView.vue`, `OrdenesView.vue`, `CajaView.vue`, `FinanzasPanel.vue`, `InventarioPanel.vue`, `ComprobanteViewer.vue` y `landing/src/App.vue`, preservando intactos los 6 atributos `data-tour` en `frontend/src/App.vue`.
- [ ] `landing/src/catalog.ts` actualizado a `.webp` evaluando `'taco dorado'` antes de `'taco'`, con pruebas unitarias actualizadas en `landing/src/catalog.spec.ts`.
- [ ] Pruebas, typecheck y build en verde en `frontend/` (cobertura ≥ 95%) y `landing/`.

## Impacto en Base de Datos (5FN) y POS

Ninguno. Cambio exclusivamente de capa de presentación, activos estáticos, tipografías auto-hospedadas, iconos offline-first y metadatos PWA. Sin migraciones ni cambios en contratos REST/Outbox.
