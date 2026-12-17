<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property int $id
 * @property string $nombre
 * @property string $porcentaje_merma_estandar
 * @property string $costo_unitario_promedio_mxn
 * @property string $stock_minimo
 * @property bool $activo
 */
class Insumo extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'inventario.insumos';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'categoria_id',
        'unidad_base_id',
        'nombre',
        'porcentaje_merma_estandar',
        'costo_unitario_promedio_mxn',
        'stock_minimo',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'porcentaje_merma_estandar' => 'decimal:2',
            'costo_unitario_promedio_mxn' => 'decimal:4',
            'stock_minimo' => 'decimal:4',
            'activo' => 'boolean',
        ];
    }

    /** @return BelongsTo<InsumoCategoria, $this> */
    public function categoria(): BelongsTo
    {
        return $this->belongsTo(InsumoCategoria::class, 'categoria_id')->withTrashed();
    }

    /** @return BelongsTo<UnidadMedida, $this> */
    public function unidadBase(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_base_id')->withTrashed();
    }

    /** @return HasMany<InsumoPresentacion, $this> */
    public function presentaciones(): HasMany
    {
        return $this->hasMany(InsumoPresentacion::class, 'insumo_id');
    }

    /** @return BelongsToMany<Proveedor, $this> */
    public function proveedores(): BelongsToMany
    {
        return $this->belongsToMany(Proveedor::class, 'inventario.insumo_proveedores', 'insumo_id', 'proveedor_id')
            ->withPivot(['ultimo_costo_mxn'])
            ->withTimestamps('creado_en', 'actualizado_en');
    }

    /** @return HasOne<SaldoInventario, $this> */
    public function saldo(): HasOne
    {
        return $this->hasOne(SaldoInventario::class, 'insumo_id');
    }

    /** @return HasMany<MovimientoInventario, $this> */
    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'insumo_id');
    }
}
