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

1. **Actualizar manuales `.md` y capturas:** actualiza los manuales afectados en `.agents/docs/manuales/` (`manual-cajero.md`, `manual-gerente.md`, `manual-administrador.md` y `manuales/README.md`), sincroniza `frontend/src/data/assistantGuides.ts` y refresca las capturas afectadas con `node tests/e2e/scripts/capturar-manuales.mjs` (optimizando a `1280px` con `sips -Z 1280`).
2. **Regenerar los 3 PDFs:** ejecuta `node tests/e2e/scripts/generar-manuales-pdf.mjs` (actualizando la versión en el script si cambió el release).
3. **Enviar los PDFs por correo:** ejecuta `python3 tests/e2e/scripts/enviar-manuales-pdf.py` para enviar los 3 PDFs desde `admin@birriaelmuneco.com` (`mail.birriaelmuneco.com:465` SSL/TLS, leyendo credenciales en memoria desde `CREDENCIALES-PRODUCCION.txt` sin imprimir secretos) hacia **`orlando@birriaelmuneco.com`** y **`orvigas@gmail.com`**.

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
