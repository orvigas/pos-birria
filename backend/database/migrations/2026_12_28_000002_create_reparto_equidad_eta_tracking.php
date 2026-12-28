<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE IF NOT EXISTS pos.repartidor_estados (
    usuario_id bigint NOT NULL,
    estado character varying(20) DEFAULT 'DISPONIBLE'::character varying NOT NULL,
    disponible_desde timestamp(0) with time zone,
    ultima_entrega_en timestamp(0) with time zone,
    tracking_token uuid,
    actualizado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT repartidor_estados_pkey PRIMARY KEY (usuario_id),
    CONSTRAINT repartidor_estados_usuario_id_fkey FOREIGN KEY (usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE CASCADE,
    CONSTRAINT chk_repartidor_estados_estado CHECK ((estado)::text = ANY ((ARRAY['DISPONIBLE'::character varying, 'EN_RUTA'::character varying, 'EN_PAUSA'::character varying, 'FUERA_TURNO'::character varying])::text[])),
    CONSTRAINT ux_repartidor_estados_tracking_token UNIQUE (tracking_token)
);

ALTER TABLE pos.orden_repartos
    ALTER COLUMN repartidor_usuario_id DROP NOT NULL,
    ALTER COLUMN tomado_en DROP NOT NULL,
    ALTER COLUMN tomado_en DROP DEFAULT,
    ADD COLUMN IF NOT EXISTS asignado_por_usuario_id bigint,
    ADD COLUMN IF NOT EXISTS asignado_en timestamp(0) with time zone,
    ADD COLUMN IF NOT EXISTS sugerido_repartidor_id bigint,
    ADD COLUMN IF NOT EXISTS sugerido_expira_en timestamp(0) with time zone,
    ADD COLUMN IF NOT EXISTS eta_min_minutos smallint,
    ADD COLUMN IF NOT EXISTS eta_max_minutos smallint,
    ADD COLUMN IF NOT EXISTS eta_estimada_en timestamp(0) with time zone,
    ADD COLUMN IF NOT EXISTS distancia_km_snapshot numeric(6,2),
    ADD COLUMN IF NOT EXISTS ruta_token uuid;

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'orden_repartos_asignado_por_usuario_id_fkey') THEN
        ALTER TABLE pos.orden_repartos
            ADD CONSTRAINT orden_repartos_asignado_por_usuario_id_fkey
            FOREIGN KEY (asignado_por_usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE SET NULL;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'orden_repartos_sugerido_repartidor_id_fkey') THEN
        ALTER TABLE pos.orden_repartos
            ADD CONSTRAINT orden_repartos_sugerido_repartidor_id_fkey
            FOREIGN KEY (sugerido_repartidor_id) REFERENCES seguridad.usuarios(id) ON DELETE SET NULL;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'ux_orden_repartos_ruta_token') THEN
        ALTER TABLE pos.orden_repartos
            ADD CONSTRAINT ux_orden_repartos_ruta_token UNIQUE (ruta_token);
    END IF;
END $$;

ALTER TABLE pos.orden_contacto_whatsapp
    ADD COLUMN IF NOT EXISTS latitud numeric(10,7),
    ADD COLUMN IF NOT EXISTS longitud numeric(10,7);

