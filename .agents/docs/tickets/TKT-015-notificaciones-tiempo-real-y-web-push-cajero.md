# TKT-015: Notificaciones en Tiempo Real y Web Push (VAPID) para Cajero

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Alertas Operativas 100% Open Source)
- **Rama:** `feat/TKT-014-whatsapp-bot-y-notificaciones-push`
- **Dependencias:** `TKT-014`

## Objetivo

Notificar inmediatamente al cajero en la PWA (`https://pos.birriaelmuneco.com`) cuando ingresa un pedido desde WhatsApp, sin utilizar plantillas de pago de Meta ni servicios propietarios (como Firebase/Pusher), combinando dos capas 100% open source:

1. **Capa 1 (PWA abierta):** Polling condicional liviano (`GET /api/v1/pos/ordenes/alertas` cada 8s con `ETag` débil / `304 Not Modified` respaldado por contador en Redis) + sonido sintetizado con Web Audio API + banner persistente + badge animado en la pestaña `Órdenes`.
2. **Capa 2 (PWA minimizada / pantalla bloqueada):** Web Push nativo estándar (VAPID / RFC 8291) mediante `minishlink/web-push`, tabla `seguridad.push_subscriptions`, Service Worker personalizado (`injectManifest` en `frontend/src/sw.ts`) y Job `EnviarPushOrdenNuevaJob` con auto-limpieza de suscripciones `404`/`410 Gone`.

## Criterios de Aceptación

- [x] Tabla 5FN `seguridad.push_subscriptions` con `endpoint` único, `p256dh`, `auth`, `usuario_id` y `terminal_id`.
- [x] Endpoints REST: `GET /api/v1/seguridad/push/vapid-key`, `POST/DELETE /api/v1/seguridad/push/suscripciones`, `GET /api/v1/pos/ordenes/alertas` (con `ETag` débil y `304`).
- [x] Comando `php artisan pos:vapid-keys` para generar llaves VAPID localmente o en VPS.
- [x] `EnviarPushOrdenNuevaJob` envía push cifrado a suscripciones activas y elimina automáticamente endpoints expirados (`404`/`410`).
- [x] Frontend POS con Service Worker `injectManifest` (`push` + `notificationclick`), botón `"🔔 Alertas"` en cabecera, Web Audio chime, banner clicable y badge en tiempo real.
- [x] Cobertura de pruebas TDD en backend (`PushNotificationsApiTest`) y unitaria en frontend (`notifications.spec.ts`), más Pint + Larastan lvl 6 + builds verdes.
