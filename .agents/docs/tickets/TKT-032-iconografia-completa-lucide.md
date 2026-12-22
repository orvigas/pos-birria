# TKT-032: Migración a `@lucide/vue` y Cobertura Total de Iconografía

- **Estado:** En Desarrollo
- **Fase:** Fase 1 / Cross-Cutting (Landing + POS PWA + Admin)
- **Módulos afectados:** frontend (POS PWA / Admin), landing (sitio público)
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio

Migrar la librería de iconos de `lucide-vue-next` (paquete deprecado) a **`@lucide/vue`** (sucesor oficial activo, licencia ISC, 100% offline-first vía inline SVG tree-shaken) y completar la iconografía cohesiva en los **6 componentes `.vue` que aún tenían 0 iconos**, los **símbolos Unicode/ASCII pendientes** de `ComprobanteViewer.vue`, las **2 sub-tabs faltantes** de `AdminView.vue` y las **tarjetas/CTAs de `landing/src/App.vue`**.

## Decisiones Aprobadas

1. **Migración:** Desinstalar `lucide-vue-next` e instalar `@lucide/vue` en `frontend/` y `landing/`, actualizando todos los imports existentes.
2. **Sin SVG inline manuales:** Usar `MessageCircle` de `@lucide/vue` en los 4 CTAs de WhatsApp de la Landing.
3. **Tours intactos:** Preservar los 6 atributos `data-tour` en `frontend/src/App.vue` (`nav-caja`, `nav-catalogo`, `nav-ordenes`, `nav-admin`, `status-red`, `btn-alertas`).
4. **Cobertura y pruebas:** Mantener cobertura ≥ 95% en `frontend/` y todas las pruebas/typecheck/build en verde en `frontend/` y `landing/`.

## Criterios de Aceptación

- [ ] `lucide-vue-next` desinstalado y `@lucide/vue` instalado en `frontend/` y `landing/`. Cero referencias a `lucide-vue-next` en código fuente y lockfiles.
- [ ] Imports migrados a `@lucide/vue` en: `frontend/src/App.vue`, `AdminView.vue`, `OrdenesView.vue`, `CajaView.vue`, `FinanzasPanel.vue`, `InventarioPanel.vue`, `ComprobanteViewer.vue` y `landing/src/App.vue`.
- [ ] Iconos agregados en los 6 componentes previamente sin iconos:
  - `frontend/src/components/LoginView.vue`
  - `frontend/src/components/AssistantDrawer.vue` (reemplazando `'▲' : '▼'` por `ChevronUp`/`ChevronDown`)
  - `frontend/src/components/CatalogoView.vue`
  - `frontend/src/components/RecetasPanel.vue`
  - `frontend/src/components/ReportesPanel.vue`
  - `frontend/src/components/ConfiguracionPanel.vue`
- [ ] Símbolos Unicode/ASCII de botones (`−`, `↻`, `⤢`, `↗`, `+`, `-`) en `frontend/src/components/ComprobanteViewer.vue` reemplazados por `ZoomOut`, `ZoomIn`, `RotateCw`, `Maximize2`, `ExternalLink`.
- [ ] Sub-tabs `Productos y Precios` (`UtensilsCrossed`) y `Usuarios y PIN` (`Users`) con icono en `frontend/src/components/AdminView.vue`.
- [ ] `landing/src/App.vue` con `MessageCircle` en los 4 CTAs de WhatsApp, Hero CTAs (`UtensilsCrossed`, `Tag`), 3 feature cards (`Beef`, `Flame`, `ShoppingBag`), horarios (`Clock`), conteo de fotos (`Images`), teléfono (`Phone`) y correo (`Mail`).
- [ ] Los 6 `data-tour` intactos en `frontend/src/App.vue`.
- [ ] Cero símbolos `▲`, `▼`, `−`, `↻`, `⤢`, `↗` de botón en `frontend/src` y `landing/src`.
- [ ] `typecheck`, `test:coverage` (≥ 95% en frontend) y `build` en verde en ambos paquetes.

## Impacto en Base de Datos (5FN) y POS

Ninguno. Cambio exclusivamente de capa de presentación y dependencias NPM de `frontend/` y `landing/`. Sin migraciones ni cambios en contratos REST/Outbox. Nota DevOps: al integrar en `main`, `deploy-vps.yml` reconstruirá las imágenes base `pos-birria-frontend-base` y `pos-birria-landing-base` por el cambio en `package.json`/`package-lock.json`.
