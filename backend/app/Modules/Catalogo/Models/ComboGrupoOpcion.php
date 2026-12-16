<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ComboGrupoOpcion extends Pivot
{
    protected $table = 'catalogo.combo_grupo_opciones';

    public $timestamps = true;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'precio_extra_mxn' => 'decimal:2',
            'activo' => 'boolean',
        ];
    }
}
