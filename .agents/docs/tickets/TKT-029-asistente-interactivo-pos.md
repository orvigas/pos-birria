# TKT-029: Asistente Interactivo Bajo Demanda (`minisearch` + `driver.js`)

- **Estado:** Documentado
- **Fase:** Hardening (`v1.1.0`)
- **Módulos afectados:** `frontend`
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Brindar un asistente de ayuda en tiempo real 100% open source y offline-first dentro del POS (`? Ayuda`) que permita escribir dudas en texto libre (con fuzzy matching), consultar preguntas sugeridas por vista/rol e iniciar tours visuales paso a paso sobre los controles reales de la interfaz.

## Criterios de Aceptación

- [x] Dependencias open source instaladas: `minisearch` (MIT) y `driver.js` (MIT).
- [x] Base de conocimiento `frontend/src/data/assistantGuides.ts` alineada con `manual-cajero.md`, `manual-gerente.md` y `manual-administrador.md` con filtrado por rol.
- [x] Componente `frontend/src/components/AssistantDrawer.vue` con búsqueda libre, sugerencias contextuales y botón `Iniciar guía visual paso a paso`.
- [x] Botón flotante `? Ayuda` y atributos `data-tour` integrados en `frontend/src/App.vue`.
- [x] Pruebas unitarias en `frontend/src/data/assistantGuides.spec.ts` y cobertura ≥ 95% en verde.
