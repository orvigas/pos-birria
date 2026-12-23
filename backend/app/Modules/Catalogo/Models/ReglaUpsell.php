<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property ?int $producto_origen_id
 * @property ?int $categoria_origen_id
 * @property int $producto_sugerido_id
 * @property string $mensaje_corto
 * @property int $prioridad
 * @property bool $activo
 */
class ReglaUpsell extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'catalogo.reglas_upsell';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'producto_origen_id',
        'categoria_origen_id',
        'producto_sugerido_id',
        'mensaje_corto',
        'prioridad',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'producto_origen_id' => 'integer',
            'categoria_origen_id' => 'integer',
            'producto_sugerido_id' => 'integer',
            'prioridad' => 'integer',
            'activo' => 'boolean',
        ];
    }

    /** @return BelongsTo<Producto, $this> */
    public function productoOrigen(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_origen_id');
    }

    /** @return BelongsTo<Categoria, $this> */
    public function categoriaOrigen(): BelongsTo
    {
        return $this->belongsTo(Categoria::class, 'categoria_origen_id');
    }

    /** @return BelongsTo<Producto, $this> */
    public function productoSugerido(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_sugerido_id');
    }

    /** @return BelongsToMany<Producto, $this> */
    public function exclusiones(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'catalogo.reglas_upsell_exclusiones', 'regla_id', 'producto_id');
    }
}
