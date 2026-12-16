<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use Database\Factories\Pos\OrdenItemFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $subtotal_mxn
 * @property EstadoOrdenItem $estado
 */
#[UseFactory(OrdenItemFactory::class)]
class OrdenItem extends Model
{
    /** @use HasFactory<OrdenItemFactory> */
    use HasFactory;

    protected $table = 'pos.orden_items';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'orden_id',
        'producto_id',
        'menu_id',
        'nombre_snapshot',
        'cantidad',
        'precio_unitario_mxn',
        'tasa_iva_snapshot',
        'estado',
        'notas',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad' => 'integer',
            'precio_unitario_mxn' => 'decimal:2',
            'tasa_iva_snapshot' => 'decimal:4',
            'subtotal_mxn' => 'decimal:2',
            'estado' => EstadoOrdenItem::class,
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    /** @return BelongsTo<Menu, $this> */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class, 'menu_id')->withTrashed();
    }

    /** @return HasMany<OrdenItemComponente, $this> */
    public function componentes(): HasMany
    {
        return $this->hasMany(OrdenItemComponente::class, 'orden_item_id');
    }

    /** @return HasMany<OrdenItemModificador, $this> */
    public function modificadores(): HasMany
    {
        return $this->hasMany(OrdenItemModificador::class, 'orden_item_id');
    }

    /** @return HasOne<OrdenItemCancelacion, $this> */
    public function cancelacion(): HasOne
    {
        return $this->hasOne(OrdenItemCancelacion::class, 'orden_item_id');
    }
}
