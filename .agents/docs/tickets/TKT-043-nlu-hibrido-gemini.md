# TKT-043: NLU Híbrido (`QuickOrderParser` v2 + Modificadores/Notas + Sinónimos + IA agnóstica)

- **Estado:** Documentado (pendiente release `v1.11.0`)
- **Fase:** Fase 1.5
- **Módulos afectados:** catalogo | pos | whatsapp | configuracion | frontend
- **Solicitado / Validado:** 2026-12-22 (diseño agnóstico con OpenRouter aprobado el mismo día; reemplaza la integración directa con Gemini)

## Objetivo de Negocio
Que el bot entienda pedidos escritos en lenguaje libre, con extras y notas de cocina, a costo cero por defecto y sin quedar atado a un proveedor de IA.

## Criterios de Aceptación
- [x] `catalogo.producto_sinonimos` con semillas mexicanas, sembradas en producción por migración de datos.
- [x] Capa PHP: sinónimos, fuzzy `levenshtein`, "extra queso" sin falsos positivos, notas culinarias e intenciones (estatus, horario/ubicación, quitar producto, hablar con persona).
- [x] Al elegir por lista un producto con extras, el bot ofrece botones ≤ 20 caracteres.
- [x] El carrito guarda modificadores y notas y los refleja en totales, resumen y orden.
- [x] IA apagada por defecto (`bot.nlu_ia_activo = false`), protocolo compatible con OpenAI (`NLU_BASE_URL`, `NLU_API_KEY` solo en `.env`), solo para lo que PHP no resuelva.
- [x] `bot.nlu_ia_modelo` y `bot.nlu_ia_modelo_respaldo` editables en Admin, con botón "Probar modelo".
- [x] Con OpenRouter se envía `require_parameters`, `data_collection: deny` y `zdr`; nunca teléfono ni nombre.
- [x] IDs validados contra el catálogo vendible; circuit breaker (3 fallos / 5 min, pausa 15 min); errores de llave o saldo avisan a administradores.

## Impacto en Base de Datos (5FN) y POS
Nueva tabla `catalogo.producto_sinonimos`; parámetros `bot.nlu_ia_*`; variables opcionales `NLU_BASE_URL` y `NLU_API_KEY` en `compose.prod.yaml`. Guía operativa: `.agents/docs/devops/ia-bot-openrouter.md`. Release conjunto `v1.11.0` con TKT-042.

## Resultado QA (2026-12-22)
Aprobado: backend 172/172 (Pint y PHPStan en verde), frontend `typecheck`, pruebas, cobertura 96.5 % y `build`; "Probar modelo" verificado en el navegador local sin llave. **No se ha probado contra OpenRouter real** (no hay llave): la IA se validó con respuestas simuladas. Autorrevisión del diff, sin revisor independiente.
