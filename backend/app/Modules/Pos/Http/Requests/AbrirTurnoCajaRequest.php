<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Seguridad\Models\Terminal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AbrirTurnoCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'terminal_id' => ['required', 'integer', Rule::exists(Terminal::class, 'id')->whereNull('eliminado_en')],
            'horario_id' => ['required', 'integer', Rule::exists(Horario::class, 'id')->whereNull('eliminado_en')->where('activo', true)],
            'fondo_inicial_mxn' => ['required', 'numeric', 'min:0'],
            'notas' => ['nullable', 'string', 'max:500'],
            'forzar_dia_cerrado' => ['nullable', 'boolean'],
        ];
    }
}
