<?php

declare(strict_types=1);

namespace App\Modules\Recetas\Models;

use App\Modules\Inventario\Models\Insumo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecetaItem extends Model
{
    protected $table = 'recetas.receta_items';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'receta_id',
        'insumo_id',
        'cantidad_base',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'receta_id' => 'integer',
            'insumo_id' => 'integer',
            'cantidad_base' => 'decimal:4',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Receta, $this> */
    public function receta(): BelongsTo
    {
        return $this->belongsTo(Receta::class, 'receta_id');
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }
}
