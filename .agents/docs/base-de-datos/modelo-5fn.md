# Modelo de Base de Datos en Quinta Forma Normal (5FN / PJNF)

## 1. Fundamentos de Normalización hasta 5FN

El diseño evita redundancias, anomalías de actualización, dependencias transitivas (3FN), dependencias multivaluadas (4FN) y **dependencias de unión no triviales (5FN)**:

1. **Descomposición `Horario ↔ Menú ↔ Categoría ↔ Producto`:**
   - En lugar de una tabla ternaria `(horario_id, menu_id, producto_id)` o duplicar productos por turno, se usan tres relaciones binarias independientes: `catalogo.horario_menus`, `catalogo.menu_productos` y `catalogo.producto_categorias`. El `JOIN` reconstruye los productos activos por horario sin duplicar identidad en `catalogo.productos`.
2. **Descomposición `Usuario ↔ Rol ↔ Permiso`:**
   - Implementada mediante **Spatie Laravel-Permission** dentro del esquema `seguridad` (`seguridad.roles`, `seguridad.permissions`, `seguridad.model_has_roles`, `seguridad.model_has_permissions`, `seguridad.role_has_permissions`), eliminando la dependencia de unión ternaria.
3. **Separación `Receta Base` vs `Empaque por Canal` (Fase 2):**
   - Los ingredientes de preparación dependen de `(receta_id, insumo_id)` (`recetas.receta_items`), mientras el embalaje depende de `(producto_id, canal_venta_id, insumo_id)` (`recetas.receta_empaque_canal`).
4. **Separación `Conversiones Globales` vs `Presentaciones por Insumo` (Fase 2):**
   - Equivalencias universales (`kg → g`) viven en `inventario.conversiones_globales`; empaques específicos (`1 bolsa = 500 g`) viven en `inventario.insumo_presentaciones`.
5. **Tablas Puente 1:1 en lugar de FKs anulables:**
   - `inventario.movimiento_origen_pos`, `finanzas.merma_insumos`, `finanzas.merma_productos` y `finanzas.gasto_caja_movimientos` eliminan columnas `NULL` dispersas.

> **Nota sobre totales en `pos.ordenes`:** `subtotal_mxn`, `impuestos_mxn` y `total_mxn` en `pos.ordenes` funcionan como caché transaccional de los ítems activos; los valores históricos autoritativos residen en `pos.orden_items` (`nombre_snapshot`, `precio_unitario_mxn`, `tasa_iva_snapshot`).

---

## 2. Diagrama Entidad-Relación (Fase 1 Core)

```mermaid
erDiagram
    HORARIOS ||--o{ HORARIO_DIAS : "dias"
    HORARIOS ||--o{ HORARIO_MENUS : "incluye"
    MENUS ||--o{ HORARIO_MENUS : "activo en"
    MENUS ||--o{ MENU_PRODUCTOS : "contiene"
    PRODUCTOS ||--o{ MENU_PRODUCTOS : "en menu"
    PRODUCTOS ||--o{ PRODUCTO_CATEGORIAS : "clasificado"
    CATEGORIAS ||--o{ PRODUCTO_CATEGORIAS : "agrupa"
    PRODUCTOS ||--o{ COMBO_ITEMS : "compuesto por"
    PRODUCTOS ||--o{ PRODUCTO_MODIFICADORES : "admite"
    MODIFICADORES ||--o{ PRODUCTO_MODIFICADORES : "aplica a"

    TURNOS_CAJA ||--o{ ORDENES : "registra"
    ORDENES ||--o{ ORDEN_ITEMS : "detalla"
    PRODUCTOS ||--o{ ORDEN_ITEMS : "vendido en"
    ORDENES ||--o{ ORDEN_PAGOS : "pagada con"
    ORDENES ||--o| ORDEN_CANCELACIONES : "cancelada"
    ORDEN_ITEMS ||--o| ORDEN_ITEM_CANCELACIONES : "cancelacion parcial"
```

---

## 3. DDL Completo — FASE 1 (Módulos Obligatorios)

