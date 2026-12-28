# Gobernanza de Desarrollo y Ciclo de Vida — `pos-birria`

Este repositorio implementa un **POS PWA Offline-First + Landing Pública Dinámica** modular sobre **Laravel 13 + PHP 8.4 + FrankenPHP (Octane) + PostgreSQL 16 (5FN) + Redis 7 + Vue 3 (Pinia + Tailwind v4 + Workbox + Dexie.js)**, desplegado en VPS con **Docker + Traefik** mediante **GitHub Actions**.

Toda la documentación de referencia vive en [.agents/docs/README.md](./.agents/docs/README.md).

## Base de Conocimiento del Proyecto

Cualquier agente o skill puede consultar libremente como base de conocimiento cuando lo considere necesario:
- `/Users/orvigas/Desktop/pwa-birria/pos-birria` (código fuente, migraciones, Docker, GitHub Actions y configuración del proyecto).
- `/Users/orvigas/Desktop/pwa-birria/pos-birria/.agents` (reglas, skills especializados y configuración de agentes).
- `/Users/orvigas/Desktop/pwa-birria/pos-birria/.agents/docs` (visión, stack, modularidad, modelo 5FN, DevOps/CI-CD, tickets, historia, changelogs y manuales).

---

## Regla de Comunicación de Agentes (Obligatoria)

Cada vez que actúe un agente (ya sea un rol del flujo —`business-analyst`, `solution-architect`, `backend-laravel-engineer`, `frontend-vue-pwa-engineer`, `qa-engineer`, `technical-documentarian`— o un subagente delegado como `DeepInvestigator`, `DeepCoder`, `browser`, `image-generator`), **debes informar explícitamente al usuario antes o al iniciar su ejecución** con un mensaje breve y claro en español siguiendo esta estructura:

> **"El agente `<nombre del agente>` comenzó la tarea `<descripción breve de la tarea>`. Al finalizar obtendrás / resultará / se agregará: `<entregable o resultado concreto>`."**

Esta notificación aplica en cada cambio de etapa o invocación de subagente para que el usuario siempre tenga visibilidad en tiempo real de quién está trabajando y qué resultado esperar.

---

## Regla de Actualización y Envío de Manuales por Correo (Obligatoria)

Siempre que un cambio o release afecte cualquier **flujo de usuario** (pantallas, botones, navegación, permisos, menús, bot de WhatsApp, impresión, caja, inventario, recetas, finanzas, configuración o correo):

1. **Actualizar manuales `.md` y capturas:** actualiza los manuales afectados en `.agents/docs/manuales/` (`manual-cajero.md`, `manual-repartidor.md`, `manual-gerente.md`, `manual-administrador.md` y `manuales/README.md`), sincroniza `frontend/src/data/assistantGuides.ts` y refresca las capturas afectadas con `node tests/e2e/scripts/capturar-manuales.mjs` (optimizando a `1280px` con `sips -Z 1280`).
2. **Regenerar los 4 PDFs:** ejecuta `node tests/e2e/scripts/generar-manuales-pdf.mjs` (actualizando la versión en el script si cambió el release).
3. **Enviar los PDFs por correo:** ejecuta `/usr/bin/python3 tests/e2e/scripts/enviar-manuales-pdf.py` para enviar los 4 PDFs desde `admin@birriaelmuneco.com` (`mail.birriaelmuneco.com:465` SSL/TLS, leyendo credenciales en memoria desde `CREDENCIALES-PRODUCCION.txt` sin imprimir secretos) hacia **`orlando@birriaelmuneco.com`** y **`orvigas@gmail.com`**.

---

## Flujo Obligatorio para Todo Requerimiento Nuevo

Ningún cambio funcional debe saltarse etapas ni publicarse sin completar el pipeline:

1. **Análisis de Negocio (`business-analyst`):**
   - Analiza el requerimiento, detecta ambigüedades, evalúa impacto en `catalogo.productos`, `pos` y fases (1–3).
   - **Detente y pide validación explícita al usuario** antes de crear el ticket en `.agents/docs/tickets/TKT-XXX.md`.
2. **Arquitectura (`solution-architect`):**
   - A partir del ticket aprobado, diseña las tareas técnicas, valida cumplimiento estricto de **5FN**, independencia modular (Fase 1 nunca depende de Fase 2/3) y contratos REST / Outbox.
3. **Ingeniería (`backend-laravel-engineer` y `frontend-vue-pwa-engineer`):**
   - Trabajan sobre rama `feat/<TKT-XXX-slug>` creada desde `develop`.
   - Siguen las convenciones del stack oficial (Octane stateless, transacciones ACID, `client_uuid` idempotente, `correlation_id` en `auditoria.audit_logs`, Vue 3 + Pinia + Dexie).
