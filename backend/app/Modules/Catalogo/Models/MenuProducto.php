<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class MenuProducto extends Pivot
{
    protected $table = 'catalogo.menu_productos';

    public $timestamps = false;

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
