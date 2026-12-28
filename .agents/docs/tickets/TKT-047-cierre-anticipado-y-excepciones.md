# TKT-047: Cierre Anticipado de Turno + Calendar Overrides (Bot WhatsApp, POS y Landing)

- **Estado:** Publicado (`v1.13.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | pos | whatsapp | auditoria | frontend | landing
- **Solicitado / Validado:** 2026-12-27

## Objetivo de Negocio

Permitir al personal de caja finalizar un turno anticipadamente (por falta de producto, cierre temprano u otro motivo) con mensaje personalizado o genérico, y al administrador/gerente programar días sin operación o con horario especial (*calendar overrides*), reflejando el estado de servicio en tiempo real en el Bot de WhatsApp, el POS y la Landing pública.

## Criterios de Aceptación

- [ ] Migración `2026_12_27_000002_create_cierre_anticipado_y_horario_excepciones_tables.php` crea `catalogo.horario_excepciones` (índice único parcial por fecha sin soft-delete) y `pos.turno_cierres_anticipados` (satélite 5FN 1:1 de `pos.turnos_caja`), actualizando `backend/database/schema/columnas-phpstan.sql`.
- [ ] `ServicioEstadoService` resuelve en `America/Mexico_City` la precedencia única: (1) cierre anticipado vigente hoy (sin turno abierto ni abierto posteriormente al cierre anticipado), (2) excepción de calendario activa hoy (`cerrado` o `horario_especial`), (3) operación normal.
- [ ] `CerrarTurnoCajaAction` / `CerrarTurnoCajaRequest` / `TurnoCajaController::cerrar` soportan `cierre_anticipado`, `motivo_cierre_anticipado` y `mensaje_publico`, registran `AuditLog` (`cierre_anticipado_turno`) y ejecutan `CatalogoCacheVersion::bump()`.
- [ ] `AbrirTurnoCajaAction` valida/advierte si hoy tiene excepción `cerrado` (permitiendo apertura explícita con `forzar_dia_cerrado: true`); abrir un turno nuevo en la misma fecha operativa levanta automáticamente el estado de cierre anticipado.
- [ ] CRUD `HorarioExcepcionController` (`/api/v1/catalogo/horarios/excepciones`, permiso `catalogo.gestionar`) con `AuditLog` y `CatalogoCacheVersion::bump()`.
- [ ] `WhatsAppConversationService` respeta `ServicioEstadoService` en `isWithinOrderWindow()` y `formatHorariosMessage()`, aplicando `bot.minutos_corte_antes_cierre` y cruce de medianoche en `horario_especial`.
- [ ] `GET /api/v1/publico/catalogo` inyecta `estado_servicio` **fuera** del `Cache::remember()` de menús.
- [ ] POS (`CajaView.vue` + `AdminView.vue`) y Landing (`landing/src/App.vue`) integran cierre anticipado, sub-pestaña **Horarios y Excepciones** y banner de estado de servicio con bloqueo de botones de pedido cuando no hay servicio.

## Impacto en Base de Datos (5FN) y POS

- Nuevas tablas `catalogo.horario_excepciones` y `pos.turno_cierres_anticipados`.
- `ServicioEstadoService` compartido entre `Pos`, `WhatsApp` y `CatalogoPublicoController`.
