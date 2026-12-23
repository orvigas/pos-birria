# TKT-044 — Consolidar migraciones y seeders; dejar de vender por kilo

**Estado:** En rama `refactor/consolidar-migraciones-seeders`, QA aprobado, pendiente de autorización de release (`v1.12.0`).
**Solicitud (2026-12-23):** deshabilitar productos por kilo y sus promociones; un solo seeder con el contenido de la base y una sola migración.

## Criterios
- [x] `Birria 1 Kilo` y `Birria 1/2 Kilo` desactivados en producción (ninguna promoción los incluía).
- [x] Una migración (`esquema_inicial`) que no toca una base existente y aborta si es anterior a `v1.11`.
- [x] Un `DatabaseSeeder` + `datos.json` + fotos, que solo llena tablas vacías.
- [x] Sin usuarios, ventas, contactos, datos bancarios ni secretos en git.

## QA
Instalación nueva y copia de producción actualizada con el mismo esquema (0 diferencias) y sin cambios en datos existentes.
