<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE SCHEMA IF NOT EXISTS marketing;

CREATE TABLE IF NOT EXISTS marketing.campanas_promocionales (
    id bigserial PRIMARY KEY,
    codigo character varying(60) NOT NULL UNIQUE,
    nombre character varying(120) NOT NULL,
    tipo character varying(30) NOT NULL,
    descripcion text,
    producto_regalo_id bigint NOT NULL,
    consumo_minimo_entre_semana_mxn numeric(10,2) NOT NULL DEFAULT 100.00,
    consumo_minimo_fin_semana_mxn numeric(10,2) NOT NULL DEFAULT 135.00,
    vigencia_dias_cupon integer NOT NULL DEFAULT 10,
    tope_canjes integer,
    canjes_realizados integer NOT NULL DEFAULT 0,
    tope_mensual_por_cliente integer,
    activo boolean NOT NULL DEFAULT true,
    inicia_en timestamp(0) with time zone,
    termina_en timestamp(0) with time zone,
    created_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_campanas_promocionales_tipo CHECK (
        (tipo)::text = ANY ((ARRAY[
            'BIENVENIDA_CLUB'::character varying,
            'REFERIDO_AMIGO'::character varying,
            'REFERIDO_PREMIO'::character varying,
            'DINAMICA_FACEBOOK'::character varying
        ])::text[])
    ),
    CONSTRAINT fk_campanas_producto_regalo FOREIGN KEY (producto_regalo_id)
        REFERENCES catalogo.productos(id) ON DELETE RESTRICT
);

CREATE TABLE IF NOT EXISTS marketing.clientes_club (
    id bigserial PRIMARY KEY,
    wa_id character varying(40) NOT NULL UNIQUE,
    nombre character varying(120),
    codigo_referido character varying(24) NOT NULL UNIQUE,
    referido_por_cliente_id bigint,
    opt_in_en timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_clientes_club_referente FOREIGN KEY (referido_por_cliente_id)
        REFERENCES marketing.clientes_club(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS marketing.cupones (
    id bigserial PRIMARY KEY,
    codigo character varying(32) NOT NULL UNIQUE,
    campana_id bigint NOT NULL,
    cliente_club_id bigint,
    producto_regalo_id bigint NOT NULL,
    orden_id bigint,
    estado character varying(20) NOT NULL DEFAULT 'emitido',
    consumo_minimo_mxn numeric(10,2),
    descuento_aplicado_mxn numeric(10,2),
    referido_por_cliente_id bigint,
    expira_en timestamp(0) with time zone,
    reservado_en timestamp(0) with time zone,
    canjeado_en timestamp(0) with time zone,
    created_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_cupones_estado CHECK (
        (estado)::text = ANY ((ARRAY[
            'emitido'::character varying,
            'reservado'::character varying,
            'canjeado'::character varying,
            'expirado'::character varying,
            'anulado'::character varying
        ])::text[])
    ),
    CONSTRAINT fk_cupones_campana FOREIGN KEY (campana_id)
        REFERENCES marketing.campanas_promocionales(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cupones_cliente_club FOREIGN KEY (cliente_club_id)
        REFERENCES marketing.clientes_club(id) ON DELETE SET NULL,
    CONSTRAINT fk_cupones_producto_regalo FOREIGN KEY (producto_regalo_id)
        REFERENCES catalogo.productos(id) ON DELETE RESTRICT,
    CONSTRAINT fk_cupones_orden FOREIGN KEY (orden_id)
        REFERENCES pos.ordenes(id) ON DELETE SET NULL,
    CONSTRAINT fk_cupones_referente FOREIGN KEY (referido_por_cliente_id)
        REFERENCES marketing.clientes_club(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_campanas_promocionales_tipo_activo
    ON marketing.campanas_promocionales (tipo, activo);

CREATE INDEX IF NOT EXISTS idx_cupones_campana_estado
    ON marketing.cupones (campana_id, estado);

CREATE INDEX IF NOT EXISTS idx_cupones_orden_id
    ON marketing.cupones (orden_id);

CREATE INDEX IF NOT EXISTS idx_cupones_cliente_club_id
    ON marketing.cupones (cliente_club_id);
SQL);

        $this->sembrarCampanasIniciales();
    }

    public function down(): void
    {
        // Migración aditiva idempotente; no elimina historial operativo en producción.
    }

    private function sembrarCampanasIniciales(): void
    {
        $hasAgua = DB::table('catalogo.productos')->where('id', 19)->exists();
        $hasCafe = DB::table('catalogo.productos')->where('id', 22)->exists();

        if (! $hasAgua && ! $hasCafe) {
            return;
        }

        $now = now()->format('Y-m-d H:i:sP');

        $campanas = [];

        if ($hasAgua) {
            $campanas[] = [
                'codigo' => 'club-bienvenida-agua',
                'nombre' => 'Club Birriero — Agua Fresca 1/2 L',
                'tipo' => 'BIENVENIDA_CLUB',
                'descripcion' => 'Regalo de bienvenida al unirse al Club Birriero vía WhatsApp (1 por número de por vida).',
                'producto_regalo_id' => 19,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 10,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => 1,
                'activo' => true,
            ];
            $campanas[] = [
                'codigo' => 'referido-amigo-agua',
                'nombre' => 'Referido Amigo — Agua Fresca 1/2 L',
                'tipo' => 'REFERIDO_AMIGO',
                'descripcion' => 'Regalo para amigo nuevo invitado mediante código MUNECO-XXXX.',
                'producto_regalo_id' => 19,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 14,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => 1,
                'activo' => true,
            ];
            $campanas[] = [
                'codigo' => 'referido-premio-agua',
                'nombre' => 'Premio Referente — Agua Fresca 1/2 L',
                'tipo' => 'REFERIDO_PREMIO',
                'descripcion' => 'Premio para quien refiere cuando el amigo nuevo paga su pedido (tope 5/mes).',
                'producto_regalo_id' => 19,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 14,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => 5,
                'activo' => true,
            ];
        }

        if ($hasCafe) {
            $campanas[] = [
                'codigo' => 'dinamica-facebook-cafe',
                'nombre' => 'Dinámica Facebook — Café de Olla',
                'tipo' => 'DINAMICA_FACEBOOK',
                'descripcion' => 'Cupón manual de un solo uso para ganadores de dinámicas en Facebook.',
                'producto_regalo_id' => 22,
                'consumo_minimo_entre_semana_mxn' => '0.00',
                'consumo_minimo_fin_semana_mxn' => '0.00',
                'vigencia_dias_cupon' => 14,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => null,
                'activo' => true,
            ];
        }

        foreach ($campanas as $campana) {
            if (! DB::table('marketing.campanas_promocionales')->where('codigo', $campana['codigo'])->exists()) {
                DB::table('marketing.campanas_promocionales')->insert([
                    ...$campana,
                    'canjes_realizados' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }
};
