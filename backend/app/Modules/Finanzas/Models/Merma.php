<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Models;

use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property ?int $turno_caja_id
 * @property int $motivo_id
 * @property string $costo_total_mxn
 * @property int $usuario_id
 * @property ?string $notas
 * @property Carbon $creado_en
 */
class Merma extends Model
{
    protected $table = 'finanzas.mermas';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'turno_caja_id',
        'motivo_id',
        'costo_total_mxn',
        'usuario_id',
        'notas',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'costo_total_mxn' => 'decimal:2',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<TurnoCaja, $this> */
    public function turnoCaja(): BelongsTo
    {
        return $this->belongsTo(TurnoCaja::class, 'turno_caja_id');
    }

    /** @return BelongsTo<MermaMotivo, $this> */
    public function motivo(): BelongsTo
    {
        return $this->belongsTo(MermaMotivo::class, 'motivo_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }

    /** @return HasOne<MermaInsumo, $this> */
    public function insumoDetalle(): HasOne
    {
        return $this->hasOne(MermaInsumo::class, 'merma_id');
    }

    /** @return HasOne<MermaProducto, $this> */
    public function productoDetalle(): HasOne
    {
        return $this->hasOne(MermaProducto::class, 'merma_id');
    }
}
