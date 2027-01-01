# TKT-062: No perder ni duplicar ventas al cobrar

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** frontend (POS)
- **Solicitado / Validado:** 2026-12-31
- **Origen:** [auditoría UX](../planes/2026-12-31-auditoria-ux.md) §2.0

## Objetivo de Negocio

Que una red lenta, una recarga o una actualización de la app no congele la caja, no borre la venta en curso y no la cobre dos veces.

## Criterios de Aceptación

### Red lenta
- [x] 1. Crear la orden, cobrarla y sincronizar ventas pendientes se interrumpen a los 10 s.
- [x] 2. Durante el envío se ve «Cobrando…» y «Cancelar» queda bloqueado.
- [x] 3. Si vence el tiempo en una venta nueva, se guarda en la cola con el mismo `client_uuid`. Con cupón o PIN no se encola: se conserva el carrito y se avisa que el resultado es incierto.
- [x] 4. Si vence al cobrar una orden abierta, se refresca la lista antes de permitir otro intento.

### Recarga
- [x] 5. Tras recargar se recupera el carrito con canal, mesa, referencia, notas y `client_uuid`.
- [x] 6. También se recupera la marca de «intento incierto» (el backend deduplica solo por `client_uuid`).
- [x] 7. El PIN de supervisor nunca se guarda.
- [x] Un borrador de otro usuario o de un turno ya cerrado se descarta.
- [x] Un borrador con cupón se restaura y vuelve a validar el cupón.

### Actualización de la app
- [x] 8. Una versión nueva no recarga la pantalla si hay carrito, un modal de cobro o un envío en curso. Muestra un aviso y se aplica sola al quedar libre.

## Fuera de Alcance

Sesión vencida (401), «Salir» sin confirmación, turno de caja al recargar sin red, sincronización al abrir la app (candidatos a TKT-063) e idempotencia de movimientos de caja (sin verificar).

## Impacto en Base de Datos (5FN) y POS

Sin cambios de esquema en el servidor. Cambio aditivo en IndexedDB (borrador del carrito).

## Nota de Despliegue

Los equipos con la app instalada conservan el comportamiento anterior hasta recibir esta versión: publicar fuera del horario de venta.

## Diseño Técnico

Sin backend ni migraciones. No afecta la independencia modular.

1. `services/api.ts`: opción `timeoutMs`; al vencer lanza `ApiTimeoutError` (subclase de `TypeError`, para seguir la ruta «sin red» y marcar resultado incierto). Se usa solo en crear orden, cobrar, sincronizar y consultar órdenes.
2. `db/dexie.ts`: versión 2, tabla aditiva `cart_draft`.
3. `stores/ordenes.ts`: guarda el borrador (sin PIN) al cambiar el carrito y **antes** de enviar; lo restaura y lo descarta por usuario o turno.
4. `stores/caja.ts`: expone `turnoVerificado` (`undefined` = aún no se sabe).
5. PWA: `registerType: 'prompt'`, `sw.ts` espera `SKIP_WAITING`, y `services/actualizacion.ts` la aplica solo sin venta en curso.

**Limitación de transición:** la primera versión con este cambio se activa al cerrar y reabrir la app en los equipos que aún corren la versión anterior.

## QA (2026-12-31): aprobado

239 pruebas Vitest, cobertura 95.42 %, typecheck y build. 13 chequeos en Chromium con API simulada y dos builds. Backend sin cambios (no se corrieron sus suites).

**Observación para TKT-063:** una venta encolada por tiempo vencido con señal presente no se sincroniza sola; requiere «Sync offline».

**Pendiente del release:** capturas, PDF de manuales y envío por correo.
