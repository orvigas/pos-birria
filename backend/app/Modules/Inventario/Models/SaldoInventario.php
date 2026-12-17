<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $insumo_id
 * @property string $cantidad_actual
 */
class SaldoInventario extends Model
{
    protected $table = 'inventario.saldos';

    protected $primaryKey = 'insumo_id';

    public $incrementing = false;

    public const CREATED_AT = null;

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['insumo_id', 'cantidad_actual'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad_actual' => 'decimal:4',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }
}
