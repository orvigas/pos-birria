# TKT-059: Integridad del cobro

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** pos, marketing, auditoria, frontend
- **Solicitado / Validado:** 2026-12-30
- **Origen:** auditoría de arquitectura y producto (Fase A)
- **Plan:** [2026-12-30-fase-a.md](../planes/2026-12-30-fase-a.md)

## Objetivo de Negocio

Que el efectivo esperado cuadre, que un cupón no descuente comida al quitar el regalo y que una venta offline rechazada sea visible.

## Criterios de Aceptación
- [x] La suma de `monto_mxn` es igual al total; el cambio va en `monto_recibido_mxn`.
- [x] En pago mixto, el segundo monto se calcula solo.
- [x] Al cancelar el regalo, o al bajar del consumo mínimo, el cupón se libera y no queda descuento.
- [x] Una orden sin ítems activos queda `CANCELADA`.
- [x] Las ventas offline muestran su error; las rechazadas solo se descartan con autorización de supervisor y quedan en auditoría.

QA aprobado el 2026-12-30 (release `v1.23.0`).

## Impacto en Base de Datos (5FN) y POS

Sin cambios de esquema. Los pagos históricos no se modifican; se entrega una consulta de solo lectura para detectar excedentes.
