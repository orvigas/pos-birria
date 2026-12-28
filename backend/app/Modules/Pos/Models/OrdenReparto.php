<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $orden_id
 * @property int $repartidor_usuario_id
 * @property Carbon $tomado_en
 * @property ?Carbon $entregado_en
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
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden_id' => 'integer',
            'repartidor_usuario_id' => 'integer',
            'tomado_en' => 'datetime',
            'entregado_en' => 'datetime',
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
