# TKT-034: Datos de contacto leídos desde Configuración (bot y negocio separados)

- **Estado:** Publicado (`v1.6.0`)
- **Fase:** Fase 1
- **Módulos afectados:** configuracion (seeder, migración de datos), `landing`, `frontend` (PWA), manuales
- **Solicitado / Validado:** 2026-12-21

## Objetivo de Negocio

Separar el número del bot de órdenes del número de contacto del negocio y hacer que landing, PWA y panel de administración lean los datos de contacto desde la base de datos (sección **Datos del Negocio**).

| Campo | Llave | Valor |
|---|---|---|
| Teléfono del bot de órdenes (nuevo) | `negocio.telefono_bot` | `527352782306` |
| Teléfono WhatsApp del negocio | `negocio.telefono_whatsapp` | `527351599988` |
| Teléfono visible en landing y tickets | `negocio.telefono_display` | `+52 735 159 9988` |
| Correo de contacto | `negocio.correo` | `ordenes@birriaelmuneco.com` |

## Criterios de Aceptación

- [x] Los cuatro campos aparecen en Configuración → Datos del Negocio y se pueden editar.
- [x] Un cambio guardado se ve en la landing sin redesplegar (hasta 60 s de caché HTTP) y en la PWA al volver a sincronizar.
- [x] Los botones de pedido y el mini-carrito de la landing apuntan siempre a `negocio.telefono_bot`.
- [x] El contacto (WhatsApp, llamada y teléfono visible) usa el número del negocio.
- [x] No quedan teléfonos ni correo escritos en el código de la landing; si la configuración no carga, ese dato se oculta.
- [x] La PWA imprime en tickets el último teléfono sincronizado, también sin conexión.
- [x] Una migración actualiza la base existente sin sobrescribir valores que ya se hayan editado a mano.
- [x] Manuales y asistente sincronizados.

## Fuera de Alcance

Cambiar el número registrado en Meta (`WHATSAPP_PHONE_NUMBER_ID`). `negocio.telefono_bot` solo define a dónde apuntan los enlaces. No se crea una sección «Contacto».

## Impacto en Base de Datos (5FN) y POS

Un parámetro nuevo (una fila) y actualización de valores. Sin cambios de esquema, sin impacto en órdenes, pagos ni Outbox.

## Diseño Técnico (solution-architect)

**Rama:** `feat/TKT-034-contacto-desde-configuracion` desde `develop`.

### Decisiones
- Sin cambios de esquema: `configuracion.parametros` ya es llave/valor. Fase 1, sin dependencias de Fase 2/3, sin Outbox.
- Sin endpoints nuevos: `/api/v1/publico/catalogo` y `/api/v1/publico/configuracion` ya exponen los parámetros públicos; `negocio.telefono_bot` aparece en el mapa por tener `es_publico = true`.
- El panel de Configuración es dinámico: no requiere cambios de UI.
- La migración de datos crea y actualiza en un solo paso porque en producción `migrate` corre antes de `db:seed` y el seeder (`firstOrCreate`) no sobrescribe.

### Backend
1. Prueba primero (PostgreSQL 16): con datos con los valores anteriores, la migración actualiza, crea `negocio.telefono_bot`, respeta valores editados a mano y es idempotente.
2. `ConfiguracionBaseSeeder`: agregar `negocio.telefono_bot` (`phone`, público, requerido, default `527352782306`); cambiar defaults de `negocio.telefono_whatsapp` a `527351599988` y `negocio.telefono_display` a `+52 735 159 9988`.
3. Migración `2026_01_01_000014_separar_telefono_bot_y_negocio`:
   - Si no existe la sección `negocio` (instalación nueva), no hace nada; el seeder la cubre.
   - Crea `negocio.telefono_bot` si no existe.
   - Cambia `valor` solo si aún es el anterior (`527352782306` / `+52 735 278 2306`); actualiza `valor_default`.
   - Usa los modelos Eloquent (conserva auditoría) y ejecuta `ConfiguracionCacheVersion::bump()`.
   - `down()` sin efecto, para no perder valores editados.

### Frontend (landing)
4. Prueba primero (Vitest): función pura en `landing/src/contacto.ts` que, a partir del mapa de configuración, devuelve bot, WhatsApp del negocio, teléfono visible, enlace `tel:` y correo (solo dígitos en enlaces; ausente si la llave falta).
5. `App.vue`:
   - Botones de pedido y mini-carrito: `negocio.telefono_bot`.
   - Bloque de contacto: llamada con los dígitos de `negocio.telefono_display`, enlace WhatsApp con `negocio.telefono_whatsapp`, correo con `negocio.correo`.
   - Eliminar `DEFAULT_WHATSAPP_NUMBER` y los respaldos de teléfono y correo; ocultar lo que falte.

### PWA
6. Sin cambios de código: `businessConfig.ts` ya lee `negocio.telefono_display` y lo guarda para uso offline. QA lo verifica en el ticket impreso.

### Documentación
7. Manual de administrador y `assistantGuides.ts`: explicar la diferencia entre teléfono del bot y del negocio. CHANGELOG.

### Notas
- El orden de publicación no requiere variables de entorno nuevas.
- La migración corre en producción al desplegar; el release requiere autorización explícita.

## Resultado QA (2026-12-21): Aprobado

- Backend: 102 pruebas, Pint y Larastan en verde. PWA: typecheck, 40 pruebas y build. Landing: typecheck, 6 pruebas y build. Playwright existente: 3/3.
- De punta a punta en local, sobre una base con los valores anteriores: migración, edición en el panel, cambio visible en la landing y en la configuración en caché de la PWA (también sin red), y registro en `auditoria.audit_logs` con `correlation_id`.
- Hallazgo corregido: el correo por defecto antiguo (`.mx`) no se actualizaba.
- No ejecutado: impresión física de un ticket; doble cobro, sincronización offline de ventas y PIN de cancelación (el cambio no toca esos flujos).
