# TKT-063: Las ventas en cola se envían solas

- **Fase:** 1 (Core POS) · **Tipo:** corrección · **Estado:** Documentado
- **Origen:** observación de QA de TKT-062; aprobado por el usuario («Adelante con tus recomendaciones»).

## Problema
Una venta encolada porque el servidor tardó (con el equipo en línea) no se envía hasta pulsar «Sync offline»: la cola solo se procesa con el evento `online` o a mano.

## Criterios de aceptación
- [x] Con ventas en cola y sesión activa, se reintenta cada 30 s sin intervención.
- [x] La cola se envía al abrir la app y al iniciar sesión.
- [x] El envío automático omite las ventas rechazadas; el botón manual las sigue incluyendo.
- [x] Un usuario sin `pos.ordenes.crear` no dispara envíos; una venta con pagos requiere además `pos.ordenes.cobrar`.
- [x] Con 401 se dejan de reintentar hasta que cambie la sesión.
- [x] Sin ventas reintentables no queda ningún temporizador activo.
- [x] Al sincronizar una venta cobrada se actualiza el turno de caja.

## Diseño técnico
Solo `frontend/`. En `stores/ordenes.ts`: `sincronizarAutomatico()` (filtra reintentables) y un temporizador único programado por un `watch` sobre la cola. `App.vue` lo llama al montar, al autenticarse y en `online`. Sin cambios de API ni de esquema: la idempotencia sigue en `client_uuid`.

## Fuera de alcance
401 (pantalla de sesión vencida), «Salir» sin confirmación y turno de caja tras recargar sin red.

## QA (aprobado)
- 7 pruebas nuevas en `ordenes.autosync.spec.ts` (rojo → verde); suite completa 246/246, cobertura 95.46 % de líneas, typecheck limpio.
- Chromium con API simulada: la venta lenta se reenvía sola a los 40.3 s con el mismo `client_uuid`; la cola previa se envía al abrir la app.
- Sin cambios de backend. No probado en dispositivos reales ni contra el backend real.
- Observación: en 1 de unas 75 corridas falló una prueba previa de `ordenes.spec.ts` (PIN de TKT-060); no se reprodujo en 70 repeticiones.

Pendiente del release: capturas, PDF de manuales y envío por correo.
