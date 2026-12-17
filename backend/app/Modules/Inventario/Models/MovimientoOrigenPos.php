<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Enums\TipoOperacionOrigenPos;
use App\Modules\Pos\Models\OrdenItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MovimientoOrigenPos extends Model
{
    protected $table = 'inventario.movimiento_origen_pos';

    protected $primaryKey = 'movimiento_id';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['movimiento_id', 'orden_item_id', 'insumo_id', 'tipo_operacion'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo_operacion' => TipoOperacionOrigenPos::class,
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<MovimientoInventario, $this> */
    public function movimiento(): BelongsTo
    {
        return $this->belongsTo(MovimientoInventario::class, 'movimiento_id');
    }

    /** @return BelongsTo<OrdenItem, $this> */
    public function ordenItem(): BelongsTo
    {
        return $this->belongsTo(OrdenItem::class, 'orden_item_id');
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }
}
