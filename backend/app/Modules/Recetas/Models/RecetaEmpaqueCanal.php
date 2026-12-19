<?php

declare(strict_types=1);

namespace App\Modules\Recetas\Models;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Pos\Models\CanalVenta;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecetaEmpaqueCanal extends Model
{
    protected $table = 'recetas.receta_empaque_canal';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'producto_id',
        'canal_venta_id',
        'insumo_id',
        'cantidad_base',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'producto_id' => 'integer',
            'canal_venta_id' => 'integer',
            'insumo_id' => 'integer',
            'cantidad_base' => 'decimal:4',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    /** @return BelongsTo<CanalVenta, $this> */
    public function canalVenta(): BelongsTo
    {
        return $this->belongsTo(CanalVenta::class, 'canal_venta_id')->withTrashed();
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }
}
