<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Índices B-tree compuestos para paginación eficiente (cursor y offset) en PostgreSQL 16
        DB::statement('CREATE INDEX IF NOT EXISTS idx_pos_caja_movimientos_turno_id ON pos.caja_movimientos (turno_caja_id, id DESC)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_pos_turnos_caja_terminal_abierto_id ON pos.turnos_caja (terminal_id, abierto_en DESC, id DESC)');
        DB::statement('CREATE INDEX IF NOT EXISTS idx_pos_ordenes_turno_id ON pos.ordenes (turno_caja_id, id DESC)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS pos.idx_pos_ordenes_turno_id');
        DB::statement('DROP INDEX IF EXISTS pos.idx_pos_turnos_caja_terminal_abierto_id');
        DB::statement('DROP INDEX IF EXISTS pos.idx_pos_caja_movimientos_turno_id');
    }
};