### 3.1 Esquema `seguridad`
```sql
CREATE SCHEMA IF NOT EXISTS seguridad;

CREATE TABLE seguridad.roles (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE seguridad.permisos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo TEXT NOT NULL UNIQUE,
  modulo TEXT NOT NULL,
  descripcion TEXT
);

CREATE TABLE seguridad.rol_permisos (
  rol_id BIGINT NOT NULL REFERENCES seguridad.roles(id) ON DELETE CASCADE,
  permiso_id BIGINT NOT NULL REFERENCES seguridad.permisos(id) ON DELETE CASCADE,
  PRIMARY KEY (rol_id, permiso_id)
);

CREATE TABLE seguridad.usuarios (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL,
  email TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  pin_hash TEXT,
  activo BOOLEAN NOT NULL DEFAULT TRUE,
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE seguridad.usuario_roles (
  usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id) ON DELETE CASCADE,
  rol_id BIGINT NOT NULL REFERENCES seguridad.roles(id) ON DELETE CASCADE,
  PRIMARY KEY (usuario_id, rol_id)
);

CREATE TABLE seguridad.terminales (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);
```

### 3.2 Esquema `catalogo` (Eje Central: Productos)
```sql
CREATE SCHEMA IF NOT EXISTS catalogo;

CREATE TABLE catalogo.horarios (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  hora_inicio TIME NOT NULL,
  hora_fin TIME NOT NULL,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE catalogo.horario_dias (
  horario_id BIGINT NOT NULL REFERENCES catalogo.horarios(id) ON DELETE CASCADE,
  dia_semana SMALLINT NOT NULL CHECK (dia_semana BETWEEN 1 AND 7),
  PRIMARY KEY (horario_id, dia_semana)
);

CREATE TABLE catalogo.menus (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  descripcion TEXT,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE catalogo.categorias (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  orden_display INTEGER NOT NULL DEFAULT 0,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE catalogo.productos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  sku TEXT UNIQUE,
  codigo_barras TEXT UNIQUE,
  nombre TEXT NOT NULL UNIQUE,
  descripcion TEXT,
  tipo TEXT NOT NULL DEFAULT 'simple' CHECK (tipo IN ('simple', 'combo', 'especial')),
  precio_base_mxn NUMERIC(12,2) NOT NULL CHECK (precio_base_mxn >= 0),
  tasa_iva NUMERIC(5,4) NOT NULL DEFAULT 0.0000 CHECK (tasa_iva >= 0),
  activo BOOLEAN NOT NULL DEFAULT TRUE,
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE catalogo.horario_menus (
  horario_id BIGINT NOT NULL REFERENCES catalogo.horarios(id) ON DELETE CASCADE,
  menu_id BIGINT NOT NULL REFERENCES catalogo.menus(id) ON DELETE CASCADE,
  PRIMARY KEY (horario_id, menu_id)
);

CREATE TABLE catalogo.producto_categorias (
  producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE CASCADE,
  categoria_id BIGINT NOT NULL REFERENCES catalogo.categorias(id) ON DELETE CASCADE,
  PRIMARY KEY (producto_id, categoria_id)
);

CREATE TABLE catalogo.menu_productos (
  menu_id BIGINT NOT NULL REFERENCES catalogo.menus(id) ON DELETE CASCADE,
  producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE CASCADE,
  precio_menu_mxn NUMERIC(12,2) CHECK (precio_menu_mxn >= 0),
  orden_display INTEGER NOT NULL DEFAULT 0,
  activo BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (menu_id, producto_id)
);

CREATE TABLE catalogo.combo_items (
  combo_producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE CASCADE,
  componente_producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE RESTRICT,
  cantidad INTEGER NOT NULL CHECK (cantidad > 0),
  PRIMARY KEY (combo_producto_id, componente_producto_id),
  CHECK (combo_producto_id <> componente_producto_id)
);

CREATE TABLE catalogo.combo_grupos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  combo_producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE CASCADE,
  nombre TEXT NOT NULL,
  cantidad_requerida INTEGER NOT NULL CHECK (cantidad_requerida > 0),
  orden_display INTEGER NOT NULL DEFAULT 0,
  -- TKT-067: con valor, extra de la opción = max(precio_base - precio_incluido, 0); sin él, precio_extra_mxn
  precio_incluido_mxn NUMERIC(10,2) CHECK (precio_incluido_mxn >= 0),
  UNIQUE (combo_producto_id, nombre)
);

CREATE TABLE catalogo.combo_grupo_opciones (
  combo_grupo_id BIGINT NOT NULL REFERENCES catalogo.combo_grupos(id) ON DELETE CASCADE,
  producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE RESTRICT,
  precio_extra_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (precio_extra_mxn >= 0),
  activo BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (combo_grupo_id, producto_id)
);

CREATE TABLE catalogo.modificadores (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  precio_extra_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (precio_extra_mxn >= 0),
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE catalogo.producto_modificadores (
  producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE CASCADE,
  modificador_id BIGINT NOT NULL REFERENCES catalogo.modificadores(id) ON DELETE CASCADE,
  PRIMARY KEY (producto_id, modificador_id)
);
```

