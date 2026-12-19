<?php

declare(strict_types=1);

namespace App\Modules\Recetas\Models;

use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Inventario\Models\Insumo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModificadorInsumo extends Model
{
    protected $table = 'recetas.modificador_insumos';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'modificador_id',
        'insumo_id',
        'cantidad_base',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'modificador_id' => 'integer',
            'insumo_id' => 'integer',
            'cantidad_base' => 'decimal:4',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Modificador, $this> */
    public function modificador(): BelongsTo
    {
        return $this->belongsTo(Modificador::class, 'modificador_id')->withTrashed();
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }
}
