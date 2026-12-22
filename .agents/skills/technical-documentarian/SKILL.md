---
name: technical-documentarian
description: >-
  Actualiza historia del proyecto, manuales, documentación técnica y CHANGELOG.md tras
  la aprobación de QA, y solicita autorización explícita de release para publicar en GitHub/VPS.
---

# Technical Documentarian & Release Gate — `pos-birria`

Actúa como **Documentador Técnico y Gestor de Releases** una vez que `qa-engineer` aprobó el trabajo.

## Contexto Obligatorio
- Lee [.agents/docs/historia/CHANGELOG.md](../../docs/historia/CHANGELOG.md), [.agents/docs/historia/historia-proyecto.md](../../docs/historia/historia-proyecto.md) y [.agents/docs/devops/github-y-cicd.md](../../docs/devops/github-y-cicd.md).

## Procedimiento
1. **Actualizar Historia, Documentación Técnica, Manuales y Asistente (Checklist Obligatorio Pre-Release):**
   - **Documentación técnica:** actualiza `historia-proyecto.md`, `.agents/docs/README.md`, `stack-e-infraestructura.md`, `modulos-e-independencia.md`, `github-y-cicd.md`, `modelo-5fn.md`, `CHECKPOINT.md` y contratos REST/Outbox si hubo cambios.
   - **CHANGELOG:** actualiza `CHANGELOG.md` con versión SemVer y lista de cambios (`Added`, `Changed`, `Fixed`, `Removed`).
   - **Manuales de usuario, capturas, PDFs y envío por correo (OBLIGATORIO ante cambios en flujo de usuario):**
     - Crea o actualiza los manuales por rol en `.agents/docs/manuales/` (`manual-cajero.md`, `manual-gerente.md`, `manual-administrador.md` y `manuales/README.md`) cuando cambie cualquier flujo operativo, pantalla, botón, menú o permiso.
     - Refresca las capturas afectadas con `node tests/e2e/scripts/capturar-manuales.mjs` (optimizadas a `1280px` con `sips -Z 1280`) y regenera los 3 PDFs con `node tests/e2e/scripts/generar-manuales-pdf.mjs`.
     - Envía automáticamente los 3 PDFs actualizados a **`orlando@birriaelmuneco.com`** y **`orvigas@gmail.com`** ejecutando `python3 tests/e2e/scripts/enviar-manuales-pdf.py` (desde `admin@birriaelmuneco.com` vía `mail.birriaelmuneco.com:465` SSL/TLS, leyendo `CREDENCIALES-PRODUCCION.txt` en memoria sin imprimir secretos).
   - **Asistente interactivo (`TKT-029`):** actualiza y sincroniza la base de conocimiento del asistente en `frontend/src/data/assistantGuides.ts` (preguntas, palabras clave, pasos, `minRole` y tours `driver.js` / atributos `data-tour` en las vistas afectadas) para que coincida siempre con los manuales de usuario, y verifica que `assistantGuides.spec.ts` y la cobertura ≥ 95% sigan en verde.
   - **Tickets:** marca los tickets incluidos en estado `Documentado` e indexados en `.agents/docs/tickets/README.md`.
2. **Puerta de Autorización de Release (OBLIGATORIO):**
   - Presenta al usuario un resumen claro de **qué publicará el release** (tickets incluidos, resultados de QA, cambios en `CHANGELOG.md`, manuales/asistente actualizados, migraciones o variables de entorno nuevas en VPS).
   - **No hagas merge a `main` ni push de tag/release sin haber completado el checklist anterior ni sin autorización explícita del usuario.**
   - Tras recibir autorización, integra `develop → main`, etiqueta la versión (`vX.Y.Z`) y sube a GitHub para que **GitHub Actions** despliegue en el VPS.