4. **Aseguramiento de Calidad (`qa-engineer`):**
   - Ejecuta pruebas unitarias, integración API, E2E y escenarios offline/concurrencia.
   - **No pasa a documentación si falla cualquier criterio.**
5. **Documentación (`technical-documentarian`) — Checklist Obligatorio Pre-Release:**
   - **Antes de cada release**, actualiza obligatoriamente: (a) toda la documentación técnica (`historia-proyecto.md`, `README.md`, arquitectura, `modelo-5fn.md`, `github-y-cicd.md`, `CHECKPOINT.md`), (b) `.agents/docs/historia/CHANGELOG.md` (SemVer), (c) manuales de usuario por rol en `.agents/docs/manuales/` (`manual-cajero.md`, `manual-gerente.md`, `manual-administrador.md`), (d) el asistente interactivo en `frontend/src/data/assistantGuides.ts` (guías, palabras clave, roles y tours `driver.js`/`data-tour` alineados con los manuales, con tests en verde) y (e) el estado de los tickets.
6. **Autorización de Release (Obligatoria):**
   - Presenta al usuario el resumen exacto de lo que publicará el release (tickets, pruebas QA, cambios en `CHANGELOG.md`, manuales/asistente sincronizados y migraciones/env).
   - **Solo con autorización explícita del usuario** se integra `develop → main` y se dispara el despliegue en **GitHub Actions** hacia el VPS.

---

## Regla de Preservación, Respaldo y Adaptación de Datos en Producción (Obligatoria)

Los datos de operación en producción **nunca deben eliminarse ni truncarse** durante actualizaciones o cambios de estructura:

1. **Prohibición absoluta en producción:** queda estrictamente prohibido ejecutar o incluir en migraciones/seeders/scripts de despliegue comandos destructivos como `migrate:fresh`, `migrate:refresh`, `db:wipe`, `TRUNCATE`, `DROP TABLE`/`DROP COLUMN` sin respaldo previo o `DELETE` masivo sobre datos operativos.
2. **Patrón obligatorio Expand → Backfill/Adapt → Contract:** ante cualquier cambio de esquema o nueva relación entre módulos (por ejemplo Caja ↔ Finanzas), se debe:
   - Crear las nuevas tablas/columnas de forma aditiva/nullable (**Expand**).
   - Escribir una migración o comando idempotente (`whereNotExists` / `updateOrCreate`) que adapte y migre los registros históricos existentes sin duplicar ni perder información (**Backfill/Adapt**).
   - Solo después de verificar en producción que todos los registros fueron adaptados, retirar estructuras obsoletas en un release posterior (**Contract**).
3. **Respaldo previo obligatorio:** antes de cualquier migración estructural o backfill en producción, debe existir respaldo `pg_dump` verificado en el VPS (`deploy/backup.sh` o respaldo ad-hoc).
4. **Guardia automático en CI:** `.github/workflows/ci.yml` valida que ninguna migración en `backend/database/migrations/` contenga `migrate:fresh`, `migrate:refresh`, `db:wipe` o `TRUNCATE`.

---

## Regla de TDD Obligatorio (`Red → Green → Refactor`)

Para reducir fallos en despliegue y detectar casos borde de forma anticipada, **todo cambio de comportamiento o corrección de bug sigue TDD estricto** antes de pasar a QA o commit:

1. **Red (Prueba que falla primero):** escribir primero la prueba unitaria/integración/componente que reproduce el bug o especifica el nuevo comportamiento, verificando que falla por la razón esperada.
2. **Green (Implementación mínima):** implementar la solución más limpia y directa hasta que todas las pruebas pasen.
3. **Refactor:** limpiar duplicación o acoplamiento manteniendo las pruebas en verde.
4. **Casos borde obligatorios a cubrir en pruebas:**
   - **Zonas horarias y límites de fecha:** operaciones después de las `18:00` CST (`America/Mexico_City` vs `UTC`), límites `00:00:00`–`23:59:59`.
   - **Integridad 5FN y concurrencia:** idempotencia (`client_uuid`, `whereNotExists`), no duplicación de movimientos entre módulos, transacciones ACID.
   - **Permisos y autorización:** roles (`cajero`, `gerente`, `administrador`, `repartidor`), autorización por PIN de supervisor.
   - **Asincronía y colas:** verificación con `Queue::fake()` / mocks de jobs de WhatsApp, correo o Outbox sin efectos secundarios.
