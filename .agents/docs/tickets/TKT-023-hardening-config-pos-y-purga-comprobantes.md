# TKT-023: Hardening POS Dinámico, Advertencia de Cierre y Retención de Comprobantes

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Endurecimiento Operativo)
- **Rama:** `feat/TKT-023-hardening-config-pos-y-purga-comprobantes`

## Criterios de Aceptación
- [x] `frontend/src/services/businessConfig.ts` sincroniza `/api/v1/publico/configuracion` (Weak `ETag`/`304` + caché offline `localStorage`) para encabezado dinámico en `App.vue` y tickets térmicos 58mm/80mm en `printer.ts`.
- [x] `CajaView.vue` muestra advertencia antes de cerrar turno cuando existen comprobantes `PENDIENTE_PAGO` sin validar.
- [x] Comando `php artisan pos:purgar-comprobantes --dias=90` (con `--dry-run`) programado semanalmente en `backend/routes/console.php`, preservando órdenes aún en `PENDIENTE_PAGO`.
- [x] `compose.yaml` local actualizado con colas `whatsapp,push,outbox,default` y volumen `pos-private`.
- [x] QA 100% en verde (`PurgarComprobantesCommandTest`, Pint, Larastan lvl 6, POS PWA build/tests).
