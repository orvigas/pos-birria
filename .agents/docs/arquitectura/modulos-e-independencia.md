# Arquitectura Modular, Independencia y Offline-First

## 1. Principio de Independencia (Grafo Acíclico Dirigido)

Los módulos de `pos-birria` se organizan como un **Monolito Modular** con esquemas separados en PostgreSQL y namespaces aislados en Laravel (`app/Modules/<Modulo>`).

```mermaid
flowchart TD
    SEG["seguridad\n(Usuarios, Roles, PIN, Terminales, Web Push)"]
    CAT["catalogo\n(Horarios, Menús, Categorías, Productos, Imágenes, Sinónimos, Venta sugerida)"]
    CFG["configuracion\n(Secciones y Parámetros Dinámicos)"]
    POS["pos\n(Turnos Caja, Órdenes, Pagos, Comprobantes, Cancelaciones, Outbox)"]
    WA["whatsapp\n(Bot Meta Cloud API, NLU, Handoff, DeliveryQuoteService)"]
    SIS["sistema\n(Alertas de fallos críticos)"]
    AUD["auditoria\n(Logs inmutables + correlation_id)"]

    REC["recetas [Fase 2 — Activo]"]
    INV["inventario [Fase 2 — Activo]"]
    FIN["finanzas [Fase 3 — Activo]"]

    POS --> CAT
    POS --> SEG
    POS --> CFG
    CAT --> SEG
    WA --> POS
    WA --> CAT
    WA --> CFG
    POS --> AUD

    REC --> CAT
    REC --> INV
    POS -. "Outbox: pos.orden.cobrada / cancelada" .-> REC
    FIN -. "Evento: merma_productos" .-> INV
    FIN --> POS
```

### Reglas Estrictas entre Módulos
1. **Un módulo de Fase 1 nunca importa modelos ni consulta tablas de Fase 2 o Fase 3.**
2. **Comunicación por Eventos (*Transactional Outbox*):**
   - Cuando el POS cobra o cancela una orden/ítem, inserta el registro de evento en `pos.outbox_events` dentro de la **misma transacción ACID**.
   - En Fase 2 (`TKT-F2-02`), el comando programado `pos:procesar-outbox-inventario` (`ProcesarOutboxInventarioAction`, cada minuto con `FOR UPDATE SKIP LOCKED`) consume los eventos pendientes sin tocar una sola línea del módulo `pos`, aplicando aritmética `bcmath`, explosión de combos, precedencia de empaque, idempotencia por `inventario.movimiento_origen_pos` y reversos condicionados a `reingresa_stock = true`.
3. **Identidad Única del Producto:** Todo módulo posterior referencia a `catalogo.productos(id)`. Nunca se crean tablas paralelas de productos por módulo.

---

## 2. Flujo *Offline-First* e Idempotencia

1. **Sincronización Inicial:** Al iniciar turno con conexión, Vue 3 descarga el catálogo activo (horarios, menús con `orden_display`, categorías, productos, modificadores) hacia **Dexie.js (IndexedDB)** con caché condicional Weak `ETag`/`304`, y guarda `horarioId` en `active_shift`.
2. **Operación en Local:** La terminal determina los menús vigentes según el `horario_id` del turno abierto (o día/hora local si está offline), agrupa los productos por menú respetando pertenencia M:N (productos compartidos como agua/refresco en cada menú con su `menu_id` y `precio_menu_mxn` propios), arma la orden y genera un **`client_uuid` (UUID v4)** único antes de enviar.
3. **Respaldo sin Red:** Si no hay conexión, la venta se guarda en `pending_sales` dentro de IndexedDB y se imprime el ticket térmico (58mm/80mm) inmediatamente usando la configuración de negocio cacheada (`businessConfig.ts`).
4. **Sincronización Segura:** Al detectar red (`online` / reconexión), la PWA envía las transacciones pendientes a `POST /api/v1/pos/ordenes`. El backend valida `UNIQUE(client_uuid)` y `MenuProducto.activo = true`: si ya existe el `client_uuid`, retorna `200 OK` idempotente sin duplicar ventas ni movimientos.
