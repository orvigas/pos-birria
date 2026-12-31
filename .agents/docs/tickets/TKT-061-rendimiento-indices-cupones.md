# TKT-061: Rendimiento: índices y búsqueda de cupones

- **Estado:** En Arquitectura
- **Fase:** Fase 1
- **Módulos afectados:** pos, inventario, marketing
- **Solicitado / Validado:** 2026-12-30
- **Origen:** auditoría de arquitectura y producto (Fase A)
- **Plan:** [2026-12-30-fase-a.md](../planes/2026-12-30-fase-a.md)

## Objetivo de Negocio

Reducir latencia y bloqueos sin riesgo para los datos.

## Criterios de Aceptación
- [ ] Migración solo aditiva con cinco índices `CONCURRENTLY`.
- [ ] La búsqueda de cupones usa el índice de `codigo`.
- [ ] Un cupón cuyo regalo está agotado hoy se rechaza.

## Impacto en Base de Datos (5FN) y POS

Solo índices (Expand). Requiere respaldo `pg_dump` antes del despliegue.
