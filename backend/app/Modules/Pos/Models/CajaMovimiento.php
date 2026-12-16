<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $turno_caja_id
 * @property int $usuario_id
 * @property TipoCajaMovimiento $tipo
 * @property string $concepto
 * @property string $monto_mxn
 * @property ?Carbon $creado_en
 */
class CajaMovimiento extends Model
{
    protected $table = 'pos.caja_movimientos';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'turno_caja_id',
        'usuario_id',
        'tipo',
        'concepto',
        'monto_mxn',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoCajaMovimiento::class,
            'monto_mxn' => 'decimal:2',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<TurnoCaja, $this> */
    public function turnoCaja(): BelongsTo
    {
        return $this->belongsTo(TurnoCaja::class, 'turno_caja_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }
}
