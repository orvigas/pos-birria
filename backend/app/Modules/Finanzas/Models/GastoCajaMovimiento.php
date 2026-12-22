<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Models;

use App\Modules\Pos\Models\CajaMovimiento;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $gasto_id
 * @property int $caja_movimiento_id
 */
class GastoCajaMovimiento extends Model
{
    protected $table = 'finanzas.gasto_caja_movimientos';

    protected $primaryKey = 'gasto_id';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['gasto_id', 'caja_movimiento_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Gasto, $this> */
    public function gasto(): BelongsTo
    {
        return $this->belongsTo(Gasto::class, 'gasto_id')->withTrashed();
    }

    /** @return BelongsTo<CajaMovimiento, $this> */
    public function cajaMovimiento(): BelongsTo
    {
        return $this->belongsTo(CajaMovimiento::class, 'caja_movimiento_id');
    }
}