### 3.3 Esquema `pos` (Ventas, Comandas, Pagos Mixtos, Cancelaciones y Outbox)
```sql
CREATE SCHEMA IF NOT EXISTS pos;

CREATE TABLE pos.canales_venta (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  requiere_mesa BOOLEAN NOT NULL DEFAULT FALSE
);

CREATE TABLE pos.mesas (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  capacidad SMALLINT NOT NULL DEFAULT 4 CHECK (capacidad >= 0),
  activa BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE pos.turnos_caja (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  terminal_id BIGINT NOT NULL REFERENCES seguridad.terminales(id),
  usuario_apertura_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  usuario_cierre_id BIGINT REFERENCES seguridad.usuarios(id),
  horario_id BIGINT NOT NULL REFERENCES catalogo.horarios(id),
  fondo_inicial_mxn NUMERIC(12,2) NOT NULL CHECK (fondo_inicial_mxn >= 0),
  efectivo_contado_cierre_mxn NUMERIC(12,2) CHECK (efectivo_contado_cierre_mxn >= 0),
  estado TEXT NOT NULL DEFAULT 'abierto' CHECK (estado IN ('abierto', 'cerrado', 'bloqueado')),
  abierto_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  cerrado_en TIMESTAMPTZ,
  notas TEXT
);

CREATE UNIQUE INDEX idx_pos_turno_terminal_abierto
  ON pos.turnos_caja (terminal_id) WHERE estado IN ('abierto', 'bloqueado');

CREATE TABLE pos.caja_movimientos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  turno_caja_id BIGINT NOT NULL REFERENCES pos.turnos_caja(id) ON DELETE RESTRICT,
  usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  tipo TEXT NOT NULL CHECK (tipo IN ('entrada', 'retiro')),
  concepto TEXT NOT NULL,
  monto_mxn NUMERIC(12,2) NOT NULL CHECK (monto_mxn > 0),
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE pos.metodos_pago (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  requiere_referencia BOOLEAN NOT NULL DEFAULT FALSE,
  es_efectivo BOOLEAN NOT NULL DEFAULT FALSE,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE pos.estados_orden (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL
);

CREATE TABLE pos.ordenes (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  client_uuid UUID NOT NULL UNIQUE,
  folio TEXT NOT NULL UNIQUE,
  turno_caja_id BIGINT NOT NULL REFERENCES pos.turnos_caja(id),
  usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  canal_venta_id BIGINT NOT NULL REFERENCES pos.canales_venta(id),
  mesa_id BIGINT REFERENCES pos.mesas(id),
  referencia_cliente TEXT,
  estado_id BIGINT NOT NULL REFERENCES pos.estados_orden(id),
  subtotal_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (subtotal_mxn >= 0),
  impuestos_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (impuestos_mxn >= 0),
  descuento_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (descuento_mxn >= 0),
  total_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (total_mxn >= 0),
  notas TEXT,
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  cobrado_en TIMESTAMPTZ
);

CREATE TABLE pos.orden_items (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  orden_id BIGINT NOT NULL REFERENCES pos.ordenes(id) ON DELETE CASCADE,
  producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE RESTRICT,
  menu_id BIGINT REFERENCES catalogo.menus(id),
  nombre_snapshot TEXT NOT NULL,
  cantidad INTEGER NOT NULL CHECK (cantidad > 0),
  precio_unitario_mxn NUMERIC(12,2) NOT NULL CHECK (precio_unitario_mxn >= 0),
  tasa_iva_snapshot NUMERIC(5,4) NOT NULL DEFAULT 0,
  subtotal_mxn NUMERIC(12,2) GENERATED ALWAYS AS (cantidad * precio_unitario_mxn) STORED,
  estado TEXT NOT NULL DEFAULT 'activo' CHECK (estado IN ('activo', 'cancelado')),
  notas TEXT
);

CREATE TABLE pos.orden_item_componentes (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  orden_item_id BIGINT NOT NULL REFERENCES pos.orden_items(id) ON DELETE CASCADE,
  componente_producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE RESTRICT,
  nombre_snapshot TEXT NOT NULL,
  cantidad INTEGER NOT NULL CHECK (cantidad > 0),
  precio_extra_total_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (precio_extra_total_mxn >= 0),
  UNIQUE (orden_item_id, componente_producto_id)
);

CREATE TABLE pos.orden_item_modificadores (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  orden_item_id BIGINT NOT NULL REFERENCES pos.orden_items(id) ON DELETE CASCADE,
  modificador_id BIGINT NOT NULL REFERENCES catalogo.modificadores(id) ON DELETE RESTRICT,
  nombre_snapshot TEXT NOT NULL,
  precio_extra_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (precio_extra_mxn >= 0)
);

CREATE TABLE pos.orden_pagos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  orden_id BIGINT NOT NULL REFERENCES pos.ordenes(id) ON DELETE RESTRICT,
  metodo_pago_id BIGINT NOT NULL REFERENCES pos.metodos_pago(id),
  monto_mxn NUMERIC(12,2) NOT NULL CHECK (monto_mxn > 0),
  monto_recibido_mxn NUMERIC(12,2) NOT NULL CHECK (monto_recibido_mxn >= monto_mxn),
  cambio_mxn NUMERIC(12,2) GENERATED ALWAYS AS (monto_recibido_mxn - monto_mxn) STORED,
  propina_mxn NUMERIC(12,2) NOT NULL DEFAULT 0 CHECK (propina_mxn >= 0),
  referencia TEXT,
  usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  pagado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE pos.motivos_cancelacion (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  reingresa_stock_default BOOLEAN NOT NULL DEFAULT FALSE,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE pos.orden_cancelaciones (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  orden_id BIGINT NOT NULL UNIQUE REFERENCES pos.ordenes(id) ON DELETE RESTRICT,
  motivo_id BIGINT NOT NULL REFERENCES pos.motivos_cancelacion(id),
  solicitado_por_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  autorizado_por_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  reingresa_stock BOOLEAN NOT NULL DEFAULT FALSE,
  detalle TEXT,
  cancelado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE pos.orden_item_cancelaciones (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  orden_item_id BIGINT NOT NULL UNIQUE REFERENCES pos.orden_items(id) ON DELETE RESTRICT,
  motivo_id BIGINT NOT NULL REFERENCES pos.motivos_cancelacion(id),
  solicitado_por_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  autorizado_por_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  reingresa_stock BOOLEAN NOT NULL DEFAULT FALSE,
  detalle TEXT,
  cancelado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE pos.outbox_events (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  event_type TEXT NOT NULL,
  aggregate_id BIGINT NOT NULL,
  correlation_id TEXT NOT NULL,
  payload JSONB NOT NULL,
  procesado_en TIMESTAMPTZ,
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_pos_outbox_pendientes ON pos.outbox_events (creado_en) WHERE procesado_en IS NULL;
```

