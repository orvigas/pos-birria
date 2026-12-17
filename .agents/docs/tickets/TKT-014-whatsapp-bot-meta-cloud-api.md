# TKT-014: Bot de WhatsApp (Meta Cloud API) en Laravel 13 + Hardening `pos-worker`

- **Estado:** Documentado
- **Fase:** Fase 1 (Canal Digital WhatsApp)
- **Módulos afectados:** `whatsapp` (nuevo), `pos` (`CrearOrdenAction`), `deploy/` (`compose.prod.yaml`, `deploy.sh`, `env.production.example`), `config/queue.php`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Migrar, simplificar y optimizar el bot de WhatsApp (Meta Cloud API) de `restaurante` a un módulo nativo de Laravel 13 (`app/Modules/WhatsApp`) conectado en vivo a `catalogo` y `pos.ordenes` (`canal = WHATSAPP`), sin plantillas de pago al personal, con estado en Redis (0 tablas nuevas), respuesta de horarios cuando no hay turno abierto en `CAJA-01`, y procesamiento asíncrono `< 30ms` con `pos-worker` (`BLPOP`, red `egress` y Redis `volatile-lru`).

## Criterios de Aceptación

- [x] `GET/POST /api/v1/webhooks/whatsapp` valida `hub.verify_token` (`hash_equals`), `hub.challenge`, tamaño `<= 3 MB`, firma `X-Hub-Signature-256` (`401`/`403`), deduplica por `wamid` en Redis y despacha `ProcesarMensajeWhatsAppJob` respondiendo `200 OK`.
- [x] `MetaCloudApiClient` soporta `sendText`, `sendButtons` (≤3, ≤20 chars) y `sendList` (≤10 filas, ≤24 chars), normaliza `521 → 52` y aplica máx. 1 reintento seguro (nunca en timeout).
- [x] `WhatsAppConversationService` implementa FSM interactiva de 6 estados en Redis (TTL 2h + lock FIFO + `RateLimiter`), soporta combos con `gruposCombo`, informa horarios si `CAJA-01` no tiene turno abierto y crea orden `ABIERTA` idempotente vía `CrearOrdenAction` sin enviar plantillas al personal.
- [x] `deploy/compose.prod.yaml` añade red `egress` a `pos-worker`, Redis `volatile-lru` (`128mb`), `config/queue.php` `block_for => 5` y rollback de `pos-worker` en `deploy/deploy.sh`.
- [x] Suite TDD PHPUnit en verde (`WhatsAppBotTest` con `Http::fake()`), Pint y Larastan nivel 6.
