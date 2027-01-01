# TKT-067: Extra automático en combos y migración única

- **Fase:** 1
- **Estado:** Documentado (publicado en `v1.26.0`)
- **Origen:** «Cobra 10 pesos menos»: el Molote de Birria cuesta $35, pero dentro de los combos tenía extra $0. Diseño aprobado el 2027-01-01.

## Regla
Cada grupo de combo puede tener un **precio incluido**. Si lo tiene, extra = precio del producto elegido − precio incluido, nunca menor que $0. Si no, vale el extra manual (bebidas: Refresco +$8). Se calcula al consultar y no se guarda.

Los grupos de molotes de Antojo (#25) y Tripleta (#26) quedan con $30: birria +$5, Combinado sigue en +$5, uno nuevo de $36 sería +$6.

## Criterios de aceptación
- [x] POS, bot de WhatsApp, landing, sincronización y detalle usan el mismo cálculo.
- [x] Cambiar el precio de un molote o el precio incluido cambia el extra.
- [x] `Admin → Combos` edita el precio incluido; el formulario de producto marca «Opción en combos» y anticipa el extra. Requiere `catalogo.gestionar`; los cambios quedan auditados.
- [x] Un molote desactivado no se ofrece ni se acepta en un combo.
- [x] Una comanda con el precio anterior se actualiza y avisa «Cambió el precio».

## Límites
- Una venta hecha sin conexión con el precio anterior se rechaza al sincronizar y queda para el supervisor.
- Un producto nuevo agregado a un grupo sin precio incluido (bebidas) entra con extra $0; ese extra manual no se edita desde la app.
- No se crean combos nuevos desde la app.

## Migración única (pedida por el usuario)
Las ocho migraciones se reemplazaron por `2027_01_01_000000_esquema_consolidado`: crea el esquema en una base vacía; en una existente solo aplica lo de este ticket. **Una base anterior a `v1.25.1` debe actualizarse primero a `v1.25.1`.** Los datos de catálogo de las migraciones retiradas pasaron a `datos.json`, igualados a producción.

Respaldo previo de producción (2027-01-01, SHA-256 `8b7da3802da25128e06ff9e4a88ffc1684cfb4fe237d5539c0e373ed62a65dd3`): `/opt/pos-birria/backups/manual/20270101T080258Z-pre-tkt067.sql.gz` y copia en el equipo del propietario. Contiene datos de clientes: no se versiona.

## QA (aprobado)
- Pruebas en rojo primero; backend 304 en verde, Pint y Larastan; frontend 284 en verde, cobertura de líneas 95.55 %, typecheck y build.
- Sobre copia de producción: esquema idéntico al de una instalación nueva; solo cambian los dos grupos de molotes, la fecha de los combos 25 y 26 y el registro de la migración. Ventas intactas.
- Navegador contra el API real: alta de un molote de $36 (+$6) y cambio del precio incluido.
- La actualización de la comanda se probó con pruebas unitarias, no en navegador. No probado en dispositivos reales.
