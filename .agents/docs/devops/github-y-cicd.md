# Flujo GitHub, CI/CD y Despliegue en VPS (GitHub Actions)

## 1. Estrategia de Ramas (`feat/* → develop → main`)

Dado que se opera con un VPS ligero y equipo ágil, se adopta un flujo limpio de 3 niveles:

```text
  feat/<TKT-XXX-slug>  ──(PR + CI Verde)──▶  develop  ──(QA + Docs + Autorización)──▶  main  ──(GitHub Actions)──▶  VPS (Docker/Traefik)
```

1. **`feat/<TKT-XXX-descripcion>`**: Todo ticket aprobado se implementa en su propia rama saliendo de `develop`.
2. **`develop`**: Rama de integración. Al hacer PR o push a `develop`, GitHub Actions ejecuta pruebas unitarias, lint, build de Vue 3 y migraciones de prueba.
3. **`main`**: Rama de producción. **Solo recibe merges desde `develop` cuando QA aprobó, Documentadores actualizaron `CHANGELOG.md`/manuales y el usuario autorizó explícitamente el Release.**

---

## 2. Pipeline de GitHub Actions

1. **CI (`ci.yml`) — En PRs y push a `develop`:**
   - Levanta PostgreSQL 16 + Redis 7 de servicio.
   - Ejecuta `php artisan test` (Pest/PHPUnit), análisis estático y migraciones desde cero.
   - Ejecuta `npm ci && npm run build && npm test` en el frontend Vue 3.
2. **CD (`deploy-vps.yml`) — Al publicar en `main` (tras autorización):**
   - Construye y publica imágenes Docker (o despliega vía SSH seguro al VPS).
   - En el VPS: `docker compose pull && docker compose up -d --remove-orphans`, ejecuta `php artisan migrate --force` y `php artisan octane:reload`.
   - Verifica healthcheck HTTP sobre `https://api.tudominio.com/up` y `https://tudominio.com`.

---

## 3. Puerta Obligatoria de Release

Antes de mezclar `develop → main` y etiquetar versión (`vX.Y.Z`), se debe presentar al usuario:
- Lista de tickets incluidos en el release.
- Evidencia de QA aprobada.
- Resumen de cambios en [CHANGELOG.md](../historia/CHANGELOG.md) y manuales actualizados.
- Confirmación de si requiere migraciones de BD o variables de entorno nuevas en el VPS.
