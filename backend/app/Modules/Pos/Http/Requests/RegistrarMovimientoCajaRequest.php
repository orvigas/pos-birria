<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use App\Modules\Pos\Enums\TipoCajaMovimiento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarMovimientoCajaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'tipo' => ['required', Rule::enum(TipoCajaMovimiento::class)],
            'concepto' => ['required', 'string', 'min:3', 'max:255'],
            'monto_mxn' => ['required', 'numeric', 'gt:0'],
            'pin_autorizacion' => ['nullable', 'string', 'min:4', 'max:12'],
        ];
    }
}
