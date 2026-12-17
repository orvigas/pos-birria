<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * @property int $producto_id
 * @property int $imagen_id
 * @property bool $es_principal
 * @property int $orden_display
 */
class ProductoImagen extends Pivot
{
    protected $table = 'catalogo.producto_imagenes';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    public $incrementing = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'es_principal' => 'boolean',
            'orden_display' => 'integer',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }
}
