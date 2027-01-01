# Tickets del Proyecto — `pos-birria`

Cada requerimiento nuevo debe ser analizado por el **Business Analyst** y **validado explícitamente por el usuario** antes de crear su archivo en este directorio (`TKT-XXX-nombre-corto.md`).

---

## Índice de Tickets

| Ticket | Título | Fase | Estado |
|---|---|---|---|
| [TKT-001](./TKT-001-inicializacion-proyecto-docker-traefik.md) | Inicialización Docker, Traefik, CI/CD y Scaffolding | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-002](./TKT-002-capa-datos-seguridad-auditoria.md) | Capa de Datos `seguridad` y `auditoria` en 5FN | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-003](./TKT-003-capa-datos-catalogo.md) | Capa de Datos `catalogo` en 5FN (13 tablas + combos) | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-003B](./TKT-003B-pistas-auditoria-soft-delete.md) | Pistas de Auditoría Inmutables y Soft Delete | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-004](./TKT-004-capa-datos-pos.md) | Capa de Datos `pos` en 5FN (15 tablas) | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-005](./TKT-005-auth-sanctum-turnos-caja.md) | Corte A: Auth Sanctum, PIN y Turnos de Caja | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-005B](./TKT-005B-estandares-restful-hateoas-cache.md) | Estándares REST Nivel 2.5, RFC 9457, HATEOAS y Caché | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-006](./TKT-006-catalogo-vigente-sync-offline.md) | Corte B: Catálogo Vigente + Sync Offline + UI Táctil | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-007](./TKT-007-ordenes-pagos-mixtos-offline-impresion.md) | Corte C: Órdenes, Pagos Mixtos, Offline e Impresión | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-008](./TKT-008-panel-admin-crud-catalogo-usuarios.md) | Panel de Administración CRUD (Catálogo y Usuarios/PIN) | Fase 1 | Publicado (`v0.1.0`) |
| [TKT-009](./TKT-009-hardening-infraestructura-vps-reemplazo.md) | Hardening VPS, Reemplazo `restaurante` y `pos:bootstrap-admin` | Fase 1 | Publicado (`v0.1.1`) |
| [TKT-010](./TKT-010-dual-frontend-landing-pos.md) | Topología Dual Frontend (`birriaelmuneco.com` + `pos.`) | Fase 1 | Publicado (`v0.2.0`) |
| [TKT-011](./TKT-011-modelo-5fn-imagenes-y-admin-galeria.md) | Modelo 5FN de Imágenes y Galería en Admin | Fase 1 | Publicado (`v0.2.0`) |
| [TKT-012](./TKT-012-landing-page-dinamica-menus-promociones.md) | Endpoint Público de Catálogo y Landing Dinámica | Fase 1 | Publicado (`v0.2.0`) |
| `TKT-013` | Sincronización de Documentación `v0.2.0` (rama `docs/TKT-013-sync-documentacion-v020`, `0a3f5be`) | Fase 1 | Histórico (sin archivo dedicado) |
| [TKT-014](./TKT-014-whatsapp-bot-meta-cloud-api.md) | Bot WhatsApp Meta Cloud API (FSM Interactivo 6 Estados) | Fase 1.5 | Publicado (`v0.3.0`) |
| [TKT-015](./TKT-015-notificaciones-tiempo-real-y-web-push-cajero.md) | Alertas en Tiempo Real + Web Push VAPID para Cajero | Fase 1.5 | Publicado (`v0.3.0`) |
| [TKT-016](./TKT-016-impresion-58mm-y-notas-pos.md) | Impresión Térmica 58mm/80mm Configurable + Notas y Maps en POS | Fase 1.5 | Publicado (`v0.4.0`) |
| [TKT-017](./TKT-017-bot-whatsapp-flujo-rapido-y-mini-carrito-landing.md) | Bot WhatsApp Rápido (3–5 Pasos) + Mini-Carrito en Landing | Fase 1.5 | Publicado (`v0.4.0`) |
| [TKT-018](./TKT-018-envio-domicilio-ubicacion-distancia-cuautla.md) | Domicilio con Ubicación GPS/Dirección, Distancia y Tarifas Cuautla | Fase 1.5 | Publicado (`v0.4.0`) |
| [TKT-019](./TKT-019-configuracion-dinamica-5fn-api.md) | Módulo 5FN `configuracion`, `ConfiguracionService` y API REST | Fase 1.5 | Publicado (`v0.5.0`) |
| [TKT-020](./TKT-020-ui-dinamica-configuracion-y-deshardcodeo.md) | UI Dinámica por Bloques en Admin + Deshardcodeo Total | Fase 1.5 | Publicado (`v0.5.0`) |
| [TKT-021](./TKT-021-prepago-whatsapp-toggle-envios-y-comprobantes.md) | Toggle de Envíos, Prepago Obligatorio y Comprobantes Privados | Fase 1.5 | Publicado (`v0.5.0`) |
| [TKT-022](./TKT-022-validacion-manual-comprobante-pos-y-eta.md) | Validación Manual en POS, Tiempo Dinámico y Notificación WhatsApp | Fase 1.5 | Publicado (`v0.5.0`) |
| [TKT-023](./TKT-023-hardening-config-pos-y-purga-comprobantes.md) | Hardening POS Dinámico, Aviso de Cierre y Purga de Comprobantes | Fase 1.5 | Publicado (`v0.5.1`) |
| [TKT-024](./TKT-024-filtrado-agrupacion-menus-pos.md) | Filtrado y Agrupación por Menú en el POS (Productos Compartidos) | Fase 1.5 | Publicado (`v0.6.0`) |
| [TKT-025](./TKT-025-zoom-optimizacion-rotacion-comprobantes.md) | Visor con Zoom, Optimización WebP y Rotación de Comprobantes | Fase 1.5 | Publicado (`v0.6.1`) |
| [TKT-F2-01](./TKT-F2-01-capa-datos-inventario.md) | Capa de Datos `inventario` en 5FN (10 tablas) | Fase 2 | Publicado (`v0.3.0`) |
| [TKT-F2-02](./TKT-F2-02-capa-datos-recetas.md) | Capa de Datos `recetas` + Descuento Outbox | Fase 2 | Publicado (`v0.6.0`) |
| [TKT-F2-03](./TKT-F2-03-api-ui-inventario-y-recetas.md) | API RESTful (HATEOAS + Paginación) y UI Admin de Inventario y Recetas | Fase 2 | Publicado (`v0.7.0`) |
| [TKT-F3-01](./TKT-F3-01-capa-datos-finanzas.md) | Finanzas 5FN, API RESTful HATEOAS y UI Admin (Mermas y Gastos) | Fase 3 | Publicado (`v0.8.0`) |
| [TKT-F3-02](./TKT-F3-02-dashboard-financiero-csv.md) | Dashboard Financiero (P&L), Utilidad Real y Exportación CSV | Fase 3 | Publicado (`v1.0.0`) |
| [TKT-026](./TKT-026-cobertura-95.md) | Hardening: Cobertura Unitaria/Funcional (`pcov` + Vitest 95%) | Hardening | Publicado (`v1.1.0`) |
| [TKT-027](./TKT-027-playwright-y-k6.md) | Hardening: Pruebas E2E (Playwright) y Estrés (k6 local) | Hardening | Publicado (`v1.1.0`) |
| [TKT-028](./TKT-028-docs-y-manuales-por-rol.md) | Hardening: Depuración de Documentación y Manuales por Rol | Hardening | Publicado (`v1.1.0`) |
| [TKT-029](./TKT-029-asistente-interactivo-pos.md) | Hardening: Asistente Interactivo (`minisearch` + `driver.js`) | Hardening | Publicado (`v1.1.0`) |
| [TKT-030](./TKT-030-imagenes-base-ghcr.md) | Imágenes Base Precompiladas en GHCR + Fallback Local | DevOps | Publicado (`v1.2.0`) |
| [TKT-031](./TKT-031-identidad-visual-iconos.md) | Identidad Visual Oficial, Activos Optimizados e Iconos Offline-First | Fase 1 / Cross-Cutting | Publicado (`v1.3.0`) |
| [TKT-032](./TKT-032-iconografia-completa-lucide.md) | Migración a `@lucide/vue` y Cobertura Total de Iconografía | Fase 1 / Cross-Cutting | Publicado (`v1.4.0`) |
| [TKT-033](./TKT-033-servidor-correo-stalwart-snappymail.md) | Servidor de Correo (`Stalwart v1` + `SnappyMail`) y Usuarios de Producción | Cross-Cutting / Infra | Publicado (`v1.5.0`) |
| [TKT-034](./TKT-034-contacto-desde-configuracion.md) | Datos de Contacto desde Configuración (Bot y Negocio Separados) | Fase 1 | Publicado (`v1.6.0`) |
| [TKT-035](./TKT-035-menus-birria-y-molotes.md) | Nuevos Menús de Birria y Molotes y Extra Solo en Molotes | Fase 1 | Publicado (`v1.7.0`) |
| [TKT-036](./TKT-036-impresion-bluetooth-android.md) | Impresión Térmica Bluetooth 58mm en Android PWA (Híbrido BLE + RawBT) | Fase 1 | Publicado (`v1.8.0`) |
| [TKT-037](./TKT-037-paridad-bluetooth-finanzas-birria.md) | Paridad Exacta de Impresión Bluetooth 58mm con `finanzas-birria` (Auto + CP850 + Logo Raster) | Fase 1 | Publicado (`v1.8.1`) |
| [TKT-038](./TKT-038-alertas-criticas-y-reportes-correo.md) | Alertas de Fallos Críticos a Administradores + Envío de Reportes Financieros por Correo | Fase 3 / Cross-Cutting | Publicado (`v1.9.0`) |
| [TKT-039](./TKT-039-sesion-debounce-paginacion-agotado.md) | Sesión Unificada, Debounce Portable, Fin del Truncamiento y "86 Agotado" + Corte Pre-Cierre | Fase 1.5 | Publicado (`v1.10.0`) |
| [TKT-040](./TKT-040-handoff-humano-pos.md) | Derivación a Humano (Handoff Operativo en POS) | Fase 1.5 | Publicado (`v1.10.0`) |
| [TKT-041](./TKT-041-gaps-flujo-operativo-whatsapp.md) | Cierre de Gaps Críticos (`PENDIENTE_PAGO` previo + TTL, `estado_operativo`, `COMER_AQUI`, Referencias e Impresión) | Fase 1.5 | Publicado (`v1.10.0`) |
| [TKT-042](./TKT-042-upselling-contextual.md) | Upselling / Cross-Selling Contextual en WhatsApp | Fase 1.5 | Publicado (`v1.11.0`) |
| [TKT-043](./TKT-043-nlu-hibrido-gemini.md) | NLU Híbrido, Modificadores/Notas, Sinónimos e IA agnóstica | Fase 1.5 | Publicado (`v1.11.0`) |
| [TKT-044](./TKT-044-consolidacion-migraciones-seeder.md) | Consolidación de migraciones y seeder; fin de la venta por kilo | Fase 1.5 | Publicado (`v1.12.0`) |
| [TKT-045](./TKT-045-handoff-drawer-zindex.md) | Fix Superposición del Botón `? Ayuda` sobre Chat Handoff en PC | Fase 1.5 | Publicado (`v1.13.0`) |
| [TKT-046](./TKT-046-multi-rol-y-rol-repartidor.md) | Multi-Rol por Usuario + Nuevo Rol `repartidor` + Vista Móvil Reparto + Web Push Segmentado | Fase 1.5 | Publicado (`v1.13.0`) |
| [TKT-047](./TKT-047-cierre-anticipado-y-excepciones.md) | Cierre Anticipado de Turno + Calendar Overrides (Bot WhatsApp, POS y Landing) | Fase 1.5 | Publicado (`v1.13.0`) |
| [TKT-048](./TKT-048-proteccion-datos-gastos-caja-entrega.md) | Protección de Datos, Zona Horaria, Gastos desde Caja y Entrega WhatsApp | Fase 1.5 / Fase 3 | Publicado (`v1.14.0`) |
| [TKT-049](./TKT-049-reparto-equitativo-eta-tracking.md) | Reparto Equitativo, ETA Dinámico y Seguimiento de Ruta | Fase 1.5 | Publicado (`v1.15.0`) |
| [TKT-050](./TKT-050-consolidacion-molotes-promos-landing.md) | Consolidación de Migraciones, Catálogo de Molotes, Promociones y Logo en Landing | Fase 1.5 | Publicado (`v1.16.0`) |
| [TKT-051](./TKT-051-upsell-combos-rentabilidad.md) | Rentabilidad en Combo #25 y Reglas de Upselling para Combos sin Bebida | Fase 1.5 | Publicado (`v1.17.0`) |
| [TKT-052](./TKT-052-facebook-feed-meta-publicacion.md) | Integración con Facebook / Meta Graph API v26.0, Publicación desde POS y Redes Sociales en Landing | Fase 1.5 | Publicado (`v1.18.0`) |
| [TKT-053](./TKT-053-publicacion-programada-facebook.md) | Publicación Asistida y Programada de Promociones en Facebook + Historial + Fixes de UI/Landing | Fase 1.5 | En Desarrollo |
| [TKT-054](./TKT-054-campanas-club-referidos-cupones.md) | Motor de Campañas Promocionales, Club Birriero, Referidos por WhatsApp y Cupones Digitales | Fase 1.5 | En Desarrollo |
| [TKT-055](./TKT-055-menu-vigente-horarios-override-cache.md) | Menú Vigente Real, No-Overlap de Horarios, Override Manual de Menú e Invalidación de Caché en Vivo | Fase 1.5 | En Desarrollo |
| [TKT-056](./TKT-056-impresion-termica-multiplataforma.md) | Impresión Térmica Multiplataforma (macOS / Windows / Linux / Android) | Fase 1 | En Desarrollo |
| [TKT-057](./TKT-057-autodeteccion-impresora-termica.md) | Detección Automática de Impresora Térmica (`auto`) | Fase 1 | En Desarrollo |
| [TKT-058](./TKT-058-correcciones-urgentes-bot-ordenes-outbox.md) | Correcciones urgentes (WhatsApp, órdenes, outbox) | Fase 1 | Documentado |
| [TKT-059](./TKT-059-integridad-del-cobro.md) | Integridad del cobro | Fase 1 | Documentado |
| [TKT-060](./TKT-060-controles-de-caja.md) | Controles de caja | Fase 1 | Documentado |
| [TKT-061](./TKT-061-rendimiento-indices-cupones.md) | Índices y búsqueda de cupones | Fase 1 | Documentado |
| [TKT-062](./TKT-062-cobro-resiliente.md) | No perder ni duplicar ventas al cobrar | Fase 1 | Documentado |
| [TKT-063](./TKT-063-sync-automatica.md) | Las ventas en cola se envían solas | Fase 1 | Documentado |
| [TKT-064](./TKT-064-caja-en-servicio.md) | No dejar la caja fuera de servicio | Fase 1 | Documentado |
| [TKT-065](./TKT-065-cobro-rapido.md) | Cobrar sin buscar el botón ni teclear el efectivo | Fase 1 | Documentado |
| [TKT-066](./TKT-066-ventana-dia-reparto.md) | El día en Reparto va de 00:00 a 23:59 hora local | Fase 1 | Documentado |
| [TKT-067](./TKT-067-extra-automatico-combos.md) | Extra automático en combos y migración única | Fase 1 | Documentado (sin publicar) |

---

## Plantilla Estándar de Ticket

```markdown
# TKT-XXX: Título corto

- **Estado:** Aprobado | En Arquitectura | En Desarrollo | En QA | Documentado | Publicado
- **Fase:** Fase 1 | Fase 2 | Fase 3
- **Módulos afectados:** catalogo | seguridad | pos | auditoria | whatsapp | recetas | inventario | finanzas
- **Solicitado / Validado:** YYYY-MM-DD

## Objetivo de Negocio
Descripción clara del problema o necesidad que resuelve.

## Criterios de Aceptación
- [ ] Criterio verificable 1
- [ ] Criterio verificable 2

## Impacto en Base de Datos (5FN) y POS
Notas sobre productos, horarios, menús, pagos, logs o eventos Outbox.
```
