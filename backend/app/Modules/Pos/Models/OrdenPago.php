<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $cambio_mxn
 */
class OrdenPago extends Model
{
    protected $table = 'pos.orden_pagos';

    public const CREATED_AT = 'pagado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'orden_id',
        'metodo_pago_id',
        'monto_mxn',
        'monto_recibido_mxn',
        'propina_mxn',
        'referencia',
        'usuario_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'monto_mxn' => 'decimal:2',
            'monto_recibido_mxn' => 'decimal:2',
            'cambio_mxn' => 'decimal:2',
            'propina_mxn' => 'decimal:2',
            'pagado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }

    /** @return BelongsTo<MetodoPago, $this> */
    public function metodoPago(): BelongsTo
    {
        return $this->belongsTo(MetodoPago::class, 'metodo_pago_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }
}