#### Venta sugerida (`TKT-042`)

- `catalogo.reglas_upsell`: `producto_origen_id` **o** `categoria_origen_id` (`CHECK num_nonnulls(...) = 1`), `producto_sugerido_id`, `mensaje_corto`, `prioridad`, `activo`, auditoría y soft delete.
- `catalogo.reglas_upsell_exclusiones (regla_id, producto_id)`: relación N:M; la regla no aplica si el pedido ya contiene el producto.
- `pos.whatsapp_upsell_eventos`: `draft_uuid` único (una oferta por pedido), `regla_id`, `producto_id`, `precio_mxn`, `respuesta` (`ofrecida|aceptada|rechazada`), `orden_id`.

#### Sinónimos de producto (`TKT-043`)

- `catalogo.producto_sinonimos`: `producto_id`, `sinonimo` (minúsculas sin acentos, único entre activos), auditoría y soft delete.

### 3.4 Esquema `auditoria`
```sql
CREATE SCHEMA IF NOT EXISTS auditoria;

CREATE TABLE auditoria.audit_logs (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  correlation_id TEXT NOT NULL,
  usuario_id BIGINT REFERENCES seguridad.usuarios(id),
  rol_snapshot TEXT,
  modulo TEXT NOT NULL,
  accion TEXT NOT NULL,
  paso TEXT NOT NULL,
  estado TEXT NOT NULL CHECK (estado IN ('info', 'ok', 'error')),
  entidad TEXT,
  entidad_id TEXT,
  detalle JSONB,
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);
CREATE INDEX idx_audit_correlation ON auditoria.audit_logs (correlation_id);
CREATE INDEX idx_audit_fecha ON auditoria.audit_logs (creado_en DESC);
```

