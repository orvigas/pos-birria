# TKT-019: Módulo 5FN `configuracion`, `ConfiguracionService` y API REST

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Configuración Dinámica)
- **Rama:** `feat/TKT-019-configuracion-dinamica-y-prepago-whatsapp`

## Criterios de Aceptación
- [x] Esquema 5FN `configuracion.secciones` + `configuracion.parametros` (Categoría A: Soft Delete, Blameable, Auditable, índices únicos parciales y CHECK constraints).
- [x] `ConfiguracionBaseSeeder` con `firstOrCreate` por `llave` (nunca sobrescribe ediciones en producción) + permiso `configuracion.gestionar` en `SeguridadBaseSeeder`.
- [x] `ConfiguracionService` Octane-safe con caché versionada en Redis (`ConfiguracionCacheVersion`).
- [x] Endpoints Admin (`/configuracion/bloques`, `/parametros/lote`, CRUD `/secciones` y `/parametros`) + públicos (`/publico/configuracion` y embebido en `/publico/catalogo`).
- [x] Suite TDD `ConfiguracionApiTest.php` en verde.
