<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VerificarPinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'string', 'min:4', 'max:12'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ];
    }
}
