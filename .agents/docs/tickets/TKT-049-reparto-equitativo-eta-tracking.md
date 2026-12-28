# TKT-049: Reparto Equitativo, ETA Dinámico y Seguimiento de Ruta

- **Estado:** En QA
- **Fase:** Fase 1.5
- **Módulos afectados:** pos | whatsapp | configuracion | frontend | landing
- **Solicitado / Validado:** 2026-12-28

## Objetivo de Negocio
Extender el módulo de reparto (`pos.orden_repartos`, `RepartoView.vue`, `OrdenesView.vue` y `landing`) para resolver cuatro necesidades operativas al contar con múltiples repartidores:
1. **Asignación equitativa (*Least-Loaded + Longest-Idle*):** distribuir los pedidos a domicilio equitativamente entre los repartidores disponibles, sugiriendo al más equitativo con push dirigido y liberación automática tras `reparto.sugerencia_timeout_seg` segundos.
2. **Control de estado `EN_RUTA` y límite estricto:** evitar sobre-asignaciones (`409 REPARTO_LIMITE_EN_RUTA`) y corregir la auto-asignación accidental del cajero/gerente cuando despacha desde `OrdenesView.vue`.
3. **ETA dinámico al pasar a `en_reparto`:** calcular tiempo de traslado + buffer operativo + factor hora pico (sin volver a sumar cocina) y hora estimada en `America/Mexico_City`, enviándolo por WhatsApp junto con el enlace efímero de rastreo.
4. **Tracking GPS y rastreo público efímero:** tracking en primer plano (`watchPosition` + `WakeLock`) en la PWA, endpoint compatible con **Traccar Client (OsmAnd)** usando `tracking_token`, mapa interno con Leaflet + OSM en `OrdenesView.vue`, y vista pública `/rastreo/:token` en `pos-landing` que expira al entregar o cancelar.

## Criterios de Aceptación
- [ ] Migración `2026_12_28_000002_create_reparto_equidad_eta_tracking.php` (Expand aditivo 5FN): `pos.repartidor_estados`, expansión de `pos.orden_repartos` (`tomado_en` y `repartidor_usuario_id` nullable para pre-sugerencia), expansión de `pos.orden_contacto_whatsapp` (`latitud`, `longitud`), `pos.reparto_ubicaciones` y parámetros `reparto.*` en `configuracion.parametros`.
- [ ] `AsignarRepartidorService` ordena equitativamente por activas, entregas del turno y `disponible_desde`, excluyendo `EN_PAUSA`, `FUERA_TURNO` y `EN_RUTA` en límite.
- [ ] `CalcularEtaRepartoService` calcula `eta_min`, `eta_max`, `eta_estimada_en` en `America/Mexico_City` usando ORS `duration_sec` (cacheado en Redis `wa:dist:...`), fallback `distancia_km` y fallback default.
- [ ] `RepartoTrackingService` gestiona `mi-estado`, `disponibles`, `regenerarTokenTracking`, `registrarUbicacion` (Redis + DB), `osmand` (Traccar) y `rastreoPublico` (expira con 410 `RASTREO_FINALIZADO` al entregar/cancelar).
- [ ] `ActualizarEstadoOperativoOrdenAction` sugiere repartidor en `lista` con `EnviarPushRepartoListoJob` dirigido, valida límite `EN_RUTA` y selección de repartidor en `en_reparto`, envía ETA + link por WhatsApp, y retorna a `DISPONIBLE` en `entregada`.
- [ ] Frontend POS (`stores/reparto.ts`, `RepartoView.vue`, `OrdenesView.vue`) con selector de estado, configuración Traccar Client, `watchPosition` + `WakeLock`, modal de asignación de repartidor y mapa Leaflet + OSM.
- [ ] Landing (`landing/src/views/RastreoView.vue` en `/rastreo/:token`) con mapa Leaflet + OSM, estado, ETA, polling cada 10s y pantalla limpia al finalizar.
- [ ] Pruebas PHPUnit TDD en `Tkt049RepartoEquitativoEtaTrackingTest.php` y Vitest >= 95% cobertura en `frontend/` + `typecheck` y `build` en `frontend/` y `landing/`.

## Impacto en Base de Datos (5FN) y POS
- Tablas nuevas: `pos.repartidor_estados`, `pos.reparto_ubicaciones`.
- Expansión aditiva: `pos.orden_repartos` (`asignado_por_usuario_id`, `asignado_en`, `sugerido_repartidor_id`, `sugerido_expira_en`, `eta_min_minutos`, `eta_max_minutos`, `eta_estimada_en`, `distancia_km_snapshot`, `ruta_token`), `pos.orden_contacto_whatsapp` (`latitud`, `longitud`).
- Parámetros en `configuracion.parametros` bajo sección `reparto`.
