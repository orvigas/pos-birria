<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property int $insumo_id
 * @property TipoMovimientoInventario $tipo
 * @property string $cantidad
 * @property string $costo_unitario_mxn
 * @property string $correlation_id
 */
class MovimientoInventario extends Model
{
    protected $table = 'inventario.movimientos';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'insumo_id',
        'tipo',
        'cantidad',
        'costo_unitario_mxn',
        'correlation_id',
        'usuario_id',
        'notas',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoMovimientoInventario::class,
            'cantidad' => 'decimal:4',
            'costo_unitario_mxn' => 'decimal:4',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }

    /** @return HasOne<MovimientoOrigenPos, $this> */
    public function origenPos(): HasOne
    {
        return $this->hasOne(MovimientoOrigenPos::class, 'movimiento_id');
    }
}
