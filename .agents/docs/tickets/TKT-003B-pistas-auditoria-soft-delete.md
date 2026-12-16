# TKT-003B: Pistas de Auditoría, Timestamps en Español y Soft Delete Transversal

- **Estado:** Documentado
- **Fase:** Fase 1
- **Módulos afectados:** `auditoria`, `seguridad`, `catalogo` (estándar transversal para `pos`, Fase 2 y Fase 3)
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Habilitar pistas de auditoría completas, inmutables y compatibles con Laravel Octane / `Model::shouldBeStrict()` sobre las tablas maestras y de auditoría del sistema: timestamps en español (`creado_en`, `actualizado_en`), baja lógica (`eliminado_en`), trazabilidad de autoría (`creado_por_id`, `actualizado_por_id`, `eliminado_por_id`), índices únicos parciales `WHERE eliminado_en IS NULL`, diffs `valores_anteriores`/`valores_nuevos` en `auditoria.audit_logs` e inmutabilidad por trigger PostgreSQL 16.

## Criterios de Aceptación

- [x] Migración aditiva `2026_01_01_000004_enable_audit_trail_and_soft_deletes.php` aplicada limpiamente en PostgreSQL 16.
- [x] Las 7 tablas maestras ya migradas (`seguridad.{usuarios,terminales}`, `catalogo.{productos,categorias,menus,horarios,modificadores}`) cuentan con `creado_en`, `actualizado_en`, `eliminado_en`, `creado_por_id`, `actualizado_por_id`, `eliminado_por_id` e índices únicos parciales `WHERE eliminado_en IS NULL`.
- [x] `catalogo.combo_grupos` y pivotes con atributos (`menu_productos`, `combo_items`, `combo_grupo_opciones`) cuentan con `creado_en` y `actualizado_en` sin soft delete.
- [x] `auditoria.audit_logs` enriquecida con `entidad`, `entidad_id`, `valores_anteriores`, `valores_nuevos`, `terminal_id`, `user_agent`, `motivo`, estado `info`, FK `usuario_id` en `ON DELETE RESTRICT` y trigger PostgreSQL `BEFORE UPDATE OR DELETE`.
- [x] Traits `HasSpanishSoftDeletes` (bloqueando `forceDelete()`), `Blameable` (persistiendo `eliminado_por_id` en `runSoftDelete()` y limpiándolo en `restoring`) y `Auditable` (sin duplicar en `restore()`, enmascarando secretos y con `withoutAuditing()`).
- [x] `CorrelationIdMiddleware` + `AuditContextResolver` usando `Illuminate\Support\Facades\Context` (Octane-safe y sin lazy loading bajo `Model::shouldBeStrict()`).
- [x] Suite TDD PHPUnit en verde sobre PostgreSQL 16 + Laravel Pint + Larastan nivel 6.

## Impacto en Base de Datos (5FN) y POS

- Establece la convención oficial de 5 categorías (A–E) aplicable desde el origen en `TKT-004` (`pos`), Fase 2 (`inventario`, `recetas`) y Fase 3 (`finanzas`).
