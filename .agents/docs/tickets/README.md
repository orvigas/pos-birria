# Tickets del Proyecto — `pos-birria`

Cada requerimiento nuevo debe ser analizado por el **Business Analyst** y **validado explícitamente por el usuario** antes de crear su archivo en este directorio (`TKT-001-nombre-corto.md`).

---

## Plantilla Estándar de Ticket

```markdown
# TKT-XXX: Título corto

- **Estado:** Aprobado | En Arquitectura | En Desarrollo | En QA | Documentado | Publicado
- **Fase:** Fase 1 | Fase 2 | Fase 3
- **Módulos afectados:** catalogo | seguridad | pos | auditoria | recetas | inventario | finanzas
- **Solicitado / Validado:** YYYY-MM-DD

## Objetivo de Negocio
Descripción clara del problema o necesidad que resuelve.

## Criterios de Aceptación
- [ ] Criterio verificable 1
- [ ] Criterio verificable 2

## Impacto en Base de Datos (5FN) y POS
Notas sobre productos, horarios, menús, pagos, logs o eventos Outbox.
```
