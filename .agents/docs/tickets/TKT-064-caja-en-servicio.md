# TKT-064: No dejar la caja fuera de servicio

- **Fase:** 1 (Core POS) · **Tipo:** corrección · **Estado:** Documentado
- **Origen:** [auditoría UX](../planes/2026-12-31-auditoria-ux.md) §2.0; alcance aprobado por el usuario.

## Criterios de aceptación
- [x] «Salir» pide confirmación.
- [x] Sin conexión (o si el servidor no responde al cerrar sesión) no se cierra la sesión.
- [x] Con ventas en cola avisa cuántas hay y permite confirmar (un supervisor debe poder entrar en el mismo equipo).
- [x] Al recargar sin red con turno abierto se muestra «sin verificar», no «Abrir Turno»; no hay cierre ni movimientos.
- [x] El turno sin verificar se vuelve a consultar al volver la red o con «Reintentar».
- [x] Un 401 con el token vigente pide iniciar sesión, conservando carrito y cola.
- [x] Un 401 sin token (credenciales) o de un token anterior no expira nada.

## Diseño técnico
Solo `frontend/`.
- `services/api.ts`: `onSesionRechazada(token)` ante 401 con token.
- `stores/auth.ts`: el 401 anula el token y conserva usuario y terminal en memoria; `logout()` devuelve `false` ante error de red, tiempo agotado o 5xx.
- `stores/caja.ts`: `turnoSinVerificar` desde `active_shift` de la misma terminal. Sin cambio de esquema.
- `components/ConfirmarSalida.vue` (nuevo), `CajaView.vue`, `App.vue`.

## Fuera de alcance
Totales de caja sin conexión (no se guardan en el equipo); velocidad de mostrador (TKT-065).

## QA (aprobado)
- Pruebas nuevas en rojo → verde; suite completa en verde, cobertura sobre 95 %, typecheck limpio.
- Chromium a 390×844 con API simulada: 15/15 chequeos (recarga sin red, venta sin red, salida, sesión vencida).
- Se actualizó una prueba previa de `auth.spec.ts` que exigía limpiar la sesión aunque fallara la red.
- Sin cambios de backend. No probado en dispositivos reales ni contra el backend real.

Pendiente del release: capturas, PDF de manuales y envío por correo.
