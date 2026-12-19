# TKT-022: Validación Manual en POS, Tiempo Dinámico y Notificación WhatsApp

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Prepago WhatsApp)
- **Rama:** `feat/TKT-019-configuracion-dinamica-y-prepago-whatsapp`

## Criterios de Aceptación
- [x] `TiempoEsperaService` calcula dinámicamente rango de espera (base 15–20 min + ajuste por cantidad de piezas y envío a domicilio).
- [x] `ValidarPagoOrdenAction` (integra `RegistrarPagosOrdenAction` con `TRANSFERENCIA` y referencia SPEI) y `RechazarPagoOrdenAction` (permite reenvío sobre misma orden o cancelación) + `NotificarWhatsAppOrdenJob` (cola `whatsapp`).
- [x] Endpoints `GET /pos/ordenes/{orden}/comprobante`, `POST /pos/ordenes/{orden}/validar-pago` y `POST /pos/ordenes/{orden}/rechazar-pago` + `OrdenAlertaController` con `ultimo_comprobante_id`.
- [x] Modal visor seguro (Blob autenticado) en `OrdenesView.vue` con alerta de `hash_sha256` duplicado, tiempo estimado editable y botones Aprobar/Rechazar.