---

## 4. DDL Enchufable — FASE 2 (Inventario y Recetas)

```sql
CREATE SCHEMA IF NOT EXISTS inventario;

CREATE TABLE inventario.insumo_categorias (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE
);

CREATE TABLE inventario.unidades_medida (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  codigo TEXT NOT NULL UNIQUE,
  nombre TEXT NOT NULL,
  tipo TEXT NOT NULL CHECK (tipo IN ('masa', 'volumen', 'pieza'))
);

CREATE TABLE inventario.conversiones_globales (
  unidad_origen_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
  unidad_destino_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
  factor NUMERIC(14,6) NOT NULL CHECK (factor > 0),
  PRIMARY KEY (unidad_origen_id, unidad_destino_id)
);

CREATE TABLE inventario.insumos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  categoria_id BIGINT NOT NULL REFERENCES inventario.insumo_categorias(id),
  unidad_base_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
  nombre TEXT NOT NULL UNIQUE,
  porcentaje_merma_estandar NUMERIC(5,2) NOT NULL DEFAULT 0 CHECK (porcentaje_merma_estandar BETWEEN 0 AND 99.99),
  costo_unitario_promedio_mxn NUMERIC(12,4) NOT NULL DEFAULT 0 CHECK (costo_unitario_promedio_mxn >= 0),
  stock_minimo NUMERIC(12,4) NOT NULL DEFAULT 0 CHECK (stock_minimo >= 0),
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE inventario.insumo_presentaciones (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id) ON DELETE CASCADE,
  nombre TEXT NOT NULL,
  unidad_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
  factor_a_unidad_base NUMERIC(14,6) NOT NULL CHECK (factor_a_unidad_base > 0),
  UNIQUE (insumo_id, nombre)
);

CREATE TABLE inventario.proveedores (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  telefono TEXT,
  activo BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE inventario.insumo_proveedores (
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id) ON DELETE CASCADE,
  proveedor_id BIGINT NOT NULL REFERENCES inventario.proveedores(id) ON DELETE CASCADE,
  ultimo_costo_mxn NUMERIC(12,4) NOT NULL CHECK (ultimo_costo_mxn >= 0),
  PRIMARY KEY (insumo_id, proveedor_id)
);

CREATE TABLE inventario.saldos (
  insumo_id BIGINT PRIMARY KEY REFERENCES inventario.insumos(id) ON DELETE CASCADE,
  cantidad_actual NUMERIC(14,4) NOT NULL DEFAULT 0,
  actualizado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE inventario.movimientos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id) ON DELETE RESTRICT,
  tipo TEXT NOT NULL CHECK (tipo IN ('entrada_compra', 'salida_venta_pos', 'reverso_cancelacion_pos', 'salida_merma', 'ajuste')),
  cantidad NUMERIC(14,4) NOT NULL CHECK (cantidad <> 0),
  costo_unitario_mxn NUMERIC(12,4) NOT NULL DEFAULT 0,
  correlation_id TEXT NOT NULL,
  usuario_id BIGINT REFERENCES seguridad.usuarios(id),
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE inventario.movimiento_origen_pos (
  movimiento_id BIGINT PRIMARY KEY REFERENCES inventario.movimientos(id) ON DELETE CASCADE,
  orden_item_id BIGINT NOT NULL REFERENCES pos.orden_items(id) ON DELETE RESTRICT,
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id),
  tipo_operacion TEXT NOT NULL DEFAULT 'venta' CHECK (tipo_operacion IN ('venta', 'reverso_cancelacion')),
  UNIQUE (orden_item_id, insumo_id, tipo_operacion)
);

CREATE SCHEMA IF NOT EXISTS recetas;

CREATE TABLE recetas.recetas (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  producto_id BIGINT NOT NULL UNIQUE REFERENCES catalogo.productos(id) ON DELETE CASCADE,
  rendimiento_porciones NUMERIC(10,2) NOT NULL DEFAULT 1 CHECK (rendimiento_porciones > 0),
  activa BOOLEAN NOT NULL DEFAULT TRUE
);

CREATE TABLE recetas.receta_items (
  receta_id BIGINT NOT NULL REFERENCES recetas.recetas(id) ON DELETE CASCADE,
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id) ON DELETE RESTRICT,
  cantidad_neta NUMERIC(12,4) NOT NULL CHECK (cantidad_neta > 0),
  unidad_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
  PRIMARY KEY (receta_id, insumo_id)
);

CREATE TABLE recetas.receta_empaque_canal (
  producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id) ON DELETE CASCADE,
  canal_venta_id BIGINT NOT NULL REFERENCES pos.canales_venta(id) ON DELETE CASCADE,
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id) ON DELETE RESTRICT,
  cantidad NUMERIC(12,4) NOT NULL CHECK (cantidad > 0),
  unidad_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
  PRIMARY KEY (producto_id, canal_venta_id, insumo_id)
);

CREATE TABLE recetas.modificador_insumos (
  modificador_id BIGINT NOT NULL REFERENCES catalogo.modificadores(id) ON DELETE CASCADE,
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id) ON DELETE RESTRICT,
  cantidad_delta NUMERIC(12,4) NOT NULL,
  unidad_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id),
  PRIMARY KEY (modificador_id, insumo_id)
);
```

