<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Http\Resources;

use App\Modules\Seguridad\Models\Terminal;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Terminal */
class TerminalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'activa' => $this->activa,
        ];
    }
}
