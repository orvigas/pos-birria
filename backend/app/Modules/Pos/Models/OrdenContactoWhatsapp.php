<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenContactoWhatsapp extends Model
{
    protected $table = 'pos.orden_contacto_whatsapp';

    protected $primaryKey = 'orden_id';

    public $incrementing = false;

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'orden_id',
        'wa_id',
        'nombre_perfil',
        'tipo_entrega',
        'referencia_pago_esperada',
        'tiempo_estimado_min',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden_id' => 'integer',
            'tiempo_estimado_min' => 'integer',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }
}
