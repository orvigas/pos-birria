# TKT-002: Capa de Datos `seguridad` y `auditoria` + Base PG16 para Tests

- **Estado:** En Desarrollo
- **Fase:** Fase 1
- **Módulos afectados:** `seguridad`, `auditoria`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Construir la capa de datos inicial en **PostgreSQL 16 (5FN)** usando **Laravel 13 Eloquent ORM** para los módulos `seguridad` y `auditoria`, habilitando autenticación con Sanctum, control de acceso por roles/permisos (Spatie compatible con FrankenPHP/Octane), PIN hasheado, terminales POS y bitácora de auditoría por `correlation_id`, con suite de pruebas automatizadas corriendo directamente sobre PostgreSQL 16 (`pos_birria_test`).

## Criterios de Aceptación

- [ ] `config/database.php` configurado con `search_path` multi-esquema (`public,seguridad,catalogo,pos,auditoria`) para que `RefreshDatabase` y `migrate:fresh` funcionen sin errores en PostgreSQL 16.
- [ ] Base de datos de pruebas `pos_birria_test` provisionada en PostgreSQL 16 y `phpunit.xml` configurado para ejecutar tests sobre PG16.
- [ ] `config/permission.php` publicado apuntando a tablas en esquema `seguridad.*` con `register_octane_reset_listener => true`.
- [ ] `seguridad.personal_access_tokens` configurado con modelo custom `App\Modules\Seguridad\Models\PersonalAccessToken` registrado en `Sanctum::usePersonalAccessTokenModel(...)`.
- [ ] Migraciones 5FN creadas para `seguridad` (`usuarios`, `terminales`, tablas Spatie, `personal_access_tokens`) y `auditoria` (`audit_logs` con índices y `CHECK` de `estado`), reemplazando la migración por defecto `public.users`.
- [ ] Modelos Eloquent (`Usuario` con `$authPasswordName = 'password_hash'`, `Terminal`, `PersonalAccessToken`, `AuditLog`), enum `EstadoAuditLog` y factories (`#[UseFactory]`) implementados.
- [ ] `SeguridadBaseSeeder` idempotente (roles `administrador`, `gerente`, `cajero` en guard `sanctum`, permisos base y terminal `CAJA-01`).
- [ ] Pruebas PHPUnit en verde sobre PostgreSQL 16 validando constraints, RBAC, tokens Sanctum, PIN hasheado, `audit_logs` e idempotencia del seeder.

## Impacto en Base de Datos (5FN) y POS

- Esquemas afectados: `seguridad` y `auditoria`. Sin dependencias hacia `catalogo`, `pos`, Fase 2 ni Fase 3.
