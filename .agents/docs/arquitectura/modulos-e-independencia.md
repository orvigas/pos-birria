# Arquitectura Modular, Independencia y Offline-First

## 1. Principio de Independencia (Grafo Acíclico Dirigido)

Los módulos de `pos-birria` se organizan como un **Monolito Modular** con esquemas separados en PostgreSQL y namespaces aislados en Laravel (`app/Modules/<Modulo>`).

```mermaid
flowchart TD
    SEG["seguridad\n(Usuarios, Roles, PIN, Terminales)"]
    CAT["catalogo\n(Horarios, Menús, Categorías, Productos)"]
    POS["pos\n(Turnos Caja, Órdenes, Pagos, Cancelaciones, Outbox)"]
    AUD["auditoria\n(Logs + correlation_id)"]

    REC["recetas [Fase 2]"]
    INV["inventario [Fase 2]"]
    FIN["finanzas [Fase 3]"]

    POS --> CAT
    POS --> SEG
    CAT --> SEG
    POS --> AUD

    REC --> CAT
    REC --> INV
    POS -. "Outbox: pos.orden.cobrada" .-> REC
    FIN -. "Evento: merma_productos" .-> INV
    FIN --> POS
```

### Reglas Estrictas entre Módulos
1. **Un módulo de Fase 1 nunca importa modelos ni consulta tablas de Fase 2 o Fase 3.**
2. **Comunicación por Eventos (*Transactional Outbox*):**
   - Cuando el POS cobra o cancela una orden, inserta el registro de evento en `pos.outbox_events` dentro de la **misma transacción ACID**.
   - El worker (`pos-worker`) despacha el evento hacia los listeners registrados en ese momento.
   - En Fase 1, ningún listener de inventario está registrado; en Fase 2 se enchufa `DescontarInventarioPorVentaListener` sin tocar una sola línea del módulo `pos`.
3. **Identidad Única del Producto:** Todo módulo posterior referencia a `catalogo.productos(id)`. Nunca se crean tablas paralelas de productos por módulo.

---

## 2. Flujo *Offline-First* e Idempotencia

1. **Sincronización Inicial:** Al iniciar turno con conexión, Vue 3 descarga el catálogo activo (horarios, menús, categorías, productos, modificadores) hacia **Dexie.js (IndexedDB)**.
2. **Operación en Local:** La terminal determina el menú vigente según día/hora local, arma la orden y genera un **`client_uuid` (UUID v4)** único antes de enviar.
3. **Respaldo sin Red:** Si no hay conexión, la venta se guarda en `pending_sales` dentro de IndexedDB y se imprime el ticket inmediatamente.
4. **Sincronización Segura:** Al detectar red (`online` / Background Sync), la PWA envía las transacciones pendientes a `POST /api/v1/ordenes`. El backend valida `UNIQUE(client_uuid)`: si ya existe, retorna `200 OK` idempotente sin duplicar ventas ni movimientos.
