# TKT-021: Toggle de Envíos, Prepago Obligatorio y Recepción Segura de Comprobantes

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Prepago WhatsApp)
- **Rama:** `feat/TKT-019-configuracion-dinamica-y-prepago-whatsapp`

## Criterios de Aceptación
- [x] Tablas 5FN `pos.orden_contacto_whatsapp` + `pos.orden_comprobantes_pago` (índice único parcial `aprobado` + índice `hash_sha256`) y estado `PENDIENTE_PAGO` en `PosBaseSeeder`.
- [x] Volumen privado `pos-private` (`/app/storage/app/private`) en `deploy/compose.prod.yaml` (nunca en `pos-media`).
- [x] `MetaCloudApiClient::downloadMedia()` con validación de host Meta, límite 8 MiB y `finfo_buffer()`.
- [x] Toggle `bot.envios_activos` respetado en todo el flujo del bot + pago anticipado obligatorio (datos bancarios de BD) + recepción de foto/PDF con prioridad sobre comandos de texto.
