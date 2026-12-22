<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Models;

use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\UnidadMedida;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $merma_id
 * @property int $insumo_id
 * @property string $cantidad
 * @property int $unidad_id
 */
class MermaInsumo extends Model
{
    protected $table = 'finanzas.merma_insumos';

    protected $primaryKey = 'merma_id';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['merma_id', 'insumo_id', 'cantidad', 'unidad_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'decimal:4',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Merma, $this> */
    public function merma(): BelongsTo
    {
        return $this->belongsTo(Merma::class, 'merma_id');
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }

    /** @return BelongsTo<UnidadMedida, $this> */
    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_id')->withTrashed();
    }
}
