<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class InsumoProveedor extends Pivot
{
    protected $table = 'inventario.insumo_proveedores';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['ultimo_costo_mxn' => 'decimal:4'];
    }
}
