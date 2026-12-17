# TKT-017: Bot WhatsApp Rápido (3–5 Pasos) + Mini-Carrito en Landing

- **Estado:** `Documentado`
- **Fase:** Fase 1.5 (Conversión WhatsApp + Landing)
- **Rama:** `feat/TKT-016-impresion-58mm-bot-rapido-y-envios`

## Objetivo
Reducir el flujo de pedido del bot de WhatsApp de 12–15 mensajes a **3–5 pasos** mediante filtrado del menú al `horario_id` del turno abierto, menú compacto numerado en 1 solo mensaje, parser determinista `QuickOrderParser` (múltiples productos/cantidades en un solo texto, sin IA) y fusión de acciones de carrito + modalidad de entrega; además añadir un mini-carrito en `birriaelmuneco.com` que abre WhatsApp con el pedido precargado.

## Criterios de Aceptación
- [x] `WhatsAppConversationService` filtra el catálogo al `horario_id` del turno abierto en `CAJA-01` (con fallback por día/hora).
- [x] `QuickOrderParser` interpreta pedidos por número (`1x3, 5x1`) y texto natural (`3 tacos birria, 2 refrescos`) normalizando acentos y plurales.
- [x] Al saludar con turno abierto, responde directamente con el menú numerado del turno + botones `[Elegir por lista]` `[Horarios]`.
- [x] Carrito fusionado con entrega (`[A domicilio]` `[Recoger en local]` `[Agregar más]`).
- [x] Mini-carrito ligero en `landing/src/App.vue` que construye el enlace `wa.me/527352782306?text=Pedido:...` compatible con `QuickOrderParser`.
