<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Http\Resources;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Usuario */
class UsuarioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'email' => $this->email,
            'activo' => $this->activo,
            'roles' => $this->roles->pluck('name')->values()->all(),
            'permisos' => $this->getAllPermissions()->pluck('name')->values()->all(),
        ];
    }
}
