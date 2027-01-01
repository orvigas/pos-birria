<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use App\Modules\Catalogo\Enums\TipoProducto;
use Database\Factories\Catalogo\ProductoFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property ?string $sku
 * @property ?string $codigo_barras
 * @property string $nombre
 * @property ?string $descripcion
 * @property TipoProducto $tipo
 * @property string $precio_base_mxn
 * @property string $tasa_iva
 * @property bool $activo
 * @property bool $agotado_hoy
 * @property ?Carbon $agotado_en
 * @property-read MenuProducto|ComboItem|ComboGrupoOpcion|null $pivot
 */
#[UseFactory(ProductoFactory::class)]
class Producto extends Model
{
    public const SKU_PEDIDO_ESPECIAL = 'SYS-CUSTOM';

    public const SKU_ENVIO_DOMICILIO = 'SYS-DELIVERY';

    /** @use HasFactory<ProductoFactory> */
    use Auditable, Blameable, HasFactory, HasSpanishSoftDeletes;

    protected $table = 'catalogo.productos';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'sku',
        'codigo_barras',
        'nombre',
        'descripcion',
        'tipo',
        'precio_base_mxn',
        'tasa_iva',
        'activo',
        'agotado_hoy',
        'agotado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoProducto::class,
            'precio_base_mxn' => 'decimal:2',
            'tasa_iva' => 'decimal:4',
            'activo' => 'boolean',
            'agotado_hoy' => 'boolean',
            'agotado_en' => 'datetime',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /** @param Builder<self> $query */
    public function scopeDisponibles(Builder $query): void
    {
        $query->where('activo', true)->where('agotado_hoy', false);
    }

    /** @param Builder<self> $query */
    public function scopeEnCategoria(Builder $query, string $nombreCategoria): void
    {
        $query->whereHas('categorias', function (Builder $catQuery) use ($nombreCategoria): void {
            $catQuery->where('nombre', $nombreCategoria);
        });
    }

    /** @return BelongsToMany<Categoria, $this> */
    public function categorias(): BelongsToMany
    {
        return $this->belongsToMany(Categoria::class, 'catalogo.producto_categorias', 'producto_id', 'categoria_id');
    }

    /** @return BelongsToMany<Menu, $this, MenuProducto> */
    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class, 'catalogo.menu_productos', 'producto_id', 'menu_id')
            ->using(MenuProducto::class)
            ->withPivot(['precio_menu_mxn', 'orden_display', 'activo'])
            ->withTimestamps('creado_en', 'actualizado_en');
    }

    /** @return BelongsToMany<Modificador, $this> */
    public function modificadores(): BelongsToMany
    {
        return $this->belongsToMany(Modificador::class, 'catalogo.producto_modificadores', 'producto_id', 'modificador_id');
    }

    /** @return BelongsToMany<Producto, $this, ComboItem> */
    public function componentesCombo(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'catalogo.combo_items', 'combo_producto_id', 'componente_producto_id')
            ->using(ComboItem::class)
            ->withPivot(['cantidad'])
            ->withTimestamps('creado_en', 'actualizado_en');
    }

    /** @return BelongsToMany<ComboGrupo, $this> */
    public function opcionEnGrupos(): BelongsToMany
    {
        return $this->belongsToMany(ComboGrupo::class, 'catalogo.combo_grupo_opciones', 'producto_id', 'combo_grupo_id')
            ->withTimestamps('creado_en', 'actualizado_en')
            ->orderBy('catalogo.combo_grupos.id');
    }

    /** @return HasMany<ComboGrupo, $this> */
    public function gruposCombo(): HasMany
    {
        return $this->hasMany(ComboGrupo::class, 'combo_producto_id');
    }

    /** @return BelongsToMany<Imagen, $this, ProductoImagen> */
    public function imagenes(): BelongsToMany
    {
        return $this->belongsToMany(Imagen::class, 'catalogo.producto_imagenes', 'producto_id', 'imagen_id')
            ->using(ProductoImagen::class)
            ->withPivot(['es_principal', 'orden_display'])
            ->withTimestamps('creado_en', 'actualizado_en')
            ->orderByDesc('catalogo.producto_imagenes.es_principal')
            ->orderBy('catalogo.producto_imagenes.orden_display');
    }
}
