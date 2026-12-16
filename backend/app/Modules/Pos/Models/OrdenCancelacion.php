<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenCancelacion extends Model
{
    protected $table = 'pos.orden_cancelaciones';

    public const CREATED_AT = 'cancelado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'orden_id',
        'motivo_id',
        'solicitado_por_id',
        'autorizado_por_id',
        'reingresa_stock',
        'detalle',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reingresa_stock' => 'boolean',
            'cancelado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }

    /** @return BelongsTo<MotivoCancelacion, $this> */
    public function motivo(): BelongsTo
    {
        return $this->belongsTo(MotivoCancelacion::class, 'motivo_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function solicitadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'solicitado_por_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function autorizadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'autorizado_por_id')->withTrashed();
    }
}
