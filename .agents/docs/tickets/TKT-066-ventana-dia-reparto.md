# TKT-066: El día en Reparto va de 00:00 a 23:59 hora local

- **Fase:** 1
- **Estado:** Documentado
- **Origen:** CI de `v1.25.0` falló a las 01:41 CST. Corrección aprobada por el usuario el 2027-01-01.

## Problema
Sin turno abierto, «Reparto» y el conteo de entregas por repartidor convertían los límites del día a UTC, y la base (sesión en `America/Mexico_City`) los leía como hora local: la ventana iba de 06:00 a 05:59 del día siguiente.

## Criterios de aceptación
- [x] Sin turno abierto se listan los pedidos a domicilio creados entre 00:00:00 y 23:59:59 locales, y no los del día anterior.
- [x] `entregas_turno` cuenta las entregas de ese mismo rango.

## Diseño
Los límites se envían con su desfase (`toIso8601String()`), sin convertir a UTC. Sin migraciones ni cambios de contrato.

## QA (aprobado)
- Pruebas con hora fijada (00:00, 01:41, 05:59, 18:30, 23:59); fallaban de 00:00 a 05:59 antes del cambio.
- Suite de backend completa, Pint y Larastan en verde, sobre PostgreSQL y Redis desechables.
