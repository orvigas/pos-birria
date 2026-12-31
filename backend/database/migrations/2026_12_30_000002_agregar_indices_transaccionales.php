<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** CREATE/DROP INDEX CONCURRENTLY no puede ejecutarse dentro de una transacción. */
    public $withinTransaction = false;

    /** Índice => [esquema, definición]. */
    private const INDICES = [
        'idx_pos_orden_items_orden_id' => ['pos', 'pos.orden_items (orden_id)'],
        'idx_pos_orden_pagos_orden_id' => ['pos', 'pos.orden_pagos (orden_id)'],
        'idx_pos_oim_orden_item_id' => ['pos', 'pos.orden_item_modificadores (orden_item_id)'],
        'idx_pos_ordenes_estado_cobrado_en' => ['pos', 'pos.ordenes (estado_id, cobrado_en DESC) WHERE cobrado_en IS NOT NULL'],
        'idx_inv_movimientos_tipo_creado_en' => ['inventario', 'inventario.movimientos (tipo, creado_en DESC)'],
    ];

    public function up(): void
    {
        foreach (self::INDICES as $nombre => [$esquema, $definicion]) {
            // Un CONCURRENTLY fallido deja el índice marcado INVALID e IF NOT EXISTS lo
            // omitiría para siempre: se retira antes de crearlo. La migración que falla no
            // queda registrada, así que el siguiente despliegue pasa de nuevo por aquí.
            if ($this->esInvalido($esquema, $nombre)) {
                DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$esquema}.{$nombre}");
            }

            DB::statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$nombre} ON {$definicion}");
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as $nombre => [$esquema]) {
            DB::statement("DROP INDEX CONCURRENTLY IF EXISTS {$esquema}.{$nombre}");
        }
    }

    private function esInvalido(string $esquema, string $nombre): bool
    {
        return DB::selectOne(
            'SELECT 1 FROM pg_index i
             JOIN pg_class c ON c.oid = i.indexrelid
             JOIN pg_namespace n ON n.oid = c.relnamespace
             WHERE n.nspname = ? AND c.relname = ? AND NOT i.indisvalid',
            [$esquema, $nombre],
        ) !== null;
    }
};
