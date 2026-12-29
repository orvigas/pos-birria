# TKT-055: Menú Vigente Real, No-Overlap de Horarios, Override Manual de Menú e Invalidación de Caché en Vivo

- **Estado:** En Desarrollo
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | pos | whatsapp | auditoria
- **Solicitado / Validado:** 2026-12-29

## Objetivo de Negocio

Eliminar la desincronización entre el horario operativo real, el menú mostrado en el POS PWA, el Bot de WhatsApp y la Landing Pública:

1. Tener una **fuente única de verdad** en backend (`ResolverMenuVigenteService`) evaluada siempre en `America/Mexico_City`.
2. Evitar horarios activos traslapados (*overlap*) y permitir asignar `menu_ids` a cada horario desde Admin.
3. Impedir abrir turnos con horarios inactivos y permitir corregir el `horario_id` de un turno abierto (auditado).
4. Permitir un **override manual de menú** (*Auto / Manual*) con expiración opcional e **invalidación de caché en vivo** propagada a sesiones abiertas de POS en `≤ 8s`.

## Decisiones Confirmadas

- **A1:** Turno `#3` en producción corregido a `horario_id = 2` (`Martes a Viernes`).
- **A2:** Cuando no haya un horario vigente (ej. lunes o fuera de `08:30–15:00`), el Bot de WhatsApp muestra el próximo menú disponible con aviso de horario, **sin permitir confirmar pedidos fuera de ventana**.
- **A3:** En sesiones abiertas de POS, cuando cambia `catalogo_version` o `menu_vigente_ids`, se fuerza el cambio automático de la pestaña al menú vigente (sin quedar congelado por `menuInicializado`).

## Criterios de Aceptación

- [ ] `ResolverMenuVigenteService` resuelve en `America/Mexico_City` priorizando override manual vigente sobre la regla automática `Menu::vigentesEn()`.
- [ ] `CatalogoCacheVersion::bump()` es atómico (`Cache::add` + `Cache::increment`).
- [ ] `WhatsAppConversationService` usa `ResolverMenuVigenteService` en `activeMenusWithProducts()`, `formatUnavailableForOrdersMessage()` e `isWithinOrderWindow()`.
- [ ] `HorarioController` valida `hora_inicio < hora_fin`, rechaza traslapes activos con `422 HORARIO_OVERLAP` (bajo `pg_advisory_xact_lock`), permite rangos contiguos, sincroniza `menu_ids`, ordena por `es_vigente_ahora` y ejecuta `CatalogoCacheVersion::bump()`.
- [ ] `AbrirTurnoCajaRequest` exige `activo = true` en `horario_id`.
- [ ] `PATCH /api/v1/caja/turnos/{turno}/horario` permite corregir el horario de un turno abierto con auditoría y `bump()`.
- [ ] Endpoints admin `GET/POST /api/v1/admin/catalogo/menu-override` y `POST /api/v1/admin/catalogo/cache/invalidar` protegidos con `can:catalogo.gestionar`.
- [ ] `ObtenerCatalogoSyncAction`, `CatalogoPublicoController` y `OrdenAlertaController` exponen `catalogo_version` y `menu_vigente_ids` frescos (y `OrdenAlertaController` los incluye en `ETag` junto con `turno_horario_id`).
- [ ] POS PWA (`catalogo.ts`, `App.vue`, `CatalogoView.vue`, `CajaView.vue`, `HorariosExcepcionesPanel.vue`) sincroniza en vivo ≤ 8s, cambia automáticamente al menú vigente, preselecciona el horario `es_vigente_ahora` y ofrece UI de override + invalidación de caché.
- [ ] Landing Pública (`landing/src/App.vue`) expande automáticamente el menú en `menu_vigente_ids` (fallback a `data.menus[0]`).

## Impacto en Base de Datos (5FN) y POS

No requiere migraciones destructivas ni cambios de esquema en `catalogo.*`/`configuracion.*`. El override manual se almacena en Redis (`Cache::forever` con expiración evaluada en `America/Mexico_City`) y se audita en `auditoria.audit_logs`.
