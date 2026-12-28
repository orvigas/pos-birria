# TKT-045: Fix Superposición del Botón `? Ayuda` sobre Chat Handoff en PC

- **Estado:** Publicado (`v1.13.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** frontend (POS PWA)
- **Solicitado / Validado:** 2026-12-27

## Objetivo de Negocio

Evitar que el botón flotante `? Ayuda` (`z-40`) se superponga al botón **Enviar** del chat humano de WhatsApp (`WhatsappHandoffDrawer.vue`) en pantallas de escritorio/PC.

## Criterios de Aceptación

- [x] `WhatsappHandoffDrawer.vue` renderiza su overlay/drawer fuera de `<main class="relative z-10">` mediante `<Teleport to="body">`, quedando por encima de `? Ayuda` (`z-50 > z-40`).
- [x] Modal de cancelación con PIN en `OrdenesView.vue` también teletransportado a `body` para evitar el mismo conflicto de contexto de apilamiento.
- [x] `vue-tsc --noEmit`, `vitest run --coverage` (≥ 95%) y `vite build` en verde.

## Impacto en Base de Datos (5FN) y POS

Sin cambios en base de datos ni API. Exclusivo de capas CSS/DOM en `frontend/`.
