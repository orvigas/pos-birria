<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $turno_caja_id
 * @property Carbon $fecha_operativa
 * @property string $motivo
 * @property string $mensaje_publico
 * @property ?int $creado_por_id
 * @property Carbon $creado_en
 */
class TurnoCierreAnticipado extends Model
{
    public const MOTIVO_SIN_PRODUCTO = 'sin_producto';

    public const MOTIVO_CIERRE_TEMPRANO = 'cierre_temprano';

    public const MOTIVO_OTRO = 'otro';

    protected $table = 'pos.turno_cierres_anticipados';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $primaryKey = 'turno_caja_id';

    public $incrementing = false;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'turno_caja_id',
        'fecha_operativa',
        'motivo',
        'mensaje_publico',
        'creado_por_id',
        'creado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'turno_caja_id' => 'integer',
            'fecha_operativa' => 'date',
            'creado_por_id' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<TurnoCaja, $this> */
    public function turno(): BelongsTo
    {
        return $this->belongsTo(TurnoCaja::class, 'turno_caja_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function creadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'creado_por_id')->withTrashed();
    }
}
