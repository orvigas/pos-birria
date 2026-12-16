<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenItemComponente extends Model
{
    protected $table = 'pos.orden_item_componentes';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'orden_item_id',
        'componente_producto_id',
        'nombre_snapshot',
        'cantidad',
        'precio_extra_total_mxn',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'precio_extra_total_mxn' => 'decimal:2',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<OrdenItem, $this> */
    public function ordenItem(): BelongsTo
    {
        return $this->belongsTo(OrdenItem::class, 'orden_item_id');
    }

    /** @return BelongsTo<Producto, $this> */
    public function componenteProducto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'componente_producto_id')->withTrashed();
    }
}
