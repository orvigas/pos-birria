<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use App\Modules\Pos\Models\MotivoCancelacion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CancelarOrdenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'motivo_id' => ['required', 'integer', Rule::exists(MotivoCancelacion::class, 'id')->whereNull('eliminado_en')],
            'pin_autorizacion' => ['required', 'string', 'min:4', 'max:16'],
            'reingresa_stock' => ['nullable', 'boolean'],
            'detalle' => ['nullable', 'string', 'max:500'],
        ];
    }
}
