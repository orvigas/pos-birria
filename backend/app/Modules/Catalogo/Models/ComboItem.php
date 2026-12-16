<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Relations\Pivot;

class ComboItem extends Pivot
{
    protected $table = 'catalogo.combo_items';

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
        ];
    }
}
