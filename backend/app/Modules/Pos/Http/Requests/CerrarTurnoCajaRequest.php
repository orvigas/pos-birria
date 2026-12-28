<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use App\Modules\Pos\Models\TurnoCierreAnticipado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CerrarTurnoCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'efectivo_contado_cierre_mxn' => ['required', 'numeric', 'min:0'],
            'notas' => ['nullable', 'string', 'max:500'],
            'cierre_anticipado' => ['nullable', 'boolean'],
            'motivo_cierre_anticipado' => [
                'nullable',
                'string',
                Rule::in([
                    TurnoCierreAnticipado::MOTIVO_SIN_PRODUCTO,
                    TurnoCierreAnticipado::MOTIVO_CIERRE_TEMPRANO,
                    TurnoCierreAnticipado::MOTIVO_OTRO,
                ]),
            ],
            'mensaje_publico' => ['nullable', 'string', 'max:500'],
        ];
    }
}
