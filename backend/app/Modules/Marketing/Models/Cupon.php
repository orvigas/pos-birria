<?php

declare(strict_types=1);

namespace App\Modules\Marketing\Models;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Models\Orden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $codigo
 * @property int $campana_id
 * @property ?int $cliente_club_id
 * @property int $producto_regalo_id
 * @property ?int $orden_id
 * @property string $estado
 * @property ?string $consumo_minimo_mxn
 * @property ?string $descuento_aplicado_mxn
 * @property ?int $referido_por_cliente_id
 * @property ?Carbon $expira_en
 * @property ?Carbon $reservado_en
 * @property ?Carbon $canjeado_en
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read CampanaPromocional $campana
 * @property-read ?ClienteClub $clienteClub
 * @property-read Producto $productoRegalo
 * @property-read ?Orden $orden
 * @property-read ?ClienteClub $referente
 */
class Cupon extends Model
{
    public const ESTADO_EMITIDO = 'emitido';

    public const ESTADO_RESERVADO = 'reservado';

    public const ESTADO_CANJEADO = 'canjeado';

    public const ESTADO_EXPIRADO = 'expirado';

    public const ESTADO_ANULADO = 'anulado';

    protected $table = 'marketing.cupones';

    /** @var list<string> */
    protected $fillable = [
        'codigo',
        'campana_id',
        'cliente_club_id',
        'producto_regalo_id',
        'orden_id',
        'estado',
        'consumo_minimo_mxn',
        'descuento_aplicado_mxn',
        'referido_por_cliente_id',
        'expira_en',
        'reservado_en',
        'canjeado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'consumo_minimo_mxn' => 'decimal:2',
            'descuento_aplicado_mxn' => 'decimal:2',
            'expira_en' => 'datetime',
            'reservado_en' => 'datetime',
            'canjeado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<CampanaPromocional, $this> */
    public function campana(): BelongsTo
    {
        return $this->belongsTo(CampanaPromocional::class, 'campana_id');
    }

    /** @return BelongsTo<ClienteClub, $this> */
    public function clienteClub(): BelongsTo
    {
        return $this->belongsTo(ClienteClub::class, 'cliente_club_id');
    }

    /** @return BelongsTo<Producto, $this> */
    public function productoRegalo(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_regalo_id');
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }

    /** @return BelongsTo<ClienteClub, $this> */
    public function referente(): BelongsTo
    {
        return $this->belongsTo(ClienteClub::class, 'referido_por_cliente_id');
    }
}
