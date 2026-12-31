<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Finanzas\Models\Gasto;
use App\Modules\Finanzas\Models\GastoCajaMovimiento;
use App\Modules\Pos\Actions\VerificarSaldoRetiroAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class RegistrarGastoAction
{
    public function __construct(
        private AuditContextResolver $contextResolver,
        private VerificarSaldoRetiroAction $verificarSaldo,
    ) {}

    /**
     * @param  array{
     *   fecha: string,
     *   concepto: string,
     *   categoria_id: int,
     *   tipo_gasto_id: int,
     *   periodicidad_id: int,
     *   metodo_pago_id: int,
     *   monto_mxn: string,
     *   notas?: ?string
     * }  $datos
     */
    public function execute(
        array $datos,
        int $usuarioId,
        bool $pagadoDeCaja = false,
        ?int $turnoCajaId = null,
    ): Gasto {
        /** @var numeric-string $monto */
        $monto = bcadd($datos['monto_mxn'], '0', 2);
        if (bccomp($monto, '0.00', 2) <= 0) {
            throw new DomainProblemException(422, 'MONTO_INVALIDO', 'El monto del gasto debe ser mayor a cero.');
        }

        $turnoCajaAfectadoId = null;

        $gasto = DB::transaction(function () use ($datos, $monto, $usuarioId, $pagadoDeCaja, $turnoCajaId, &$turnoCajaAfectadoId): Gasto {
            $gasto = Gasto::query()->create([
                'fecha' => $datos['fecha'],
                'concepto' => trim($datos['concepto']),
                'categoria_id' => $datos['categoria_id'],
                'tipo_gasto_id' => $datos['tipo_gasto_id'],
                'periodicidad_id' => $datos['periodicidad_id'],
                'metodo_pago_id' => $datos['metodo_pago_id'],
                'monto_mxn' => $monto,
                'usuario_id' => $usuarioId,
                'notas' => isset($datos['notas']) ? trim($datos['notas']) : null,
            ]);

            if ($pagadoDeCaja) {
                $turnoQuery = TurnoCaja::query()
                    ->where('estado', EstadoTurnoCaja::Abierto)
                    ->lockForUpdate();

                if ($turnoCajaId !== null) {
                    $turnoQuery->whereKey($turnoCajaId);
                }

                /** @var ?TurnoCaja $turno */
                $turno = $turnoQuery->orderByDesc('abierto_en')->first();
                if ($turno === null) {
                    throw new DomainProblemException(
                        422,
                        'TURNO_NO_ABIERTO',
                        'No hay un turno de caja abierto para descontar este gasto en efectivo.',
                    );
                }

                $this->verificarSaldo->execute($turno, $monto);

                $movimiento = CajaMovimiento::query()->create([
                    'turno_caja_id' => $turno->id,
                    'usuario_id' => $usuarioId,
                    'tipo' => TipoCajaMovimiento::Retiro,
                    'concepto' => mb_substr("Gasto: {$gasto->concepto}", 0, 200),
                    'monto_mxn' => $monto,
                ]);

                GastoCajaMovimiento::query()->create([
                    'gasto_id' => $gasto->id,
                    'caja_movimiento_id' => $movimiento->id,
                ]);

                $ctx = $this->contextResolver->resolve();
                AuditLog::query()->create([
                    'correlation_id' => $ctx['correlation_id'],
                    'usuario_id' => $usuarioId,
                    'rol_snapshot' => $ctx['rol_snapshot'],
                    'terminal_id' => $turno->terminal_id,
                    'modulo' => 'pos',
                    'accion' => 'caja_movimiento',
                    'paso' => TipoCajaMovimiento::Retiro->value,
                    'estado' => EstadoAuditLog::Ok,
                    'entidad' => 'pos.caja_movimientos',
                    'entidad_id' => (string) $movimiento->id,
                    'payload' => [
                        'turno_caja_id' => $turno->id,
                        'tipo' => TipoCajaMovimiento::Retiro->value,
                        'concepto' => $movimiento->concepto,
                        'monto_mxn' => $monto,
                        'autorizado_por_id' => $usuarioId,
                        'gasto_id' => $gasto->id,
                    ],
                    'ip_address' => $ctx['ip_address'],
                    'user_agent' => $ctx['user_agent'],
                ]);

                $turnoCajaAfectadoId = $turno->id;
            }

            return $gasto;
        });

        if ($turnoCajaAfectadoId !== null) {
            PosAlertVersion::bumpCaja($turnoCajaAfectadoId);
        }

        return $gasto;
    }
}
