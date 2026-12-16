<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Database\Factories\Catalogo\ComboGrupoFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[UseFactory(ComboGrupoFactory::class)]
class ComboGrupo extends Model
{
    /** @use HasFactory<ComboGrupoFactory> */
    use HasFactory;

    protected $table = 'catalogo.combo_grupos';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'combo_producto_id',
        'nombre',
        'cantidad_requerida',
        'orden_display',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad_requerida' => 'integer',
            'orden_display' => 'integer',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Producto, $this> */
    public function combo(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'combo_producto_id');
    }

    /** @return BelongsToMany<Producto, $this, ComboGrupoOpcion> */
    public function opciones(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'catalogo.combo_grupo_opciones', 'combo_grupo_id', 'producto_id')
            ->using(ComboGrupoOpcion::class)
            ->withPivot(['precio_extra_mxn', 'activo'])
            ->withTimestamps('creado_en', 'actualizado_en');
    }
}
