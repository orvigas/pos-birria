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
        'precio_incluido_mxn',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cantidad_requerida' => 'integer',
            'orden_display' => 'integer',
            'precio_incluido_mxn' => 'decimal:2',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /**
     * Marca como actualizados los combos de esos grupos, para la sincronización incremental.
     *
     * @param  array<int, mixed>  $grupoIds
     */
    public static function tocarCombos(array $grupoIds): void
    {
        Producto::query()
            ->whereIn('id', self::query()->whereIn('id', $grupoIds)->select('combo_producto_id'))
            ->update(['actualizado_en' => now()->format('Y-m-d H:i:sP')]);
    }

    /**
     * Extra que paga el cliente por elegir esta opción. Con precio incluido es la diferencia
     * (nunca negativa); sin él, el extra capturado a mano. No se guarda: así no queda viejo.
     *
     * @return numeric-string
     */
    public function extraDe(Producto $opcion): string
    {
        if ($this->precio_incluido_mxn === null) {
            /** @var ComboGrupoOpcion $pivot */
            $pivot = $opcion->getRelation('pivot');

            return bcadd((string) $pivot->precio_extra_mxn, '0', 2);
        }

        $diferencia = bcsub((string) $opcion->precio_base_mxn, (string) $this->precio_incluido_mxn, 2);

        return bccomp($diferencia, '0.00', 2) > 0 ? $diferencia : '0.00';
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
