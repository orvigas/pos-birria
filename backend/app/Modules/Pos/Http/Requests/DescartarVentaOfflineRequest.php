<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

class DescartarVentaOfflineRequest extends FormRequest
{
    private const MAX_PAYLOAD_BYTES = 65536;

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
            'payload' => ['required', 'array', $this->limitarTamano(...)],
            'payload.client_uuid' => ['required', 'string', 'same:client_uuid'],
            'payload.items' => ['required', 'array', 'max:200'],
            'created_at' => ['nullable', 'string', 'date', 'max:40'],
            'total_centavos' => ['nullable', 'integer', 'min:0'],
            'last_error' => ['nullable', 'string', 'max:1000'],
        ];
    }

    private function limitarTamano(string $atributo, mixed $valor, Closure $fallar): void
    {
        $json = (string) json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (strlen($json) > self::MAX_PAYLOAD_BYTES) {
            $fallar('La venta excede el tamaño máximo de 64 KB.');
        }
    }
}
