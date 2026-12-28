<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Models\HorarioExcepcion;
use App\Modules\Catalogo\Services\ServicioEstadoService;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class AbrirTurnoCajaAction
{
    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    public function execute(
        Usuario $usuario,
        int $terminalId,
        int $horarioId,
        string $fondoInicialMxn,
        ?string $notas = null,
        bool $forzarDiaCerrado = false,
    ): TurnoCaja {
        if (! $usuario->can('pos.turno.abrir')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para abrir turno de caja.');
        }

        $hoy = CarbonImmutable::now(ServicioEstadoService::TZ)->toDateString();
        $excepcionCerrado = HorarioExcepcion::query()
            ->activos()
            ->whereDate('fecha', $hoy)
            ->where('tipo', HorarioExcepcion::TIPO_CERRADO)
            ->first();

        if ($excepcionCerrado !== null && ! $forzarDiaCerrado) {
            throw new DomainProblemException(
                409,
                'DIA_MARCADO_CERRADO',
                'Hoy está marcado como día sin servicio en el calendario de excepciones. Confirma si deseas abrir turno de todas formas.',
                details: [
                    'fecha' => $hoy,
                    'motivo_interno' => $excepcionCerrado->motivo_interno,
                ],
            );
        }

        return DB::transaction(function () use ($usuario, $terminalId, $horarioId, $fondoInicialMxn, $notas, $forzarDiaCerrado, $excepcionCerrado): TurnoCaja {
            $existeActivo = TurnoCaja::query()
                ->where('terminal_id', $terminalId)
                ->whereIn('estado', [EstadoTurnoCaja::Abierto->value, EstadoTurnoCaja::Bloqueado->value])
                ->lockForUpdate()
                ->exists();

            if ($existeActivo) {
                throw new DomainProblemException(409, 'TURNO_YA_ABIERTO', 'La terminal ya cuenta con un turno de caja abierto o bloqueado.');
            }

            $turno = TurnoCaja::query()->create([
                'terminal_id' => $terminalId,
                'usuario_apertura_id' => $usuario->id,
                'horario_id' => $horarioId,
                'fondo_inicial_mxn' => $fondoInicialMxn,
                'estado' => EstadoTurnoCaja::Abierto,
                'abierto_en' => now(),
                'notas' => $notas,
            ]);

            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuario->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $terminalId,
                'modulo' => 'pos',
                'accion' => 'abrir_turno',
                'paso' => 'turno_abierto',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.turnos_caja',
                'entidad_id' => (string) $turno->id,
                'payload' => [
                    'fondo_inicial_mxn' => $fondoInicialMxn,
                    'horario_id' => $horarioId,
                    'forzar_dia_cerrado' => $forzarDiaCerrado && $excepcionCerrado !== null,
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);

            return $turno->load(['terminal', 'horario', 'usuarioApertura', 'usuarioCierre', 'movimientos']);
        });
    }
}
