<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConversionGlobal extends Model
{
    protected $table = 'inventario.conversiones_globales';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['unidad_origen_id', 'unidad_destino_id', 'factor'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['factor' => 'decimal:6'];
    }

    /** @return BelongsTo<UnidadMedida, $this> */
    public function unidadOrigen(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_origen_id')->withTrashed();
    }

    /** @return BelongsTo<UnidadMedida, $this> */
    public function unidadDestino(): BelongsTo
    {
        return $this->belongsTo(UnidadMedida::class, 'unidad_destino_id')->withTrashed();
    }
}
