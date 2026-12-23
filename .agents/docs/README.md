# Documentación Maestra — `pos-birria` (POS PWA)

Bienvenido al centro de documentación técnica, funcional y operativa de **Birriería El Muñeco POS PWA (`pos-birria`)**.

---

## Mapa de Documentación

| Área | Documento | Contenido Principal |
|---|---|---|
| **Visión** | [intencion-y-alcance.md](./vision/intencion-y-alcance.md) | Intención principal del proyecto, diseño producto/POS-céntrico y alcance por fases (1, 2 y 3). |
| **Arquitectura** | [stack-e-infraestructura.md](./arquitectura/stack-e-infraestructura.md) | Stack oficial (Laravel 13 + FrankenPHP, PG16, Redis 7, Vue 3 Dual Frontend, `@lucide/vue`, Stalwart v1 + SnappyMail, Docker + Traefik). |
| **Modularidad** | [modulos-e-independencia.md](./arquitectura/modulos-e-independencia.md) | Grafo acíclico de módulos, patrón *Transactional Outbox* y arquitectura *Offline-First*. |
| **Base de Datos** | [modelo-5fn.md](./base-de-datos/modelo-5fn.md) | Diseño relacional completo hasta **Quinta Forma Normal (5FN)** con DDL de Fases 1, 2 y 3. |
| **DevOps y CI/CD** | [github-y-cicd.md](./devops/github-y-cicd.md) | Flujo GitHub (`feat/* → develop → main`), imágenes base privadas en GHCR y protocolo de Release. |
| **Producción VPS** | [despliegue-produccion.md](./devops/despliegue-produccion.md) | Despliegue en `/opt/pos-birria`, stack de correo (`--profile mail`), `schedule:run`, respaldos R2 y rollback. |
| **IA del bot** | [ia-bot-openrouter.md](./devops/ia-bot-openrouter.md) | Llaves con límite de gasto, cambio de modelo y privacidad. |
| **Historia** | [historia-proyecto.md](./historia/historia-proyecto.md) | Evolución del sistema, decisiones de arquitectura e hitos (hasta `v1.12.0`). |
| **Releases** | [CHANGELOG.md](./historia/CHANGELOG.md) | Registro oficial de cambios por versión (SemVer, `v0.1.0` → `v1.12.0`). |
| **Checkpoint** | [CHECKPOINT.md](./historia/CHECKPOINT.md) | Estado actual en producción y pendientes. |
| **Tickets** | [tickets/README.md](./tickets/README.md) | Plantilla e índice de tickets aprobados (`TKT-001` → `TKT-044`). |
| **Manuales** | [manuales/README.md](./manuales/README.md) | Manuales de usuario por rol (`cajero`, `gerente`, `administrador`) y operación. |
| **Archivo inicial** | [archivo-arquitectura-inicial.md](./historia/archivo-arquitectura-inicial.md) | Especificación técnica inicial histórica (archivada). |

---

## Flujo de Desarrollo con Agentes Especializados

Todo cambio o requerimiento nuevo sigue el pipeline definido en [AGENTS.md](../../AGENTS.md):

1. **Business Analyst** → Analiza, refina y pide validación al usuario antes de crear un ticket.
2. **Solution Architect** → Diseña fases, tareas técnicas y valida 5FN sobre el ticket aprobado.
3. **Backend & Frontend Engineers** → Implementan en ramas `feat/*` siguiendo el stack oficial.
4. **QA Team** → Ejecuta pruebas automatizadas y valida criterios de aceptación.
5. **Technical Documentarian** → Checklist obligatorio pre-release: documentación técnica, `CHANGELOG.md`, manuales por rol, asistente interactivo (`assistantGuides.ts`) y estado de tickets.
6. **Autorización de Release** → El usuario aprueba la publicación a `main` y **GitHub Actions** despliega en el VPS.
