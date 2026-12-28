<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $orden_id
 * @property ?int $repartidor_usuario_id
 * @property ?Carbon $tomado_en
 * @property ?Carbon $entregado_en
 * @property ?int $asignado_por_usuario_id
 * @property ?Carbon $asignado_en
 * @property ?int $sugerido_repartidor_id
 * @property ?Carbon $sugerido_expira_en
 * @property ?int $eta_min_minutos
 * @property ?int $eta_max_minutos
 * @property ?Carbon $eta_estimada_en
 * @property ?string $distancia_km_snapshot
 * @property ?string $ruta_token
 */
class OrdenReparto extends Model
{
    protected $table = 'pos.orden_repartos';

    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $primaryKey = 'orden_id';

    public $incrementing = false;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'orden_id',
        'repartidor_usuario_id',
        'tomado_en',
        'entregado_en',
        'asignado_por_usuario_id',
        'asignado_en',
        'sugerido_repartidor_id',
        'sugerido_expira_en',
        'eta_min_minutos',
        'eta_max_minutos',
        'eta_estimada_en',
        'distancia_km_snapshot',
        'ruta_token',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden_id' => 'integer',
            'repartidor_usuario_id' => 'integer',
            'tomado_en' => 'datetime',
            'entregado_en' => 'datetime',
            'asignado_por_usuario_id' => 'integer',
            'asignado_en' => 'datetime',
            'sugerido_repartidor_id' => 'integer',
            'sugerido_expira_en' => 'datetime',
            'eta_min_minutos' => 'integer',
            'eta_max_minutos' => 'integer',
            'eta_estimada_en' => 'datetime',
            'distancia_km_snapshot' => 'decimal:2',
        ];
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'repartidor_usuario_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function asignadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'asignado_por_usuario_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function sugeridoRepartidor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'sugerido_repartidor_id')->withTrashed();
    }
}