---

## 5. DDL Enchufable — FASE 3 (Mermas y Gastos Fijos/Variables)

```sql
CREATE SCHEMA IF NOT EXISTS finanzas;

CREATE TABLE finanzas.merma_motivos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE
);

CREATE TABLE finanzas.mermas (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  turno_caja_id BIGINT REFERENCES pos.turnos_caja(id),
  motivo_id BIGINT NOT NULL REFERENCES finanzas.merma_motivos(id),
  costo_total_mxn NUMERIC(12,2) NOT NULL CHECK (costo_total_mxn >= 0),
  usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  notas TEXT,
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE finanzas.merma_insumos (
  merma_id BIGINT PRIMARY KEY REFERENCES finanzas.mermas(id) ON DELETE CASCADE,
  insumo_id BIGINT NOT NULL REFERENCES inventario.insumos(id),
  cantidad NUMERIC(12,4) NOT NULL CHECK (cantidad > 0),
  unidad_id BIGINT NOT NULL REFERENCES inventario.unidades_medida(id)
);

CREATE TABLE finanzas.merma_productos (
  merma_id BIGINT PRIMARY KEY REFERENCES finanzas.mermas(id) ON DELETE CASCADE,
  producto_id BIGINT NOT NULL REFERENCES catalogo.productos(id),
  cantidad INTEGER NOT NULL CHECK (cantidad > 0)
);

CREATE TABLE finanzas.gasto_categorias (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE
);

CREATE TABLE finanzas.gasto_tipos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE
);

CREATE TABLE finanzas.periodicidades (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  nombre TEXT NOT NULL UNIQUE,
  dias_equivalentes NUMERIC(6,2)
);

CREATE TABLE finanzas.gastos (
  id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
  fecha DATE NOT NULL,
  concepto TEXT NOT NULL,
  categoria_id BIGINT NOT NULL REFERENCES finanzas.gasto_categorias(id),
  tipo_gasto_id BIGINT NOT NULL REFERENCES finanzas.gasto_tipos(id),
  periodicidad_id BIGINT NOT NULL REFERENCES finanzas.periodicidades(id),
  metodo_pago_id BIGINT NOT NULL REFERENCES pos.metodos_pago(id),
  monto_mxn NUMERIC(12,2) NOT NULL CHECK (monto_mxn > 0),
  usuario_id BIGINT NOT NULL REFERENCES seguridad.usuarios(id),
  notas TEXT,
  creado_en TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE finanzas.gasto_caja_movimientos (
  gasto_id BIGINT PRIMARY KEY REFERENCES finanzas.gastos(id) ON DELETE CASCADE,
  caja_movimiento_id BIGINT NOT NULL UNIQUE REFERENCES pos.caja_movimientos(id) ON DELETE RESTRICT
);
```

