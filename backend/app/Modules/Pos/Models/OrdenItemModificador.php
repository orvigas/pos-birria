<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Catalogo\Models\Modificador;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenItemModificador extends Model
{
    protected $table = 'pos.orden_item_modificadores';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'orden_item_id',
        'modificador_id',
        'nombre_snapshot',
        'precio_extra_mxn',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'precio_extra_mxn' => 'decimal:2',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<OrdenItem, $this> */
    public function ordenItem(): BelongsTo
    {
        return $this->belongsTo(OrdenItem::class, 'orden_item_id');
    }

    /** @return BelongsTo<Modificador, $this> */
    public function modificador(): BelongsTo
    {
        return $this->belongsTo(Modificador::class, 'modificador_id')->withTrashed();
    }
}
