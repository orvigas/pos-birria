<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Services;

use App\Modules\Catalogo\Models\HorarioExcepcion;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Models\TurnoCierreAnticipado;
use Carbon\CarbonImmutable;

final readonly class ServicioEstadoService
{
    public const TZ = 'America/Mexico_City';

    public const MENSAJE_CIERRE_GENERICO = '🙏 Por el momento ya no tenemos servicio disponible por hoy. ¡Gracias por tu preferencia, te esperamos en nuestro próximo horario!';

    /**
     * @return array{
     *     fecha: string,
     *     tipo: 'cierre_anticipado'|'cerrado'|'horario_especial'|'normal',
     *     acepta_pedidos: bool,
     *     motivo: ?string,
     *     mensaje_publico: ?string,
     *     hora_inicio: ?string,
     *     hora_fin: ?string
     * }
     */
    public function estadoHoy(?CarbonImmutable $ahora = null): array
    {
        $now = ($ahora ?? CarbonImmutable::now(self::TZ))->setTimezone(self::TZ);
        $hoy = $now->toDateString();

        $cierreAnticipado = TurnoCierreAnticipado::query()
            ->whereDate('fecha_operativa', $hoy)
            ->orderByDesc('creado_en')
            ->orderByDesc('turno_caja_id')
            ->first();

        if ($cierreAnticipado !== null) {
            $turnoAbierto = TurnoCaja::query()
                ->whereIn('estado', [EstadoTurnoCaja::Abierto->value, EstadoTurnoCaja::Bloqueado->value])
                ->exists();

            $turnoPosterior = TurnoCaja::query()
                ->where(function ($query) use ($cierreAnticipado): void {
                    $query->where('abierto_en', '>', $cierreAnticipado->creado_en)
                        ->orWhere(function ($subQuery) use ($cierreAnticipado): void {
                            $subQuery->where('abierto_en', '>=', $cierreAnticipado->creado_en)
                                ->where('id', '>', $cierreAnticipado->turno_caja_id);
                        });
                })
                ->exists();

            if (! $turnoAbierto && ! $turnoPosterior) {
                return [
                    'fecha' => $hoy,
                    'tipo' => 'cierre_anticipado',
                    'acepta_pedidos' => false,
                    'motivo' => $cierreAnticipado->motivo,
                    'mensaje_publico' => $cierreAnticipado->mensaje_publico,
                    'hora_inicio' => null,
                    'hora_fin' => null,
                ];
            }
        }

        $excepcion = HorarioExcepcion::query()
            ->activos()
            ->whereDate('fecha', $hoy)
            ->first();

        if ($excepcion !== null) {
            $mensajeCustom = $excepcion->mensaje_publico !== null ? trim($excepcion->mensaje_publico) : '';

            if ($excepcion->tipo === HorarioExcepcion::TIPO_CERRADO) {
                return [
                    'fecha' => $hoy,
                    'tipo' => 'cerrado',
                    'acepta_pedidos' => false,
                    'motivo' => $excepcion->motivo_interno,
                    'mensaje_publico' => $mensajeCustom !== '' ? $mensajeCustom : self::MENSAJE_CIERRE_GENERICO,
                    'hora_inicio' => null,
                    'hora_fin' => null,
                ];
            }

            if ($excepcion->tipo === HorarioExcepcion::TIPO_HORARIO_ESPECIAL) {
                $horaInicio = $excepcion->hora_inicio !== null ? substr((string) $excepcion->hora_inicio, 0, 5) : null;
                $horaFin = $excepcion->hora_fin !== null ? substr((string) $excepcion->hora_fin, 0, 5) : null;

                return [
                    'fecha' => $hoy,
                    'tipo' => 'horario_especial',
                    'acepta_pedidos' => true,
                    'motivo' => $excepcion->motivo_interno,
                    'mensaje_publico' => $mensajeCustom !== ''
                        ? $mensajeCustom
                        : "Hoy operamos con horario especial de {$horaInicio} a {$horaFin}.",
                    'hora_inicio' => $horaInicio,
                    'hora_fin' => $horaFin,
                ];
            }
        }

        return [
            'fecha' => $hoy,
            'tipo' => 'normal',
            'acepta_pedidos' => true,
            'motivo' => null,
            'mensaje_publico' => null,
            'hora_inicio' => null,
            'hora_fin' => null,
        ];
    }
}
