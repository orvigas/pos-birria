# TKT-061: Rendimiento: índices y búsqueda de cupones

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** pos, inventario, marketing
- **Solicitado / Validado:** 2026-12-30
- **Origen:** auditoría de arquitectura y producto (Fase A)
- **Plan:** [2026-12-30-fase-a.md](../planes/2026-12-30-fase-a.md)

## Objetivo de Negocio

Reducir latencia y bloqueos sin riesgo para los datos.

## Criterios de Aceptación
- [x] Migración solo aditiva con cinco índices `CONCURRENTLY`.
- [x] La búsqueda de cupones usa el índice de `codigo`.
- [x] Un cupón cuyo regalo está agotado hoy se rechaza.

QA aprobado el 2026-12-30 (release `v1.23.0`).

## Impacto en Base de Datos (5FN) y POS

Solo índices (Expand). Requiere respaldo `pg_dump` antes del despliegue.
