# TKT-043: NLU Híbrido (`QuickOrderParser` v2 + Modificadores/Notas + Sinónimos + Gemini Flash)

- **Estado:** Aprobado
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | pos | whatsapp | configuracion
- **Solicitado / Validado:** 2026-12-22

## Objetivo de Negocio
Que el bot entienda pedidos escritos en lenguaje libre, con extras y notas de cocina, a costo cero por defecto.

## Criterios de Aceptación
- [ ] `catalogo.producto_sinonimos` con semillas mexicanas, sembradas en producción por migración de datos.
- [ ] Capa PHP: sinónimos, fuzzy `levenshtein`, "extra queso" sin falsos positivos, notas culinarias e intenciones (estatus, horario, quitar producto, hablar con persona).
- [ ] El carrito del bot guarda `modificador_ids` y `notas` y los refleja en totales, resumen y orden.
- [ ] Gemini apagado por defecto (`bot.gemini_nlu_activo = false`), solo para mensajes que PHP no resuelva, IDs validados contra PostgreSQL y circuit breaker (3 fallos / 5 min, pausa 15 min).
- [ ] `bot.gemini_model` con default `gemini-3.5-flash-lite` (`gemini-2.5-flash` fue retirado el 2026-12-01).
- [ ] Antes de activar Gemini en producción: facturación habilitada (la capa gratuita permite a Google usar los mensajes).

## Impacto en Base de Datos (5FN) y POS
Nueva tabla `catalogo.producto_sinonimos`; parámetros `bot.gemini_*`; variable opcional `GEMINI_API_KEY`. Release conjunto `v1.11.0` con TKT-042.
