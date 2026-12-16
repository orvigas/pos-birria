<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use App\Modules\Pos\Models\MetodoPago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarPagosOrdenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'pagos' => ['required', 'array', 'min:1'],
            'pagos.*.metodo_pago_id' => ['required', 'integer', Rule::exists(MetodoPago::class, 'id')->whereNull('eliminado_en')],
            'pagos.*.monto_mxn' => ['required', 'numeric', 'gt:0'],
            'pagos.*.monto_recibido_mxn' => ['nullable', 'numeric', 'gt:0'],
            'pagos.*.propina_mxn' => ['nullable', 'numeric', 'min:0'],
            'pagos.*.referencia' => ['nullable', 'string', 'max:100'],
        ];
    }
}
