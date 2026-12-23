<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Models;

use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $wa_id
 * @property ?string $nombre_perfil
 * @property ?int $turno_caja_id
 * @property ?int $orden_id
 * @property string $estado
 * @property string $motivo_handoff
 * @property int $prioridad
 * @property ?string $resumen_contexto
 * @property ?int $asignado_a_id
 * @property Carbon $ultimo_mensaje_entrante_en
 * @property Carbon $derivado_en
 * @property ?Carbon $atendido_en
 * @property ?Carbon $resuelto_en
 * @property Carbon $creado_en
 * @property Carbon $actualizado_en
 */
class WhatsappConversacion extends Model
{
    public const ESTADO_ABIERTA = 'abierta_handoff';

    public const ESTADO_EN_ATENCION = 'en_atencion';

    public const ESTADO_RESUELTA = 'resuelta';

    public const MOTIVO_SOLICITUD_CLIENTE = 'solicitud_cliente';

    public const MOTIVO_QUEJA_RECLAMO = 'queja_reclamo';

    public const MOTIVO_NO_ENTENDIDO_REPETIDO = 'no_entendido_repetido';

    public const MOTIVO_PAGO_PROBLEMA = 'pago_problema';

    public const MOTIVO_MANUAL = 'manual';

    public const PRIORIDAD_NORMAL = 1;

    public const PRIORIDAD_URGENTE = 2;

    protected $table = 'pos.whatsapp_conversaciones';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'wa_id',
        'nombre_perfil',
        'turno_caja_id',
        'orden_id',
        'estado',
        'motivo_handoff',
        'prioridad',
        'resumen_contexto',
        'asignado_a_id',
        'ultimo_mensaje_entrante_en',
        'derivado_en',
        'atendido_en',
        'resuelto_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'turno_caja_id' => 'integer',
            'orden_id' => 'integer',
            'prioridad' => 'integer',
            'asignado_a_id' => 'integer',
            'ultimo_mensaje_entrante_en' => 'datetime',
            'derivado_en' => 'datetime',
            'atendido_en' => 'datetime',
            'resuelto_en' => 'datetime',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    public function isWithin24hWindow(): bool
    {
        return $this->ultimo_mensaje_entrante_en->gt(now()->subHours(24));
    }

    public function window24hExpiresAt(): Carbon
    {
        return $this->ultimo_mensaje_entrante_en->copy()->addHours(24);
    }

    public function waMeUrl(): string
    {
        return 'https://wa.me/'.$this->wa_id;
    }

    /** @return HasMany<WhatsappMensaje, $this> */
    public function mensajes(): HasMany
    {
        return $this->hasMany(WhatsappMensaje::class, 'conversacion_id');
    }

    /** @return HasOne<WhatsappMensaje, $this> */
    public function ultimoMensaje(): HasOne
    {
        return $this->hasOne(WhatsappMensaje::class, 'conversacion_id')->latestOfMany('id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function asignadoA(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'asignado_a_id')->withTrashed();
    }

    /** @return BelongsTo<TurnoCaja, $this> */
    public function turnoCaja(): BelongsTo
    {
        return $this->belongsTo(TurnoCaja::class, 'turno_caja_id');
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }
}
