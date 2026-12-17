<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Actions;

use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Enums\TipoOperacionOrigenPos;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\MovimientoInventario;
use App\Modules\Inventario\Models\MovimientoOrigenPos;
use App\Modules\Inventario\Models\SaldoInventario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class RegistrarMovimientoInventarioAction
{
    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(
        Insumo $insumo,
        TipoMovimientoInventario $tipo,
        string $cantidad,
        string $costoUnitarioMxn = '0.0000',
        ?int $usuarioId = null,
        ?string $notas = null,
        ?int $ordenItemId = null,
        ?TipoOperacionOrigenPos $tipoOperacionPos = null,
    ): MovimientoInventario {
        /** @var numeric-string $delta */
        $delta = bcadd($cantidad, '0', 4);
        if (bccomp($delta, '0.0000', 4) === 0) {
            throw new DomainProblemException(422, 'CANTIDAD_INVALIDA', 'La cantidad del movimiento no puede ser cero.');
        }

        /** @var numeric-string $costo */
        $costo = bcadd($costoUnitarioMxn, '0', 4);
        $ctx = $this->contextResolver->resolve();

        return DB::transaction(static function () use ($insumo, $tipo, $delta, $costo, $ctx, $usuarioId, $notas, $ordenItemId, $tipoOperacionPos): MovimientoInventario {
            $saldo = SaldoInventario::query()->lockForUpdate()->find($insumo->id);
            if ($saldo === null) {
                $saldo = SaldoInventario::query()->create([
                    'insumo_id' => $insumo->id,
                    'cantidad_actual' => '0.0000',
                ]);
            }

            /** @var numeric-string $actual */
            $actual = (string) $saldo->cantidad_actual;
            $nuevoSaldo = bcadd($actual, $delta, 4);
            $saldo->update(['cantidad_actual' => $nuevoSaldo]);

            $movimiento = MovimientoInventario::query()->create([
                'insumo_id' => $insumo->id,
                'tipo' => $tipo,
                'cantidad' => $delta,
                'costo_unitario_mxn' => $costo,
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuarioId ?? $ctx['usuario_id'],
                'notas' => $notas,
            ]);

            if ($ordenItemId !== null) {
                MovimientoOrigenPos::query()->create([
                    'movimiento_id' => $movimiento->id,
                    'orden_item_id' => $ordenItemId,
                    'insumo_id' => $insumo->id,
                    'tipo_operacion' => $tipoOperacionPos ?? TipoOperacionOrigenPos::Venta,
                ]);
            }

            return $movimiento;
        });
    }
}
