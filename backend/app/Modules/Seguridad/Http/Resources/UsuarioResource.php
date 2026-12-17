<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Http\Resources;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** @mixin Usuario */
class UsuarioResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var list<string> $permisos */
        $permisos = [];
        if ($this->relationLoaded('roles')) {
            /** @var Role $role */
            foreach ($this->roles as $role) {
                if ($role->relationLoaded('permissions')) {
                    /** @var Permission $perm */
                    foreach ($role->permissions as $perm) {
                        $permisos[] = $perm->name;
                    }
                }
            }
        }
        if ($this->relationLoaded('permissions')) {
            /** @var Permission $perm */
            foreach ($this->permissions as $perm) {
                $permisos[] = $perm->name;
            }
        }

        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'email' => $this->email,
            'activo' => $this->activo,
            'tiene_pin' => $this->pin_hash !== null && $this->pin_hash !== '',
            'roles' => $this->relationLoaded('roles')
                ? $this->roles->pluck('name')->values()->all()
                : [],
            'permisos' => array_values(array_unique($permisos)),
        ];
    }
}
