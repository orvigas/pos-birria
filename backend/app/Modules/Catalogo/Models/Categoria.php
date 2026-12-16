<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Database\Factories\Catalogo\CategoriaFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[UseFactory(CategoriaFactory::class)]
class Categoria extends Model
{
    /** @use HasFactory<CategoriaFactory> */
    use HasFactory;

    protected $table = 'catalogo.categorias';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'nombre',
        'orden_display',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden_display' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActivas(Builder $query): void
    {
        $query->where('activo', true);
    }

    /** @param Builder<self> $query */
    public function scopeOrdenados(Builder $query): void
    {
        $query->orderBy('orden_display')->orderBy('nombre');
    }

    /** @return BelongsToMany<Producto, $this> */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'catalogo.producto_categorias', 'categoria_id', 'producto_id');
    }
}
