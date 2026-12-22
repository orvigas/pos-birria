<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Models;

use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $merma_id
 * @property int $producto_id
 * @property int $cantidad
 */
class MermaProducto extends Model
{
    protected $table = 'finanzas.merma_productos';

    protected $primaryKey = 'merma_id';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['merma_id', 'producto_id', 'cantidad'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Merma, $this> */
    public function merma(): BelongsTo
    {
        return $this->belongsTo(Merma::class, 'merma_id');
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }
}
