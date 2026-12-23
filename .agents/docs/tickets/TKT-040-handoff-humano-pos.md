# TKT-040: Derivación a Humano (Handoff Operativo en POS)

- **Estado:** Publicado (`v1.10.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** whatsapp | pos | configuracion | seguridad | auditoria
- **Solicitado / Validado:** 2026-12-23

## Objetivo de Negocio

Permitir que cualquier cliente atendido por el bot de WhatsApp pueda escalar de forma fluida a un integrante del equipo en el POS (por solicitud explícita, queja/reclamo o fricción repetida), silenciando el bot mientras el humano atiende la conversación directamente desde el POS con alertas en tiempo real, respeto a la ventana de 24 horas de Meta Cloud API y retorno controlado al bot.

## Criterios de Aceptación

- [ ] Migración `2026_05_02_000001_create_whatsapp_handoff_tables.php` crea `pos.whatsapp_conversaciones` (5FN estricta, sin columnas derivadas, índice único parcial `ux_pos_wa_conv_activa_wa_id` para conversaciones activas) y `pos.whatsapp_mensajes` (ledger append-only con índice único parcial `ux_pos_wa_msg_wamid`).
- [ ] `ConfiguracionBaseSeeder` agrega de forma idempotente `bot.handoff_timeout_min` (`Integer`, `'30'`) y `bot.handoff_mostrar_enlace_directo` (`Boolean`, `'true'`) en la sección `bot_whatsapp`.
- [ ] `SeguridadBaseSeeder` registra el permiso `whatsapp.handoff.atender` y lo asigna a `cajero`, `gerente` y `administrador`.
- [ ] `WhatsAppHandoffService` gestiona apertura idempotente (`openOrReuseHandoff`), registro de mensajes entrantes (`recordIncomingMessage`), toma de chat (`takeConversation`), respuesta humana (`sendHumanReply` validando ventana 24h con `409 VENTANA_24H_EXPIRADA` + `details.wa_me_url`) y resolución (`resolveConversation`), con auditoría en `auditoria.audit_logs`, `PosAlertVersion::bumpHandoff()` y Web Push (`EnviarPushHandoffWhatsappJob`).
- [ ] `WhatsAppConversationService` silencia por completo el bot durante un handoff activo (salvo `volver al bot` / `menu bot`), deriva en botón `btn_hablar_humano` o keywords de humano (`solicitud_cliente`, `prioridad = 1`), keywords de queja/pago (`queja_reclamo`, `prioridad = 2`), ofrece botón humano al 2° fallo y deriva automáticamente al ≥ 3° fallo (`no_entendido_repetido`, `prioridad = 1`).
- [ ] `OrdenAlertaController` expone `handoffs_pendientes`, `handoffs_urgentes` y `ultimo_handoff_mensaje_id` tanto con turno abierto como con turno cerrado (`$turno === null`), incorporando `h{handoffVersion}` en el `ETag`.
- [ ] Endpoints REST bajo `/api/v1/whatsapp/conversaciones/*` protegidos con `auth:sanctum` y permiso `whatsapp.handoff.atender`.
- [ ] Cron `pos:cerrar-handoffs-expirados` cada 5 minutos cierra conversaciones inactivas más allá de `bot.handoff_timeout_min`.
- [ ] Frontend POS: store `whatsappHandoff.ts`, chime de alertas en `notifications.ts` y drawer `WhatsappHandoffDrawer.vue` integrado en `OrdenesView.vue` (deshabilitado con aviso offline, 4 respuestas rápidas, indicador ventana 24h + fallback `wa.me`, 100% iconos `@lucide/vue`).
- [ ] Pruebas PHPUnit (`WhatsAppTkt040Test`), Pint, PHPStan nivel 6 y Frontend (`typecheck`, `test:coverage ≥ 95%`, `build`) en verde.

## Impacto en Base de Datos (5FN) y POS

- **Esquema `pos`:** nuevas tablas `pos.whatsapp_conversaciones` y `pos.whatsapp_mensajes` con constraints `CHECK` e índices parciales únicos.
- **Esquema `configuracion`:** parámetros `bot.handoff_timeout_min` y `bot.handoff_mostrar_enlace_directo` en `bot_whatsapp`.
- **Esquema `seguridad`:** nuevo permiso `whatsapp.handoff.atender`.
- **Auditoría:** apertura, toma, envío de respuesta humana y resolución registrados en `auditoria.audit_logs` con `correlation_id`.
- **Alertas y Offline-First:** alertas de handoff operan incluso sin turno abierto; en modo offline el drawer muestra aviso y deshabilita acciones de red.
