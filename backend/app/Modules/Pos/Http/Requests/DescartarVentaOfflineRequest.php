<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DescartarVentaOfflineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_uuid' => ['required', 'uuid'],
            'motivo' => ['required', 'string', 'max:500'],
            'pin_autorizacion' => ['nullable', 'string', 'min:4', 'max:16'],
            'payload' => ['required', 'array'],
        ];
    }
}
