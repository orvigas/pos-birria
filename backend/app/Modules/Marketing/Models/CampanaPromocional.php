<?php

declare(strict_types=1);

namespace App\Modules\Marketing\Models;

use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $codigo
 * @property string $nombre
 * @property string $tipo
 * @property ?string $descripcion
 * @property int $producto_regalo_id
 * @property string $consumo_minimo_entre_semana_mxn
 * @property string $consumo_minimo_fin_semana_mxn
 * @property int $vigencia_dias_cupon
 * @property ?int $tope_canjes
 * @property int $canjes_realizados
 * @property ?int $tope_mensual_por_cliente
 * @property bool $activo
 * @property ?Carbon $inicia_en
 * @property ?Carbon $termina_en
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read Producto $productoRegalo
 * @property-read int|null $cupones_emitidos
 * @property-read int|null $cupones_reservados
 * @property-read int|null $cupones_canjeados
 */
class CampanaPromocional extends Model
{
    public const TIPO_BIENVENIDA_CLUB = 'BIENVENIDA_CLUB';

    public const TIPO_REFERIDO_AMIGO = 'REFERIDO_AMIGO';

    public const TIPO_REFERIDO_PREMIO = 'REFERIDO_PREMIO';

    public const TIPO_DINAMICA_FACEBOOK = 'DINAMICA_FACEBOOK';

    protected $table = 'marketing.campanas_promocionales';

    /** @var list<string> */
    protected $fillable = [
        'codigo',
        'nombre',
        'tipo',
        'descripcion',
        'producto_regalo_id',
        'consumo_minimo_entre_semana_mxn',
        'consumo_minimo_fin_semana_mxn',
        'vigencia_dias_cupon',
        'tope_canjes',
        'canjes_realizados',
        'tope_mensual_por_cliente',
        'activo',
        'inicia_en',
        'termina_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'consumo_minimo_entre_semana_mxn' => 'decimal:2',
            'consumo_minimo_fin_semana_mxn' => 'decimal:2',
            'vigencia_dias_cupon' => 'integer',
            'tope_canjes' => 'integer',
            'canjes_realizados' => 'integer',
            'tope_mensual_por_cliente' => 'integer',
            'activo' => 'boolean',
            'inicia_en' => 'datetime',
            'termina_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Producto, $this> */
    public function productoRegalo(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_regalo_id');
    }

    /** @return HasMany<Cupon, $this> */
    public function cupones(): HasMany
    {
        return $this->hasMany(Cupon::class, 'campana_id');
    }
}
