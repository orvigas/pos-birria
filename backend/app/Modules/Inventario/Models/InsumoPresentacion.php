<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InsumoPresentacion extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'inventario.insumo_presentaciones';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['insumo_id', 'nombre', 'unidad_id', 'factor_a_unidad_base'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['factor_a_unidad_base' => 'decimal:6'];
    }

    /** @return BelongsTo<Insumo, $this> */
    public function insumo(): BelongsTo
    {
        return $this->belongsTo(Insumo::class, 'insumo_id')->withTrashed();
    }

    /** @return BelongsTo<UnidadMedida, $this> */
    public function unidad(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_id')->withTrashed();
    }
}
