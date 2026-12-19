<?php

declare(strict_types=1);

namespace App\Modules\Recetas\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Receta extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'recetas.recetas';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'producto_id',
        'rendimiento_porciones',
        'activa',
        'notas',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'producto_id' => 'integer',
            'rendimiento_porciones' => 'decimal:4',
            'activa' => 'boolean',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id')->withTrashed();
    }

    /** @return HasMany<RecetaItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(RecetaItem::class, 'receta_id');
    }
}
