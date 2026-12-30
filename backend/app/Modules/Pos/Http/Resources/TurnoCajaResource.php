<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Resources;

use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TurnoCaja */
class TurnoCajaResource extends JsonResource
{
    /**
     * @param  array{
     *     fondo_inicial_mxn: string,
     *     ventas_efectivo_mxn: string,
     *     ventas_tarjeta_mxn: string,
     *     ventas_transferencia_mxn: string,
     *     propinas_efectivo_mxn: string,
     *     total_entradas_mxn: string,
     *     total_retiros_mxn: string,
     *     efectivo_esperado_mxn: string,
     *     efectivo_contado_cierre_mxn: ?string,
     *     diferencia_mxn: ?string
     * }  $resumen
     */
    public function __construct(
        TurnoCaja $resource,
        private readonly array $resumen,
    ) {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $links = [
            'self' => route('api.v1.caja.turnos.show', ['turno' => $this->id]),
            'movimientos' => route('api.v1.caja.turnos.movimientos.index', ['turno' => $this->id]),
        ];

        if ($this->estado !== EstadoTurnoCaja::Cerrado) {
            $links['cierre'] = route('api.v1.caja.turnos.cierre', ['turno' => $this->id]);
        }

        return [
            'id' => $this->id,
            'terminal_id' => $this->terminal_id,
            'horario_id' => $this->horario_id,
            'estado' => $this->estado->value,
            'fondo_inicial_mxn' => $this->fondo_inicial_mxn,
            'efectivo_contado_cierre_mxn' => $this->efectivo_contado_cierre_mxn,
            'abierto_en' => $this->abierto_en?->toIso8601String(),
            'cerrado_en' => $this->cerrado_en?->toIso8601String(),
            'notas' => $this->notas,
            'terminal' => $this->relationLoaded('terminal') && $this->terminal !== null ? [
                'id' => $this->terminal->id,
                'codigo' => $this->terminal->codigo,
                'nombre' => $this->terminal->nombre,
            ] : null,
            'horario' => $this->relationLoaded('horario') && $this->horario !== null ? [
                'id' => $this->horario->id,
                'nombre' => $this->horario->nombre,
            ] : null,
            'cierre_anticipado' => $this->relationLoaded('cierreAnticipado') && $this->cierreAnticipado !== null ? [
                'fecha_operativa' => $this->cierreAnticipado->fecha_operativa->toDateString(),
                'motivo' => $this->cierreAnticipado->motivo,
                'mensaje_publico' => $this->cierreAnticipado->mensaje_publico,
                'creado_en' => $this->cierreAnticipado->creado_en->toIso8601String(),
            ] : null,
            'resumen' => $this->resumen,
            'links' => $links,
        ];
    }
}
