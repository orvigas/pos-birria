# IA del bot de WhatsApp: llaves con límite y cambio de modelo (OpenRouter)

> **Estado: en producción desde `v1.11.0` y activa desde el 2026-12-22 con `google/gemini-3.5-flash-lite`** (llave con límite de $3 al mes, vence el 2027-12-23).
> Fuente de los pasos en OpenRouter: su documentación oficial consultada el 2026-12-22. Los comandos de creación de llaves por API no se han ejecutado desde este proyecto.

---

## 0. Resumen: las capas de protección del gasto

| Capa | Qué limita | Al agotarse |
|---|---|---|
| Crédito prepagado sin recarga automática | El gasto total posible de la cuenta | HTTP `402` |
| Límite de la llave | El gasto de esa llave por periodo | HTTP `402` (`openrouter_key_limit`) |
| Guardrail | Presupuesto, modelos y proveedores permitidos | Presupuesto: HTTP `403` |
| Circuit breaker del bot (`TKT-043`) | Reintentos tras fallos | El bot sigue solo con PHP |

En todos los casos el cliente de WhatsApp debe seguir siendo atendido por la capa PHP.

## 1. Cuenta y privacidad

1. Crea la cuenta en <https://openrouter.ai> con un correo del negocio y activa la verificación en dos pasos si la cuenta la ofrece.
2. En <https://openrouter.ai/settings/privacy>:
   - Activa **ZDR** (retención cero) para los grupos de modelos que vayas a usar.
   - No permitas proveedores que entrenen con tus datos.
   - En *Safety Retention*, `ZDR only` es lo más estricto, pero puede dejar fuera los modelos de Google servidos por Vertex. `Allow Safety Retention` los mantiene disponibles (retención solo para prevenir abusos, sin entrenamiento).
3. Deja apagados *Private Input & Output Logging* y *OpenRouter Use of Inputs/Outputs* (vienen apagados).

El bot además enviará `"data_collection": "deny"` y `"zdr": true` en cada petición.

## 2. Crédito

1. Carga crédito en <https://openrouter.ai/settings/credits>. Comisión con tarjeta: 5.5 % (mínimo $0.80).
2. **No actives la recarga automática (auto top-up).** La documentación no indica en qué pantalla está; revisa la página de créditos y confirma que esté apagada.
3. En <https://openrouter.ai/settings/notifications>, configura **Low balance alert**. Viene en **$100**: bájalo (sugerido: `$2`) y pon el correo que sí revisas.
4. El crédito sin usar puede caducar al año. Carga poco.

## 3. Guardrail (recomendado)

Impide que alguien elija por error un modelo caro.

1. Abre <https://openrouter.ai/workspaces/default/guardrails> y pulsa **New Guardrail**.
2. Configura:
   - **Budget limit:** `$3`, reinicio mensual.
   - **Model allowlist:** solo los modelos que hayas probado (sección 6).
   - **ZDR:** activado para esos grupos.
3. Guarda y asígnalo a la llave del bot en la sección **API Keys** del guardrail. **Sin asignar no hace nada.** Cada llave admite un solo guardrail directo.

La documentación no dice qué plan exige cada función. Si no aparece en tu cuenta, confía en el límite de la llave y en el crédito prepagado.

## 4. Crear la llave con límite de consumo

Usa **una llave exclusiva por entorno**: `pos-birria-prod` y `pos-birria-dev`.

| Campo | Producción | Desarrollo |
|---|---|---|
| Nombre | `pos-birria-prod` | `pos-birria-dev` |
| Límite | `2` USD | `1` USD |
| Reinicio | mensual (`monthly`) | mensual |
| Expiración | 1 año | 3 meses |

Los reinicios son a medianoche UTC (18:00 en Cuautla).

### Opción A: desde el panel

1. Entra en <https://openrouter.ai/settings/keys> y crea la llave.
2. Indica nombre, límite, periodo de reinicio y expiración.
3. **Copia la llave en ese momento**: solo se muestra una vez.

La documentación no detalla los nombres de los botones ni de los campos de esta pantalla. **La expiración no se puede cambiar después.**

### Opción B: por API (campos documentados y repetible)

Necesitas una *management key*, que administra llaves pero no puede llamar modelos.

1. En <https://openrouter.ai/settings/management-keys> pulsa **Create New Key**, ponle nombre y la expiración más corta disponible.
2. En tu terminal, sin dejarla en el historial:

```bash
read -rs MGMT_KEY   # pega la management key y pulsa Enter

curl -s -X POST https://openrouter.ai/api/v1/keys \
  -H "Authorization: Bearer $MGMT_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "name": "pos-birria-prod",
    "limit": 2,
    "limit_reset": "monthly",
    "expires_at": "2027-12-31T23:59:59Z"
  }'

unset MGMT_KEY
```

3. Guarda el campo `key` (`sk-or-v1-…`) en tu gestor de contraseñas y el `hash` de la respuesta para administrarla.
4. Desactiva o elimina la management key cuando termines.

`expires_at` exige segundos y zona `Z`.

## 5. Verificar, rotar y revocar

**Consultar límite y consumo** (con la llave del bot):

```bash
read -rs NLU_API_KEY
curl -s https://openrouter.ai/api/v1/key -H "Authorization: Bearer $NLU_API_KEY"
```

Revisa `limit`, `limit_remaining`, `limit_reset`, `usage_monthly`, `expires_at` y `data_policy`.

**Comprobar que el límite corta de verdad:** crea una llave de prueba con límite `0` (el valor está permitido), lanza la petición de la sección 6 y confirma que responde `402`. Elimínala después.

