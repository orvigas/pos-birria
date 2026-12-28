<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const string FECHA_OPERATIVA = '2026-12-27';

    public function up(): void
    {
        $efectivoId = DB::table('pos.metodos_pago')
            ->where('codigo', 'EFECTIVO')
            ->whereNull('eliminado_en')
            ->value('id');

        $tipoVariableId = DB::table('finanzas.gasto_tipos')
            ->where('nombre', 'Variable')
            ->whereNull('eliminado_en')
            ->value('id');

        $periodicidadUnicoId = DB::table('finanzas.periodicidades')
            ->where('nombre', 'Único')
            ->whereNull('eliminado_en')
            ->value('id');

        $catInsumosId = DB::table('finanzas.gasto_categorias')
            ->where('nombre', 'Materia prima e insumos')
            ->whereNull('eliminado_en')
            ->value('id');

        $catOtrosId = DB::table('finanzas.gasto_categorias')
            ->where('nombre', 'Otros')
            ->whereNull('eliminado_en')
            ->value('id') ?? $catInsumosId;

        if (
            $efectivoId === null
            || $tipoVariableId === null
            || $periodicidadUnicoId === null
            || $catInsumosId === null
        ) {
            return;
        }

        $retirosPendientes = DB::table('pos.caja_movimientos as cm')
            ->where('cm.tipo', 'retiro')
            ->whereRaw("DATE(cm.creado_en AT TIME ZONE 'America/Mexico_City') = ?", [self::FECHA_OPERATIVA])
            ->whereIn(DB::raw('LOWER(TRIM(cm.concepto))'), ['hielo', 'agua ciel', 'masa', 'maruchan'])
            ->whereNotExists(static function ($query): void {
                $query->select(DB::raw(1))
                    ->from('finanzas.gasto_caja_movimientos as gcm')
                    ->whereColumn('gcm.caja_movimiento_id', 'cm.id');
            })
            ->orderBy('cm.id')
            ->get(['cm.id', 'cm.usuario_id', 'cm.concepto', 'cm.monto_mxn', 'cm.turno_caja_id']);

        foreach ($retirosPendientes as $mov) {
            DB::transaction(static function () use (
                $mov,
                $efectivoId,
                $tipoVariableId,
                $periodicidadUnicoId,
                $catInsumosId,
                $catOtrosId,
            ): void {
                $yaVinculado = DB::table('finanzas.gasto_caja_movimientos')
                    ->where('caja_movimiento_id', $mov->id)
                    ->exists();

                if ($yaVinculado) {
                    return;
                }

                $conceptoNorm = mb_strtolower(trim((string) $mov->concepto));
                $categoriaId = $conceptoNorm === 'maruchan' ? (int) $catOtrosId : (int) $catInsumosId;
                $ahora = now('America/Mexico_City');

                $gastoId = DB::table('finanzas.gastos')->insertGetId([
                    'fecha' => self::FECHA_OPERATIVA,
                    'concepto' => trim((string) $mov->concepto),
                    'categoria_id' => $categoriaId,
                    'tipo_gasto_id' => (int) $tipoVariableId,
                    'periodicidad_id' => (int) $periodicidadUnicoId,
                    'metodo_pago_id' => (int) $efectivoId,
                    'monto_mxn' => bcadd((string) $mov->monto_mxn, '0', 2),
                    'usuario_id' => (int) $mov->usuario_id,
                    'notas' => "Backfill TKT-048 desde retiro de caja #{$mov->id} (turno #{$mov->turno_caja_id})",
                    'creado_en' => $ahora,
                    'actualizado_en' => $ahora,
                ]);

                DB::table('finanzas.gasto_caja_movimientos')->insert([
                    'gasto_id' => $gastoId,
                    'caja_movimiento_id' => (int) $mov->id,
                    'creado_en' => $ahora,
                ]);
            });
        }
    }

    public function down(): void
    {
        // Backfill aditivo no destructivo: no se eliminan gastos históricos en rollback.
    }
};
