<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $usuario_id
 * @property string $estado
 * @property ?Carbon $disponible_desde
 * @property ?Carbon $ultima_entrega_en
 * @property ?string $tracking_token
 * @property Carbon $actualizado_en
 */
class RepartidorEstado extends Model
{
    public const ESTADO_DISPONIBLE = 'DISPONIBLE';

    public const ESTADO_EN_RUTA = 'EN_RUTA';

    public const ESTADO_EN_PAUSA = 'EN_PAUSA';

    public const ESTADO_FUERA_TURNO = 'FUERA_TURNO';

    protected $table = 'pos.repartidor_estados';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $primaryKey = 'usuario_id';

    public $incrementing = false;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'usuario_id',
        'estado',
        'disponible_desde',
        'ultima_entrega_en',
        'tracking_token',
        'actualizado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'usuario_id' => 'integer',
            'disponible_desde' => 'datetime',
            'ultima_entrega_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }
}