**Rotar sin cortes:**
1. Crea la llave nueva y asígnale el guardrail.
2. Cambia `NLU_API_KEY` en el `.env` del VPS y recrea `pos-api` y `pos-worker`.
3. Verifica un mensaje de prueba.
4. Elimina la llave anterior. Ambas funcionan durante la transición.

**Ante una fuga:** desactiva la llave de inmediato en el panel (o `PATCH /api/v1/keys/{hash}` con `{"disabled": true}`). La baja tarda hasta 300 segundos en propagarse.

```bash
curl -s -X PATCH https://openrouter.ai/api/v1/keys/HASH_DE_LA_LLAVE \
  -H "Authorization: Bearer $MGMT_KEY" -H "Content-Type: application/json" \
  -d '{"disabled": true}'
```

**Reglas:** la llave va solo en `.env` (nunca en Git, Admin, capturas ni chats). Anota la fecha de expiración en el calendario: al vencer, la API responde `401`.

## 6. Probar un modelo antes de usarlo

```bash
curl -s https://openrouter.ai/api/v1/chat/completions \
  -H "Authorization: Bearer $NLU_API_KEY" -H "Content-Type: application/json" \
  -d '{
    "model": "google/gemini-3.5-flash-lite",
    "messages": [
      {"role": "system", "content": "Extrae el pedido. Catálogo: 1=Taco de Birria, 2=Refresco"},
      {"role": "user", "content": "me das dos tacos y un chesco"}
    ],
    "response_format": {"type": "json_schema", "json_schema": {"name": "pedido", "strict": true, "schema": {
      "type": "object", "additionalProperties": false, "required": ["items"],
      "properties": {"items": {"type": "array", "items": {
        "type": "object", "additionalProperties": false, "required": ["producto_id", "cantidad"],
        "properties": {"producto_id": {"type": "integer"}, "cantidad": {"type": "integer"}}}}}}}},
    "provider": {"require_parameters": true, "data_collection": "deny", "zdr": true}
  }'
```

Aprueba un modelo solo si: responde JSON válido con los IDs correctos, tarda menos de 4 s y acierta en un lote de unos 40 mensajes reales sin datos personales.

> Los filtros de privacidad (`zdr`, `require_parameters`) descartan endpoints: un modelo puede dar 404 aunque exista. Pulsa siempre **Probar modelo** antes de guardar.

## 7. Cambiar de modelo desde el POS

El POS guarda **un texto** como modelo y lo envía tal cual. Por eso el mismo campo admite:

| Valor en el campo | Qué hace |
|---|---|
| `google/gemini-3.5-flash-lite` | Modelo fijo. **Recomendado.** |
| `@preset/birria-nlu` | Usa un *preset* de OpenRouter; el modelo se cambia allá, sin tocar el POS |
| `~familia/modelo-latest` | Sigue la versión más nueva. Puede cambiar precio y comportamiento sin aviso |
| `openrouter/auto` | OpenRouter elige el modelo. Poco predecible |

**Flujo recomendado:** `Admin → Configuración → Bot WhatsApp → Modelo de IA` → escribir el ID → **Probar modelo** → guardar. Hay un segundo campo de respaldo (`models: [principal, respaldo]`).

**Preset (opcional):** créalo en <https://openrouter.ai/settings/presets/new> con el slug `birria-nlu`. Cada edición crea una versión nueva que queda activa de inmediato, **sin la prueba del POS**. Los parámetros de la petición tienen prioridad sobre los del preset.

## 8. Instalación en el POS

Añade al `.env` del VPS y recrea `pos-api` y `pos-worker`; luego prueba el modelo en Admin y enciende el interruptor.

```dotenv
NLU_BASE_URL=https://openrouter.ai/api/v1
NLU_API_KEY=            # llave con límite (sección 4)
```

El interruptor `bot.nlu_ia_activo` queda en `false` hasta probar el modelo.

Como el protocolo es compatible con OpenAI, para cambiar de **proveedor** basta otra `NLU_BASE_URL` y su llave. Los presets, alias y parámetros `provider` son propios de OpenRouter y no se envían a otros.

## 9. Errores frecuentes

| Código | Causa probable | Qué hacer |
|---|---|---|
| `401` | Llave mal copiada, desactivada o vencida | Sección 5 |
| `402` | Límite de la llave o saldo agotado | Revisar `limit_remaining` y créditos |
| `403` | Presupuesto del guardrail agotado | Revisar el guardrail |
| `404` | Ningún proveedor cumple los filtros | Revisar allowlist, ZDR y que el modelo admita JSON Schema |
| `429` | Límite de peticiones | Esperar; el circuit breaker lo maneja |

## Fuentes

- [Límites y errores](https://openrouter.ai/docs/api_reference/limits)
- [Crear llaves por API](https://openrouter.ai/docs/api/api-reference/api-keys/create-a-new-api-key)
- [Management keys](https://openrouter.ai/docs/guides/overview/auth/management-api-keys)
- [Seguridad de llaves](https://openrouter.ai/docs/guides/overview/auth/security-settings)
- [Guardrails](https://openrouter.ai/docs/guides/features/guardrails)
- [Presets](https://openrouter.ai/docs/guides/features/presets)
- [Privacidad y ZDR](https://openrouter.ai/docs/guides/features/zdr)
- [Notificaciones](https://openrouter.ai/docs/guides/features/notifications)
- [Salida estructurada](https://openrouter.ai/docs/guides/features/structured-outputs)
