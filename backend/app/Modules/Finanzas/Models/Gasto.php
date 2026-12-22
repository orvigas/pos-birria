<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $fecha
 * @property string $concepto
 * @property int $categoria_id
 * @property int $tipo_gasto_id
 * @property int $periodicidad_id
 * @property int $metodo_pago_id
 * @property string $monto_mxn
 * @property int $usuario_id
 * @property ?string $notas
 * @property Carbon $creado_en
 */
class Gasto extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'finanzas.gastos';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'fecha',
        'concepto',
        'categoria_id',
        'tipo_gasto_id',
        'periodicidad_id',
        'metodo_pago_id',
        'monto_mxn',
        'usuario_id',
        'notas',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'monto_mxn' => 'decimal:2',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<GastoCategoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(GastoCategoria::class, 'categoria_id')->withTrashed();
    }

    /** @return BelongsTo<GastoTipo, $this> */
    public function tipoGasto(): BelongsTo
    {
        return $this->belongsTo(GastoTipo::class, 'tipo_gasto_id')->withTrashed();
    }

    /** @return BelongsTo<Periodicidad, $this> */
    public function periodicidad(): BelongsTo
    {
        return $this->belongsTo(Periodicidad::class, 'periodicidad_id')->withTrashed();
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

    /** @return HasOne<GastoCajaMovimiento, $this> */
    public function cajaMovimientoBridge(): HasOne
    {
        return $this->hasOne(GastoCajaMovimiento::class, 'gasto_id');
    }
}
