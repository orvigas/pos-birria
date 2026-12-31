# TKT-060: Controles de caja

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** pos, seguridad, frontend
- **Solicitado / Validado:** 2026-12-30
- **Origen:** auditoría de arquitectura y producto (Fase A)
- **Plan:** [2026-12-30-fase-a.md](../planes/2026-12-30-fase-a.md)

## Objetivo de Negocio

Cerrar vías de robo hormiga y de descuadre de caja.

## Criterios de Aceptación
- [x] Precio libre y descuento manual desde el POS requieren PIN de supervisor para un cajero.
- [x] El precio libre debe ser mayor a 0.
- [x] Sin conexión, un cajero no puede usar precio libre.
- [x] Un retiro no puede superar el efectivo esperado.
- [x] No se cierra turno con órdenes `ABIERTA` o `EN_COCINA`, ni con ventas offline pendientes en el dispositivo.

QA aprobado el 2026-12-30 (release `v1.23.0`).

## Impacto en Base de Datos (5FN) y POS

Sin cambios de esquema. El PIN nunca se guarda en Dexie.
