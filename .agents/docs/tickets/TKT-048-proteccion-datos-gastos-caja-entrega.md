# TKT-048: Protección de Datos, Zona Horaria, Gastos desde Caja y Notificación de Entrega WhatsApp

- **Estado:** En QA
- **Fase:** Fase 1.5 / Fase 3 / Cross-Cutting
- **Módulos afectados:** pos | finanzas | whatsapp | configuracion
- **Solicitado / Validado:** 2026-12-28

## Objetivo de Negocio
Corregir cuatro brechas operativas críticas detectadas en operación real:
1. **Zona horaria consistente (`America/Mexico_City`):** evitar desfase de reportes y cortes después de las 18:00 CST (00:00+ UTC) tanto en backend (`config/app.php`, `GenerarResumenFinancieroAction`, `GenerarReporteCsvAction`, `routes/console.php`) como en frontend (`FinanzasPanel.vue`, `ReportesPanel.vue`).
2. **Gasto opcional desde retiro de caja:** permitir que un cajero (con PIN de supervisor si no tiene permiso directo) o gerente registre un retiro en caja y opcionalmente lo enlace como gasto en `finanzas.gastos` (`EFECTIVO`) mediante `finanzas.gasto_caja_movimientos` sin duplicar movimientos ni permitir alterar el `metodo_pago_id` en gastos vinculados.
3. **Backfill idempotente sin pérdida de datos:** migrar los 4 retiros operativos del `2026-12-27` (`Hielo` $35, `Agua ciel` $14, `Masa` $52, `Maruchan` $100 = `$201.00`) a `finanzas.gastos` y `finanzas.gasto_caja_movimientos` de forma idempotente (Expand/Backfill) y segura en CI.
4. **Notificación WhatsApp de entrega a domicilio:** al marcar una orden `DOMICILIO` como `OPERATIVO_ENTREGADA`, enviar mensaje de confirmación por WhatsApp mediante `NotificarWhatsAppOrdenJob`.

## Criterios de Aceptación
- [ ] `config/app.php`, `phpunit.xml` y `routes/console.php` configurados con `America/Mexico_City`; `GenerarResumenFinancieroAction` y `GenerarReporteCsvAction` usan límites `startOfDay()` / `endOfDay()` en `America/Mexico_City`.
- [ ] `GET /api/v1/caja/catalogos-gasto` accesible para rol `cajero` (`pos.turno.abrir`).
- [ ] `POST /api/v1/caja/turnos/{turno}/movimientos` acepta `registrar_como_gasto` (default `false`), `gasto_categoria_id`, `gasto_tipo_id`, `periodicidad_id`; cuando es `true` crea 1 `pos.caja_movimientos`, 1 `finanzas.gastos` (`EFECTIVO`) y 1 `finanzas.gasto_caja_movimientos` sin duplicar retiro en caja.
- [ ] `PUT /api/v1/finanzas/gastos/{gasto}` rechaza con HTTP 422 cambiar `metodo_pago_id` en gastos vinculados a caja.
- [ ] Migración de backfill idempotente para los 4 retiros del `2026-12-27` ($201.00 total) sin `TRUNCATE` ni comandos destructivos y limpia sobre BD vacía.
- [ ] `ActualizarEstadoOperativoOrdenAction` despacha `NotificarWhatsAppOrdenJob` al pasar a `OPERATIVO_ENTREGADA` solo cuando `tipo_entrega === 'DOMICILIO'`.
- [ ] Frontend usa `fechaHoyMexicoCity()` en `FinanzasPanel.vue` y `ReportesPanel.vue`, y `CajaView.vue` / `stores/caja.ts` soportan el toggle opt-in de gasto en retiros.
- [ ] Cobertura Vitest >= 95%, `typecheck` y `build` en verde.

## Impacto en Base de Datos (5FN) y POS
- No se agregan tablas ni columnas nuevas; se reutiliza la tabla puente `finanzas.gasto_caja_movimientos` (`gasto_id` PK, `caja_movimiento_id` FK).
- Backfill idempotente mediante lookup por nombre en catálogos de `finanzas` y `pos.metodos_pago`, verificando existencia previa en `finanzas.gasto_caja_movimientos` antes de insertar.
