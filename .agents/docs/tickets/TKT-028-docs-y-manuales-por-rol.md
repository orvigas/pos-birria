# TKT-028: Depuración de Documentación y Manuales de Usuario por Rol

- **Estado:** Documentado
- **Fase:** Hardening (`v1.1.0`)
- **Módulos afectados:** `.agents/docs/`
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Depurar y sincronizar la documentación maestra del proyecto con el estado real tras `v1.0.0`, archivar el documento arquitectónico inicial obsoleto, registrar históricamente `TKT-013` y redactar manuales completos por rol (`cajero`, `gerente`, `administrador`) que servirán de fuente única para el asistente interactivo (`TKT-029`).

## Criterios de Aceptación

- [x] `.agents/docs/arquitectura-pos-pwa.md` archivado en `.agents/docs/historia/archivo-arquitectura-inicial.md`.
- [x] Referencias y versiones sincronizadas en `README.md`, `manuales/README.md`, `CHECKPOINT.md`, `intencion-y-alcance.md`, `modulos-e-independencia.md`, `stack-e-infraestructura.md`, `github-y-cicd.md` y `modelo-5fn.md` (Spatie `seguridad`).
- [x] Registro retroactivo de `TKT-013` agregado en `.agents/docs/tickets/README.md`.
- [x] Manuales completos creados: `manual-cajero.md`, `manual-gerente.md` y `manual-administrador.md`.
