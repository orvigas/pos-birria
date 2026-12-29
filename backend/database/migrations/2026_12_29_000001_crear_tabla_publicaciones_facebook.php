<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('meta.publicaciones_facebook')) {
            return;
        }

        DB::unprepared(<<<'SQL'
CREATE SCHEMA IF NOT EXISTS meta;

CREATE TABLE IF NOT EXISTS meta.publicaciones_facebook (
    id bigserial PRIMARY KEY,
    producto_id bigint,
    usuario_id bigint,
    mensaje text NOT NULL,
    imagen_url character varying(1000),
    estado character varying(24) NOT NULL DEFAULT 'pendiente',
    programado_para timestamp(0) with time zone,
    fb_post_id character varying(120),
    permalink_url character varying(1000),
    con_imagen boolean NOT NULL DEFAULT false,
    error_mensaje character varying(500),
    publicado_en timestamp(0) with time zone,
    created_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at timestamp(0) with time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_publicaciones_facebook_estado CHECK (
        (estado)::text = ANY ((ARRAY[
            'pendiente'::character varying,
            'programada'::character varying,
            'publicada'::character varying,
            'error'::character varying
        ])::text[])
    ),
    CONSTRAINT fk_publicaciones_facebook_producto FOREIGN KEY (producto_id)
        REFERENCES catalogo.productos(id) ON DELETE SET NULL,
    CONSTRAINT fk_publicaciones_facebook_usuario FOREIGN KEY (usuario_id)
        REFERENCES seguridad.usuarios(id) ON DELETE SET NULL
);

CREATE INDEX IF NOT EXISTS idx_publicaciones_facebook_created_at
    ON meta.publicaciones_facebook (created_at DESC);

CREATE INDEX IF NOT EXISTS idx_publicaciones_facebook_estado
    ON meta.publicaciones_facebook (estado);
SQL);
    }

    public function down(): void
    {
        // Migración aditiva idempotente; no elimina historial operativo en producción.
    }
};
