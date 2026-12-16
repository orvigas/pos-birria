# Historia del Proyecto — `pos-birria`

## Origen y Evolución

- **Etapa Previa (`finanzas-birria`):** MVP inicial en Vanilla JS + Supabase + GitHub Pages que validó la operación real en caja, comandas, impresión térmica ESC/POS (58 mm Bluetooth/USB/Sistema) y control de gastos/mermas.
- **Decisión de Nueva Arquitectura (`pos-birria`):** Se decidió evolucionar hacia una arquitectura propia más robusta sobre **VPS + Docker + Traefik**, **Laravel 11/12 + FrankenPHP (Octane)**, **PostgreSQL 16**, **Redis 7** y **Vue 3 + Pinia + Workbox + Dexie.js** con verdadero soporte *Offline-First* e idempotencia por `client_uuid`.

---

## Hitos Documentados

### 2026-12-16 — Fundación Documental, Modelo 5FN y Equipo de Agentes
- Se definió el modelo relacional hasta **Quinta Forma Normal (5FN)** centrado en `catalogo.productos` y `pos`.
- Se estableció el arranque modular en **Fase 1** con 4 módulos obligatorios (*Catálogo*, *Usuarios/Seguridad*, *POS*, *Logs/Auditoría*) y base limpia sin seeders de catálogo inicial.
- Se diseñaron las extensiones desacopladas por eventos (*Outbox*) para **Fase 2** (*Recetas* e *Inventario de materia prima*) y **Fase 3** (*Mermas* y *Gastos Fijos/Variables*).
- Se configuró el flujo de trabajo con agentes especializados y despliegue `feat/* → develop → main` hacia VPS con GitHub Actions.
