# TKT-020: UI Dinámica por Bloques en Admin + Deshardcodeo Total

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Configuración Dinámica)
- **Rama:** `feat/TKT-019-configuracion-dinamica-y-prepago-whatsapp`

## Criterios de Aceptación
- [x] `ConfiguracionPanel.vue` renderiza dinámicamente bloques solo para secciones con ≥ 1 parámetro activo, controles por `tipo`, switches booleanos y gestión de nuevas secciones/parámetros.
- [x] `AdminView.vue` y `App.vue` habilitan sub-tab `⚙️ Configuración` con permiso `configuracion.gestionar`.
- [x] Landing (`landing/src/App.vue` + `catalog.ts`), `DeliveryQuoteService` (coords, ciudad geocoding, tarifas, cache keys con origen) y `WhatsAppConversationService` consumen la configuración desde BD.
