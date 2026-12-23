<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $conversacion_id
 * @property string $direccion
 * @property string $tipo
 * @property ?string $wamid
 * @property ?int $usuario_id
 * @property string $contenido
 * @property Carbon $creado_en
 */
class WhatsappMensaje extends Model
{
    public const DIRECCION_ENTRANTE = 'entrante';

    public const DIRECCION_SALIENTE_BOT = 'saliente_bot';

    public const DIRECCION_SALIENTE_HUMANO = 'saliente_humano';

    public const TIPO_TEXT = 'text';

    public const TIPO_INTERACTIVE = 'interactive';

    public const TIPO_LOCATION = 'location';

    public const TIPO_MEDIA = 'media';

    public const TIPO_SYSTEM = 'system';

    protected $table = 'pos.whatsapp_mensajes';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'conversacion_id',
        'direccion',
        'tipo',
        'wamid',
        'usuario_id',
        'contenido',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'conversacion_id' => 'integer',
            'usuario_id' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<WhatsappConversacion, $this> */
    public function conversacion(): BelongsTo
    {
        return $this->belongsTo(WhatsappConversacion::class, 'conversacion_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }
}
