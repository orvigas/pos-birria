<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InsumoCategoria extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'inventario.insumo_categorias';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['nombre'];

    /** @return HasMany<Insumo, $this> */
    public function insumos(): HasMany
    {
        return $this->hasMany(Insumo::class, 'categoria_id');
    }
}