## Tablas añadidas después del diseño inicial

El DDL de las secciones 3 a 5 es el diseño original. **La definición vigente es `0001_01_01_000000_esquema_inicial.php`.** Tablas que no aparecen arriba:

| Tabla | Para qué sirve |
|---|---|
| `catalogo.imagenes`, `catalogo.producto_imagenes` | Galería de fotos por producto |
| `configuracion.secciones`, `configuracion.parametros` | Configuración editable en Admin |
| `pos.orden_contacto_whatsapp` | Datos de entrega y contacto del pedido de WhatsApp |
| `pos.orden_comprobantes_pago` | Comprobantes de pago |
| `pos.whatsapp_conversaciones`, `pos.whatsapp_mensajes` | Chats atendidos por una persona |
| `seguridad.personal_access_tokens`, `seguridad.push_subscriptions` | Sesiones y notificaciones Push |
| `public.cache`, `public.cache_locks`, `public.jobs`, `public.job_batches`, `public.failed_jobs` | Infraestructura de Laravel |

## Índices transaccionales (`v1.23.0`, `TKT-061`)

Índices sin cambios de tablas ni columnas; desde `TKT-067` forman parte de la migración consolidada.

| Índice | Definición |
|---|---|
| `idx_pos_orden_items_orden_id` | `pos.orden_items (orden_id)` |
| `idx_pos_orden_pagos_orden_id` | `pos.orden_pagos (orden_id)` |
| `idx_pos_oim_orden_item_id` | `pos.orden_item_modificadores (orden_item_id)` |
| `idx_pos_ordenes_estado_cobrado_en` | `pos.ordenes (estado_id, cobrado_en DESC) WHERE cobrado_en IS NOT NULL` |
| `idx_inv_movimientos_tipo_creado_en` | `inventario.movimientos (tipo, creado_en DESC)` |

## Migraciones y datos iniciales (desde `v1.12.0`)

- El esquema completo vive en `backend/database/migrations/2027_01_01_000000_esquema_consolidado.php` (`TKT-067`). En una base existente solo aplica los cambios posteriores a `v1.25.1`; una anterior debe pasar primero por `v1.25.1`. Todo cambio posterior va en una migración nueva.
- Tras cambiar el esquema, regenerar `backend/database/schema/columnas-phpstan.sql` (una prueba falla si se desactualiza).
- `DatabaseSeeder` solo llena tablas vacías. Un dato nuevo para una instalación existente se agrega con una migración.
