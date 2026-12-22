# TKT-026: Cobertura Unitaria y Funcional ≥ 95% (`backend` + `frontend`)

- **Estado:** Documentado (en `develop`)
- **Fase:** Hardening (`v1.1.0`)
- **Módulos afectados:** `backend`, `frontend`, `ci`
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Establecer una línea base medible y alcanzar **≥ 95% de cobertura de código** tanto en backend (`backend/app/` vía `pcov` + PHPUnit PG16) como en la lógica de frontend (`frontend/src/{stores,services,db}/` vía `@vitest/coverage-v8`), con validación automática en GitHub Actions.

## Criterios de Aceptación

- [x] `backend/Dockerfile.test` con `pcov` habilitado (sin afectar la imagen `production`).
- [x] `backend/phpunit.xml` con bloque `<coverage>` y reporte Clover; `.github/workflows/ci.yml` habilita `gd, exif, zip` y `coverage: pcov` ejecutando `--coverage`.
- [x] Cobertura `backend/app/` medida con PHPUnit PG16: **`78.7% → 80.6%`** (`95` pruebas, `DeliveryQuoteService` `26.9% → 91.2%`, `QuickOrderParser` `76.3% → 93.8%`). Brecha restante documentada principalmente en `WhatsAppConversationService` (flujos FSM) y `WebPushSender`.
- [x] `frontend/vitest.config.ts` con `@vitest/coverage-v8`, `@vue/test-utils`, `jsdom` y `thresholds` ≥ 95% en `src/{stores,services,db}/` **PASS (`23.36% → 95.27%` lines/stmts, `100%` functions, 36/36 tests)**.
- [x] Pint (259 archivos), Larastan nivel 6 (169/169), `vue-tsc` (0 errores) y `vite build` en verde.
