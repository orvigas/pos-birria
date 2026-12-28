<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property ?int $orden_id
 * @property int $repartidor_usuario_id
 * @property string $latitud
 * @property string $longitud
 * @property ?string $precision_m
 * @property ?string $velocidad_mps
 * @property Carbon $registrado_en
 */
class RepartoUbicacion extends Model
{
    protected $table = 'pos.reparto_ubicaciones';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'orden_id',
        'repartidor_usuario_id',
        'latitud',
        'longitud',
        'precision_m',
        'velocidad_mps',
        'registrado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'id' => 'integer',
            'orden_id' => 'integer',
            'repartidor_usuario_id' => 'integer',
            'latitud' => 'decimal:7',
            'longitud' => 'decimal:7',
            'precision_m' => 'decimal:2',
            'velocidad_mps' => 'decimal:2',
            'registrado_en' => 'datetime',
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
}
