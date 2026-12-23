# TKT-038: Alertas de Fallos Críticos a Administradores + Envío de Reportes Financieros por Correo

- **Estado:** Publicado (`v1.9.0`)
- **Fase:** Fase 3 / Cross-Cutting
- **Módulos afectados:** sistema | finanzas | configuracion | auditoria | frontend | deploy
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio

Conectar la aplicación (`Laravel 13` + `Vue 3 PWA`) con el servidor de correo corporativo propio **Stalwart** (`mail.birriaelmuneco.com`) para:

1. **Reportar fallos críticos automáticamente a los administradores:** notificar por correo cualquier error crítico del backend (HTTP 500+, fallos de BD/Redis), jobs fallidos en segundo plano (WhatsApp/Push/Outbox) y errores fatales no controlados del frontend PWA, con deduplicación y límite de ráfaga en Redis, sin bloquear Octane y sin filtrar secretos.
2. **Descargar y enviar reportes financieros al correo del usuario:** mantener la descarga CSV en **Admin → Reportes** (`finanzas.ver`: `gerente` y `administrador`) y permitir enviarse los reportes (tabla HTML P&L + adjuntos CSV) exclusivamente al correo del usuario autenticado (`$request->user()->email`).

## Criterios de Aceptación

- [x] `deploy/compose.prod.yaml` expone `aliases: [mail.birriaelmuneco.com]` en `pos-mail` (red `internal`) y `MAIL_TIMEOUT` / `MAIL_ALERTS_FALLBACK_TO` en `x-api-env`; `backend/config/mail.php` aplica timeout SMTP configurable (default 10s).
- [x] `ConfiguracionBaseSeeder` siembra de forma idempotente la sección `notificaciones` con `notificaciones.alertas_criticas_activas`, `notificaciones.alertas_cooldown_min` y `notificaciones.alertas_correos_extra`.
- [x] `CriticalErrorReporter` captura excepciones críticas del backend, fallos de `Queue::failing` (excluyendo `EnviarAlertaFalloCriticoJob`) y errores fatales del frontend (`POST /api/v1/sistema/errores-criticos`), ignorando 4xx/validación/auth/throttle/Mailer, deduplicando por huella en Redis con tope global de 3 correos / 10 min, sin exponer tokens ni contraseñas, y registrando `auditoria.audit_logs`.
- [x] `GenerarReporteCsvAction` centraliza la generación CSV (BOM UTF-8 + `safeCsvCell()`) para descarga HTTP y adjuntos por correo.
- [x] `POST /api/v1/finanzas/reportes/enviar-correo` valida permiso `finanzas.ver`, rango ≤ 366 días y tipos válidos, usa exclusivamente `$request->user()->email` como destinatario, encola `EnviarReporteFinancieroCorreoJob` (tabla HTML P&L + CSVs adjuntos), registra `auditoria.audit_logs` y responde `202 Accepted`.
- [x] `ReportesPanel.vue` conserva los 4 botones de descarga CSV y agrega el bloque **"Enviar a mi correo"** mostrando el correo del usuario en solo lectura y deshabilitándose en modo offline o sin correo.
- [x] `assistantGuides.ts` actualizado y suites de pruebas backend (PHPUnit + Pint + PHPStan) y frontend (Vitest ≥ 95% + typecheck + build) en verde.

## Impacto en Base de Datos (5FN) y POS

- **0 tablas nuevas y 0 migraciones nuevas:** reutiliza `configuracion.secciones`, `configuracion.parametros` y `auditoria.audit_logs` manteniendo intacto el esquema 5FN.
- **0 dependencias nuevas** en `composer.json` y `frontend/package.json`.
- **Remitente SMTP:** `admin@birriaelmuneco.com` vía Stalwart (`mail.birriaelmuneco.com`).