CREATE TABLE IF NOT EXISTS pos.reparto_ubicaciones (
    id bigserial NOT NULL,
    orden_id bigint,
    repartidor_usuario_id bigint NOT NULL,
    latitud numeric(10,7) NOT NULL,
    longitud numeric(10,7) NOT NULL,
    precision_m numeric(7,2),
    velocidad_mps numeric(6,2),
    registrado_en timestamp(0) with time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT reparto_ubicaciones_pkey PRIMARY KEY (id),
    CONSTRAINT reparto_ubicaciones_orden_id_fkey FOREIGN KEY (orden_id) REFERENCES pos.ordenes(id) ON DELETE SET NULL,
    CONSTRAINT reparto_ubicaciones_repartidor_usuario_id_fkey FOREIGN KEY (repartidor_usuario_id) REFERENCES seguridad.usuarios(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_reparto_ubicaciones_orden_reg
    ON pos.reparto_ubicaciones (orden_id, registrado_en);

CREATE INDEX IF NOT EXISTS idx_reparto_ubicaciones_repartidor_reg
    ON pos.reparto_ubicaciones (repartidor_usuario_id, registrado_en);
SQL);

        if (
            Schema::hasTable('configuracion.secciones')
            && Schema::hasTable('configuracion.parametros')
            && DB::table('configuracion.secciones')->where('codigo', 'negocio')->exists()
        ) {
            $now = now()->format('Y-m-d H:i:sP');
            $seccionId = DB::table('configuracion.secciones')
                ->where('codigo', 'reparto')
                ->whereNull('eliminado_en')
                ->value('id');

            if ($seccionId === null) {
                $seccionId = DB::table('configuracion.secciones')->insertGetId([
                    'codigo' => 'reparto',
                    'nombre' => 'Reparto Equitativo, ETA y Tracking',
                    'descripcion' => 'Parámetros de asignación equitativa, cálculo de ETA y seguimiento GPS.',
                    'orden_display' => 6,
                    'activo' => true,
                    'creado_en' => $now,
                    'actualizado_en' => $now,
                ]);
            }

            $parametros = [
                [
                    'llave' => 'reparto.max_ordenes_activas',
                    'etiqueta' => 'Máximo de órdenes activas por repartidor',
                    'descripcion' => 'Límite de pedidos simultáneos en ruta por repartidor.',
                    'tipo' => 'integer',
                    'valor' => '1',
                    'orden_display' => 1,
                ],
                [
                    'llave' => 'reparto.sugerencia_timeout_seg',
                    'etiqueta' => 'Timeout de sugerencia exclusiva (seg)',
                    'descripcion' => 'Segundos antes de liberar un pedido sugerido al resto de repartidores.',
                    'tipo' => 'integer',
                    'valor' => '120',
                    'orden_display' => 2,
                ],
                [
                    'llave' => 'reparto.velocidad_promedio_kmh',
                    'etiqueta' => 'Velocidad promedio de reparto (km/h)',
                    'descripcion' => 'Velocidad estimada para fallback cuando ORS no devuelve duración.',
                    'tipo' => 'decimal',
                    'valor' => '22',
                    'orden_display' => 3,
                ],
                [
                    'llave' => 'reparto.tiempo_traslado_default_min',
                    'etiqueta' => 'Tiempo de traslado por defecto (min)',
                    'descripcion' => 'Minutos base cuando no se conoce la distancia del domicilio.',
                    'tipo' => 'integer',
                    'valor' => '12',
                    'orden_display' => 4,
                ],
                [
                    'llave' => 'reparto.buffer_operativo_min',
                    'etiqueta' => 'Buffer operativo de entrega (min)',
                    'descripcion' => 'Minutos adicionales para entrega, estacionamiento y recepción.',
                    'tipo' => 'integer',
                    'valor' => '4',
                    'orden_display' => 5,
                ],
                [
                    'llave' => 'reparto.holgura_rango_min',
                    'etiqueta' => 'Holgura de rango ETA (min)',
                    'descripcion' => 'Diferencia entre ETA mínimo y máximo mostrado al cliente.',
                    'tipo' => 'integer',
                    'valor' => '6',
                    'orden_display' => 6,
                ],
                [
                    'llave' => 'reparto.min_por_parada_adicional',
                    'etiqueta' => 'Minutos por parada adicional',
                    'descripcion' => 'Penalización por cada pedido activo previo en la misma ruta.',
                    'tipo' => 'integer',
                    'valor' => '6',
                    'orden_display' => 7,
                ],
                [
                    'llave' => 'reparto.factor_hora_pico',
                    'etiqueta' => 'Factor de hora pico',
                    'descripcion' => 'Multiplicador aplicado al traslado base en horario pico (13:00-16:00).',
                    'tipo' => 'decimal',
                    'valor' => '1.15',
                    'orden_display' => 8,
                ],
                [
                    'llave' => 'reparto.tracking_intervalo_seg',
                    'etiqueta' => 'Intervalo de envío GPS (seg)',
                    'descripcion' => 'Frecuencia mínima de actualización de ubicación del repartidor.',
                    'tipo' => 'integer',
                    'valor' => '12',
                    'orden_display' => 9,
                ],
            ];

            foreach ($parametros as $p) {
                $existe = DB::table('configuracion.parametros')
                    ->where('llave', $p['llave'])
                    ->whereNull('eliminado_en')
                    ->exists();
                if (! $existe) {
                    DB::table('configuracion.parametros')->insert([
                        'llave' => $p['llave'],
                        'seccion_id' => $seccionId,
                        'etiqueta' => $p['etiqueta'],
                        'descripcion' => $p['descripcion'],
                        'tipo' => $p['tipo'],
                        'valor' => $p['valor'],
                        'valor_default' => $p['valor'],
                        'es_publico' => false,
                        'requerido' => true,
                        'orden_display' => $p['orden_display'],
                        'activo' => true,
                        'actualizado_en' => $now,
                        'creado_en' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS pos.reparto_ubicaciones;
DROP TABLE IF EXISTS pos.repartidor_estados;

ALTER TABLE pos.orden_contacto_whatsapp
    DROP COLUMN IF EXISTS latitud,
    DROP COLUMN IF EXISTS longitud;

ALTER TABLE pos.orden_repartos
    DROP CONSTRAINT IF EXISTS orden_repartos_asignado_por_usuario_id_fkey,
    DROP CONSTRAINT IF EXISTS orden_repartos_sugerido_repartidor_id_fkey,
    DROP CONSTRAINT IF EXISTS ux_orden_repartos_ruta_token,
    DROP COLUMN IF EXISTS asignado_por_usuario_id,
    DROP COLUMN IF EXISTS asignado_en,
    DROP COLUMN IF EXISTS sugerido_repartidor_id,
    DROP COLUMN IF EXISTS sugerido_expira_en,
    DROP COLUMN IF EXISTS eta_min_minutos,
    DROP COLUMN IF EXISTS eta_max_minutos,
    DROP COLUMN IF EXISTS eta_estimada_en,
    DROP COLUMN IF EXISTS distancia_km_snapshot,
    DROP COLUMN IF EXISTS ruta_token;
SQL);
    }
};
