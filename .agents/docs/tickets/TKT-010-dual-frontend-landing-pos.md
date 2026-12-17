# TKT-010: Separación de Dominios y Topología Dual Frontend (`birriaelmuneco.com` + `pos.birriaelmuneco.com`)

- **Estado:** Documentado
- **Fase:** Fase 1 (Infraestructura Dual Frontend)
- **Módulos afectados:** `landing/` (nuevo), `frontend/nginx.conf`, `frontend/vite.config.ts`, `compose.yaml`, `deploy/{compose.prod.yaml,deploy.sh,backup.sh,env.production.example}`, `.github/workflows/{ci.yml,deploy-vps.yml}`
- **Solicitado / Validado:** 2026-12-16

## Objetivo de Negocio

Separar la landing page pública en `https://birriaelmuneco.com` (+ redirección 301 desde `www.birriaelmuneco.com`) del POS PWA Offline-First en `https://pos.birriaelmuneco.com` (`noindex, nofollow`), compartiendo la misma API Laravel en `/api/v1` sin preflights CORS y añadiendo un Service Worker *kill-switch* en `birriaelmuneco.com` para limpiar instalaciones antiguas del POS.

## Criterios de Aceptación

- [x] `pos-frontend` sirve el POS PWA exclusivamente en `pos.birriaelmuneco.com` con `X-Robots-Tag: noindex, nofollow`, `/robots.txt` (`Disallow: /`), `/media/` (`:ro`) y `navigateFallbackDenylist` incluyendo `/^\/media\//`.
- [x] `landing/` (`pos-landing`) corre como app Vue 3 + Tailwind v4 + Nginx unprivileged (`mem_limit: 64m`, `read_only: true`) en `birriaelmuneco.com` + redirect `www → apex`, sirve `/media/` (`:ro`) y expone `sw.js` kill-switch con `Cache-Control: no-store`.
- [x] `pos-api` atiende `/api/*` y `/up` (`priority=200`) en ambos dominios (`LANDING_DOMAIN` y `POS_APP_DOMAIN`) y monta el volumen `pos-media`.
- [x] `deploy/deploy.sh`, `deploy/backup.sh`, `deploy/env.production.example`, `.github/workflows/ci.yml` y `deploy-vps.yml` soportan la 3.ª imagen `pos-birria-landing` con checksum, rollback y validación completa.
