<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $orden_id
 * @property string $wa_id
 * @property ?string $nombre_perfil
 * @property string $tipo_entrega
 * @property string $referencia_pago_esperada
 * @property ?int $tiempo_estimado_min
 * @property ?string $direccion_entrega
 * @property ?string $referencias_domicilio
 * @property ?string $maps_url
 * @property ?string $distancia_km
 * @property ?string $latitud
 * @property ?string $longitud
 */
class OrdenContactoWhatsapp extends Model
{
    protected $table = 'pos.orden_contacto_whatsapp';

    protected $dateFormat = 'Y-m-d H:i:sP';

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
        'direccion_entrega',
        'referencias_domicilio',
        'maps_url',
        'distancia_km',
        'latitud',
        'longitud',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden_id' => 'integer',
            'tiempo_estimado_min' => 'integer',
            'distancia_km' => 'decimal:2',
            'latitud' => 'decimal:7',
            'longitud' => 'decimal:7',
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
