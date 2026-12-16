<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class MenuProducto extends Pivot
{
    protected $table = 'catalogo.menu_productos';

    public $timestamps = true;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'precio_menu_mxn' => 'decimal:2',
            'orden_display' => 'integer',
            'activo' => 'boolean',
        ];
    }
}
