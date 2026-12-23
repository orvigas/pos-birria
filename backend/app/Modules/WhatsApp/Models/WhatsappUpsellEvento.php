<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $draft_uuid
 * @property int $regla_id
 * @property int $producto_id
 * @property string $precio_mxn
 * @property string $respuesta
 * @property ?int $orden_id
 */
class WhatsappUpsellEvento extends Model
{
    protected $table = 'pos.whatsapp_upsell_eventos';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['draft_uuid', 'regla_id', 'producto_id', 'precio_mxn', 'respuesta', 'orden_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'regla_id' => 'integer',
            'producto_id' => 'integer',
            'precio_mxn' => 'decimal:2',
            'orden_id' => 'integer',
        ];
    }
}
