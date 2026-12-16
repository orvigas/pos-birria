# Changelog — `pos-birria`

Todos los cambios notables de este proyecto se documentan aquí siguiendo [Keep a Changelog](https://keepachangelog.com/es-ES/1.1.0/) y [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- Documentación maestra modular en `.agents/docs/` (Visión, Stack/Infraestructura, Modularidad/Outbox, Modelo 5FN Fases 1–3, GitHub/CI-CD, Historia, Tickets y Manuales).
- Gobernanza y equipo de agentes especializados en `AGENTS.md` y `.agents/skills/` (*Business Analyst*, *Solution Architect*, *Backend Laravel Engineer*, *Frontend Vue PWA Engineer*, *QA Engineer* y *Technical Documentarian*).
- (`TKT-001`) Inicialización del repositorio Git (`main`, `develop`, `feat/TKT-001-inicializacion-docker-traefik`) e infraestructura contenerizada: `compose.yaml` (local con Traefik v3.6) y `deploy/compose.prod.yaml` (producción integrada a la red externa `traefik-public` del VPS sin puertos de host).
- (`TKT-001`) Scaffolding backend Laravel API-only sobre FrankenPHP/Octane (`backend/`), con Sanctum, Spatie Permission, `TrustProxies`, `CORS`, middleware stateless `X-Correlation-ID`, endpoint `GET /api/v1/health` (PostgreSQL 16 + Redis 7), estructura `app/Modules/{Seguridad,Catalogo,Pos,Auditoria}` y script SQL inicial de esquemas Fase 1.
- (`TKT-001`) Scaffolding frontend Vue 3 + TypeScript + Pinia + Tailwind CSS (paleta Birriería El Muñeco) + `vite-plugin-pwa` (Workbox) + Dexie.js (`catalog`, `pending_sales`, `active_shift`) servido por Nginx unprivileged con `Cache-Control: no-cache` para `index.html`, `sw.js` y `manifest.webmanifest`.
- (`TKT-001`) Pipelines CI/CD en `.github/workflows/ci.yml` y `.github/workflows/deploy-vps.yml`, plantilla `deploy/env.production.example` y script de despliegue atómico `deploy/deploy.sh` con respaldo `pg_dump` y rollback.
- (`TKT-002`) Capa de datos 5FN en PostgreSQL 16 con Laravel 13 Eloquent ORM para `seguridad` (`usuarios`, `terminales`, `personal_access_tokens`, tablas Spatie con `register_octane_reset_listener => true`) y `auditoria` (`audit_logs` con `JSONB` y `CHECK`), `search_path` multi-esquema, BD de pruebas `pos_birria_test`, factories `#[UseFactory]`, `SeguridadBaseSeeder` idempotente y pruebas PHPUnit sobre PG16.
- (`TKT-003`) Capa de datos 5FN de `catalogo` (13 tablas: horarios, menús, categorías, productos con `tipo IN ('simple','combo','especial')`, modificadores, `combo_items` fijos y `combo_grupos`/`combo_grupo_opciones` elegibles), `RegistrarComponentesComboAction` + DTOs inmutables validando explosión plana a 1 nivel, `CatalogoBaseSeeder` (4 categorías + `SYS-CUSTOM`), `BirriaCatalogoSeeder` opcional y suite TDD PHPUnit sobre PG16 + Pint + Larastan nivel 6.
- (`TKT-003B`) Pistas de auditoría transversales y Soft Delete en español (`creado_en`, `actualizado_en`, `eliminado_en` + `creado_por_id`, `actualizado_por_id`, `eliminado_por_id`): migración aditiva con 9 índices únicos parciales `WHERE eliminado_en IS NULL`, enriquecimiento de `auditoria.audit_logs` con diffs `JSONB` y trigger PostgreSQL de inmutabilidad (`trg_audit_logs_immutable`), traits `HasSpanishSoftDeletes`, `Blameable`, `Auditable` y contexto Octane-safe (`AuditContextResolver` + `Context`).
