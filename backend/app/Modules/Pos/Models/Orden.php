<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Database\Factories\Pos\OrdenFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $estado_operativo
 * @property ?Carbon $expira_en
 * @property ?Carbon $cobrado_en
 */
#[UseFactory(OrdenFactory::class)]
class Orden extends Model
{
    /** @use HasFactory<OrdenFactory> */
    use HasFactory;

    public const OPERATIVO_PENDIENTE_VALIDACION = 'pendiente_validacion';

    public const OPERATIVO_EN_COCINA = 'en_cocina';

    public const OPERATIVO_LISTA = 'lista';

    public const OPERATIVO_EN_REPARTO = 'en_reparto';

    public const OPERATIVO_ENTREGADA = 'entregada';

    public const OPERATIVO_CANCELADA = 'cancelada';

    protected $table = 'pos.ordenes';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'client_uuid',
        'folio',
        'turno_caja_id',
        'usuario_id',
        'canal_venta_id',
        'mesa_id',
        'referencia_cliente',
        'estado_id',
        'estado_operativo',
        'expira_en',
        'subtotal_mxn',
        'impuestos_mxn',
        'descuento_mxn',
        'total_mxn',
        'notas',
        'cobrado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subtotal_mxn' => 'decimal:2',
            'impuestos_mxn' => 'decimal:2',
            'descuento_mxn' => 'decimal:2',
            'total_mxn' => 'decimal:2',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'cobrado_en' => 'datetime',
            'expira_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<TurnoCaja, $this> */
    public function turnoCaja(): BelongsTo
    {
        return $this->belongsTo(TurnoCaja::class, 'turno_caja_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }

    /** @return BelongsTo<CanalVenta, $this> */
    public function canalVenta(): BelongsTo
    {
        return $this->belongsTo(CanalVenta::class, 'canal_venta_id')->withTrashed();
    }

    /** @return BelongsTo<Mesa, $this> */
    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id')->withTrashed();
    }

    /** @return BelongsTo<EstadoOrden, $this> */
    public function estado(): BelongsTo
    {
        return $this->belongsTo(EstadoOrden::class, 'estado_id');
    }

    /** @return HasMany<OrdenItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(OrdenItem::class, 'orden_id');
    }

    /** @return HasMany<OrdenPago, $this> */
    public function pagos(): HasMany
    {
        return $this->hasMany(OrdenPago::class, 'orden_id');
    }

    /** @return HasOne<OrdenCancelacion, $this> */
    public function cancelacion(): HasOne
    {
        return $this->hasOne(OrdenCancelacion::class, 'orden_id');
    }

    /** @return HasOne<OrdenContactoWhatsapp, $this> */
    public function contactoWhatsapp(): HasOne
    {
        return $this->hasOne(OrdenContactoWhatsapp::class, 'orden_id');
    }

    /** @return HasMany<OrdenComprobantePago, $this> */
    public function comprobantesPago(): HasMany
    {
        return $this->hasMany(OrdenComprobantePago::class, 'orden_id');
    }

    /** @return HasOne<OrdenReparto, $this> */
    public function reparto(): HasOne
    {
        return $this->hasOne(OrdenReparto::class, 'orden_id');
    }
}
