# TKT-050: Consolidación de Migraciones, Catálogo de Molotes, Promociones y Logo en Landing

- **Estado:** En QA
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | pos | whatsapp | landing | docs
- **Solicitado / Validado:** 2026-12-28

## Objetivo de Negocio
Consolidar las migraciones estructurales recientes en el esquema inicial, sincronizar de forma segura e idempotente el catálogo oficial de molotes (10 sabores vigentes) y promociones con agua fresca en producción (sin destruir datos operativos), y destacar el logotipo oficial en el Hero de la Landing Pública.

## Criterios de Aceptación
- [ ] Consolidar en `0001_01_01_000000_esquema_inicial.php` el DDL de `2026_12_27_000001`, `2026_12_27_000002` y `2026_12_28_000002`, y retirar esos archivos más el backfill ya aplicado (`2026_12_28_000001`).
- [ ] Migración idempotente `2026_12_28_000003_sync_catalogo_molotes_y_promociones.php` (sin `TRUNCATE` ni `DELETE` físico de `catalogo.productos`):
  - Renombrar `id=12` a `Molote de Queso Oaxaca` (`$30.00`), corregir `id=16` (`Molote de Chicharrón Prensado`) a `$30.00`, asegurar los 9 molotes sencillos en `$30.00` y `id=18` (`Molote Combinado`) en `$35.00`.
  - Soft-delete de `id=14` (`Molote de Rajas con Queso`) e `id=15` (`Molote de Requesón`) y desvinculación de tablas pivote del catálogo.
  - En combos `id=25` y `id=26`, asignar `precio_extra_mxn = '5.00'` a `id=18` (`Molote Combinado`).
  - Explicitar **agua fresca de 1/2 litro (500 ml)** en la descripción de `id=25` (*Antojo Entre Semana*) y en el grupo `Elige 1 Bebida (Agua fresca 1/2 litro)`.
  - Asegurar sinónimo `'molote de queso'` -> `id=12` e invalidar caché con `CatalogoCacheVersion::bump()`.
- [ ] Sincronizar `backend/database/seeders/datos.json` con los mismos cambios.
- [ ] Actualizar pruebas PHPUnit (`CatalogoMenusBirriaMolotesTest`, `WhatsAppTkt043Test`, `OrdenesApiTest`, `Tkt050CatalogoMolotesSyncMigrationTest`).
- [ ] Reestructurar el Hero `#inicio` de `landing/src/App.vue` a 2 columnas en desktop (`lg:grid-cols-[1.15fr_0.85fr]`) con `/img/logo-birria.webp` en grande a la derecha.
- [ ] Actualizar `.agents/docs/manuales/plantilla-insumos-y-recetas.md`.

## Impacto en Base de Datos (5FN) y POS
- Consolidación de `pos.orden_repartos`, `pos.repartidor_estados`, `pos.reparto_ubicaciones`, `pos.turno_cierres_anticipados`, `catalogo.horario_excepciones` y columnas `latitud`/`longitud` de `pos.orden_contacto_whatsapp` en `0001_01_01_000000_esquema_inicial.php`.
- Sincronización aditiva/idempotente de `catalogo.productos`, `catalogo.combo_grupos`, `catalogo.combo_grupo_opciones`, `catalogo.producto_sinonimos` y pivotes en `2026_12_28_000003_sync_catalogo_molotes_y_promociones.php`.
