<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Finanzas\Actions\RegistrarGastoAction;
use App\Modules\Finanzas\Models\GastoCajaMovimiento;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class RegistrarMovimientoCajaAction
{
    public function __construct(
        private VerificarPinAutorizacionAction $verificarPin,
        private AuditContextResolver $contextResolver,
        private RegistrarGastoAction $registrarGasto,
        private CalcularResumenTurnoAction $calcularResumen,
    ) {}

    public function execute(
        Usuario $usuario,
        TurnoCaja $turno,
        TipoCajaMovimiento $tipo,
        string $concepto,
        string $montoMxn,
        ?string $pinAutorizacion = null,
        bool $registrarComoGasto = false,
        ?int $gastoCategoriaId = null,
        ?int $gastoTipoId = null,
        ?int $periodicidadId = null,
    ): CajaMovimiento {
        $autorizador = null;
        $autorizadorId = null;

        if (! $usuario->can('pos.caja.movimientos')) {
            if ($pinAutorizacion === null || $pinAutorizacion === '') {
                throw new DomainProblemException(403, 'PIN_AUTORIZACION_REQUERIDO', 'Se requiere permiso de supervisor o PIN de autorización para registrar movimientos de caja.');
            }

            $autorizador = $this->verificarPin->execute($usuario, $pinAutorizacion, "Movimiento de caja: {$concepto}");
            $autorizadorId = $autorizador->id;
        }

        if ($registrarComoGasto) {
            if ($tipo !== TipoCajaMovimiento::Retiro) {
                throw new DomainProblemException(422, 'GASTO_SOLO_RETIRO', 'Solo los retiros de caja pueden registrarse como gasto en Finanzas.');
            }

            $puedeRegistrarGasto = $usuario->can('finanzas.gestionar') || ($autorizador?->can('finanzas.gestionar') ?? false);
            if (! $puedeRegistrarGasto) {
                throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'Se requiere permiso de supervisor (finanzas.gestionar) para registrar el retiro como gasto.');
            }

            if ($gastoCategoriaId === null || $gastoTipoId === null || $periodicidadId === null) {
                throw new DomainProblemException(422, 'CATALOGOS_GASTO_REQUERIDOS', 'Categoría, tipo y periodicidad son obligatorios al registrar el retiro como gasto.');
            }
        }

        $movimiento = DB::transaction(function () use (
            $usuario,
            $turno,
            $tipo,
            $concepto,
            $montoMxn,
            $autorizadorId,
            $registrarComoGasto,
            $gastoCategoriaId,
            $gastoTipoId,
            $periodicidadId,
        ): CajaMovimiento {
            /** @var TurnoCaja $lockedTurno */
            $lockedTurno = TurnoCaja::query()->lockForUpdate()->findOrFail($turno->id);

            if ($lockedTurno->estado !== EstadoTurnoCaja::Abierto) {
                throw new DomainProblemException(409, 'TURNO_NO_ABIERTO', 'Solo se pueden registrar movimientos en un turno de caja abierto.');
            }

            // Con el turno bloqueado, para que dos retiros simultáneos no gasten el mismo saldo.
            if ($tipo === TipoCajaMovimiento::Retiro) {
                /** @var numeric-string $esperado */
                $esperado = $this->calcularResumen->execute($lockedTurno)['efectivo_esperado_mxn'];
                /** @var numeric-string $monto */
                $monto = $montoMxn;

                if (bccomp($monto, $esperado, 2) > 0) {
                    throw new DomainProblemException(422, 'SALDO_INSUFICIENTE', "El retiro supera el efectivo esperado en caja (\${$esperado}). Las propinas en efectivo no cuentan para este saldo.");
                }
            }

            $movimiento = CajaMovimiento::query()->create([
                'turno_caja_id' => $lockedTurno->id,
                'usuario_id' => $usuario->id,
                'tipo' => $tipo,
                'concepto' => $concepto,
                'monto_mxn' => $montoMxn,
            ]);

            $gastoId = null;
            if ($registrarComoGasto) {
                $efectivo = MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail();
                $gasto = $this->registrarGasto->execute(
                    datos: [
                        'fecha' => now('America/Mexico_City')->toDateString(),
                        'concepto' => $concepto,
                        'categoria_id' => $gastoCategoriaId,
                        'tipo_gasto_id' => $gastoTipoId,
                        'periodicidad_id' => $periodicidadId,
                        'metodo_pago_id' => $efectivo->id,
                        'monto_mxn' => $montoMxn,
                        'notas' => "Registrado desde retiro en caja (turno #{$lockedTurno->id})",
                    ],
                    usuarioId: $usuario->id,
                    pagadoDeCaja: false,
                );

                GastoCajaMovimiento::query()->create([
                    'gasto_id' => $gasto->id,
                    'caja_movimiento_id' => $movimiento->id,
                ]);
                $gastoId = $gasto->id;
            }

            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuario->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $lockedTurno->terminal_id,
                'modulo' => 'pos',
                'accion' => 'caja_movimiento',
                'paso' => $tipo->value,
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.caja_movimientos',
                'entidad_id' => (string) $movimiento->id,
                'payload' => [
                    'turno_caja_id' => $lockedTurno->id,
                    'tipo' => $tipo->value,
                    'concepto' => $concepto,
                    'monto_mxn' => $montoMxn,
                    'autorizado_por_id' => $autorizadorId ?? $usuario->id,
                    'gasto_id' => $gastoId,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);

            return $movimiento->load('usuario');
        });

        PosAlertVersion::bumpCaja($movimiento->turno_caja_id);

        return $movimiento;
    }
}
