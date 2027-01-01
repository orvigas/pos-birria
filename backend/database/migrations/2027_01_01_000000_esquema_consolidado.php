<?php

declare(strict_types=1);

use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Única migración de pos-birria (5FN). Consolida las 8 migraciones de v1.25.1.
 * En una base nueva crea el esquema completo; en una existente solo aplica lo añadido después.
 * Lleva nombre nuevo para que se ejecute también donde las anteriores ya figuran como aplicadas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('seguridad.usuarios')) {
            DB::unprepared(<<<'SQL'
CREATE SCHEMA IF NOT EXISTS auditoria;
CREATE SCHEMA IF NOT EXISTS catalogo;
CREATE SCHEMA IF NOT EXISTS configuracion;
CREATE SCHEMA IF NOT EXISTS finanzas;
CREATE SCHEMA IF NOT EXISTS inventario;
CREATE SCHEMA IF NOT EXISTS marketing;
CREATE SCHEMA IF NOT EXISTS meta;
CREATE SCHEMA IF NOT EXISTS pos;
CREATE SCHEMA IF NOT EXISTS recetas;
CREATE SCHEMA IF NOT EXISTS seguridad;
CREATE OR REPLACE FUNCTION auditoria.prevent_audit_log_mutation() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
    BEGIN
        RAISE EXCEPTION 'auditoria.audit_logs es inmutable: no se permite UPDATE ni DELETE';
    END;
    $$;
CREATE TABLE auditoria.audit_logs (
    id bigint NOT NULL,
    correlation_id text NOT NULL,
    usuario_id bigint,
    rol_snapshot text,
    modulo text NOT NULL,
    accion text NOT NULL,
    paso text NOT NULL,
    estado text NOT NULL,
    payload jsonb DEFAULT '{}'::jsonb NOT NULL,
    ip_address inet,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    entidad text,
    entidad_id text,
    valores_anteriores jsonb,
    valores_nuevos jsonb,
    terminal_id bigint,
    user_agent text,
    motivo text,
    CONSTRAINT chk_audit_logs_estado CHECK ((estado = ANY (ARRAY['info'::text, 'ok'::text, 'error'::text, 'denegado'::text])))
);
CREATE SEQUENCE auditoria.audit_logs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE auditoria.audit_logs_id_seq OWNED BY auditoria.audit_logs.id;
CREATE TABLE catalogo.categorias (
    id bigint NOT NULL,
    nombre text NOT NULL,
    orden_display integer DEFAULT 0 NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE catalogo.categorias_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.categorias_id_seq OWNED BY catalogo.categorias.id;
CREATE TABLE catalogo.combo_grupo_opciones (
    combo_grupo_id bigint NOT NULL,
    producto_id bigint NOT NULL,
    precio_extra_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_combo_grupo_opciones_precio CHECK ((precio_extra_mxn >= (0)::numeric))
);
CREATE TABLE catalogo.combo_grupos (
    id bigint NOT NULL,
    combo_producto_id bigint NOT NULL,
    nombre text NOT NULL,
    cantidad_requerida integer NOT NULL,
    orden_display integer DEFAULT 0 NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    precio_incluido_mxn numeric(10,2),
    CONSTRAINT chk_combo_grupos_cantidad CHECK ((cantidad_requerida > 0)),
    CONSTRAINT chk_combo_grupos_precio_incluido CHECK ((precio_incluido_mxn >= (0)::numeric))
);
CREATE SEQUENCE catalogo.combo_grupos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.combo_grupos_id_seq OWNED BY catalogo.combo_grupos.id;
CREATE TABLE catalogo.combo_items (
    combo_producto_id bigint NOT NULL,
    componente_producto_id bigint NOT NULL,
    cantidad integer NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_combo_items_cantidad CHECK ((cantidad > 0)),
    CONSTRAINT chk_combo_items_no_self CHECK ((combo_producto_id <> componente_producto_id))
);
CREATE TABLE catalogo.horario_dias (
    horario_id bigint NOT NULL,
    dia_semana smallint NOT NULL,
    CONSTRAINT chk_horario_dias_dia_semana CHECK (((dia_semana >= 1) AND (dia_semana <= 7)))
);
CREATE TABLE catalogo.horario_excepciones (
    id bigint NOT NULL,
    fecha date NOT NULL,
    tipo character varying(24) NOT NULL,
    hora_inicio time(0) without time zone,
    hora_fin time(0) without time zone,
    motivo_interno character varying(160),
    mensaje_publico text,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT horario_excepciones_horas_check CHECK (((((tipo)::text = 'cerrado'::text) AND (hora_inicio IS NULL) AND (hora_fin IS NULL)) OR (((tipo)::text = 'horario_especial'::text) AND (hora_inicio IS NOT NULL) AND (hora_fin IS NOT NULL)))),
    CONSTRAINT horario_excepciones_tipo_check CHECK (((tipo)::text = ANY (ARRAY[('cerrado'::character varying)::text, ('horario_especial'::character varying)::text])))
);
ALTER TABLE catalogo.horario_excepciones ALTER COLUMN id ADD GENERATED BY DEFAULT AS IDENTITY (
    SEQUENCE NAME catalogo.horario_excepciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);
CREATE TABLE catalogo.horario_menus (
    horario_id bigint NOT NULL,
    menu_id bigint NOT NULL
);
CREATE TABLE catalogo.horarios (
    id bigint NOT NULL,
    nombre text NOT NULL,
    hora_inicio time(0) without time zone NOT NULL,
    hora_fin time(0) without time zone NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE catalogo.horarios_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.horarios_id_seq OWNED BY catalogo.horarios.id;
CREATE TABLE catalogo.imagenes (
    id bigint NOT NULL,
    disco text DEFAULT 'public'::text NOT NULL,
    ruta text NOT NULL,
    nombre_original text,
    mime_type text NOT NULL,
    tamano_bytes integer NOT NULL,
    ancho_px integer,
    alto_px integer,
    texto_alternativo text,
    hash_sha256 character(64),
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_catalogo_imagenes_alto CHECK (((alto_px IS NULL) OR (alto_px > 0))),
    CONSTRAINT chk_catalogo_imagenes_ancho CHECK (((ancho_px IS NULL) OR (ancho_px > 0))),
    CONSTRAINT chk_catalogo_imagenes_disco CHECK ((disco = ANY (ARRAY['public'::text, 'r2'::text]))),
    CONSTRAINT chk_catalogo_imagenes_mime CHECK ((mime_type = ANY (ARRAY['image/jpeg'::text, 'image/png'::text, 'image/webp'::text, 'image/avif'::text]))),
    CONSTRAINT chk_catalogo_imagenes_tamano CHECK ((tamano_bytes > 0))
);
CREATE SEQUENCE catalogo.imagenes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.imagenes_id_seq OWNED BY catalogo.imagenes.id;
CREATE TABLE catalogo.menu_productos (
    menu_id bigint NOT NULL,
    producto_id bigint NOT NULL,
    precio_menu_mxn numeric(12,2),
    orden_display integer DEFAULT 0 NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_menu_productos_precio CHECK (((precio_menu_mxn IS NULL) OR (precio_menu_mxn >= (0)::numeric)))
);
CREATE TABLE catalogo.menus (
    id bigint NOT NULL,
    nombre text NOT NULL,
    descripcion text,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    orden_display integer DEFAULT 0 NOT NULL,
    CONSTRAINT chk_catalogo_menus_orden CHECK ((orden_display >= 0))
);
CREATE SEQUENCE catalogo.menus_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.menus_id_seq OWNED BY catalogo.menus.id;
CREATE TABLE catalogo.modificadores (
    id bigint NOT NULL,
    nombre text NOT NULL,
    precio_extra_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_modificadores_precio CHECK ((precio_extra_mxn >= (0)::numeric))
);
CREATE SEQUENCE catalogo.modificadores_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.modificadores_id_seq OWNED BY catalogo.modificadores.id;
CREATE TABLE catalogo.producto_categorias (
    producto_id bigint NOT NULL,
    categoria_id bigint NOT NULL
);
CREATE TABLE catalogo.producto_imagenes (
    producto_id bigint NOT NULL,
    imagen_id bigint NOT NULL,
    es_principal boolean DEFAULT false NOT NULL,
    orden_display integer DEFAULT 0 NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_catalogo_producto_imagenes_orden CHECK ((orden_display >= 0))
);
CREATE TABLE catalogo.producto_modificadores (
    producto_id bigint NOT NULL,
    modificador_id bigint NOT NULL
);
CREATE TABLE catalogo.producto_sinonimos (
    id bigint NOT NULL,
    producto_id bigint NOT NULL,
    sinonimo character varying(80) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE catalogo.producto_sinonimos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.producto_sinonimos_id_seq OWNED BY catalogo.producto_sinonimos.id;
CREATE TABLE catalogo.productos (
    id bigint NOT NULL,
    sku text,
    codigo_barras text,
    nombre text NOT NULL,
    descripcion text,
    tipo text DEFAULT 'simple'::text NOT NULL,
    precio_base_mxn numeric(12,2) NOT NULL,
    tasa_iva numeric(5,4) DEFAULT '0'::numeric NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    agotado_hoy boolean DEFAULT false NOT NULL,
    agotado_en timestamp(0) with time zone,
    CONSTRAINT chk_productos_precio_base CHECK ((precio_base_mxn >= (0)::numeric)),
    CONSTRAINT chk_productos_tasa_iva CHECK ((tasa_iva >= (0)::numeric)),
    CONSTRAINT chk_productos_tipo CHECK ((tipo = ANY (ARRAY['simple'::text, 'combo'::text, 'especial'::text])))
);
CREATE SEQUENCE catalogo.productos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.productos_id_seq OWNED BY catalogo.productos.id;
CREATE TABLE catalogo.reglas_upsell (
    id bigint NOT NULL,
    producto_origen_id bigint,
    categoria_origen_id bigint,
    producto_sugerido_id bigint NOT NULL,
    mensaje_corto character varying(200) NOT NULL,
    prioridad smallint DEFAULT '10'::smallint NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_reglas_upsell_origen CHECK ((num_nonnulls(producto_origen_id, categoria_origen_id) = 1))
);
CREATE TABLE catalogo.reglas_upsell_exclusiones (
    regla_id bigint NOT NULL,
    producto_id bigint NOT NULL
);
CREATE SEQUENCE catalogo.reglas_upsell_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE catalogo.reglas_upsell_id_seq OWNED BY catalogo.reglas_upsell.id;
CREATE TABLE configuracion.parametros (
    id bigint NOT NULL,
    seccion_id bigint NOT NULL,
    llave character varying(120) NOT NULL,
    etiqueta character varying(150) NOT NULL,
    descripcion text,
    tipo character varying(24) DEFAULT 'string'::character varying NOT NULL,
    valor text,
    valor_default text,
    es_publico boolean DEFAULT false NOT NULL,
    requerido boolean DEFAULT false NOT NULL,
    orden_display integer DEFAULT 0 NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_configuracion_parametros_orden CHECK ((orden_display >= 0)),
    CONSTRAINT chk_configuracion_parametros_tipo CHECK (((tipo)::text = ANY (ARRAY[('string'::character varying)::text, ('text'::character varying)::text, ('integer'::character varying)::text, ('decimal'::character varying)::text, ('boolean'::character varying)::text, ('email'::character varying)::text, ('phone'::character varying)::text, ('url'::character varying)::text, ('json'::character varying)::text])))
);
CREATE SEQUENCE configuracion.parametros_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE configuracion.parametros_id_seq OWNED BY configuracion.parametros.id;
CREATE TABLE configuracion.secciones (
    id bigint NOT NULL,
    codigo character varying(80) NOT NULL,
    nombre character varying(120) NOT NULL,
    descripcion text,
    orden_display integer DEFAULT 0 NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_configuracion_secciones_orden CHECK ((orden_display >= 0))
);
CREATE SEQUENCE configuracion.secciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE configuracion.secciones_id_seq OWNED BY configuracion.secciones.id;
CREATE TABLE finanzas.gasto_caja_movimientos (
    gasto_id bigint NOT NULL,
    caja_movimiento_id bigint NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL
);
CREATE TABLE finanzas.gasto_categorias (
    id bigint NOT NULL,
    nombre text NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    actualizado_en timestamp with time zone DEFAULT now() NOT NULL,
    eliminado_en timestamp with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
ALTER TABLE finanzas.gasto_categorias ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME finanzas.gasto_categorias_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);
CREATE TABLE finanzas.gasto_tipos (
    id bigint NOT NULL,
    nombre text NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    actualizado_en timestamp with time zone DEFAULT now() NOT NULL,
    eliminado_en timestamp with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
ALTER TABLE finanzas.gasto_tipos ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME finanzas.gasto_tipos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);
CREATE TABLE finanzas.gastos (
    id bigint NOT NULL,
    fecha date NOT NULL,
    concepto text NOT NULL,
    categoria_id bigint NOT NULL,
    tipo_gasto_id bigint NOT NULL,
    periodicidad_id bigint NOT NULL,
    metodo_pago_id bigint NOT NULL,
    monto_mxn numeric(12,2) NOT NULL,
    usuario_id bigint NOT NULL,
    notas text,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    actualizado_en timestamp with time zone DEFAULT now() NOT NULL,
    eliminado_en timestamp with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT gastos_monto_mxn_check CHECK ((monto_mxn > (0)::numeric))
);
ALTER TABLE finanzas.gastos ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME finanzas.gastos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);
CREATE TABLE finanzas.merma_insumos (
    merma_id bigint NOT NULL,
    insumo_id bigint NOT NULL,
    cantidad numeric(12,4) NOT NULL,
    unidad_id bigint NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    CONSTRAINT merma_insumos_cantidad_check CHECK ((cantidad > (0)::numeric))
);
CREATE TABLE finanzas.merma_motivos (
    id bigint NOT NULL,
    nombre text NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    actualizado_en timestamp with time zone DEFAULT now() NOT NULL,
    eliminado_en timestamp with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
ALTER TABLE finanzas.merma_motivos ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME finanzas.merma_motivos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);
CREATE TABLE finanzas.merma_productos (
    merma_id bigint NOT NULL,
    producto_id bigint NOT NULL,
    cantidad integer NOT NULL,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    CONSTRAINT merma_productos_cantidad_check CHECK ((cantidad > 0))
);
CREATE TABLE finanzas.mermas (
    id bigint NOT NULL,
    turno_caja_id bigint,
    motivo_id bigint NOT NULL,
    costo_total_mxn numeric(12,2) NOT NULL,
    usuario_id bigint NOT NULL,
    notas text,
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    actualizado_en timestamp with time zone DEFAULT now() NOT NULL,
    CONSTRAINT mermas_costo_total_mxn_check CHECK ((costo_total_mxn >= (0)::numeric))
);
ALTER TABLE finanzas.mermas ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME finanzas.mermas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);
CREATE TABLE finanzas.periodicidades (
    id bigint NOT NULL,
    nombre text NOT NULL,
    dias_equivalentes numeric(6,2),
    creado_en timestamp with time zone DEFAULT now() NOT NULL,
    actualizado_en timestamp with time zone DEFAULT now() NOT NULL,
    eliminado_en timestamp with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
ALTER TABLE finanzas.periodicidades ALTER COLUMN id ADD GENERATED ALWAYS AS IDENTITY (
    SEQUENCE NAME finanzas.periodicidades_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1
);
CREATE TABLE inventario.conversiones_globales (
    unidad_origen_id bigint NOT NULL,
    unidad_destino_id bigint NOT NULL,
    factor numeric(14,6) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_inv_conv_factor CHECK ((factor > (0)::numeric))
);
CREATE TABLE inventario.insumo_categorias (
    id bigint NOT NULL,
    nombre text NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE inventario.insumo_categorias_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE inventario.insumo_categorias_id_seq OWNED BY inventario.insumo_categorias.id;
CREATE TABLE inventario.insumo_presentaciones (
    id bigint NOT NULL,
    insumo_id bigint NOT NULL,
    nombre text NOT NULL,
    unidad_id bigint NOT NULL,
    factor_a_unidad_base numeric(14,6) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_inv_pres_factor CHECK ((factor_a_unidad_base > (0)::numeric))
);
CREATE SEQUENCE inventario.insumo_presentaciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE inventario.insumo_presentaciones_id_seq OWNED BY inventario.insumo_presentaciones.id;
CREATE TABLE inventario.insumo_proveedores (
    insumo_id bigint NOT NULL,
    proveedor_id bigint NOT NULL,
    ultimo_costo_mxn numeric(12,4) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_inv_ip_costo CHECK ((ultimo_costo_mxn >= (0)::numeric))
);
CREATE TABLE inventario.insumos (
    id bigint NOT NULL,
    categoria_id bigint NOT NULL,
    unidad_base_id bigint NOT NULL,
    nombre text NOT NULL,
    porcentaje_merma_estandar numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    costo_unitario_promedio_mxn numeric(12,4) DEFAULT '0'::numeric NOT NULL,
    stock_minimo numeric(12,4) DEFAULT '0'::numeric NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_inv_insumos_costo CHECK ((costo_unitario_promedio_mxn >= (0)::numeric)),
    CONSTRAINT chk_inv_insumos_merma CHECK (((porcentaje_merma_estandar >= (0)::numeric) AND (porcentaje_merma_estandar <= 99.99))),
    CONSTRAINT chk_inv_insumos_stock_min CHECK ((stock_minimo >= (0)::numeric))
);
CREATE SEQUENCE inventario.insumos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE inventario.insumos_id_seq OWNED BY inventario.insumos.id;
CREATE TABLE inventario.movimiento_origen_pos (
    movimiento_id bigint NOT NULL,
    orden_item_id bigint NOT NULL,
    insumo_id bigint NOT NULL,
    tipo_operacion text DEFAULT 'venta'::text NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_inv_mop_tipo CHECK ((tipo_operacion = ANY (ARRAY['venta'::text, 'reverso_cancelacion'::text])))
);
CREATE TABLE inventario.movimientos (
    id bigint NOT NULL,
    insumo_id bigint NOT NULL,
    tipo text NOT NULL,
    cantidad numeric(14,4) NOT NULL,
    costo_unitario_mxn numeric(12,4) DEFAULT '0'::numeric NOT NULL,
    correlation_id text NOT NULL,
    usuario_id bigint,
    notas text,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_inv_mov_cantidad CHECK ((cantidad <> (0)::numeric)),
    CONSTRAINT chk_inv_mov_tipo CHECK ((tipo = ANY (ARRAY['entrada_compra'::text, 'salida_venta_pos'::text, 'reverso_cancelacion_pos'::text, 'salida_merma'::text, 'ajuste'::text])))
);
CREATE SEQUENCE inventario.movimientos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE inventario.movimientos_id_seq OWNED BY inventario.movimientos.id;
CREATE TABLE inventario.proveedores (
    id bigint NOT NULL,
    nombre text NOT NULL,
    telefono text,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE inventario.proveedores_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE inventario.proveedores_id_seq OWNED BY inventario.proveedores.id;
CREATE TABLE inventario.saldos (
    insumo_id bigint NOT NULL,
    cantidad_actual numeric(14,4) DEFAULT '0'::numeric NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE TABLE inventario.unidades_medida (
    id bigint NOT NULL,
    codigo text NOT NULL,
    nombre text NOT NULL,
    tipo text NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_inv_unidades_tipo CHECK ((tipo = ANY (ARRAY['masa'::text, 'volumen'::text, 'pieza'::text])))
);
CREATE SEQUENCE inventario.unidades_medida_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE inventario.unidades_medida_id_seq OWNED BY inventario.unidades_medida.id;
CREATE TABLE marketing.campanas_promocionales (
    id bigint NOT NULL,
    codigo character varying(60) NOT NULL,
    nombre character varying(120) NOT NULL,
    tipo character varying(30) NOT NULL,
    descripcion text,
    producto_regalo_id bigint NOT NULL,
    consumo_minimo_entre_semana_mxn numeric(10,2) DEFAULT 100.00 NOT NULL,
    consumo_minimo_fin_semana_mxn numeric(10,2) DEFAULT 135.00 NOT NULL,
    vigencia_dias_cupon integer DEFAULT 10 NOT NULL,
    tope_canjes integer,
    canjes_realizados integer DEFAULT 0 NOT NULL,
    tope_mensual_por_cliente integer,
    activo boolean DEFAULT true NOT NULL,
    inicia_en timestamp(0) with time zone,
    termina_en timestamp(0) with time zone,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_campanas_promocionales_tipo CHECK (((tipo)::text = ANY (ARRAY[('BIENVENIDA_CLUB'::character varying)::text, ('REFERIDO_AMIGO'::character varying)::text, ('REFERIDO_PREMIO'::character varying)::text, ('DINAMICA_FACEBOOK'::character varying)::text])))
);
CREATE SEQUENCE marketing.campanas_promocionales_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE marketing.campanas_promocionales_id_seq OWNED BY marketing.campanas_promocionales.id;
CREATE TABLE marketing.clientes_club (
    id bigint NOT NULL,
    wa_id character varying(40) NOT NULL,
    nombre character varying(120),
    codigo_referido character varying(24) NOT NULL,
    referido_por_cliente_id bigint,
    opt_in_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE marketing.clientes_club_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE marketing.clientes_club_id_seq OWNED BY marketing.clientes_club.id;
CREATE TABLE marketing.cupones (
    id bigint NOT NULL,
    codigo character varying(32) NOT NULL,
    campana_id bigint NOT NULL,
    cliente_club_id bigint,
    producto_regalo_id bigint NOT NULL,
    orden_id bigint,
    estado character varying(20) DEFAULT 'emitido'::character varying NOT NULL,
    consumo_minimo_mxn numeric(10,2),
    descuento_aplicado_mxn numeric(10,2),
    referido_por_cliente_id bigint,
    expira_en timestamp(0) with time zone,
    reservado_en timestamp(0) with time zone,
    canjeado_en timestamp(0) with time zone,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_cupones_estado CHECK (((estado)::text = ANY (ARRAY[('emitido'::character varying)::text, ('reservado'::character varying)::text, ('canjeado'::character varying)::text, ('expirado'::character varying)::text, ('anulado'::character varying)::text])))
);
CREATE SEQUENCE marketing.cupones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE marketing.cupones_id_seq OWNED BY marketing.cupones.id;
CREATE TABLE meta.publicaciones_facebook (
    id bigint NOT NULL,
    producto_id bigint,
    usuario_id bigint,
    mensaje text NOT NULL,
    imagen_url character varying(1000),
    estado character varying(24) DEFAULT 'pendiente'::character varying NOT NULL,
    programado_para timestamp(0) with time zone,
    fb_post_id character varying(120),
    permalink_url character varying(1000),
    con_imagen boolean DEFAULT false NOT NULL,
    error_mensaje character varying(500),
    publicado_en timestamp(0) with time zone,
    created_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    updated_at timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_publicaciones_facebook_estado CHECK (((estado)::text = ANY (ARRAY[('pendiente'::character varying)::text, ('programada'::character varying)::text, ('publicada'::character varying)::text, ('error'::character varying)::text])))
);
CREATE SEQUENCE meta.publicaciones_facebook_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE meta.publicaciones_facebook_id_seq OWNED BY meta.publicaciones_facebook.id;
CREATE TABLE pos.caja_movimientos (
    id bigint NOT NULL,
    turno_caja_id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    tipo text NOT NULL,
    concepto text NOT NULL,
    monto_mxn numeric(12,2) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_caja_movimientos_monto CHECK ((monto_mxn > (0)::numeric)),
    CONSTRAINT chk_pos_caja_movimientos_tipo CHECK ((tipo = ANY (ARRAY['entrada'::text, 'retiro'::text])))
);
CREATE SEQUENCE pos.caja_movimientos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.caja_movimientos_id_seq OWNED BY pos.caja_movimientos.id;
CREATE TABLE pos.canales_venta (
    id bigint NOT NULL,
    codigo text NOT NULL,
    nombre text NOT NULL,
    requiere_mesa boolean DEFAULT false NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE pos.canales_venta_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.canales_venta_id_seq OWNED BY pos.canales_venta.id;
CREATE TABLE pos.estados_orden (
    id bigint NOT NULL,
    codigo text NOT NULL,
    nombre text NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE pos.estados_orden_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.estados_orden_id_seq OWNED BY pos.estados_orden.id;
CREATE TABLE pos.mesas (
    id bigint NOT NULL,
    codigo text NOT NULL,
    nombre text NOT NULL,
    capacidad integer,
    activa boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_pos_mesas_capacidad CHECK (((capacidad IS NULL) OR (capacidad > 0)))
);
CREATE SEQUENCE pos.mesas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.mesas_id_seq OWNED BY pos.mesas.id;
CREATE TABLE pos.metodos_pago (
    id bigint NOT NULL,
    codigo text NOT NULL,
    nombre text NOT NULL,
    requiere_referencia boolean DEFAULT false NOT NULL,
    es_efectivo boolean DEFAULT false NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE pos.metodos_pago_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.metodos_pago_id_seq OWNED BY pos.metodos_pago.id;
CREATE TABLE pos.motivos_cancelacion (
    id bigint NOT NULL,
    nombre text NOT NULL,
    reingresa_stock_default boolean DEFAULT false NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE pos.motivos_cancelacion_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.motivos_cancelacion_id_seq OWNED BY pos.motivos_cancelacion.id;
CREATE TABLE pos.orden_cancelaciones (
    id bigint NOT NULL,
    orden_id bigint NOT NULL,
    motivo_id bigint NOT NULL,
    solicitado_por_id bigint NOT NULL,
    autorizado_por_id bigint NOT NULL,
    reingresa_stock boolean DEFAULT false NOT NULL,
    detalle text,
    cancelado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE pos.orden_cancelaciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.orden_cancelaciones_id_seq OWNED BY pos.orden_cancelaciones.id;
CREATE TABLE pos.orden_comprobantes_pago (
    id bigint NOT NULL,
    orden_id bigint NOT NULL,
    disco character varying(20) DEFAULT 'local'::character varying NOT NULL,
    ruta character varying(255) NOT NULL,
    mime_type character varying(80) NOT NULL,
    tamano_bytes integer NOT NULL,
    hash_sha256 character(64) NOT NULL,
    wa_media_id character varying(120),
    estado character varying(20) DEFAULT 'pendiente'::character varying NOT NULL,
    validado_por_id bigint,
    validado_en timestamp(0) with time zone,
    motivo_rechazo text,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_comprobantes_disco CHECK (((disco)::text = ANY (ARRAY[('local'::character varying)::text, ('s3'::character varying)::text]))),
    CONSTRAINT chk_pos_comprobantes_estado CHECK (((estado)::text = ANY (ARRAY[('pendiente'::character varying)::text, ('aprobado'::character varying)::text, ('rechazado'::character varying)::text]))),
    CONSTRAINT chk_pos_comprobantes_mime CHECK (((mime_type)::text = ANY (ARRAY[('image/jpeg'::character varying)::text, ('image/png'::character varying)::text, ('image/webp'::character varying)::text, ('application/pdf'::character varying)::text]))),
    CONSTRAINT chk_pos_comprobantes_tamano CHECK ((tamano_bytes > 0))
);
CREATE SEQUENCE pos.orden_comprobantes_pago_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.orden_comprobantes_pago_id_seq OWNED BY pos.orden_comprobantes_pago.id;
CREATE TABLE pos.orden_contacto_whatsapp (
    orden_id bigint NOT NULL,
    wa_id character varying(40) NOT NULL,
    nombre_perfil character varying(120),
    tipo_entrega character varying(20) NOT NULL,
    referencia_pago_esperada character varying(40) NOT NULL,
    tiempo_estimado_min integer,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    direccion_entrega text,
    referencias_domicilio character varying(240),
    maps_url text,
    distancia_km numeric(6,2),
    latitud numeric(10,7),
    longitud numeric(10,7),
    CONSTRAINT chk_pos_contacto_wa_entrega CHECK (((tipo_entrega)::text = ANY (ARRAY[('RECOGER'::character varying)::text, ('DOMICILIO'::character varying)::text, ('COMER_AQUI'::character varying)::text]))),
    CONSTRAINT chk_pos_contacto_wa_tiempo CHECK (((tiempo_estimado_min IS NULL) OR (tiempo_estimado_min > 0)))
);
CREATE TABLE pos.orden_item_cancelaciones (
    id bigint NOT NULL,
    orden_item_id bigint NOT NULL,
    motivo_id bigint NOT NULL,
    solicitado_por_id bigint NOT NULL,
    autorizado_por_id bigint NOT NULL,
    reingresa_stock boolean DEFAULT false NOT NULL,
    detalle text,
    cancelado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE pos.orden_item_cancelaciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.orden_item_cancelaciones_id_seq OWNED BY pos.orden_item_cancelaciones.id;
CREATE TABLE pos.orden_item_componentes (
    id bigint NOT NULL,
    orden_item_id bigint NOT NULL,
    componente_producto_id bigint NOT NULL,
    nombre_snapshot text NOT NULL,
    cantidad integer NOT NULL,
    precio_extra_total_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_oic_cantidad CHECK ((cantidad > 0)),
    CONSTRAINT chk_pos_oic_precio CHECK ((precio_extra_total_mxn >= (0)::numeric))
);
CREATE SEQUENCE pos.orden_item_componentes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.orden_item_componentes_id_seq OWNED BY pos.orden_item_componentes.id;
CREATE TABLE pos.orden_item_modificadores (
    id bigint NOT NULL,
    orden_item_id bigint NOT NULL,
    modificador_id bigint NOT NULL,
    nombre_snapshot text NOT NULL,
    precio_extra_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_oim_precio CHECK ((precio_extra_mxn >= (0)::numeric))
);
CREATE SEQUENCE pos.orden_item_modificadores_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.orden_item_modificadores_id_seq OWNED BY pos.orden_item_modificadores.id;
CREATE TABLE pos.orden_items (
    id bigint NOT NULL,
    orden_id bigint NOT NULL,
    producto_id bigint NOT NULL,
    menu_id bigint,
    nombre_snapshot text NOT NULL,
    cantidad integer NOT NULL,
    precio_unitario_mxn numeric(12,2) NOT NULL,
    tasa_iva_snapshot numeric(5,4) DEFAULT '0'::numeric NOT NULL,
    estado text DEFAULT 'activo'::text NOT NULL,
    notas text,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    subtotal_mxn numeric(12,2) GENERATED ALWAYS AS (((cantidad)::numeric * precio_unitario_mxn)) STORED,
    CONSTRAINT chk_pos_orden_items_cantidad CHECK ((cantidad > 0)),
    CONSTRAINT chk_pos_orden_items_estado CHECK ((estado = ANY (ARRAY['activo'::text, 'cancelado'::text]))),
    CONSTRAINT chk_pos_orden_items_precio CHECK ((precio_unitario_mxn >= (0)::numeric))
);
CREATE SEQUENCE pos.orden_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.orden_items_id_seq OWNED BY pos.orden_items.id;
CREATE TABLE pos.orden_pagos (
    id bigint NOT NULL,
    orden_id bigint NOT NULL,
    metodo_pago_id bigint NOT NULL,
    monto_mxn numeric(12,2) NOT NULL,
    monto_recibido_mxn numeric(12,2) NOT NULL,
    propina_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    referencia text,
    usuario_id bigint NOT NULL,
    pagado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    cambio_mxn numeric(12,2) GENERATED ALWAYS AS ((monto_recibido_mxn - monto_mxn)) STORED,
    CONSTRAINT chk_pos_orden_pagos_montos CHECK (((monto_mxn > (0)::numeric) AND (monto_recibido_mxn >= monto_mxn) AND (propina_mxn >= (0)::numeric)))
);
CREATE SEQUENCE pos.orden_pagos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.orden_pagos_id_seq OWNED BY pos.orden_pagos.id;
CREATE TABLE pos.orden_repartos (
    orden_id bigint NOT NULL,
    repartidor_usuario_id bigint,
    tomado_en timestamp(0) with time zone,
    entregado_en timestamp(0) with time zone,
    asignado_por_usuario_id bigint,
    asignado_en timestamp(0) with time zone,
    sugerido_repartidor_id bigint,
    sugerido_expira_en timestamp(0) with time zone,
    eta_min_minutos smallint,
    eta_max_minutos smallint,
    eta_estimada_en timestamp(0) with time zone,
    distancia_km_snapshot numeric(6,2),
    ruta_token uuid
);
CREATE TABLE pos.ordenes (
    id bigint NOT NULL,
    client_uuid uuid NOT NULL,
    folio text NOT NULL,
    turno_caja_id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    canal_venta_id bigint NOT NULL,
    mesa_id bigint,
    referencia_cliente text,
    estado_id bigint NOT NULL,
    subtotal_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    impuestos_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    descuento_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    total_mxn numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    notas text,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    cobrado_en timestamp(0) with time zone,
    estado_operativo character varying(24) DEFAULT 'en_cocina'::character varying NOT NULL,
    expira_en timestamp(0) with time zone,
    CONSTRAINT chk_pos_ordenes_estado_operativo CHECK (((estado_operativo)::text = ANY (ARRAY[('pendiente_validacion'::character varying)::text, ('en_cocina'::character varying)::text, ('lista'::character varying)::text, ('en_reparto'::character varying)::text, ('entregada'::character varying)::text, ('cancelada'::character varying)::text]))),
    CONSTRAINT chk_pos_ordenes_montos CHECK (((subtotal_mxn >= (0)::numeric) AND (impuestos_mxn >= (0)::numeric) AND (descuento_mxn >= (0)::numeric) AND (total_mxn >= (0)::numeric)))
);
CREATE SEQUENCE pos.ordenes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.ordenes_id_seq OWNED BY pos.ordenes.id;
CREATE TABLE pos.outbox_events (
    id bigint NOT NULL,
    event_type text NOT NULL,
    aggregate_id bigint NOT NULL,
    correlation_id text NOT NULL,
    payload jsonb NOT NULL,
    procesado_en timestamp(0) with time zone,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE pos.outbox_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.outbox_events_id_seq OWNED BY pos.outbox_events.id;
CREATE TABLE pos.repartidor_estados (
    usuario_id bigint NOT NULL,
    estado character varying(20) DEFAULT 'DISPONIBLE'::character varying NOT NULL,
    disponible_desde timestamp(0) with time zone,
    ultima_entrega_en timestamp(0) with time zone,
    tracking_token uuid,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_repartidor_estados_estado CHECK (((estado)::text = ANY (ARRAY[('DISPONIBLE'::character varying)::text, ('EN_RUTA'::character varying)::text, ('EN_PAUSA'::character varying)::text, ('FUERA_TURNO'::character varying)::text])))
);
CREATE TABLE pos.reparto_ubicaciones (
    id bigint NOT NULL,
    orden_id bigint,
    repartidor_usuario_id bigint NOT NULL,
    latitud numeric(10,7) NOT NULL,
    longitud numeric(10,7) NOT NULL,
    precision_m numeric(7,2),
    velocidad_mps numeric(6,2),
    registrado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE pos.reparto_ubicaciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.reparto_ubicaciones_id_seq OWNED BY pos.reparto_ubicaciones.id;
CREATE TABLE pos.turno_cierres_anticipados (
    turno_caja_id bigint NOT NULL,
    fecha_operativa date NOT NULL,
    motivo character varying(32) NOT NULL,
    mensaje_publico text NOT NULL,
    creado_por_id bigint,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT turno_cierres_anticipados_motivo_check CHECK (((motivo)::text = ANY (ARRAY[('sin_producto'::character varying)::text, ('cierre_temprano'::character varying)::text, ('otro'::character varying)::text])))
);
CREATE TABLE pos.turnos_caja (
    id bigint NOT NULL,
    terminal_id bigint NOT NULL,
    usuario_apertura_id bigint NOT NULL,
    usuario_cierre_id bigint,
    horario_id bigint NOT NULL,
    fondo_inicial_mxn numeric(12,2) NOT NULL,
    efectivo_contado_cierre_mxn numeric(12,2),
    estado text DEFAULT 'abierto'::text NOT NULL,
    abierto_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    cerrado_en timestamp(0) with time zone,
    notas text,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_turnos_caja_cierre CHECK (((efectivo_contado_cierre_mxn IS NULL) OR (efectivo_contado_cierre_mxn >= (0)::numeric))),
    CONSTRAINT chk_pos_turnos_caja_estado CHECK ((estado = ANY (ARRAY['abierto'::text, 'cerrado'::text, 'bloqueado'::text]))),
    CONSTRAINT chk_pos_turnos_caja_fondo CHECK ((fondo_inicial_mxn >= (0)::numeric))
);
CREATE SEQUENCE pos.turnos_caja_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.turnos_caja_id_seq OWNED BY pos.turnos_caja.id;
CREATE TABLE pos.whatsapp_conversaciones (
    id bigint NOT NULL,
    wa_id character varying(40) NOT NULL,
    nombre_perfil character varying(120),
    turno_caja_id bigint,
    orden_id bigint,
    estado character varying(24) DEFAULT 'abierta_handoff'::character varying NOT NULL,
    motivo_handoff character varying(32) NOT NULL,
    prioridad smallint DEFAULT '1'::smallint NOT NULL,
    resumen_contexto text,
    asignado_a_id bigint,
    ultimo_mensaje_entrante_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    derivado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    atendido_en timestamp(0) with time zone,
    resuelto_en timestamp(0) with time zone,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_wa_conv_estado CHECK (((estado)::text = ANY (ARRAY[('abierta_handoff'::character varying)::text, ('en_atencion'::character varying)::text, ('resuelta'::character varying)::text]))),
    CONSTRAINT chk_pos_wa_conv_motivo CHECK (((motivo_handoff)::text = ANY (ARRAY[('solicitud_cliente'::character varying)::text, ('queja_reclamo'::character varying)::text, ('no_entendido_repetido'::character varying)::text, ('pago_problema'::character varying)::text, ('manual'::character varying)::text]))),
    CONSTRAINT chk_pos_wa_conv_prioridad CHECK ((prioridad = ANY (ARRAY[1, 2])))
);
CREATE SEQUENCE pos.whatsapp_conversaciones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.whatsapp_conversaciones_id_seq OWNED BY pos.whatsapp_conversaciones.id;
CREATE TABLE pos.whatsapp_mensajes (
    id bigint NOT NULL,
    conversacion_id bigint NOT NULL,
    direccion character varying(20) NOT NULL,
    tipo character varying(20) DEFAULT 'text'::character varying NOT NULL,
    wamid character varying(120),
    usuario_id bigint,
    contenido text NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_wa_msg_direccion CHECK (((direccion)::text = ANY (ARRAY[('entrante'::character varying)::text, ('saliente_bot'::character varying)::text, ('saliente_humano'::character varying)::text]))),
    CONSTRAINT chk_pos_wa_msg_tipo CHECK (((tipo)::text = ANY (ARRAY[('text'::character varying)::text, ('interactive'::character varying)::text, ('location'::character varying)::text, ('media'::character varying)::text, ('system'::character varying)::text])))
);
CREATE SEQUENCE pos.whatsapp_mensajes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.whatsapp_mensajes_id_seq OWNED BY pos.whatsapp_mensajes.id;
CREATE TABLE pos.whatsapp_upsell_eventos (
    id bigint NOT NULL,
    draft_uuid uuid NOT NULL,
    regla_id bigint NOT NULL,
    producto_id bigint NOT NULL,
    precio_mxn numeric(12,2) NOT NULL,
    respuesta character varying(12) DEFAULT 'ofrecida'::character varying NOT NULL,
    orden_id bigint,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_pos_wa_upsell_respuesta CHECK (((respuesta)::text = ANY (ARRAY[('ofrecida'::character varying)::text, ('aceptada'::character varying)::text, ('rechazada'::character varying)::text])))
);
CREATE SEQUENCE pos.whatsapp_upsell_eventos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE pos.whatsapp_upsell_eventos_id_seq OWNED BY pos.whatsapp_upsell_eventos.id;
CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);
CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);
CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection character varying(255) NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;
CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);
CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);
CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;
CREATE TABLE recetas.modificador_insumos (
    modificador_id bigint NOT NULL,
    insumo_id bigint NOT NULL,
    cantidad_base numeric(12,4) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_rec_mod_cantidad CHECK ((cantidad_base > (0)::numeric))
);
CREATE TABLE recetas.receta_empaque_canal (
    producto_id bigint NOT NULL,
    canal_venta_id bigint NOT NULL,
    insumo_id bigint NOT NULL,
    cantidad_base numeric(12,4) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_rec_empaque_cantidad CHECK ((cantidad_base > (0)::numeric))
);
CREATE TABLE recetas.receta_items (
    receta_id bigint NOT NULL,
    insumo_id bigint NOT NULL,
    cantidad_base numeric(12,4) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT chk_rec_items_cantidad CHECK ((cantidad_base > (0)::numeric))
);
CREATE TABLE recetas.recetas (
    id bigint NOT NULL,
    producto_id bigint NOT NULL,
    rendimiento_porciones numeric(10,4) DEFAULT '1'::numeric NOT NULL,
    activa boolean DEFAULT true NOT NULL,
    notas text,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint,
    CONSTRAINT chk_rec_rendimiento CHECK ((rendimiento_porciones > (0)::numeric))
);
CREATE SEQUENCE recetas.recetas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE recetas.recetas_id_seq OWNED BY recetas.recetas.id;
CREATE TABLE seguridad.model_has_permissions (
    permission_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL
);
CREATE TABLE seguridad.model_has_roles (
    role_id bigint NOT NULL,
    model_type character varying(255) NOT NULL,
    model_id bigint NOT NULL
);
CREATE TABLE seguridad.permissions (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE seguridad.permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE seguridad.permissions_id_seq OWNED BY seguridad.permissions.id;
CREATE TABLE seguridad.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE seguridad.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE seguridad.personal_access_tokens_id_seq OWNED BY seguridad.personal_access_tokens.id;
CREATE TABLE seguridad.push_subscriptions (
    id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    terminal_id bigint,
    endpoint character varying(512) NOT NULL,
    p256dh character varying(255) NOT NULL,
    auth character varying(255) NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);
CREATE SEQUENCE seguridad.push_subscriptions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE seguridad.push_subscriptions_id_seq OWNED BY seguridad.push_subscriptions.id;
CREATE TABLE seguridad.role_has_permissions (
    permission_id bigint NOT NULL,
    role_id bigint NOT NULL
);
CREATE TABLE seguridad.roles (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    guard_name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);
CREATE SEQUENCE seguridad.roles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE seguridad.roles_id_seq OWNED BY seguridad.roles.id;
CREATE TABLE seguridad.terminales (
    id bigint NOT NULL,
    codigo text NOT NULL,
    nombre text NOT NULL,
    activa boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE seguridad.terminales_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE seguridad.terminales_id_seq OWNED BY seguridad.terminales.id;
CREATE TABLE seguridad.usuarios (
    id bigint NOT NULL,
    nombre text NOT NULL,
    email text NOT NULL,
    password_hash text NOT NULL,
    pin_hash text,
    activo boolean DEFAULT true NOT NULL,
    creado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    eliminado_en timestamp(0) with time zone,
    creado_por_id bigint,
    actualizado_por_id bigint,
    eliminado_por_id bigint
);
CREATE SEQUENCE seguridad.usuarios_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;
ALTER SEQUENCE seguridad.usuarios_id_seq OWNED BY seguridad.usuarios.id;
ALTER TABLE ONLY auditoria.audit_logs ALTER COLUMN id SET DEFAULT nextval('auditoria.audit_logs_id_seq'::regclass);
ALTER TABLE ONLY catalogo.categorias ALTER COLUMN id SET DEFAULT nextval('catalogo.categorias_id_seq'::regclass);
ALTER TABLE ONLY catalogo.combo_grupos ALTER COLUMN id SET DEFAULT nextval('catalogo.combo_grupos_id_seq'::regclass);
ALTER TABLE ONLY catalogo.horarios ALTER COLUMN id SET DEFAULT nextval('catalogo.horarios_id_seq'::regclass);
ALTER TABLE ONLY catalogo.imagenes ALTER COLUMN id SET DEFAULT nextval('catalogo.imagenes_id_seq'::regclass);
ALTER TABLE ONLY catalogo.menus ALTER COLUMN id SET DEFAULT nextval('catalogo.menus_id_seq'::regclass);
ALTER TABLE ONLY catalogo.modificadores ALTER COLUMN id SET DEFAULT nextval('catalogo.modificadores_id_seq'::regclass);
ALTER TABLE ONLY catalogo.producto_sinonimos ALTER COLUMN id SET DEFAULT nextval('catalogo.producto_sinonimos_id_seq'::regclass);
ALTER TABLE ONLY catalogo.productos ALTER COLUMN id SET DEFAULT nextval('catalogo.productos_id_seq'::regclass);
ALTER TABLE ONLY catalogo.reglas_upsell ALTER COLUMN id SET DEFAULT nextval('catalogo.reglas_upsell_id_seq'::regclass);
ALTER TABLE ONLY configuracion.parametros ALTER COLUMN id SET DEFAULT nextval('configuracion.parametros_id_seq'::regclass);
ALTER TABLE ONLY configuracion.secciones ALTER COLUMN id SET DEFAULT nextval('configuracion.secciones_id_seq'::regclass);
ALTER TABLE ONLY inventario.insumo_categorias ALTER COLUMN id SET DEFAULT nextval('inventario.insumo_categorias_id_seq'::regclass);
ALTER TABLE ONLY inventario.insumo_presentaciones ALTER COLUMN id SET DEFAULT nextval('inventario.insumo_presentaciones_id_seq'::regclass);
ALTER TABLE ONLY inventario.insumos ALTER COLUMN id SET DEFAULT nextval('inventario.insumos_id_seq'::regclass);
ALTER TABLE ONLY inventario.movimientos ALTER COLUMN id SET DEFAULT nextval('inventario.movimientos_id_seq'::regclass);
ALTER TABLE ONLY inventario.proveedores ALTER COLUMN id SET DEFAULT nextval('inventario.proveedores_id_seq'::regclass);
ALTER TABLE ONLY inventario.unidades_medida ALTER COLUMN id SET DEFAULT nextval('inventario.unidades_medida_id_seq'::regclass);
ALTER TABLE ONLY marketing.campanas_promocionales ALTER COLUMN id SET DEFAULT nextval('marketing.campanas_promocionales_id_seq'::regclass);
ALTER TABLE ONLY marketing.clientes_club ALTER COLUMN id SET DEFAULT nextval('marketing.clientes_club_id_seq'::regclass);
ALTER TABLE ONLY marketing.cupones ALTER COLUMN id SET DEFAULT nextval('marketing.cupones_id_seq'::regclass);
ALTER TABLE ONLY meta.publicaciones_facebook ALTER COLUMN id SET DEFAULT nextval('meta.publicaciones_facebook_id_seq'::regclass);
ALTER TABLE ONLY pos.caja_movimientos ALTER COLUMN id SET DEFAULT nextval('pos.caja_movimientos_id_seq'::regclass);
ALTER TABLE ONLY pos.canales_venta ALTER COLUMN id SET DEFAULT nextval('pos.canales_venta_id_seq'::regclass);
ALTER TABLE ONLY pos.estados_orden ALTER COLUMN id SET DEFAULT nextval('pos.estados_orden_id_seq'::regclass);
ALTER TABLE ONLY pos.mesas ALTER COLUMN id SET DEFAULT nextval('pos.mesas_id_seq'::regclass);
ALTER TABLE ONLY pos.metodos_pago ALTER COLUMN id SET DEFAULT nextval('pos.metodos_pago_id_seq'::regclass);
ALTER TABLE ONLY pos.motivos_cancelacion ALTER COLUMN id SET DEFAULT nextval('pos.motivos_cancelacion_id_seq'::regclass);
ALTER TABLE ONLY pos.orden_cancelaciones ALTER COLUMN id SET DEFAULT nextval('pos.orden_cancelaciones_id_seq'::regclass);
ALTER TABLE ONLY pos.orden_comprobantes_pago ALTER COLUMN id SET DEFAULT nextval('pos.orden_comprobantes_pago_id_seq'::regclass);
ALTER TABLE ONLY pos.orden_item_cancelaciones ALTER COLUMN id SET DEFAULT nextval('pos.orden_item_cancelaciones_id_seq'::regclass);
ALTER TABLE ONLY pos.orden_item_componentes ALTER COLUMN id SET DEFAULT nextval('pos.orden_item_componentes_id_seq'::regclass);
ALTER TABLE ONLY pos.orden_item_modificadores ALTER COLUMN id SET DEFAULT nextval('pos.orden_item_modificadores_id_seq'::regclass);
ALTER TABLE ONLY pos.orden_items ALTER COLUMN id SET DEFAULT nextval('pos.orden_items_id_seq'::regclass);
ALTER TABLE ONLY pos.orden_pagos ALTER COLUMN id SET DEFAULT nextval('pos.orden_pagos_id_seq'::regclass);
ALTER TABLE ONLY pos.ordenes ALTER COLUMN id SET DEFAULT nextval('pos.ordenes_id_seq'::regclass);
ALTER TABLE ONLY pos.outbox_events ALTER COLUMN id SET DEFAULT nextval('pos.outbox_events_id_seq'::regclass);
ALTER TABLE ONLY pos.reparto_ubicaciones ALTER COLUMN id SET DEFAULT nextval('pos.reparto_ubicaciones_id_seq'::regclass);
ALTER TABLE ONLY pos.turnos_caja ALTER COLUMN id SET DEFAULT nextval('pos.turnos_caja_id_seq'::regclass);
ALTER TABLE ONLY pos.whatsapp_conversaciones ALTER COLUMN id SET DEFAULT nextval('pos.whatsapp_conversaciones_id_seq'::regclass);
ALTER TABLE ONLY pos.whatsapp_mensajes ALTER COLUMN id SET DEFAULT nextval('pos.whatsapp_mensajes_id_seq'::regclass);
ALTER TABLE ONLY pos.whatsapp_upsell_eventos ALTER COLUMN id SET DEFAULT nextval('pos.whatsapp_upsell_eventos_id_seq'::regclass);
ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);
ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);
ALTER TABLE ONLY recetas.recetas ALTER COLUMN id SET DEFAULT nextval('recetas.recetas_id_seq'::regclass);
ALTER TABLE ONLY seguridad.permissions ALTER COLUMN id SET DEFAULT nextval('seguridad.permissions_id_seq'::regclass);
ALTER TABLE ONLY seguridad.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('seguridad.personal_access_tokens_id_seq'::regclass);
ALTER TABLE ONLY seguridad.push_subscriptions ALTER COLUMN id SET DEFAULT nextval('seguridad.push_subscriptions_id_seq'::regclass);
ALTER TABLE ONLY seguridad.roles ALTER COLUMN id SET DEFAULT nextval('seguridad.roles_id_seq'::regclass);
ALTER TABLE ONLY seguridad.terminales ALTER COLUMN id SET DEFAULT nextval('seguridad.terminales_id_seq'::regclass);
ALTER TABLE ONLY seguridad.usuarios ALTER COLUMN id SET DEFAULT nextval('seguridad.usuarios_id_seq'::regclass);
ALTER TABLE ONLY auditoria.audit_logs
    ADD CONSTRAINT audit_logs_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.combo_grupos
    ADD CONSTRAINT catalogo_combo_grupos_combo_nombre_unique UNIQUE (combo_producto_id, nombre);
ALTER TABLE ONLY catalogo.categorias
    ADD CONSTRAINT categorias_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.combo_grupo_opciones
    ADD CONSTRAINT combo_grupo_opciones_pkey PRIMARY KEY (combo_grupo_id, producto_id);
ALTER TABLE ONLY catalogo.combo_grupos
    ADD CONSTRAINT combo_grupos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.combo_items
    ADD CONSTRAINT combo_items_pkey PRIMARY KEY (combo_producto_id, componente_producto_id);
ALTER TABLE ONLY catalogo.horario_dias
    ADD CONSTRAINT horario_dias_pkey PRIMARY KEY (horario_id, dia_semana);
ALTER TABLE ONLY catalogo.horario_excepciones
    ADD CONSTRAINT horario_excepciones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.horario_menus
    ADD CONSTRAINT horario_menus_pkey PRIMARY KEY (horario_id, menu_id);
ALTER TABLE ONLY catalogo.horarios
    ADD CONSTRAINT horarios_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.imagenes
    ADD CONSTRAINT imagenes_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.menu_productos
    ADD CONSTRAINT menu_productos_pkey PRIMARY KEY (menu_id, producto_id);
ALTER TABLE ONLY catalogo.menus
    ADD CONSTRAINT menus_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.modificadores
    ADD CONSTRAINT modificadores_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.producto_categorias
    ADD CONSTRAINT producto_categorias_pkey PRIMARY KEY (producto_id, categoria_id);
ALTER TABLE ONLY catalogo.producto_imagenes
    ADD CONSTRAINT producto_imagenes_pkey PRIMARY KEY (producto_id, imagen_id);
ALTER TABLE ONLY catalogo.producto_modificadores
    ADD CONSTRAINT producto_modificadores_pkey PRIMARY KEY (producto_id, modificador_id);
ALTER TABLE ONLY catalogo.producto_sinonimos
    ADD CONSTRAINT producto_sinonimos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.productos
    ADD CONSTRAINT productos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY catalogo.reglas_upsell_exclusiones
    ADD CONSTRAINT reglas_upsell_exclusiones_pkey PRIMARY KEY (regla_id, producto_id);
ALTER TABLE ONLY catalogo.reglas_upsell
    ADD CONSTRAINT reglas_upsell_pkey PRIMARY KEY (id);
ALTER TABLE ONLY configuracion.parametros
    ADD CONSTRAINT parametros_pkey PRIMARY KEY (id);
ALTER TABLE ONLY configuracion.secciones
    ADD CONSTRAINT secciones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY finanzas.gasto_caja_movimientos
    ADD CONSTRAINT gasto_caja_movimientos_caja_movimiento_id_key UNIQUE (caja_movimiento_id);
ALTER TABLE ONLY finanzas.gasto_caja_movimientos
    ADD CONSTRAINT gasto_caja_movimientos_pkey PRIMARY KEY (gasto_id);
ALTER TABLE ONLY finanzas.gasto_categorias
    ADD CONSTRAINT gasto_categorias_pkey PRIMARY KEY (id);
ALTER TABLE ONLY finanzas.gasto_tipos
    ADD CONSTRAINT gasto_tipos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY finanzas.merma_insumos
    ADD CONSTRAINT merma_insumos_pkey PRIMARY KEY (merma_id);
ALTER TABLE ONLY finanzas.merma_motivos
    ADD CONSTRAINT merma_motivos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY finanzas.merma_productos
    ADD CONSTRAINT merma_productos_pkey PRIMARY KEY (merma_id);
ALTER TABLE ONLY finanzas.mermas
    ADD CONSTRAINT mermas_pkey PRIMARY KEY (id);
ALTER TABLE ONLY finanzas.periodicidades
    ADD CONSTRAINT periodicidades_pkey PRIMARY KEY (id);
ALTER TABLE ONLY inventario.conversiones_globales
    ADD CONSTRAINT conversiones_globales_pkey PRIMARY KEY (unidad_origen_id, unidad_destino_id);
ALTER TABLE ONLY inventario.insumo_categorias
    ADD CONSTRAINT insumo_categorias_pkey PRIMARY KEY (id);
ALTER TABLE ONLY inventario.insumo_presentaciones
    ADD CONSTRAINT insumo_presentaciones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY inventario.insumo_proveedores
    ADD CONSTRAINT insumo_proveedores_pkey PRIMARY KEY (insumo_id, proveedor_id);
ALTER TABLE ONLY inventario.insumos
    ADD CONSTRAINT insumos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY inventario.movimiento_origen_pos
    ADD CONSTRAINT inv_mop_idempotencia_unique UNIQUE (orden_item_id, insumo_id, tipo_operacion);
ALTER TABLE ONLY inventario.movimiento_origen_pos
    ADD CONSTRAINT movimiento_origen_pos_pkey PRIMARY KEY (movimiento_id);
ALTER TABLE ONLY inventario.movimientos
    ADD CONSTRAINT movimientos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY inventario.proveedores
    ADD CONSTRAINT proveedores_pkey PRIMARY KEY (id);
ALTER TABLE ONLY inventario.saldos
    ADD CONSTRAINT saldos_pkey PRIMARY KEY (insumo_id);
ALTER TABLE ONLY inventario.unidades_medida
    ADD CONSTRAINT unidades_medida_pkey PRIMARY KEY (id);
ALTER TABLE ONLY marketing.campanas_promocionales
    ADD CONSTRAINT campanas_promocionales_codigo_key UNIQUE (codigo);
ALTER TABLE ONLY marketing.campanas_promocionales
    ADD CONSTRAINT campanas_promocionales_pkey PRIMARY KEY (id);
ALTER TABLE ONLY marketing.clientes_club
    ADD CONSTRAINT clientes_club_codigo_referido_key UNIQUE (codigo_referido);
ALTER TABLE ONLY marketing.clientes_club
    ADD CONSTRAINT clientes_club_pkey PRIMARY KEY (id);
ALTER TABLE ONLY marketing.clientes_club
    ADD CONSTRAINT clientes_club_wa_id_key UNIQUE (wa_id);
ALTER TABLE ONLY marketing.cupones
    ADD CONSTRAINT cupones_codigo_key UNIQUE (codigo);
ALTER TABLE ONLY marketing.cupones
    ADD CONSTRAINT cupones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY meta.publicaciones_facebook
    ADD CONSTRAINT publicaciones_facebook_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.caja_movimientos
    ADD CONSTRAINT caja_movimientos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.canales_venta
    ADD CONSTRAINT canales_venta_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.estados_orden
    ADD CONSTRAINT estados_orden_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.mesas
    ADD CONSTRAINT mesas_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.metodos_pago
    ADD CONSTRAINT metodos_pago_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.motivos_cancelacion
    ADD CONSTRAINT motivos_cancelacion_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_cancelaciones
    ADD CONSTRAINT orden_cancelaciones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_comprobantes_pago
    ADD CONSTRAINT orden_comprobantes_pago_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_contacto_whatsapp
    ADD CONSTRAINT orden_contacto_whatsapp_pkey PRIMARY KEY (orden_id);
ALTER TABLE ONLY pos.orden_item_cancelaciones
    ADD CONSTRAINT orden_item_cancelaciones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_item_componentes
    ADD CONSTRAINT orden_item_componentes_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_item_modificadores
    ADD CONSTRAINT orden_item_modificadores_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_items
    ADD CONSTRAINT orden_items_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_pagos
    ADD CONSTRAINT orden_pagos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_repartos
    ADD CONSTRAINT orden_repartos_pkey PRIMARY KEY (orden_id);
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT ordenes_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.outbox_events
    ADD CONSTRAINT outbox_events_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.estados_orden
    ADD CONSTRAINT pos_estados_orden_codigo_unique UNIQUE (codigo);
ALTER TABLE ONLY pos.orden_item_componentes
    ADD CONSTRAINT pos_oic_item_componente_unique UNIQUE (orden_item_id, componente_producto_id);
ALTER TABLE ONLY pos.orden_cancelaciones
    ADD CONSTRAINT pos_orden_cancelaciones_orden_unique UNIQUE (orden_id);
ALTER TABLE ONLY pos.orden_item_cancelaciones
    ADD CONSTRAINT pos_orden_item_cancelaciones_item_unique UNIQUE (orden_item_id);
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT pos_ordenes_client_uuid_unique UNIQUE (client_uuid);
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT pos_ordenes_folio_unique UNIQUE (folio);
ALTER TABLE ONLY pos.whatsapp_upsell_eventos
    ADD CONSTRAINT pos_whatsapp_upsell_eventos_draft_uuid_unique UNIQUE (draft_uuid);
ALTER TABLE ONLY pos.repartidor_estados
    ADD CONSTRAINT repartidor_estados_pkey PRIMARY KEY (usuario_id);
ALTER TABLE ONLY pos.reparto_ubicaciones
    ADD CONSTRAINT reparto_ubicaciones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.turno_cierres_anticipados
    ADD CONSTRAINT turno_cierres_anticipados_pkey PRIMARY KEY (turno_caja_id);
ALTER TABLE ONLY pos.turnos_caja
    ADD CONSTRAINT turnos_caja_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.orden_repartos
    ADD CONSTRAINT ux_orden_repartos_ruta_token UNIQUE (ruta_token);
ALTER TABLE ONLY pos.repartidor_estados
    ADD CONSTRAINT ux_repartidor_estados_tracking_token UNIQUE (tracking_token);
ALTER TABLE ONLY pos.whatsapp_conversaciones
    ADD CONSTRAINT whatsapp_conversaciones_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.whatsapp_mensajes
    ADD CONSTRAINT whatsapp_mensajes_pkey PRIMARY KEY (id);
ALTER TABLE ONLY pos.whatsapp_upsell_eventos
    ADD CONSTRAINT whatsapp_upsell_eventos_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);
ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);
ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);
ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);
ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);
ALTER TABLE ONLY recetas.modificador_insumos
    ADD CONSTRAINT modificador_insumos_pkey PRIMARY KEY (modificador_id, insumo_id);
ALTER TABLE ONLY recetas.receta_empaque_canal
    ADD CONSTRAINT receta_empaque_canal_pkey PRIMARY KEY (producto_id, canal_venta_id, insumo_id);
ALTER TABLE ONLY recetas.receta_items
    ADD CONSTRAINT receta_items_pkey PRIMARY KEY (receta_id, insumo_id);
ALTER TABLE ONLY recetas.recetas
    ADD CONSTRAINT recetas_pkey PRIMARY KEY (id);
ALTER TABLE ONLY seguridad.model_has_permissions
    ADD CONSTRAINT model_has_permissions_pkey PRIMARY KEY (permission_id, model_id, model_type);
ALTER TABLE ONLY seguridad.model_has_roles
    ADD CONSTRAINT model_has_roles_pkey PRIMARY KEY (role_id, model_id, model_type);
ALTER TABLE ONLY seguridad.permissions
    ADD CONSTRAINT permissions_pkey PRIMARY KEY (id);
ALTER TABLE ONLY seguridad.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);
ALTER TABLE ONLY seguridad.push_subscriptions
    ADD CONSTRAINT push_subscriptions_pkey PRIMARY KEY (id);
ALTER TABLE ONLY seguridad.role_has_permissions
    ADD CONSTRAINT role_has_permissions_pkey PRIMARY KEY (permission_id, role_id);
ALTER TABLE ONLY seguridad.roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id);
ALTER TABLE ONLY seguridad.permissions
    ADD CONSTRAINT seguridad_permissions_name_guard_unique UNIQUE (name, guard_name);
ALTER TABLE ONLY seguridad.personal_access_tokens
    ADD CONSTRAINT seguridad_personal_access_tokens_token_unique UNIQUE (token);
ALTER TABLE ONLY seguridad.push_subscriptions
    ADD CONSTRAINT seguridad_push_subscriptions_endpoint_unique UNIQUE (endpoint);
ALTER TABLE ONLY seguridad.roles
    ADD CONSTRAINT seguridad_roles_name_guard_unique UNIQUE (name, guard_name);
ALTER TABLE ONLY seguridad.terminales
    ADD CONSTRAINT terminales_pkey PRIMARY KEY (id);
ALTER TABLE ONLY seguridad.usuarios
    ADD CONSTRAINT usuarios_pkey PRIMARY KEY (id);
CREATE INDEX idx_audit_correlation ON auditoria.audit_logs USING btree (correlation_id);
CREATE INDEX idx_audit_entidad ON auditoria.audit_logs USING btree (entidad, entidad_id, creado_en DESC);
CREATE INDEX idx_audit_modulo_fecha ON auditoria.audit_logs USING btree (modulo, creado_en DESC);
CREATE INDEX idx_audit_usuario ON auditoria.audit_logs USING btree (usuario_id, creado_en DESC);
CREATE INDEX idx_catalogo_producto_imagenes_galeria ON catalogo.producto_imagenes USING btree (producto_id, es_principal DESC, orden_display);
CREATE INDEX idx_catalogo_productos_agotado ON catalogo.productos USING btree (id) WHERE (agotado_hoy = true);
CREATE UNIQUE INDEX ux_catalogo_categorias_nombre_activo ON catalogo.categorias USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_catalogo_horario_excepciones_fecha ON catalogo.horario_excepciones USING btree (fecha) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_catalogo_horarios_nombre_activo ON catalogo.horarios USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_catalogo_imagenes_disco_ruta_activo ON catalogo.imagenes USING btree (disco, ruta) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_catalogo_menus_nombre_activo ON catalogo.menus USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_catalogo_modificadores_nombre_activo ON catalogo.modificadores USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_catalogo_producto_imagenes_principal ON catalogo.producto_imagenes USING btree (producto_id) WHERE (es_principal = true);
CREATE UNIQUE INDEX ux_catalogo_productos_codigo_barras_activo ON catalogo.productos USING btree (codigo_barras) WHERE ((codigo_barras IS NOT NULL) AND (eliminado_en IS NULL));
CREATE UNIQUE INDEX ux_catalogo_productos_nombre_activo ON catalogo.productos USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_catalogo_productos_sku_activo ON catalogo.productos USING btree (sku) WHERE ((sku IS NOT NULL) AND (eliminado_en IS NULL));
CREATE UNIQUE INDEX ux_catalogo_sinonimo_activo ON catalogo.producto_sinonimos USING btree (sinonimo) WHERE (eliminado_en IS NULL);
CREATE INDEX idx_configuracion_parametros_seccion_orden ON configuracion.parametros USING btree (seccion_id, orden_display);
CREATE UNIQUE INDEX ux_configuracion_parametros_llave_activo ON configuracion.parametros USING btree (llave) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_configuracion_secciones_codigo_activo ON configuracion.secciones USING btree (codigo) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX gasto_categorias_nombre_active_uq ON finanzas.gasto_categorias USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX gasto_tipos_nombre_active_uq ON finanzas.gasto_tipos USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE INDEX gastos_fecha_idx ON finanzas.gastos USING btree (fecha DESC, id DESC) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX merma_motivos_nombre_active_uq ON finanzas.merma_motivos USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE INDEX mermas_creado_en_idx ON finanzas.mermas USING btree (creado_en DESC, id DESC);
CREATE UNIQUE INDEX periodicidades_nombre_active_uq ON finanzas.periodicidades USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE INDEX idx_inv_mov_insumo_fecha ON inventario.movimientos USING btree (insumo_id, creado_en DESC);
CREATE INDEX idx_inv_movimientos_tipo_creado_en ON inventario.movimientos USING btree (tipo, creado_en DESC);
CREATE UNIQUE INDEX ux_inv_insumo_categorias_nombre_activo ON inventario.insumo_categorias USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_inv_insumos_nombre_activo ON inventario.insumos USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_inv_pres_insumo_nombre_activo ON inventario.insumo_presentaciones USING btree (insumo_id, nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_inv_proveedores_nombre_activo ON inventario.proveedores USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_inv_unidades_codigo_activo ON inventario.unidades_medida USING btree (codigo) WHERE (eliminado_en IS NULL);
CREATE INDEX idx_campanas_promocionales_tipo_activo ON marketing.campanas_promocionales USING btree (tipo, activo);
CREATE INDEX idx_cupones_campana_estado ON marketing.cupones USING btree (campana_id, estado);
CREATE INDEX idx_cupones_cliente_club_id ON marketing.cupones USING btree (cliente_club_id);
CREATE INDEX idx_cupones_orden_id ON marketing.cupones USING btree (orden_id);
CREATE INDEX idx_publicaciones_facebook_created_at ON meta.publicaciones_facebook USING btree (created_at DESC);
CREATE INDEX idx_publicaciones_facebook_estado ON meta.publicaciones_facebook USING btree (estado);
CREATE INDEX idx_orden_repartos_repartidor_entregado ON pos.orden_repartos USING btree (repartidor_usuario_id, entregado_en);
CREATE INDEX idx_pos_caja_movimientos_turno_id ON pos.caja_movimientos USING btree (turno_caja_id, id DESC);
CREATE INDEX idx_pos_comprobantes_hash ON pos.orden_comprobantes_pago USING btree (hash_sha256);
CREATE INDEX idx_pos_comprobantes_orden_estado ON pos.orden_comprobantes_pago USING btree (orden_id, estado);
CREATE INDEX idx_pos_oim_orden_item_id ON pos.orden_item_modificadores USING btree (orden_item_id);
CREATE INDEX idx_pos_orden_items_orden_id ON pos.orden_items USING btree (orden_id);
CREATE INDEX idx_pos_orden_pagos_orden_id ON pos.orden_pagos USING btree (orden_id);
CREATE INDEX idx_pos_ordenes_estado_cobrado_en ON pos.ordenes USING btree (estado_id, cobrado_en DESC) WHERE (cobrado_en IS NOT NULL);
CREATE INDEX idx_pos_ordenes_operativo_activo ON pos.ordenes USING btree (turno_caja_id, estado_operativo) WHERE ((estado_operativo)::text <> ALL (ARRAY[('entregada'::character varying)::text, ('cancelada'::character varying)::text]));
CREATE INDEX idx_pos_ordenes_pendiente_expira ON pos.ordenes USING btree (expira_en) WHERE (expira_en IS NOT NULL);
CREATE INDEX idx_pos_ordenes_turno_id ON pos.ordenes USING btree (turno_caja_id, id DESC);
CREATE INDEX idx_pos_outbox_pendientes ON pos.outbox_events USING btree (creado_en) WHERE (procesado_en IS NULL);
CREATE INDEX idx_pos_turno_cierres_anticipados_fecha_creado ON pos.turno_cierres_anticipados USING btree (fecha_operativa, creado_en);
CREATE UNIQUE INDEX idx_pos_turno_terminal_abierto ON pos.turnos_caja USING btree (terminal_id) WHERE (estado = ANY (ARRAY['abierto'::text, 'bloqueado'::text]));
CREATE INDEX idx_pos_turnos_caja_terminal_abierto_id ON pos.turnos_caja USING btree (terminal_id, abierto_en DESC, id DESC);
CREATE INDEX idx_pos_wa_conv_estado_prio ON pos.whatsapp_conversaciones USING btree (estado, prioridad DESC, ultimo_mensaje_entrante_en DESC);
CREATE INDEX idx_pos_wa_msg_conv_creado ON pos.whatsapp_mensajes USING btree (conversacion_id, creado_en);
CREATE INDEX idx_pos_wa_upsell_creado ON pos.whatsapp_upsell_eventos USING btree (creado_en);
CREATE INDEX idx_reparto_ubicaciones_orden_reg ON pos.reparto_ubicaciones USING btree (orden_id, registrado_en);
CREATE INDEX idx_reparto_ubicaciones_repartidor_reg ON pos.reparto_ubicaciones USING btree (repartidor_usuario_id, registrado_en);
CREATE UNIQUE INDEX ux_pos_canales_venta_codigo_activo ON pos.canales_venta USING btree (codigo) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_pos_comprobante_aprobado_orden ON pos.orden_comprobantes_pago USING btree (orden_id) WHERE ((estado)::text = 'aprobado'::text);
CREATE UNIQUE INDEX ux_pos_mesas_codigo_activo ON pos.mesas USING btree (codigo) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_pos_metodos_pago_codigo_activo ON pos.metodos_pago USING btree (codigo) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_pos_motivos_cancelacion_nombre_activo ON pos.motivos_cancelacion USING btree (nombre) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_pos_wa_conv_activa_wa_id ON pos.whatsapp_conversaciones USING btree (wa_id) WHERE ((estado)::text = ANY (ARRAY[('abierta_handoff'::character varying)::text, ('en_atencion'::character varying)::text]));
CREATE UNIQUE INDEX ux_pos_wa_msg_wamid ON pos.whatsapp_mensajes USING btree (wamid) WHERE (wamid IS NOT NULL);
CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);
CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);
CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);
CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);
CREATE UNIQUE INDEX ux_rec_recetas_producto_activa ON recetas.recetas USING btree (producto_id) WHERE ((activa = true) AND (eliminado_en IS NULL));
CREATE INDEX idx_push_subscriptions_usuario_terminal ON seguridad.push_subscriptions USING btree (usuario_id, terminal_id);
CREATE INDEX seguridad_mhp_model_id_model_type_index ON seguridad.model_has_permissions USING btree (model_id, model_type);
CREATE INDEX seguridad_mhr_model_id_model_type_index ON seguridad.model_has_roles USING btree (model_id, model_type);
CREATE INDEX seguridad_pat_expires_at_index ON seguridad.personal_access_tokens USING btree (expires_at);
CREATE INDEX seguridad_pat_tokenable_index ON seguridad.personal_access_tokens USING btree (tokenable_type, tokenable_id);
CREATE UNIQUE INDEX ux_seguridad_terminales_codigo_activo ON seguridad.terminales USING btree (codigo) WHERE (eliminado_en IS NULL);
CREATE UNIQUE INDEX ux_seguridad_usuarios_email_activo ON seguridad.usuarios USING btree (email) WHERE (eliminado_en IS NULL);
CREATE TRIGGER trg_audit_logs_immutable BEFORE DELETE OR UPDATE ON auditoria.audit_logs FOR EACH ROW EXECUTE FUNCTION auditoria.prevent_audit_log_mutation();
ALTER TABLE ONLY auditoria.audit_logs
    ADD CONSTRAINT auditoria_audit_logs_terminal_id_fk FOREIGN KEY (terminal_id) REFERENCES seguridad.terminales(id) ON DELETE RESTRICT;
ALTER TABLE ONLY auditoria.audit_logs
    ADD CONSTRAINT auditoria_audit_logs_usuario_id_fk FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.categorias
    ADD CONSTRAINT catalogo_categorias_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.categorias
    ADD CONSTRAINT catalogo_categorias_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.categorias
    ADD CONSTRAINT catalogo_categorias_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.combo_grupo_opciones
    ADD CONSTRAINT catalogo_combo_grupo_opciones_grupo_fk FOREIGN KEY (combo_grupo_id) REFERENCES catalogo.combo_grupos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.combo_grupo_opciones
    ADD CONSTRAINT catalogo_combo_grupo_opciones_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.combo_grupos
    ADD CONSTRAINT catalogo_combo_grupos_combo_fk FOREIGN KEY (combo_producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.combo_items
    ADD CONSTRAINT catalogo_combo_items_combo_fk FOREIGN KEY (combo_producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.combo_items
    ADD CONSTRAINT catalogo_combo_items_componente_fk FOREIGN KEY (componente_producto_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.horario_dias
    ADD CONSTRAINT catalogo_horario_dias_horario_fk FOREIGN KEY (horario_id) REFERENCES catalogo.horarios(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.horario_menus
    ADD CONSTRAINT catalogo_horario_menus_horario_fk FOREIGN KEY (horario_id) REFERENCES catalogo.horarios(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.horario_menus
    ADD CONSTRAINT catalogo_horario_menus_menu_fk FOREIGN KEY (menu_id) REFERENCES catalogo.menus(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.horarios
    ADD CONSTRAINT catalogo_horarios_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.horarios
    ADD CONSTRAINT catalogo_horarios_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.horarios
    ADD CONSTRAINT catalogo_horarios_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.imagenes
    ADD CONSTRAINT catalogo_imagenes_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.imagenes
    ADD CONSTRAINT catalogo_imagenes_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.imagenes
    ADD CONSTRAINT catalogo_imagenes_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.menu_productos
    ADD CONSTRAINT catalogo_menu_productos_menu_fk FOREIGN KEY (menu_id) REFERENCES catalogo.menus(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.menu_productos
    ADD CONSTRAINT catalogo_menu_productos_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.menus
    ADD CONSTRAINT catalogo_menus_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.menus
    ADD CONSTRAINT catalogo_menus_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.menus
    ADD CONSTRAINT catalogo_menus_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.modificadores
    ADD CONSTRAINT catalogo_modificadores_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.modificadores
    ADD CONSTRAINT catalogo_modificadores_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.modificadores
    ADD CONSTRAINT catalogo_modificadores_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.producto_categorias
    ADD CONSTRAINT catalogo_producto_categorias_categoria_fk FOREIGN KEY (categoria_id) REFERENCES catalogo.categorias(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.producto_categorias
    ADD CONSTRAINT catalogo_producto_categorias_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.producto_imagenes
    ADD CONSTRAINT catalogo_producto_imagenes_imagen_fk FOREIGN KEY (imagen_id) REFERENCES catalogo.imagenes(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.producto_imagenes
    ADD CONSTRAINT catalogo_producto_imagenes_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.producto_modificadores
    ADD CONSTRAINT catalogo_producto_modificadores_modificador_fk FOREIGN KEY (modificador_id) REFERENCES catalogo.modificadores(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.producto_modificadores
    ADD CONSTRAINT catalogo_producto_modificadores_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.producto_sinonimos
    ADD CONSTRAINT catalogo_producto_sinonimos_actualizado_por_id_foreign FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.producto_sinonimos
    ADD CONSTRAINT catalogo_producto_sinonimos_creado_por_id_foreign FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.producto_sinonimos
    ADD CONSTRAINT catalogo_producto_sinonimos_eliminado_por_id_foreign FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.producto_sinonimos
    ADD CONSTRAINT catalogo_producto_sinonimos_producto_id_foreign FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.productos
    ADD CONSTRAINT catalogo_productos_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.productos
    ADD CONSTRAINT catalogo_productos_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.productos
    ADD CONSTRAINT catalogo_productos_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.reglas_upsell
    ADD CONSTRAINT catalogo_reglas_upsell_actualizado_por_id_foreign FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.reglas_upsell
    ADD CONSTRAINT catalogo_reglas_upsell_categoria_origen_id_foreign FOREIGN KEY (categoria_origen_id) REFERENCES catalogo.categorias(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.reglas_upsell
    ADD CONSTRAINT catalogo_reglas_upsell_creado_por_id_foreign FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.reglas_upsell
    ADD CONSTRAINT catalogo_reglas_upsell_eliminado_por_id_foreign FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.reglas_upsell_exclusiones
    ADD CONSTRAINT catalogo_reglas_upsell_exclusiones_producto_id_foreign FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.reglas_upsell_exclusiones
    ADD CONSTRAINT catalogo_reglas_upsell_exclusiones_regla_id_foreign FOREIGN KEY (regla_id) REFERENCES catalogo.reglas_upsell(id) ON DELETE CASCADE;
ALTER TABLE ONLY catalogo.reglas_upsell
    ADD CONSTRAINT catalogo_reglas_upsell_producto_origen_id_foreign FOREIGN KEY (producto_origen_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.reglas_upsell
    ADD CONSTRAINT catalogo_reglas_upsell_producto_sugerido_id_foreign FOREIGN KEY (producto_sugerido_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.horario_excepciones
    ADD CONSTRAINT horario_excepciones_actualizado_por_fkey FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.horario_excepciones
    ADD CONSTRAINT horario_excepciones_creado_por_fkey FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY catalogo.horario_excepciones
    ADD CONSTRAINT horario_excepciones_eliminado_por_fkey FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY configuracion.parametros
    ADD CONSTRAINT configuracion_parametros_actualizado_por_id_foreign FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY configuracion.parametros
    ADD CONSTRAINT configuracion_parametros_creado_por_id_foreign FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY configuracion.parametros
    ADD CONSTRAINT configuracion_parametros_eliminado_por_id_foreign FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY configuracion.parametros
    ADD CONSTRAINT configuracion_parametros_seccion_id_foreign FOREIGN KEY (seccion_id) REFERENCES configuracion.secciones(id) ON DELETE RESTRICT;
ALTER TABLE ONLY configuracion.secciones
    ADD CONSTRAINT configuracion_secciones_actualizado_por_id_foreign FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY configuracion.secciones
    ADD CONSTRAINT configuracion_secciones_creado_por_id_foreign FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY configuracion.secciones
    ADD CONSTRAINT configuracion_secciones_eliminado_por_id_foreign FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY finanzas.gasto_caja_movimientos
    ADD CONSTRAINT gasto_caja_movimientos_caja_movimiento_id_fkey FOREIGN KEY (caja_movimiento_id) REFERENCES pos.caja_movimientos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY finanzas.gasto_caja_movimientos
    ADD CONSTRAINT gasto_caja_movimientos_gasto_id_fkey FOREIGN KEY (gasto_id) REFERENCES finanzas.gastos(id) ON DELETE CASCADE;
ALTER TABLE ONLY finanzas.gasto_categorias
    ADD CONSTRAINT gasto_categorias_actualizado_por_id_fkey FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gasto_categorias
    ADD CONSTRAINT gasto_categorias_creado_por_id_fkey FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gasto_categorias
    ADD CONSTRAINT gasto_categorias_eliminado_por_id_fkey FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gasto_tipos
    ADD CONSTRAINT gasto_tipos_actualizado_por_id_fkey FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gasto_tipos
    ADD CONSTRAINT gasto_tipos_creado_por_id_fkey FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gasto_tipos
    ADD CONSTRAINT gasto_tipos_eliminado_por_id_fkey FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_actualizado_por_id_fkey FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_categoria_id_fkey FOREIGN KEY (categoria_id) REFERENCES finanzas.gasto_categorias(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_creado_por_id_fkey FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_eliminado_por_id_fkey FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_metodo_pago_id_fkey FOREIGN KEY (metodo_pago_id) REFERENCES pos.metodos_pago(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_periodicidad_id_fkey FOREIGN KEY (periodicidad_id) REFERENCES finanzas.periodicidades(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_tipo_gasto_id_fkey FOREIGN KEY (tipo_gasto_id) REFERENCES finanzas.gasto_tipos(id);
ALTER TABLE ONLY finanzas.gastos
    ADD CONSTRAINT gastos_usuario_id_fkey FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.merma_insumos
    ADD CONSTRAINT merma_insumos_insumo_id_fkey FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id);
ALTER TABLE ONLY finanzas.merma_insumos
    ADD CONSTRAINT merma_insumos_merma_id_fkey FOREIGN KEY (merma_id) REFERENCES finanzas.mermas(id) ON DELETE CASCADE;
ALTER TABLE ONLY finanzas.merma_insumos
    ADD CONSTRAINT merma_insumos_unidad_id_fkey FOREIGN KEY (unidad_id) REFERENCES inventario.unidades_medida(id);
ALTER TABLE ONLY finanzas.merma_motivos
    ADD CONSTRAINT merma_motivos_actualizado_por_id_fkey FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.merma_motivos
    ADD CONSTRAINT merma_motivos_creado_por_id_fkey FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.merma_motivos
    ADD CONSTRAINT merma_motivos_eliminado_por_id_fkey FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.merma_productos
    ADD CONSTRAINT merma_productos_merma_id_fkey FOREIGN KEY (merma_id) REFERENCES finanzas.mermas(id) ON DELETE CASCADE;
ALTER TABLE ONLY finanzas.merma_productos
    ADD CONSTRAINT merma_productos_producto_id_fkey FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id);
ALTER TABLE ONLY finanzas.mermas
    ADD CONSTRAINT mermas_motivo_id_fkey FOREIGN KEY (motivo_id) REFERENCES finanzas.merma_motivos(id);
ALTER TABLE ONLY finanzas.mermas
    ADD CONSTRAINT mermas_turno_caja_id_fkey FOREIGN KEY (turno_caja_id) REFERENCES pos.turnos_caja(id);
ALTER TABLE ONLY finanzas.mermas
    ADD CONSTRAINT mermas_usuario_id_fkey FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.periodicidades
    ADD CONSTRAINT periodicidades_actualizado_por_id_fkey FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.periodicidades
    ADD CONSTRAINT periodicidades_creado_por_id_fkey FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY finanzas.periodicidades
    ADD CONSTRAINT periodicidades_eliminado_por_id_fkey FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id);
ALTER TABLE ONLY inventario.conversiones_globales
    ADD CONSTRAINT inv_conv_destino_fk FOREIGN KEY (unidad_destino_id) REFERENCES inventario.unidades_medida(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.conversiones_globales
    ADD CONSTRAINT inv_conv_origen_fk FOREIGN KEY (unidad_origen_id) REFERENCES inventario.unidades_medida(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_categorias
    ADD CONSTRAINT inv_insumo_categorias_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_categorias
    ADD CONSTRAINT inv_insumo_categorias_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_categorias
    ADD CONSTRAINT inv_insumo_categorias_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_presentaciones
    ADD CONSTRAINT inv_insumo_pres_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_presentaciones
    ADD CONSTRAINT inv_insumo_pres_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_presentaciones
    ADD CONSTRAINT inv_insumo_pres_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumos
    ADD CONSTRAINT inv_insumos_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumos
    ADD CONSTRAINT inv_insumos_cat_fk FOREIGN KEY (categoria_id) REFERENCES inventario.insumo_categorias(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumos
    ADD CONSTRAINT inv_insumos_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumos
    ADD CONSTRAINT inv_insumos_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumos
    ADD CONSTRAINT inv_insumos_unidad_fk FOREIGN KEY (unidad_base_id) REFERENCES inventario.unidades_medida(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_proveedores
    ADD CONSTRAINT inv_ip_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE CASCADE;
ALTER TABLE ONLY inventario.insumo_proveedores
    ADD CONSTRAINT inv_ip_proveedor_fk FOREIGN KEY (proveedor_id) REFERENCES inventario.proveedores(id) ON DELETE CASCADE;
ALTER TABLE ONLY inventario.movimiento_origen_pos
    ADD CONSTRAINT inv_mop_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.movimiento_origen_pos
    ADD CONSTRAINT inv_mop_item_fk FOREIGN KEY (orden_item_id) REFERENCES pos.orden_items(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.movimiento_origen_pos
    ADD CONSTRAINT inv_mop_mov_fk FOREIGN KEY (movimiento_id) REFERENCES inventario.movimientos(id) ON DELETE CASCADE;
ALTER TABLE ONLY inventario.movimientos
    ADD CONSTRAINT inv_mov_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.movimientos
    ADD CONSTRAINT inv_mov_usuario_fk FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.insumo_presentaciones
    ADD CONSTRAINT inv_pres_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE CASCADE;
ALTER TABLE ONLY inventario.insumo_presentaciones
    ADD CONSTRAINT inv_pres_unidad_fk FOREIGN KEY (unidad_id) REFERENCES inventario.unidades_medida(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.proveedores
    ADD CONSTRAINT inv_proveedores_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.proveedores
    ADD CONSTRAINT inv_proveedores_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.proveedores
    ADD CONSTRAINT inv_proveedores_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.saldos
    ADD CONSTRAINT inv_saldos_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE CASCADE;
ALTER TABLE ONLY inventario.unidades_medida
    ADD CONSTRAINT inv_unidades_medida_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.unidades_medida
    ADD CONSTRAINT inv_unidades_medida_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY inventario.unidades_medida
    ADD CONSTRAINT inv_unidades_medida_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY marketing.campanas_promocionales
    ADD CONSTRAINT fk_campanas_producto_regalo FOREIGN KEY (producto_regalo_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY marketing.clientes_club
    ADD CONSTRAINT fk_clientes_club_referente FOREIGN KEY (referido_por_cliente_id) REFERENCES marketing.clientes_club(id) ON DELETE SET NULL;
ALTER TABLE ONLY marketing.cupones
    ADD CONSTRAINT fk_cupones_campana FOREIGN KEY (campana_id) REFERENCES marketing.campanas_promocionales(id) ON DELETE RESTRICT;
ALTER TABLE ONLY marketing.cupones
    ADD CONSTRAINT fk_cupones_cliente_club FOREIGN KEY (cliente_club_id) REFERENCES marketing.clientes_club(id) ON DELETE SET NULL;
ALTER TABLE ONLY marketing.cupones
    ADD CONSTRAINT fk_cupones_orden FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE SET NULL;
ALTER TABLE ONLY marketing.cupones
    ADD CONSTRAINT fk_cupones_producto_regalo FOREIGN KEY (producto_regalo_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY marketing.cupones
    ADD CONSTRAINT fk_cupones_referente FOREIGN KEY (referido_por_cliente_id) REFERENCES marketing.clientes_club(id) ON DELETE SET NULL;
ALTER TABLE ONLY meta.publicaciones_facebook
    ADD CONSTRAINT fk_publicaciones_facebook_producto FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE SET NULL;
ALTER TABLE ONLY meta.publicaciones_facebook
    ADD CONSTRAINT fk_publicaciones_facebook_usuario FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE SET NULL;
ALTER TABLE ONLY pos.orden_repartos
    ADD CONSTRAINT orden_repartos_asignado_por_usuario_id_fkey FOREIGN KEY (asignado_por_usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE SET NULL;
ALTER TABLE ONLY pos.orden_repartos
    ADD CONSTRAINT orden_repartos_orden_id_fkey FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.orden_repartos
    ADD CONSTRAINT orden_repartos_repartidor_usuario_id_fkey FOREIGN KEY (repartidor_usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_repartos
    ADD CONSTRAINT orden_repartos_sugerido_repartidor_id_fkey FOREIGN KEY (sugerido_repartidor_id) REFERENCES seguridad.usuarios(id) ON DELETE SET NULL;
ALTER TABLE ONLY pos.caja_movimientos
    ADD CONSTRAINT pos_caja_movimientos_turno_fk FOREIGN KEY (turno_caja_id) REFERENCES pos.turnos_caja(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.caja_movimientos
    ADD CONSTRAINT pos_caja_movimientos_usuario_fk FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.canales_venta
    ADD CONSTRAINT pos_canales_venta_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.canales_venta
    ADD CONSTRAINT pos_canales_venta_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.canales_venta
    ADD CONSTRAINT pos_canales_venta_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.mesas
    ADD CONSTRAINT pos_mesas_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.mesas
    ADD CONSTRAINT pos_mesas_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.mesas
    ADD CONSTRAINT pos_mesas_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.metodos_pago
    ADD CONSTRAINT pos_metodos_pago_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.metodos_pago
    ADD CONSTRAINT pos_metodos_pago_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.metodos_pago
    ADD CONSTRAINT pos_metodos_pago_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.motivos_cancelacion
    ADD CONSTRAINT pos_motivos_cancelacion_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.motivos_cancelacion
    ADD CONSTRAINT pos_motivos_cancelacion_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.motivos_cancelacion
    ADD CONSTRAINT pos_motivos_cancelacion_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_cancelaciones
    ADD CONSTRAINT pos_oc_autorizado_fk FOREIGN KEY (autorizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_cancelaciones
    ADD CONSTRAINT pos_oc_motivo_fk FOREIGN KEY (motivo_id) REFERENCES pos.motivos_cancelacion(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_cancelaciones
    ADD CONSTRAINT pos_oc_orden_fk FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_cancelaciones
    ADD CONSTRAINT pos_oc_solicitado_fk FOREIGN KEY (solicitado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_item_componentes
    ADD CONSTRAINT pos_oic_orden_item_fk FOREIGN KEY (orden_item_id) REFERENCES pos.orden_items(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.orden_item_componentes
    ADD CONSTRAINT pos_oic_producto_fk FOREIGN KEY (componente_producto_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_item_cancelaciones
    ADD CONSTRAINT pos_oicanc_autorizado_fk FOREIGN KEY (autorizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_item_cancelaciones
    ADD CONSTRAINT pos_oicanc_item_fk FOREIGN KEY (orden_item_id) REFERENCES pos.orden_items(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_item_cancelaciones
    ADD CONSTRAINT pos_oicanc_motivo_fk FOREIGN KEY (motivo_id) REFERENCES pos.motivos_cancelacion(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_item_cancelaciones
    ADD CONSTRAINT pos_oicanc_solicitado_fk FOREIGN KEY (solicitado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_item_modificadores
    ADD CONSTRAINT pos_oim_modificador_fk FOREIGN KEY (modificador_id) REFERENCES catalogo.modificadores(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_item_modificadores
    ADD CONSTRAINT pos_oim_orden_item_fk FOREIGN KEY (orden_item_id) REFERENCES pos.orden_items(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.orden_comprobantes_pago
    ADD CONSTRAINT pos_orden_comprobantes_pago_orden_id_foreign FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.orden_comprobantes_pago
    ADD CONSTRAINT pos_orden_comprobantes_pago_validado_por_id_foreign FOREIGN KEY (validado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_contacto_whatsapp
    ADD CONSTRAINT pos_orden_contacto_whatsapp_orden_id_foreign FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.orden_items
    ADD CONSTRAINT pos_orden_items_menu_fk FOREIGN KEY (menu_id) REFERENCES catalogo.menus(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_items
    ADD CONSTRAINT pos_orden_items_orden_fk FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.orden_items
    ADD CONSTRAINT pos_orden_items_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_pagos
    ADD CONSTRAINT pos_orden_pagos_metodo_fk FOREIGN KEY (metodo_pago_id) REFERENCES pos.metodos_pago(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_pagos
    ADD CONSTRAINT pos_orden_pagos_orden_fk FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.orden_pagos
    ADD CONSTRAINT pos_orden_pagos_usuario_fk FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT pos_ordenes_canal_fk FOREIGN KEY (canal_venta_id) REFERENCES pos.canales_venta(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT pos_ordenes_estado_fk FOREIGN KEY (estado_id) REFERENCES pos.estados_orden(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT pos_ordenes_mesa_fk FOREIGN KEY (mesa_id) REFERENCES pos.mesas(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT pos_ordenes_turno_fk FOREIGN KEY (turno_caja_id) REFERENCES pos.turnos_caja(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.ordenes
    ADD CONSTRAINT pos_ordenes_usuario_fk FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.turnos_caja
    ADD CONSTRAINT pos_turnos_caja_horario_fk FOREIGN KEY (horario_id) REFERENCES catalogo.horarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.turnos_caja
    ADD CONSTRAINT pos_turnos_caja_terminal_fk FOREIGN KEY (terminal_id) REFERENCES seguridad.terminales(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.turnos_caja
    ADD CONSTRAINT pos_turnos_caja_usuario_apertura_fk FOREIGN KEY (usuario_apertura_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.turnos_caja
    ADD CONSTRAINT pos_turnos_caja_usuario_cierre_fk FOREIGN KEY (usuario_cierre_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.whatsapp_conversaciones
    ADD CONSTRAINT pos_whatsapp_conversaciones_asignado_a_id_foreign FOREIGN KEY (asignado_a_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.whatsapp_conversaciones
    ADD CONSTRAINT pos_whatsapp_conversaciones_orden_id_foreign FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE SET NULL;
ALTER TABLE ONLY pos.whatsapp_conversaciones
    ADD CONSTRAINT pos_whatsapp_conversaciones_turno_caja_id_foreign FOREIGN KEY (turno_caja_id) REFERENCES pos.turnos_caja(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.whatsapp_mensajes
    ADD CONSTRAINT pos_whatsapp_mensajes_conversacion_id_foreign FOREIGN KEY (conversacion_id) REFERENCES pos.whatsapp_conversaciones(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.whatsapp_mensajes
    ADD CONSTRAINT pos_whatsapp_mensajes_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.whatsapp_upsell_eventos
    ADD CONSTRAINT pos_whatsapp_upsell_eventos_orden_id_foreign FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE SET NULL;
ALTER TABLE ONLY pos.whatsapp_upsell_eventos
    ADD CONSTRAINT pos_whatsapp_upsell_eventos_producto_id_foreign FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.whatsapp_upsell_eventos
    ADD CONSTRAINT pos_whatsapp_upsell_eventos_regla_id_foreign FOREIGN KEY (regla_id) REFERENCES catalogo.reglas_upsell(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.repartidor_estados
    ADD CONSTRAINT repartidor_estados_usuario_id_fkey FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.reparto_ubicaciones
    ADD CONSTRAINT reparto_ubicaciones_orden_id_fkey FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE SET NULL;
ALTER TABLE ONLY pos.reparto_ubicaciones
    ADD CONSTRAINT reparto_ubicaciones_repartidor_usuario_id_fkey FOREIGN KEY (repartidor_usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE CASCADE;
ALTER TABLE ONLY pos.turno_cierres_anticipados
    ADD CONSTRAINT turno_cierres_anticipados_creado_por_fkey FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY pos.turno_cierres_anticipados
    ADD CONSTRAINT turno_cierres_anticipados_turno_fkey FOREIGN KEY (turno_caja_id) REFERENCES pos.turnos_caja(id) ON DELETE CASCADE;
ALTER TABLE ONLY recetas.receta_empaque_canal
    ADD CONSTRAINT rec_empaque_canal_fk FOREIGN KEY (canal_venta_id) REFERENCES pos.canales_venta(id) ON DELETE RESTRICT;
ALTER TABLE ONLY recetas.receta_empaque_canal
    ADD CONSTRAINT rec_empaque_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY recetas.receta_empaque_canal
    ADD CONSTRAINT rec_empaque_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE CASCADE;
ALTER TABLE ONLY recetas.receta_items
    ADD CONSTRAINT rec_items_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY recetas.receta_items
    ADD CONSTRAINT rec_items_receta_fk FOREIGN KEY (receta_id) REFERENCES recetas.recetas(id) ON DELETE CASCADE;
ALTER TABLE ONLY recetas.modificador_insumos
    ADD CONSTRAINT rec_mod_insumo_fk FOREIGN KEY (insumo_id) REFERENCES inventario.insumos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY recetas.modificador_insumos
    ADD CONSTRAINT rec_mod_modificador_fk FOREIGN KEY (modificador_id) REFERENCES catalogo.modificadores(id) ON DELETE CASCADE;
ALTER TABLE ONLY recetas.recetas
    ADD CONSTRAINT rec_recetas_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY recetas.recetas
    ADD CONSTRAINT rec_recetas_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY recetas.recetas
    ADD CONSTRAINT rec_recetas_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY recetas.recetas
    ADD CONSTRAINT rec_recetas_producto_fk FOREIGN KEY (producto_id) REFERENCES catalogo.productos(id) ON DELETE RESTRICT;
ALTER TABLE ONLY seguridad.model_has_permissions
    ADD CONSTRAINT seguridad_mhp_permission_id_fk FOREIGN KEY (permission_id) REFERENCES seguridad.permissions(id) ON DELETE CASCADE;
ALTER TABLE ONLY seguridad.model_has_roles
    ADD CONSTRAINT seguridad_mhr_role_id_fk FOREIGN KEY (role_id) REFERENCES seguridad.roles(id) ON DELETE CASCADE;
ALTER TABLE ONLY seguridad.push_subscriptions
    ADD CONSTRAINT seguridad_push_subscriptions_terminal_id_foreign FOREIGN KEY (terminal_id) REFERENCES seguridad.terminales(id) ON DELETE SET NULL;
ALTER TABLE ONLY seguridad.push_subscriptions
    ADD CONSTRAINT seguridad_push_subscriptions_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE CASCADE;
ALTER TABLE ONLY seguridad.role_has_permissions
    ADD CONSTRAINT seguridad_rhp_permission_id_fk FOREIGN KEY (permission_id) REFERENCES seguridad.permissions(id) ON DELETE CASCADE;
ALTER TABLE ONLY seguridad.role_has_permissions
    ADD CONSTRAINT seguridad_rhp_role_id_fk FOREIGN KEY (role_id) REFERENCES seguridad.roles(id) ON DELETE CASCADE;
ALTER TABLE ONLY seguridad.terminales
    ADD CONSTRAINT seguridad_terminales_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY seguridad.terminales
    ADD CONSTRAINT seguridad_terminales_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY seguridad.terminales
    ADD CONSTRAINT seguridad_terminales_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY seguridad.usuarios
    ADD CONSTRAINT seguridad_usuarios_actualizado_por_fk FOREIGN KEY (actualizado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY seguridad.usuarios
    ADD CONSTRAINT seguridad_usuarios_creado_por_fk FOREIGN KEY (creado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
ALTER TABLE ONLY seguridad.usuarios
    ADD CONSTRAINT seguridad_usuarios_eliminado_por_fk FOREIGN KEY (eliminado_por_id) REFERENCES seguridad.usuarios(id) ON DELETE RESTRICT;
SQL);

            return;
        }

        // El índice de finanzas fue lo último que añadió v1.25.1
        if (DB::selectOne("select to_regclass('inventario.idx_inv_movimientos_tipo_creado_en') as indice")?->indice === null) {
            throw new RuntimeException('Base anterior a v1.25.1: actualiza primero a v1.25.1 y después a esta versión.');
        }

        $this->agregarPrecioIncluidoEnCombos();
    }

    /** TKT-067: el extra de cada molote es su precio menos el incluido en el grupo. */
    private function agregarPrecioIncluidoEnCombos(): void
    {
        if (Schema::hasColumn('catalogo.combo_grupos', 'precio_incluido_mxn')) {
            return;
        }

        DB::statement('ALTER TABLE catalogo.combo_grupos ADD COLUMN precio_incluido_mxn numeric(10,2)
            CONSTRAINT chk_combo_grupos_precio_incluido CHECK (precio_incluido_mxn >= 0)');

        // Solo los grupos de molotes de Antojo (#25) y Tripleta (#26); las bebidas siguen con extra manual
        $combos = DB::table('catalogo.combo_grupos')
            ->whereIn('combo_producto_id', [25, 26])
            ->where('nombre', 'ilike', '%molote%');
        $idsCombo = (clone $combos)->pluck('combo_producto_id');
        $combos->update(['precio_incluido_mxn' => '30.00', 'actualizado_en' => DB::raw('now()')]);
        DB::table('catalogo.productos')->whereIn('id', $idsCombo)->update(['actualizado_en' => DB::raw('now()')]);

        try {
            CatalogoCacheVersion::bump();
        } catch (Throwable) {
            // Sin servicio de caché disponible
        }
    }

    public function down(): void
    {
        throw new RuntimeException('El esquema consolidado no se revierte: restaura el respaldo.');
    }
};
