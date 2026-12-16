<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ComboItem extends Pivot
{
    protected $table = 'catalogo.combo_items';

    public $timestamps = true;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
        ];
    }
}
